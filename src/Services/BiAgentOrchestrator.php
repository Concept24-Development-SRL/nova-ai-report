<?php

namespace Concept24\NovaAiReport\Services;

use Closure;
use Concept24\NovaAiReport\Exceptions\KpiQueryRejectedException;
use Concept24\NovaAiReport\Models\AiReportLog;
use Concept24\NovaAiReport\Models\Conversation;
use Concept24\NovaAiReport\Models\Message;
use Illuminate\Support\Facades\DB;
use Throwable;

class BiAgentOrchestrator
{
    public function __construct(
        private readonly OpenRouterClient $client,
        private readonly KpiSchemaProvider $schema,
        private readonly KpiQuerySanitizer $sanitizer,
        private readonly NovaReportRecipes $reportRecipes,
    ) {}

    /**
     * Run the tool-call loop for a conversation.
     *
     * @param  array{from:string,to:string}|null  $dateRange
     */
    public function run(Conversation $conversation, ?array $dateRange, Closure $emit): void
    {
        $startedAt = microtime(true);
        $model     = $conversation->model ?: config("nova-ai-report.models.{$conversation->model_tier}");
        $tier      = $this->resolveTierForModel($model, $conversation->model_tier);
        $timeout   = (int) config("nova-ai-report.timeouts.{$tier}", 60);
        $maxIterations = (int) config('nova-ai-report.max_tool_iterations', 5);

        $messages = $this->buildInitialMessages($conversation, $dateRange);
        $tools    = $this->tools();

        $totalUsage      = ['prompt_tokens' => 0, 'completion_tokens' => 0, 'total_tokens' => 0, 'cost' => 0.0];
        $toolCallsCount  = 0;
        $queriesExecuted = 0;
        $status          = 'success';
        $errorMessage    = null;
        $iterations      = 0;

        try {
            while ($iterations < $maxIterations) {
                $iterations++;
                $assistantText   = '';
                $finishReason    = null;
                $finishToolCalls = [];

                $streamErrored      = false;
                $streamErrorMessage = null;

                $this->client->stream(
                    model: $model,
                    messages: $messages,
                    tools: $tools,
                    timeout: $timeout,
                    onEvent: function (array $event) use (
                        &$assistantText,
                        &$finishReason,
                        &$finishToolCalls,
                        &$totalUsage,
                        &$streamErrored,
                        &$streamErrorMessage,
                        $emit
                    ) {
                        match ($event['type']) {
                            'token'  => $this->handleToken($event, $assistantText, $emit),
                            'usage'  => $this->accumulateUsage($event['data'], $totalUsage),
                            'finish' => $this->captureFinish($event['data'], $finishReason, $finishToolCalls),
                            'error'  => $this->captureStreamError($event['data'], $streamErrored, $streamErrorMessage, $emit),
                            default  => null,
                        };
                    },
                    temperature: (float) config('nova-ai-report.temperature', 0.1),
                    maxTokens: (int) config('nova-ai-report.max_tokens', 4096),
                );

                if ($streamErrored) {
                    $status       = 'error';
                    $errorMessage = $streamErrorMessage;
                    break;
                }

                if ($finishReason === 'tool_calls' && ! empty($finishToolCalls)) {
                    Message::create([
                        'conversation_id' => $conversation->id,
                        'role'            => 'assistant',
                        'content'         => $assistantText,
                        'tool_calls'      => $finishToolCalls,
                    ]);
                    $messages[] = ['role' => 'assistant', 'content' => $assistantText, 'tool_calls' => $finishToolCalls];

                    foreach ($finishToolCalls as $call) {
                        $toolCallsCount++;
                        $emit('tool_call_start', [
                            'id'   => $call['id'],
                            'name' => $call['function']['name'],
                            'args' => $call['function']['arguments'],
                        ]);

                        $result = $this->executeToolCall($call, $queriesExecuted);

                        Message::create([
                            'conversation_id' => $conversation->id,
                            'role'            => 'tool',
                            'tool_call_id'    => $call['id'],
                            'content'         => json_encode($result),
                            'query_results'   => $result,
                        ]);
                        $messages[] = [
                            'role'         => 'tool',
                            'tool_call_id' => $call['id'],
                            'content'      => json_encode($result),
                        ];
                        $emit('tool_call_result', ['id' => $call['id'], 'result' => $result]);
                    }

                    continue;
                }

                // Either finish was 'stop', null, or 'tool_calls' with no actual tool calls — treat as terminal.
                Message::create([
                    'conversation_id' => $conversation->id,
                    'role'            => 'assistant',
                    'content'         => $assistantText,
                ]);
                $emit('done', ['conversation_id' => $conversation->id]);
                break;
            }

            if ($iterations >= $maxIterations && $finishReason === 'tool_calls') {
                $status = 'warning';
                $emit('warning', ['message' => 'Reached max tool iterations.']);
            }
        } catch (Throwable $e) {
            $status       = 'error';
            $errorMessage = $e->getMessage();
            $emit('error', ['message' => $e->getMessage()]);
        }

        if (config('nova-ai-report.log_usage', true)) {
            AiReportLog::create([
                'user_id'           => $conversation->user_id,
                'conversation_id'   => $conversation->id,
                'model'             => $model,
                'model_tier'        => $tier,
                'prompt_tokens'     => $totalUsage['prompt_tokens'],
                'completion_tokens' => $totalUsage['completion_tokens'],
                'total_tokens'      => $totalUsage['total_tokens'],
                'cost_usd'          => $totalUsage['cost'],
                'latency_ms'        => (int) ((microtime(true) - $startedAt) * 1000),
                'tool_calls_count'  => $toolCallsCount,
                'queries_executed'  => $queriesExecuted,
                'status'            => $status,
                'error_message'     => $errorMessage,
                'created_at'        => now(),
            ]);
        }
    }

    /**
     * @return list<array<string,mixed>>
     */
    public function tools(): array
    {
        return [
            [
                'type'     => 'function',
                'function' => [
                    'name'        => 'execute_sql',
                    'description' => 'Execute a read-only SQL query (SELECT/WITH only) against KPI and operational tables. Returns JSON rows. Max 10K rows, 10s timeout. Specify chart_type to control how the result is rendered in the UI.',
                    'parameters'  => [
                        'type'       => 'object',
                        'properties' => [
                            'query'      => ['type' => 'string', 'description' => 'SQL query (SELECT or WITH only).'],
                            'purpose'    => ['type' => 'string', 'description' => 'Short human-readable label describing what this query measures (used as the chart title).'],
                            'chart_type' => [
                                'type'        => 'string',
                                'enum'        => ['line', 'area', 'bar', 'doughnut', 'pie', 'funnel', 'scalar', 'table', 'auto'],
                                'description' => 'How to render the result. Use "line" or "area" for time-series (one row per period, date column + numeric metrics). Use "bar" for categorical comparisons (e.g., top 10 products). Use "doughnut" or "pie" for proportional breakdowns (e.g., traffic by source). Use "funnel" for conversion/drop-off sequences (ordered stages: label column + numeric count column, e.g., visits → cart → checkout → order). Use "scalar" for a single number (single row, single numeric column). Use "table" for detailed data not suited for visual chart. Use "auto" to let the UI decide based on shape.',
                                'default'     => 'auto',
                            ],
                        ],
                        'required'   => ['query', 'purpose'],
                    ],
                ],
            ],
            [
                'type'     => 'function',
                'function' => [
                    'name'        => 'get_table_schema',
                    'description' => 'Return DDL + column descriptions for an operational (non-KPI) table. KPI tables (kpi_*) are already in your context.',
                    'parameters'  => [
                        'type'       => 'object',
                        'properties' => [
                            'table' => ['type' => 'string', 'description' => 'Table name from the allowlist.'],
                        ],
                        'required'   => ['table'],
                    ],
                ],
            ],
            [
                'type'     => 'function',
                'function' => [
                    'name'        => 'get_report_recipe',
                    'description' => 'Returnează rețeta SQL pentru un raport existent din CMS (App\\Nova\\*Report). Folosește acest tool când utilizatorul menționează unul din rapoartele CMS (Raport Comenzi, Raport Produse, Interacțiuni produse, Coșuri abandonate) sau dă URL-ul resursei (ex. `admin/cms/resources/sales-reports`). Tool-ul returnează: descriere, tabela sursă, formulele exacte ale metricilor, exemplu SQL parametrizat și note. APOI tu rulezi `execute_sql` cu interogarea adaptată la cererea utilizatorului (interval, top N, filtre suplimentare).',
                    'parameters'  => [
                        'type'       => 'object',
                        'properties' => [
                            'report' => [
                                'type'        => 'string',
                                'enum'        => ['sales_report', 'product_sales_report', 'product_history', 'abandoned_carts'],
                                'description' => 'Cheia raportului. Acceptă și aliasuri ca `sales-reports`, `raport-comenzi`, `product-histories`, `cosuri-abandonate`.',
                            ],
                        ],
                        'required'   => ['report'],
                    ],
                ],
            ],
            [
                'type'     => 'function',
                'function' => [
                    'name'        => 'get_entity_links',
                    'description' => 'Resolve front-end URLs (and titles) for entity records by ID, using each model\'s `url` accessor. Use this whenever the user asks for a "link", "URL", "address", or wants to navigate to a product, category, page, blog post, blog category, blog author, product variant, or career job. Returns an array of {id, title, url}. Supported entities: product, product_variant, category, page, blog_post, blog_category, blog_author, career_job.',
                    'parameters'  => [
                        'type'       => 'object',
                        'properties' => [
                            'entity' => [
                                'type'        => 'string',
                                'enum'        => ['product', 'product_variant', 'category', 'page', 'blog_post', 'blog_category', 'blog_author', 'career_job'],
                                'description' => 'Entity type to resolve.',
                            ],
                            'ids' => [
                                'type'        => 'array',
                                'items'       => ['type' => 'integer'],
                                'description' => 'List of primary-key IDs (max 100).',
                            ],
                        ],
                        'required'   => ['entity', 'ids'],
                    ],
                ],
            ],
            [
                'type'     => 'function',
                'function' => [
                    'name'        => 'get_join_pattern',
                    'description' => 'Returns SQL JOIN snippet + DDL for the *_trans table of an entity. Use this when you need to display the NAME of an entity (product, category, brand, status, etc.) instead of its ID, and the entity is not in the lookup table from the system prompt. Auto-detects the trans table name (tries site_<entity>_trans, site_<entity>s_trans, site_<entity>_status_trans, site_<entity>_statuses_trans).',
                    'parameters'  => [
                        'type'       => 'object',
                        'properties' => [
                            'entity' => [
                                'type'        => 'string',
                                'description' => 'Entity name in singular snake_case, e.g. "product", "category", "order_status", "voucher".',
                            ],
                        ],
                        'required'   => ['entity'],
                    ],
                ],
            ],
        ];
    }

    /**
     * @param  array{from:string,to:string}|null  $dateRange
     * @return list<array<string,mixed>>
     */
    private function buildInitialMessages(Conversation $conversation, ?array $dateRange): array
    {
        $messages = [
            ['role' => 'system', 'content' => $this->schema->systemPrompt($dateRange)],
        ];

        foreach ($conversation->messages()->orderBy('id')->get() as $m) {
            if ($m->role === 'tool') {
                $messages[] = [
                    'role'         => 'tool',
                    'tool_call_id' => $m->tool_call_id,
                    'content'      => $this->compressToolContent($m->content),
                ];
            } elseif ($m->role === 'assistant' && $m->tool_calls) {
                $messages[] = ['role' => 'assistant', 'content' => $m->content, 'tool_calls' => $m->tool_calls];
            } else {
                $messages[] = ['role' => $m->role, 'content' => $m->content];
            }
        }

        return $messages;
    }

    /**
     * @param  array<string,mixed>  $call
     * @return array<string,mixed>
     */
    private function executeToolCall(array $call, int &$queriesExecuted): array
    {
        $name = $call['function']['name'] ?? '';
        $args = json_decode($call['function']['arguments'] ?? '{}', true) ?: [];

        try {
            if ($name === 'execute_sql') {
                $sql = (string) ($args['query'] ?? '');
                $this->sanitizer->validate($sql);
                $maxRows = (int) config('nova-ai-report.query_safety.max_rows', 10000);
                $sql     = $this->sanitizer->ensureLimit($sql, $maxRows);

                DB::statement('SET SESSION MAX_EXECUTION_TIME = '.((int) config('nova-ai-report.query_safety.timeout_seconds', 10) * 1000));
                $rows = DB::select($sql);
                $queriesExecuted++;

                $mappedRows = $this->sanitizer->maskSensitiveColumns(
                    array_map(fn ($r) => (array) $r, $rows)
                );

                return [
                    'ok'         => true,
                    'row_count'  => count($rows),
                    'truncated'  => count($rows) >= $maxRows,
                    'rows'       => $mappedRows,
                    'chart_type' => (string) ($args['chart_type'] ?? 'auto'),
                    'purpose'    => (string) ($args['purpose'] ?? ''),
                ];
            }

            if ($name === 'get_table_schema') {
                $table = (string) ($args['table'] ?? '');

                return ['ok' => true, 'ddl' => $this->schema->tableSchema($table)];
            }

            if ($name === 'get_join_pattern') {
                $entity = (string) ($args['entity'] ?? '');
                $locale = app()->getLocale() ?: 'ro';

                return $this->schema->joinPattern($entity, $locale);
            }

            if ($name === 'get_entity_links') {
                $entity = (string) ($args['entity'] ?? '');
                $ids    = is_array($args['ids'] ?? null) ? $args['ids'] : [];

                return $this->schema->resolveEntityLinks($entity, $ids);
            }

            if ($name === 'get_report_recipe') {
                $report = (string) ($args['report'] ?? '');

                return $this->reportRecipes->get($report);
            }

            return ['ok' => false, 'error' => "Unknown tool: {$name}"];
        } catch (KpiQueryRejectedException $e) {
            return ['ok' => false, 'error' => 'Query rejected: '.$e->reason];
        } catch (Throwable $e) {
            return ['ok' => false, 'error' => $this->sanitizeError($e->getMessage())];
        }
    }

    /**
     * Compress large tool result JSON for conversation history context.
     * Keeps the first 60 rows; the model already processed the full result in the
     * original call, so truncation here only affects continuation requests.
     */
    private function compressToolContent(string $content, int $maxRows = 60): string
    {
        $decoded = json_decode($content, true);

        if (! is_array($decoded) || ! isset($decoded['rows']) || count($decoded['rows']) <= $maxRows) {
            return $content;
        }

        $total               = $decoded['row_count'] ?? count($decoded['rows']);
        $decoded['rows']     = array_slice($decoded['rows'], 0, $maxRows);
        $decoded['_context'] = "Rows truncated to first {$maxRows} of {$total} for context window. Full data was available in the original call.";

        return json_encode($decoded);
    }

    private function sanitizeError(string $message): string
    {
        // Strip Laravel's appended " (Connection: mysql, Host: ..., SQL: ...)" trail.
        $message = preg_replace('/\s*\(Connection:.*$/s', '', $message);

        // Strip "SQLSTATE[XXXXX]:" prefix.
        $message = preg_replace('/^SQLSTATE\[[A-Z0-9]+\]:\s*/', '', $message);

        // Strip trailing error number (e.g., " 1054 ").
        $message = preg_replace('/^([A-Za-z ]+):\s*\d+\s+/', '$1: ', $message);

        return trim(substr($message, 0, 300));
    }

    private function captureStreamError(array $data, bool &$flag, ?string &$msg, Closure $emit): void
    {
        $flag = true;
        $msg  = $data['message'] ?? 'Unknown stream error';
        $emit('error', ['message' => $msg]);
    }

    private function handleToken(array $event, string &$buffer, Closure $emit): void
    {
        $buffer .= $event['data']['text'];
        $emit('token', ['text' => $event['data']['text']]);
    }

    private function accumulateUsage(array $u, array &$total): void
    {
        $total['prompt_tokens']     += (int) $u['prompt_tokens'];
        $total['completion_tokens'] += (int) $u['completion_tokens'];
        $total['total_tokens']      += (int) $u['total_tokens'];
        $total['cost']              += (float) $u['cost'];
    }

    private function captureFinish(array $data, ?string &$reason, array &$toolCalls): void
    {
        $reason    = $data['reason'];
        $toolCalls = $data['tool_calls'] ?? [];
    }

    private function resolveTierForModel(string $modelId, ?string $storedTier): string
    {
        $models = (array) config('nova-ai-report.available_models', []);
        foreach ($models as $m) {
            if (($m['id'] ?? '') === $modelId) {
                return $m['tier'] ?? $storedTier ?? 'primary';
            }
        }

        return $storedTier ?? 'primary';
    }
}

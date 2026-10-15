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
    private const CONTINUE_PROMPT = 'Răspunsul tău a fost tăiat. Continuă exact de la caracterul unde s-a oprit: dacă ultimul cuvânt era complet, începe cu un spațiu; dacă era tăiat, completează-l. Nu repeta nimic, nu adăuga introduceri și nu reverifica sau corecta ce ai scris deja: duci doar textul la capăt.';

    private const MULTI_POINT_REMINDER = '[Notă sistem — cerere cu mai multe puncte: aplică protocolul „CERERI MARI / AUDITURI PE ETAPE”. Lucrează doar pe ce se cere acum, acoperă fiecare punct în ordinea și numerotarea utilizatorului, grupează metricile în query-uri puține, rulate în paralel, și încheie OBLIGATORIU cu tabelul „Acoperire” (Punct | Status ✅/⚠️/❌ | Sursa datelor | Date lipsă).]';

    private const COMPLETION_PROMPT = 'Verificare automată a acoperirii: în răspuns ai lăsat puncte marcate ca neverificate sau neincluse: %s. Dacă datele pentru ele există în bază, rulează acum query-urile și livrează doar completările, sub titlul „Completări”, urmate de tabelul „Acoperire” actualizat. Dacă datele chiar lipsesc, spune ce tabele ai verificat. Nu repeta restul răspunsului.';

    private const BUDGET_EXHAUSTED_PROMPT = 'Ai atins limita de pași pentru această cerere. Nu mai rula query-uri. Livrează acum rezultatele obținute până aici și tabelul de acoperire (ce puncte sunt acoperite, parțiale sau rămase neacoperite), ca utilizatorul să poată cere continuarea.';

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

        // A conversation that carries a multi-point brief (a staged audit keeps it in the
        // first message; later turns are "Treci la Etapa 2.") gets the protocol reminder,
        // deep reasoning and room for it; quick questions stay cheap. Measured on a real
        // 6-stage audit: medium effort left ~8 points "not checked" that high effort
        // answered from data that was there.
        $isBrief = $conversation->messages()->where('role', 'user')->pluck('content')
            ->contains(fn (?string $content) => $this->isMultiPointRequest((string) $content));

        $messages = $this->buildInitialMessages($conversation, $dateRange, $isBrief);
        $tools    = $this->tools();

        $budget  = $isBrief
            ? ['effort' => config('nova-ai-report.brief_reasoning_effort', 'high'), 'max_tokens' => (int) config('nova-ai-report.brief_max_tokens', 64000)]
            : ['effort' => config('nova-ai-report.reasoning_effort', 'medium'), 'max_tokens' => (int) config('nova-ai-report.max_tokens', 32000)];
        $completionPasses = 0;

        $totalUsage      = ['prompt_tokens' => 0, 'completion_tokens' => 0, 'total_tokens' => 0, 'cost' => 0.0];
        $toolCallsCount  = 0;
        $queriesExecuted = 0;
        $status          = 'success';
        $errorMessage    = null;
        $iterations      = 0;

        $maxContinuations = (int) config('nova-ai-report.max_continuations', 3);
        $continuations    = 0;
        $finalText        = '';
        $finishReason     = null;

        try {
            while ($iterations < $maxIterations) {
                $iterations++;
                $turn = $this->streamTurn($model, $messages, $tools, $timeout, $totalUsage, $emit, $budget);

                if ($turn['error'] !== null) {
                    $status       = 'error';
                    $errorMessage = $turn['error'];
                    break;
                }

                $assistantText   = $turn['text'];
                $finishReason    = $turn['finish'];
                $finishToolCalls = $turn['tool_calls'];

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

                $finalText .= $assistantText;

                // Reply cut at max_tokens: ask the model to carry on. The pieces are
                // stored as one assistant message so history and UI stay a single reply.
                if ($finishReason === 'length') {
                    if ($continuations < $maxContinuations) {
                        $continuations++;
                        $messages[] = ['role' => 'assistant', 'content' => $assistantText];
                        $messages[] = ['role' => 'user', 'content' => self::CONTINUE_PROMPT];

                        continue;
                    }

                    $status = 'warning';
                    $emit('warning', ['message' => 'Răspunsul a atins limita de lungime și poate fi incomplet.']);
                }

                // Coverage check done by code, not left to the model: a brief whose reply
                // still says "not checked / not included" gets one completion pass.
                $gaps = $isBrief && $completionPasses < 1 ? $this->selfReportedGaps($finalText) : [];
                if ($gaps !== []) {
                    $completionPasses++;
                    $emit('tool_progress', ['text' => 'Verificare automată: completez '.count($gaps).' puncte marcate neverificate.']);
                    $emit('token', ['text' => "\n\n"]);
                    $finalText .= "\n\n";
                    $messages[] = ['role' => 'assistant', 'content' => $assistantText];
                    $messages[] = ['role' => 'user', 'content' => sprintf(self::COMPLETION_PROMPT, '„'.implode('”; „', $gaps).'”')];

                    continue;
                }

                $this->finishReply($conversation, $finalText, $emit);
                break;
            }

            // Tool budget exhausted mid-investigation: one last call without new
            // queries, so the user gets what was covered instead of nothing.
            if ($iterations >= $maxIterations && $finishReason === 'tool_calls') {
                $status = 'warning';
                $emit('warning', ['message' => 'Reached max tool iterations.']);

                $messages[] = ['role' => 'user', 'content' => self::BUDGET_EXHAUSTED_PROMPT];
                $turn = $this->streamTurn($model, $messages, $tools, $timeout, $totalUsage, $emit, $budget, 'none');

                if ($turn['error'] !== null) {
                    $status       = 'error';
                    $errorMessage = $turn['error'];
                } else {
                    $this->finishReply($conversation, $turn['text'], $emit);
                }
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
     * Stream one model completion. A call that fails before producing any text
     * (network drop, provider 5xx, stalled stream) is retried: the tool results
     * gathered so far live in $messages, so a long audit stage isn't lost to one
     * transient error. Once text has streamed to the UI, retrying would duplicate it.
     *
     * @param  list<array<string,mixed>>  $messages
     * @param  list<array<string,mixed>>  $tools
     * @param  array<string,int|float>  $totalUsage
     * @param  array{effort:?string,max_tokens:int}  $budget
     * @return array{text:string,finish:?string,tool_calls:array,error:?string}
     */
    private function streamTurn(string $model, array $messages, array $tools, int $timeout, array &$totalUsage, Closure $emit, array $budget, string $toolChoice = 'auto'): array
    {
        $maxAttempts = 1 + (int) config('nova-ai-report.stream_retries', 2);

        for ($attempt = 1; ; $attempt++) {
            $text      = '';
            $finish    = null;
            $toolCalls = [];
            $errored   = false;
            $error     = null;

            $this->client->stream(
                model: $model,
                messages: $messages,
                tools: $tools,
                timeout: $timeout,
                onEvent: function (array $event) use (&$text, &$finish, &$toolCalls, &$totalUsage, &$errored, &$error, $emit) {
                    match ($event['type']) {
                        'token'  => $this->handleToken($event, $text, $emit),
                        'usage'  => $this->accumulateUsage($event['data'], $totalUsage),
                        'finish' => $this->captureFinish($event['data'], $finish, $toolCalls),
                        'error'  => $this->captureStreamError($event['data'], $errored, $error),
                        'heartbeat' => $emit('heartbeat', []),
                        default  => null,
                    };
                },
                temperature: (float) config('nova-ai-report.temperature', 0.1),
                maxTokens: $budget['max_tokens'],
                toolChoice: $toolChoice,
                reasoningEffort: $budget['effort'],
            );

            if (! $errored) {
                return ['text' => $text, 'finish' => $finish, 'tool_calls' => $toolCalls, 'error' => null];
            }

            // Bad request, auth, credit (402), not found, too large: retrying can't help.
            $permanent = (bool) preg_match('/\bHTTP 4(?:0[0-4]|13)\b/', (string) $error);

            if ($text !== '' || $permanent || $attempt >= $maxAttempts) {
                $emit('error', ['message' => $error]);

                return ['text' => $text, 'finish' => $finish, 'tool_calls' => $toolCalls, 'error' => $error];
            }

            $emit('tool_progress', ['text' => "Conexiunea cu modelul a căzut ({$error}). Reîncerc ({$attempt}/".($maxAttempts - 1).')…']);
            sleep((int) config('nova-ai-report.stream_retry_delay', 5) * $attempt);
        }
    }

    private function finishReply(Conversation $conversation, string $text, Closure $emit): void
    {
        Message::create([
            'conversation_id' => $conversation->id,
            'role'            => 'assistant',
            'content'         => $text,
        ]);
        $emit('done', ['conversation_id' => $conversation->id]);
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
    private function buildInitialMessages(Conversation $conversation, ?array $dateRange, bool $isBrief): array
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

        // Multi-point brief: restate the protocol next to the request itself — models
        // follow a reminder at the end of the conversation far better than one buried
        // in a long system prompt. Sent to the model only, never stored.
        $last = array_key_last($messages);
        if ($isBrief && $messages[$last]['role'] === 'user') {
            $messages[$last]['content'] .= "\n\n".self::MULTI_POINT_REMINDER;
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

                DB::connection(config('nova-ai-report.connection'))->statement('SET SESSION MAX_EXECUTION_TIME = '.((int) config('nova-ai-report.query_safety.timeout_seconds', 10) * 1000));
                $rows = DB::connection(config('nova-ai-report.connection'))->select($sql);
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
     * Compress tool results from earlier turns. Only past turns reach this (the
     * current run's results stay in memory untouched); their findings already live
     * in the assistant replies, so long multi-stage audits don't drag every old
     * result set forward. Small results (lookups, ids for follow-ups) stay whole.
     */
    private function compressToolContent(string $content, int $maxRows = 20, int $maxChars = 8000): string
    {
        $decoded = json_decode($content, true);

        if (! is_array($decoded)) {
            return $content;
        }

        if (isset($decoded['rows']) && count($decoded['rows']) > $maxRows) {
            $total               = $decoded['row_count'] ?? count($decoded['rows']);
            $decoded['rows']     = array_slice($decoded['rows'], 0, $maxRows);
            $decoded['_context'] = "Rows truncated to first {$maxRows} of {$total} for context window. Full data was available in the original call.";
        }

        $compressed = json_encode($decoded);

        if (strlen($compressed) <= $maxChars) {
            return $compressed;
        }

        return json_encode([
            'ok'        => $decoded['ok'] ?? true,
            'purpose'   => $decoded['purpose'] ?? null,
            'row_count' => $decoded['row_count'] ?? null,
            '_context'  => 'Result omitted from history (too large); see the assistant reply that followed. Re-run the query if exact rows are needed.',
        ]);
    }

    /**
     * Phrases where the model admits it skipped something ("nu am verificat…"), with
     * a little context so the completion prompt names the exact point.
     *
     * @return list<string>
     */
    private function selfReportedGaps(string $text): array
    {
        preg_match_all(
            '/[^.\n|]{0,80}\b(?:nu am (?:verificat|inclus|analizat|calculat|confirmat|testat)|nu (?:a|au) fost (?:încă )?(?:verificat|inclus|analizat|calculat|confirmat|testat)\w*|neverificat\w*|neanalizat\w*|necalculat\w*|netestat\w*|not (?:yet )?(?:verified|checked|analy[sz]ed|included|calculated))[^.\n|]{0,60}/iu',
            $text,
            $m
        );

        return array_slice(array_values(array_unique(array_map('trim', $m[0]))), 0, 10);
    }

    /**
     * A brief with 3+ numbered or bulleted lines.
     */
    private function isMultiPointRequest(string $content): bool
    {
        return preg_match_all('/^\s*(\d+[.)]|[*•-])\s/mu', $content) >= 3;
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

    private function captureStreamError(array $data, bool &$flag, ?string &$msg): void
    {
        $flag = true;
        $msg  = $data['message'] ?? 'Unknown stream error';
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

<?php

namespace Concept24\NovaAiReport\Http\Controllers;

use Concept24\NovaAiReport\Models\AiReportLog;
use Concept24\NovaAiReport\Models\Conversation;
use Concept24\NovaAiReport\Models\Message;
use Concept24\NovaAiReport\Services\BiAgentOrchestrator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BiAgentController extends Controller
{
    public function __construct(private readonly BiAgentOrchestrator $orchestrator) {}

    /**
     * Return remaining OpenRouter credits (total_credits − total_usage), cached 60s.
     * Pass ?refresh=1 to bust the cache.
     */
    public function credits(Request $request): JsonResponse
    {
        if ($request->boolean('refresh')) {
            Cache::forget('nova_ai_report_credits');
        }

        $remaining = Cache::remember('nova_ai_report_credits', 60, function () {
            $apiKey = config('nova-ai-report.openrouter.api_key');
            if (empty($apiKey)) {
                return null;
            }

            $response = Http::withToken($apiKey)
                ->timeout(10)
                ->get('https://openrouter.ai/api/v1/credits');

            if (! $response->successful()) {
                return null;
            }

            $data = $response->json('data');

            return round(($data['total_credits'] ?? 0) - ($data['total_usage'] ?? 0), 4);
        });

        if ($remaining === null) {
            return response()->json(['success' => false, 'message' => 'Could not fetch OpenRouter credits.'], 500);
        }

        return response()->json(['success' => true, 'credits' => $remaining]);
    }

    public function chat(Request $request): StreamedResponse
    {
        $data = $request->validate([
            'conversation_id' => ['nullable', 'integer'],
            'message'         => ['required', 'string'],
            'model'           => ['required_without:model_tier', 'string'],
            'model_tier'      => ['required_without:model', 'in:primary,fast,reasoning'],
            'date_range'      => ['nullable', 'array'],
            'date_range.from' => ['nullable', 'date_format:Y-m-d'],
            'date_range.to'   => ['nullable', 'date_format:Y-m-d'],
        ]);

        $conversation = $this->resolveConversation($request, $data);

        Message::create([
            'conversation_id' => $conversation->id,
            'role'            => 'user',
            'content'         => $data['message'],
        ]);

        return response()->stream(function () use ($conversation, $data) {
            ignore_user_abort(false);
            set_time_limit((int) config('nova-ai-report.max_run_seconds', 1800));

            $emit = function (string $event, array $payload) {
                echo "event: {$event}\n";
                echo 'data: '.json_encode($payload)."\n\n";
                @ob_flush();
                flush();
            };

            $emit('conversation', ['id' => $conversation->id]);

            $this->orchestrator->run(
                conversation: $conversation,
                dateRange: $data['date_range'] ?? null,
                emit: $emit,
            );
        }, 200, [
            'Content-Type'      => 'text/event-stream',
            'Cache-Control'     => 'no-cache',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    public function usage(Request $request): JsonResponse
    {
        $data = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to'   => ['required', 'date_format:Y-m-d'],
        ]);

        $rows = AiReportLog::query()
            ->selectRaw('DATE(created_at) as day, model, SUM(total_tokens) as total_tokens, SUM(cost_usd) as cost_usd, COUNT(*) as requests')
            ->where('user_id', $request->user()->id)
            ->whereBetween('created_at', [$data['from'].' 00:00:00', $data['to'].' 23:59:59'])
            ->groupBy('day', 'model')
            ->orderByDesc('day')
            ->get();

        $totals = [
            'cost_usd'     => $rows->sum('cost_usd'),
            'total_tokens' => $rows->sum('total_tokens'),
            'requests'     => $rows->sum('requests'),
        ];

        return response()->json(['rows' => $rows, 'totals' => $totals]);
    }

    public function config(Request $request): JsonResponse
    {
        return response()->json([
            'available_models' => $this->enrichAvailableModels(),
            'default_model'    => config('nova-ai-report.default_model'),
            // Legacy:
            'models' => [
                'fast'      => config('nova-ai-report.models.fast'),
                'primary'   => config('nova-ai-report.models.primary'),
                'reasoning' => config('nova-ai-report.models.reasoning'),
            ],
            'default_tier'   => config('nova-ai-report.default_tier', 'primary'),
            'has_kpi_tables' => Schema::connection(config('nova-ai-report.connection'))->hasTable('kpi_daily_sales'),
        ]);
    }

    /**
     * Enrich the static available_models config with live names and prices from OpenRouter.
     *
     * @return array<int, array<string, mixed>>
     */
    private function enrichAvailableModels(): array
    {
        $configured = (array) config('nova-ai-report.available_models', []);
        $orMap      = $this->fetchOpenRouterModelMap();

        return array_map(function (array $model) use ($orMap): array {
            $live = $orMap[$model['id'] ?? ''] ?? null;

            if ($live === null) {
                return $model;
            }

            // Strip "Provider: " prefix from OpenRouter name (e.g. "DeepSeek: DeepSeek V4 Pro" → "DeepSeek V4 Pro")
            $name = $live['name'];
            if (str_contains($name, ': ')) {
                $name = substr($name, strpos($name, ': ') + 2);
            }

            $model['label']     = $name;
            $model['price_in']  = $live['price_in']  ?? $model['price_in'] ?? null;
            $model['price_out'] = $live['price_out'] ?? $model['price_out'] ?? null;

            return $model;
        }, $configured);
    }

    /**
     * Fetch OpenRouter model catalog and return a map keyed by model ID, cached 1 hour.
     *
     * @return array<string, array{name: string, price_in: float|null, price_out: float|null}>
     */
    private function fetchOpenRouterModelMap(): array
    {
        return Cache::remember('nova_ai_report_or_model_map', 3600, function (): array {
            $apiKey = config('nova-ai-report.openrouter.api_key');

            if (empty($apiKey)) {
                return [];
            }

            $response = Http::withToken($apiKey)
                ->timeout(10)
                ->get(rtrim(config('nova-ai-report.openrouter.base_url'), '/').'/models');

            if (! $response->successful()) {
                return [];
            }

            $map = [];
            foreach ($response->json('data', []) as $model) {
                $id = $model['id'] ?? null;
                if (! $id) {
                    continue;
                }

                $pricing  = $model['pricing'] ?? [];
                $pIn      = isset($pricing['prompt'])     && (float) $pricing['prompt']     > 0 ? round((float) $pricing['prompt'] * 1_000_000, 4) : null;
                $pOut     = isset($pricing['completion']) && (float) $pricing['completion'] > 0 ? round((float) $pricing['completion'] * 1_000_000, 4) : null;
                $map[$id] = [
                    'name'      => $model['name'] ?? $id,
                    'price_in'  => $pIn,
                    'price_out' => $pOut,
                ];
            }

            return $map;
        });
    }

    /**
     * @param  array<string,mixed>  $data
     */
    private function resolveConversation(Request $request, array $data): Conversation
    {
        [$modelId, $tier] = $this->resolveModelAndTier($data);

        if (! empty($data['conversation_id'])) {
            $convo = Conversation::findOrFail($data['conversation_id']);
            abort_unless($convo->user_id === $request->user()->id, 403);
            if ($convo->model !== $modelId) {
                $convo->update(['model' => $modelId, 'model_tier' => $tier]);
            }

            return $convo;
        }

        return Conversation::create([
            'user_id'    => $request->user()->id,
            'title'      => mb_substr($data['message'], 0, 80),
            'model'      => $modelId,
            'model_tier' => $tier,
        ]);
    }

    /**
     * @param  array<string,mixed>  $data
     * @return array{0:string,1:string} [modelId, tier]
     */
    private function resolveModelAndTier(array $data): array
    {
        if (! empty($data['model'])) {
            $modelId = $data['model'];
            foreach ((array) config('nova-ai-report.available_models', []) as $m) {
                if (($m['id'] ?? null) === $modelId) {
                    return [$modelId, $m['tier'] ?? 'primary'];
                }
            }
            abort(422, "Model '{$modelId}' is not in the allowlist.");
        }

        $tier    = $data['model_tier'] ?? config('nova-ai-report.default_tier', 'primary');
        $modelId = config("nova-ai-report.models.{$tier}");

        return [$modelId, $tier];
    }
}

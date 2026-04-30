<?php

namespace Concept24\NovaAiReport\Http\Controllers;

use Concept24\NovaAiReport\Models\AiReportLog;
use Concept24\NovaAiReport\Models\Conversation;
use Concept24\NovaAiReport\Models\Message;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

class ConversationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $rows = Conversation::where('user_id', $request->user()->id)
            ->leftJoinSub(
                AiReportLog::query()
                    ->select('conversation_id', DB::raw('SUM(cost_usd) as total_cost'), DB::raw('SUM(total_tokens) as total_tokens'))
                    ->groupBy('conversation_id'),
                'logs',
                'logs.conversation_id',
                'nova_ai_report_conversations.id',
            )
            ->select([
                'nova_ai_report_conversations.id',
                'nova_ai_report_conversations.title',
                'nova_ai_report_conversations.model',
                'nova_ai_report_conversations.model_tier',
                'nova_ai_report_conversations.updated_at',
                DB::raw('COALESCE(logs.total_cost, 0) as total_cost'),
                DB::raw('COALESCE(logs.total_tokens, 0) as total_tokens'),
            ])
            ->selectSub(
                Message::select('content')
                    ->whereColumn('conversation_id', 'nova_ai_report_conversations.id')
                    ->where('role', 'assistant')
                    ->orderByDesc('id')
                    ->limit(1),
                'last_message'
            )
            ->orderByDesc('updated_at')
            ->get();

        return response()->json(['data' => $rows]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'title'      => ['required', 'string', 'max:255'],
            'model'      => ['required_without:model_tier', 'string'],
            'model_tier' => ['required_without:model', 'in:primary,fast,reasoning'],
        ]);

        [$modelId, $tier] = $this->resolveModelAndTier($data);

        $convo = Conversation::create([
            'user_id'    => $request->user()->id,
            'title'      => $data['title'],
            'model'      => $modelId,
            'model_tier' => $tier,
        ]);

        return response()->json(['data' => $convo], 201);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $convo = Conversation::with('messages')->findOrFail($id);
        $this->authorizeOwner($request, $convo);

        return response()->json(['data' => $convo]);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $convo = Conversation::findOrFail($id);
        $this->authorizeOwner($request, $convo);

        $data = $request->validate([
            'title'      => ['sometimes', 'string', 'max:255'],
            'model'      => ['sometimes', 'string'],
            'model_tier' => ['sometimes', 'in:primary,fast,reasoning'],
        ]);

        if (isset($data['model']) || isset($data['model_tier'])) {
            [$modelId, $tier]   = $this->resolveModelAndTier($data);
            $data['model']      = $modelId;
            $data['model_tier'] = $tier;
        }

        $convo->update($data);

        return response()->json(['data' => $convo]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $convo = Conversation::findOrFail($id);
        $this->authorizeOwner($request, $convo);

        $convo->delete();

        return response()->json(['ok' => true]);
    }

    private function authorizeOwner(Request $request, Conversation $convo): void
    {
        abort_unless($convo->user_id === $request->user()->id, 403);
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

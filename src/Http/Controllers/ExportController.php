<?php

namespace Concept24\NovaAiReport\Http\Controllers;

use Concept24\NovaAiReport\Models\Conversation;
use Concept24\NovaAiReport\Models\Message;
use Concept24\NovaAiReport\Services\ChatExportService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExportController extends Controller
{
    public function __construct(private readonly ChatExportService $exporter) {}

    public function generate(Request $request): StreamedResponse
    {
        $data = $request->validate([
            'format'             => ['required', 'in:pdf,docx'],
            'conversation_id'    => ['required', 'integer'],
            'items'              => ['required', 'array', 'min:1'],
            'items.*.message_id' => ['required', 'integer'],
            'items.*.type'       => ['required', 'in:text,chart'],
            'items.*.image'      => ['nullable', 'string', 'max:5000000'],
        ]);

        $conversation = Conversation::findOrFail($data['conversation_id']);
        abort_unless($conversation->user_id === $request->user()->id, 403);

        $messageIds = collect($data['items'])->pluck('message_id')->unique()->values()->all();
        $found      = Message::where('conversation_id', $conversation->id)
            ->whereIn('id', $messageIds)
            ->count();
        abort_unless($found === count($messageIds), 422, 'Invalid message IDs.');

        $messages = Message::where('conversation_id', $conversation->id)
            ->whereIn('id', $messageIds)
            ->orderBy('id')
            ->get()
            ->keyBy('id');

        $exportItems = collect($data['items'])->map(fn (array $item) => [
            'message' => $messages[$item['message_id']],
            'type'    => $item['type'],
            'image'   => $item['image'] ?? null,
        ])->all();

        return $this->exporter->generate(
            format: $data['format'],
            title: $conversation->title ?? 'Export',
            items: $exportItems,
        );
    }
}

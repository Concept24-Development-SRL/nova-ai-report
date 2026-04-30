<?php

namespace Concept24\NovaAiReport\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Message extends Model
{
    protected $table = 'nova_ai_report_messages';

    protected $fillable = [
        'conversation_id', 'role', 'content', 'tool_calls',
        'tool_call_id', 'query_results', 'prompt_tokens', 'completion_tokens',
    ];

    protected function casts(): array
    {
        return [
            'tool_calls'    => 'array',
            'query_results' => 'array',
        ];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class, 'conversation_id');
    }
}

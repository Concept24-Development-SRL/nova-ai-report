<?php

namespace Concept24\NovaAiReport\Models;

use Illuminate\Database\Eloquent\Model;

class AiReportLog extends Model
{
    protected $table = 'nova_ai_report_logs';

    public $timestamps = false;

    protected $fillable = [
        'user_id', 'conversation_id', 'model', 'model_tier',
        'prompt_tokens', 'completion_tokens', 'total_tokens',
        'cost_usd', 'latency_ms',
        'tool_calls_count', 'queries_executed',
        'status', 'error_message', 'created_at',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
            'cost_usd'   => 'decimal:6',
        ];
    }
}

<?php

namespace Concept24\NovaAiReport\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Conversation extends Model
{
    protected $table = 'nova_ai_report_conversations';

    protected $fillable = [
        'user_id', 'title', 'model', 'model_tier', 'system_prompt',
    ];

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class, 'conversation_id')->orderBy('id');
    }
}

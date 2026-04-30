<?php

namespace Concept24\NovaAiReport\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Prompt extends Model
{
    protected $table = 'nova_ai_report_prompts';

    protected $fillable = ['title', 'content', 'sort_order'];

    protected $attributes = ['sort_order' => 0];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::addGlobalScope('ordered', fn (Builder $q) => $q->orderBy('sort_order')->orderByDesc('created_at'));
    }
}

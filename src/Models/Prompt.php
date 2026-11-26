<?php

namespace Concept24\NovaAiReport\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Un prompt din galerie: comun echipei (`user_id` gol) sau personal (vizibil și editabil doar de proprietar).
 * `category` grupează galeria; gol = „Fără categorie”.
 */
class Prompt extends Model
{
    protected $table = 'nova_ai_report_prompts';

    protected $fillable = ['title', 'content', 'category', 'sort_order'];

    protected $attributes = ['sort_order' => 0];

    protected $appends = ['personal'];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'user_id'    => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::addGlobalScope('ordered', fn (Builder $q) => $q->orderBy('sort_order')->orderByDesc('created_at'));
    }

    /** Prompturile comune plus cele personale ale utilizatorului. */
    public function scopeVisibleTo(Builder $query, ?int $userId): Builder
    {
        return $query->where(fn (Builder $q) => $q->whereNull('user_id')->when($userId, fn (Builder $q) => $q->orWhere('user_id', $userId)));
    }

    public function getPersonalAttribute(): bool
    {
        return $this->user_id !== null;
    }
}

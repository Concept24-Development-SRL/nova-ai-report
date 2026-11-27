<?php

namespace Concept24\NovaAiReport\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Un prompt din galerie: comun echipei (`user_id` gol) sau personal (vizibil și editabil doar de proprietar).
 * `category` grupează galeria; gol = „Fără categorie”. Poate rula și ca alertă, programat (`alert_*`, vezi {@see nextAlertRun()}).
 */
class Prompt extends Model
{
    /** Frecvențele permise, în ore: minimum o oră; 24 = zilnic, 168 = săptămânal (lunea). */
    public const ALERT_INTERVALS = [1, 2, 3, 6, 12, 24, 168];

    /** `alert` = semnalat doar când condiția e îndeplinită (ALERTĂ / OK); `report` = livrat la fiecare rulare. */
    public const ALERT_MODES = ['alert', 'report'];

    protected $table = 'nova_ai_report_prompts';

    protected $fillable = ['title', 'content', 'category', 'sort_order', 'alert_enabled', 'alert_mode', 'alert_interval_hours', 'alert_from', 'alert_to'];

    // fără `alert_enabled` aici: seederele mai vechi decât coloana (migrări de date) inserează prin model; baza are default false
    protected $attributes = ['sort_order' => 0];

    protected $appends = ['personal'];

    protected function casts(): array
    {
        return [
            'sort_order'           => 'integer',
            'user_id'              => 'integer',
            'alert_enabled'        => 'boolean',
            'alert_interval_hours' => 'integer',
            'alert_from'           => 'integer',
            'alert_to'             => 'integer',
            'alert_next_run_at'    => 'datetime',
            'alert_last_run_at'    => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::addGlobalScope('ordered', fn (Builder $q) => $q->orderBy('sort_order')->orderByDesc('created_at'));

        // programul s-a schimbat (pornit, frecvență, interval): următoarea rulare se recalculează de acum
        static::saving(function (Prompt $prompt): void {
            if ($prompt->isDirty(['alert_enabled', 'alert_interval_hours', 'alert_from', 'alert_to'])) {
                $prompt->alert_next_run_at = $prompt->alert_enabled ? $prompt->nextAlertRun(now()) : null;
            }
        });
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

    /**
     * Următoarea rulare ca alertă, strict după `$after`. Rulările cad la ora fixă, din `alert_from` (implicit 0, iar la
     * zilnic / săptămânal 8) din `alert_interval_hours` în `alert_interval_hours` ore, cât ora e sub `alert_to` (implicit 24);
     * zilnic = o dată pe zi, la `alert_from`; săptămânal = lunea, la `alert_from`.
     */
    public function nextAlertRun(Carbon $after): Carbon
    {
        $every = in_array($this->alert_interval_hours, self::ALERT_INTERVALS, true) ? $this->alert_interval_hours : 24;
        $from  = $this->alert_from ?? ($every >= 24 ? 8 : 0);
        $to    = $this->alert_to !== null && $this->alert_to > $from ? $this->alert_to : 24;

        for ($day = 0; $day <= 8; $day++) {
            $date = $after->copy()->startOfDay()->addDays($day);

            if ($every === 168 && ! $date->isMonday()) {
                continue;
            }

            $hours = $every >= 24 ? [$from] : range($from, $to - 1, $every);

            foreach ($hours as $hour) {
                $slot = $date->copy()->setTime($hour, 0);

                if ($slot->greaterThan($after)) {
                    return $slot;
                }
            }
        }

        return $after->copy()->addHours($every); // nu se ajunge aici; plasă de siguranță
    }

    /** Câte rulări face alerta într-o lună (30 de zile), pentru costul estimat. */
    public function alertRunsPerMonth(): float
    {
        $every = in_array($this->alert_interval_hours, self::ALERT_INTERVALS, true) ? $this->alert_interval_hours : 24;

        if ($every >= 24) {
            return $every === 168 ? 30 / 7 : 30;
        }

        $from = $this->alert_from ?? 0;
        $to   = $this->alert_to !== null && $this->alert_to > $from ? $this->alert_to : 24;

        return count(range($from, $to - 1, $every)) * 30;
    }
}

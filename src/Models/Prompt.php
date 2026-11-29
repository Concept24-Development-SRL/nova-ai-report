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
    /** Frecvențele permise, în minute: de la 5 minute; 1440 = zilnic, 10080 = săptămânal (lunea), 43200 = lunar (pe 1). */
    public const ALERT_INTERVALS = [5, 30, 60, 120, 180, 360, 720, 1440, 10080, 43200];

    public const MONTHLY = 43200;

    /** `alert` = semnalat doar când condiția e îndeplinită (ALERTĂ / OK); `report` = livrat la fiecare rulare. */
    public const ALERT_MODES = ['alert', 'report'];

    protected $table = 'nova_ai_report_prompts';

    protected $fillable = ['title', 'content', 'category', 'sort_order', 'alert_enabled', 'alert_mode', 'alert_interval_minutes', 'alert_from', 'alert_to', 'alert_email', 'alert_recipients'];

    // fără `alert_enabled` aici: seederele mai vechi decât coloana (migrări de date) inserează prin model; baza are default false
    protected $attributes = ['sort_order' => 0];

    protected $appends = ['personal'];

    protected function casts(): array
    {
        return [
            'sort_order'             => 'integer',
            'user_id'                => 'integer',
            'alert_enabled'          => 'boolean',
            'alert_interval_minutes' => 'integer',
            'alert_from'             => 'integer',
            'alert_to'               => 'integer',
            'alert_email'            => 'boolean',
            'alert_recipients'       => 'array',
            'alert_next_run_at'      => 'datetime',
            'alert_last_run_at'      => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::addGlobalScope('ordered', fn (Builder $q) => $q->orderBy('sort_order')->orderByDesc('created_at'));

        // programul s-a schimbat (pornit, frecvență, interval): următoarea rulare se recalculează de acum
        static::saving(function (Prompt $prompt): void {
            if ($prompt->isDirty(['alert_enabled', 'alert_interval_minutes', 'alert_from', 'alert_to'])) {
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
     * Următoarea rulare, strict după `$after`. Rulările cad la minut fix, din `alert_from` (minutul din zi, din 30 în 30;
     * implicit 0, iar la zilnic / săptămânal / lunar 08:00) din `alert_interval_minutes` în `alert_interval_minutes` minute,
     * cât sunt înainte de `alert_to` (implicit 24:00); zilnic = o dată pe zi, la `alert_from`; săptămânal = lunea; lunar = pe 1.
     */
    public function nextAlertRun(Carbon $after): Carbon
    {
        [$every, $from, $to] = $this->alertWindow();

        if ($every === self::MONTHLY) {
            $slot = $after->copy()->startOfMonth()->addMinutes($from);

            return $slot->greaterThan($after) ? $slot : $after->copy()->startOfMonth()->addMonthNoOverflow()->addMinutes($from);
        }

        for ($day = 0; $day <= 8; $day++) {
            $date = $after->copy()->startOfDay()->addDays($day);

            if ($every === 10080 && ! $date->isMonday()) {
                continue;
            }

            foreach ($every >= 1440 ? [$from] : range($from, $to - 1, $every) as $minute) {
                $slot = $date->copy()->addMinutes($minute);

                if ($slot->greaterThan($after)) {
                    return $slot;
                }
            }
        }

        return $after->copy()->addMinutes($every); // nu se ajunge aici; plasă de siguranță
    }

    /** Câte rulări face promptul programat într-o lună (30 de zile), pentru costul estimat. */
    public function alertRunsPerMonth(): float
    {
        [$every, $from, $to] = $this->alertWindow();

        if ($every >= 1440) {
            return match ($every) {
                self::MONTHLY => 1,
                10080         => 30 / 7,
                default       => 30,
            };
        }

        return count(range($from, $to - 1, $every)) * 30;
    }

    /** @return array{0: int, 1: int, 2: int} frecvența, începutul și sfârșitul (exclusiv) intervalului — toate în minute */
    private function alertWindow(): array
    {
        $every = in_array($this->alert_interval_minutes, self::ALERT_INTERVALS, true) ? $this->alert_interval_minutes : 1440;
        $from  = $this->alert_from ?? ($every >= 1440 ? 480 : 0);
        $to    = $this->alert_to !== null && $this->alert_to > $from ? $this->alert_to : 1440;

        return [$every, $from, $to];
    }
}

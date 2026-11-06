<?php

namespace Concept24\NovaAiReport\Http\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Segmentul curent al raportului (dispozitiv, vizitatori noi / reveniți, sursă / mediu), citit din cerere
 * (`seg_device`, `seg_visitors`, `seg_source`, `seg_medium`). Singurul loc care îl traduce în SQL: valorile
 * trec printr-un whitelist (dispozitiv, vizitatori) sau un șablon strict (sursă / mediu) și ajung în interogare
 * doar ca parametri legați, niciodată concatenate.
 *
 * Segmentul filtrează sesiunea; evenimentele se filtrează prin sesiunea lor (`EXISTS` pe `kpi_sessions`).
 * Rollup-urile nu au aceste dimensiuni, deci nu îl folosesc.
 */
final class Segment
{
    public const DEVICES = ['desktop', 'mobile', 'tablet'];

    public const VISITORS = ['new', 'returning'];

    public const DIRECT = '(direct)';

    public const NONE = '(none)';

    public function __construct(
        public readonly ?string $device = null,
        public readonly ?string $visitors = null,
        public readonly ?string $source = null,
        public readonly ?string $medium = null,
    ) {}

    public static function fromRequest(?Request $request = null): self
    {
        $request ??= request();
        $clean    = fn (string $key): ?string => ($v = $request->input($key)) !== null && is_string($v) && preg_match('/^[\p{L}\p{N} ._:\/()@+\-]{1,100}$/u', $v) === 1 ? $v : null;
        $device   = $request->input('seg_device');
        $visitors = $request->input('seg_visitors');

        return new self(
            in_array($device, self::DEVICES, true) ? $device : null,
            in_array($visitors, self::VISITORS, true) ? $visitors : null,
            $clean('seg_source'),
            $clean('seg_medium'),
        );
    }

    /** Segmentul cererii curente (fără cache static: sub Octane ar rămâne între cereri). */
    public static function current(): self
    {
        return self::fromRequest();
    }

    public function active(): bool
    {
        return $this->device !== null || $this->visitors !== null || $this->source !== null || $this->medium !== null;
    }

    /** Condițiile ca fragment SQL cu parametri legați, pentru interogări raw: `[" AND a.device_type = ?…", [bindings]]`. */
    public function sql(string $alias, bool $withVisitors = true): array
    {
        $a        = $alias !== '' ? $alias.'.' : '';
        $sql      = '';
        $bindings = [];

        if ($this->device !== null) {
            $sql .= " AND {$a}device_type = ?";
            $bindings[] = $this->device;
        }
        if ($withVisitors && $this->visitors !== null) {
            $sql .= " AND {$a}is_new_visitor = ".($this->visitors === 'new' ? '1' : '0');
        }
        foreach (['source' => [$this->source, self::DIRECT], 'medium' => [$this->medium, self::NONE]] as $column => [$value, $empty]) {
            if ($value === null) {
                continue;
            }
            if ($value === $empty) {
                $sql .= " AND ({$a}{$column} IS NULL OR {$a}{$column} = '')";
            } else {
                $sql .= " AND {$a}{$column} = ?";
                $bindings[] = $value;
            }
        }

        return [$sql, $bindings];
    }

    /** Aplică segmentul pe o interogare pe `kpi_sessions` (cu aliasul `$alias`, dacă are). */
    public function forSessions(Builder $query, ?string $alias = null, bool $withVisitors = true): Builder
    {
        if (! $this->active()) {
            return $query;
        }

        [$sql, $bindings] = $this->sql($alias ?? 'kpi_sessions', $withVisitors);

        return $sql === '' ? $query : $query->whereRaw(ltrim(substr($sql, 5)), $bindings);
    }

    /** Aplică segmentul pe o interogare pe `kpi_events` (aliasul `$alias`), prin sesiunea fiecărui eveniment. */
    public function forEvents(Builder $query, ?string $alias = null): Builder
    {
        if (! $this->active()) {
            return $query;
        }

        $events = $alias ?? 'kpi_events';

        return $query->whereExists(function (Builder $sub) use ($events): void {
            $sub->select(DB::raw(1))->from('kpi_sessions AS seg_s')->whereColumn('seg_s.session_id', "{$events}.session_id");
            $this->forSessions($sub, 'seg_s');
        });
    }
}

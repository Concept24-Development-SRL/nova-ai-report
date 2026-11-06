<?php

namespace Concept24\NovaAiReport\Http\Support;

use App\Modules\Kpi\Support\InternalTraffic;
use Illuminate\Database\Query\Builder;

/**
 * Punctul unic de intrare pentru interogările brute ale rapoartelor: fără traficul intern (`kpi.exclude_internal`)
 * și, la cerere, cu segmentul curent (`Segment`). Interogările pe rollup-uri nu trec pe aici.
 */
final class KpiQuery
{
    public static function events(?string $alias = null, bool $segment = false): Builder
    {
        $query = InternalTraffic::events($alias);

        return $segment ? Segment::current()->forEvents($query, $alias) : $query;
    }

    public static function sessions(?string $alias = null, bool $segment = false): Builder
    {
        $query = InternalTraffic::sessions($alias);

        return $segment ? Segment::current()->forSessions($query, $alias) : $query;
    }

    /** Fragment SQL pentru interogări raw: `" AND alias.is_internal = 0"` (gol cu excluderea oprită). */
    public static function internalSql(string $alias): string
    {
        return InternalTraffic::excluded() ? " AND {$alias}.is_internal = 0" : '';
    }
}

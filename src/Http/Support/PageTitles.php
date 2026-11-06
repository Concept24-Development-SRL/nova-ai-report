<?php

namespace Concept24\NovaAiReport\Http\Support;

use Illuminate\Database\Query\Builder;

class PageTitles
{
    /**
     * Expresia SQL a celui mai recent titlu nenul al `page_view`-urilor unei căi (după `created_at`).
     * Se folosește într-un `selectRaw` grupat pe `page_url`; titlul vine din `kpi_events.string_value`.
     */
    public const LATEST = "SUBSTRING_INDEX(GROUP_CONCAT(string_value ORDER BY created_at DESC SEPARATOR '|||'), '|||', 1)";

    /** Calea din parametrul `path` (fără domeniu și query), ca în `kpi_events.page_url`. */
    public static function normalizePath(string $path): string
    {
        $path = parse_url(trim($path), PHP_URL_PATH);

        return is_string($path) && $path !== '' ? mb_substr($path, 0, 500) : '/';
    }

    /** @return Builder `page_view`-urile din interval, fără trafic intern (și, cu `$segment`, cu segmentul curent). */
    public static function pageViews(string $from, string $to, bool $segment = false): Builder
    {
        return KpiQuery::events(segment: $segment)->where('event_name', 'page_view')->whereBetween('created_at', [$from, $to]);
    }
}

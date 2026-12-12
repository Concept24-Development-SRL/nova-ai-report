<?php

namespace Concept24\NovaAiReport\Http\Controllers;

use App\Modules\Blocktext\Models\BlockText;
use App\Modules\Catalog\Models\Attribute;
use App\Modules\Kpi\Aggregators\UxAggregator;
use App\Modules\Kpi\Models\KpiDailyUx;
use Concept24\NovaAiReport\Http\Support\DateRangeRequest;
use Concept24\NovaAiReport\Http\Support\KpiQuery;
use Concept24\NovaAiReport\Http\Support\Segment;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Nova\Nova;

class UxController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        ['from' => $from, 'to' => $to, 'compare_from' => $compareFrom, 'compare_to' => $compareTo] = DateRangeRequest::parse($request);

        $current  = $this->aggregatePeriod($from->toDateString(), $to->toDateString());
        $previous = $this->aggregatePeriod($compareFrom->toDateString(), $compareTo->toDateString());

        $curEvents    = (int) ($current->total_events ?? 0);
        $curSessions  = $this->sessionsIn($from->toDateString(), $to->toDateString());
        $prevEvents   = (int) ($previous->total_events ?? 0);
        $prevSessions = $this->sessionsIn($compareFrom->toDateString(), $compareTo->toDateString());

        $cur  = $this->eventStats($from->toDateString(), $to->toDateString());
        $prev = $this->eventStats($compareFrom->toDateString(), $compareTo->toDateString());

        $segmented = Segment::current()->active();
        $raw       = fn () => $this->segmentedUx($from->toDateString(), $to->toDateString());

        $series = ($segmented
            ? $raw()->selectRaw('DATE(created_at) AS date, COUNT(*) AS total_events, COUNT(DISTINCT session_id) AS unique_sessions')->groupBy('date')->orderBy('date')
            : KpiDailyUx::query()
                ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
                ->selectRaw('date, SUM(occurrences) AS total_events, SUM(unique_sessions) AS unique_sessions')
                ->groupBy('date')
                ->orderBy('date'))
            ->get()
            ->map(fn ($row) => [
                'date'            => $row->date instanceof \DateTimeInterface ? $row->date->format('Y-m-d') : $row->date,
                'total_events'    => (int) $row->total_events,
                'unique_sessions' => (int) $row->unique_sessions,
            ])
            ->values()
            ->all();

        // „Sesiuni unice”: sesiunile distincte din kpi_sessions (suma `unique_sessions` pe evenimente din rollup ar număra
        // aceeași sesiune la fiecare tip de eveniment).
        $sessionsByDay = KpiQuery::sessions(segment: true)->whereBetween('started_at', [$from->format('Y-m-d H:i:s'), $to->format('Y-m-d H:i:s.v')])
            ->selectRaw('DATE(started_at) AS day, COUNT(*) AS n')->groupBy('day')->pluck('n', 'day');
        $series = array_map(fn (array $row): array => ['unique_sessions' => (int) ($sessionsByDay[$row['date']] ?? 0)] + $row, $series);

        $breakdownEvents = ($segmented
            ? $raw()->selectRaw('event_name, COUNT(*) AS occurrences, COUNT(DISTINCT session_id) AS unique_sessions')->groupBy('event_name')->orderByRaw('COUNT(*) DESC')
            : KpiDailyUx::query()
                ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
                ->selectRaw('event_name, SUM(occurrences) AS occurrences, SUM(unique_sessions) AS unique_sessions')
                ->groupBy('event_name')
                ->orderByRaw('SUM(occurrences) DESC'))
            ->limit(10)
            ->get()
            ->map(fn ($row) => [
                'event_name'      => $row->event_name,
                'occurrences'     => (int) $row->occurrences,
                'unique_sessions' => (int) $row->unique_sessions,
            ])
            ->values()
            ->all();

        $breakdownPageTypes = ($segmented
            ? $raw()->selectRaw('page_type, COUNT(*) AS occurrences, COUNT(DISTINCT session_id) AS unique_sessions')->groupBy('page_type')->orderByRaw('COUNT(*) DESC')
            : KpiDailyUx::query()
                ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
                ->selectRaw('page_type, SUM(occurrences) AS occurrences, SUM(unique_sessions) AS unique_sessions')
                ->groupBy('page_type')
                ->orderByRaw('SUM(occurrences) DESC'))
            ->get()
            ->map(fn ($row) => [
                'page_type'       => $row->page_type,
                'occurrences'     => (int) $row->occurrences,
                'unique_sessions' => (int) $row->unique_sessions,
            ])
            ->values()
            ->all();

        return response()->json([
            'period'  => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'compare' => ['from' => $compareFrom->toDateString(), 'to' => $compareTo->toDateString()],
            'kpis'    => [
                'total_events'             => ['current' => $curEvents,   'previous' => $prevEvents,   'delta_pct' => DateRangeRequest::delta($curEvents, $prevEvents)],
                'unique_sessions'          => ['current' => $curSessions, 'previous' => $prevSessions, 'delta_pct' => DateRangeRequest::delta($curSessions, $prevSessions)],
                'scroll_depth_reached_pct' => ['current' => $cur['scroll'], 'previous' => $prev['scroll'], 'delta_pct' => DateRangeRequest::delta($cur['scroll'], $prev['scroll'])],
                'rage_clicks'              => ['current' => $cur['rage'],   'previous' => $prev['rage'],   'delta_pct' => DateRangeRequest::delta($cur['rage'], $prev['rage'])],
                'menu_opens'               => ['current' => $cur['menu'],   'previous' => $prev['menu'],   'delta_pct' => DateRangeRequest::delta($cur['menu'], $prev['menu'])],
            ],
            'segmented'            => $segmented,
            'series'               => $series,
            'breakdown_events'     => $breakdownEvents,
            'breakdown_page_types' => $breakdownPageTypes,
            'behavior'             => $this->behavior($from->toDateTimeString(), $to->toDateTimeString()),
        ]);
    }

    /**
     * Scroll depth (share of page views whose visitor scrolled to 75%+, same rule as the per-page-type table),
     * rage clicks and menu opens for a period.
     *
     * @return array{scroll: float, rage: int, menu: int}
     */
    private function eventStats(string $from, string $to): array
    {
        $occurrences = fn (string $event): int => Segment::current()->active()
            ? (int) $this->segmentedUx($from, $to)->where('event_name', $event)->count()
            : (int) KpiDailyUx::query()->whereBetween('date', [$from, $to])->where('event_name', $event)->sum('occurrences');

        return [
            'scroll' => $this->scrollReach75("{$from} 00:00:00", "{$to} 23:59:59.999"),
            'rage'   => $occurrences('rage_click'),
            'menu'   => $occurrences('menu_open'),
        ];
    }

    /** Share of page views (raw events) reaching 75% scroll; 0 without `kpi_events`. */
    private function scrollReach75(string $from, string $to): float
    {
        if (! Schema::hasTable('kpi_events')) {
            return 0.0;
        }

        $range = [$from, $to];
        $views = KpiQuery::events(segment: true)->where('event_name', 'page_view')->whereBetween('created_at', $range)->count();
        $deep  = DB::query()->fromSub(
            KpiQuery::events(segment: true)->where('event_name', 'scroll_depth')->whereBetween('created_at', $range)
                ->selectRaw('session_id, page_url, MAX(numeric_value) AS depth')->groupBy('session_id', 'page_url'),
            'm'
        )->where('depth', '>=', 75)->count();

        return $views > 0 ? round(min($deep, $views) / $views * 100, 2) : 0.0;
    }

    /**
     * Raw-event behaviour blocks (scroll per page type, rage clicks, content bands, filters, pagination).
     * `null` when the Kpi module has no `kpi_events` table.
     *
     * @return array<string, array<int, array<string, mixed>>>|null
     */
    private function behavior(string $from, string $to): ?array
    {
        if (! Schema::hasTable('kpi_events')) {
            return null;
        }

        $events = fn (string $name) => KpiQuery::events(segment: true)->where('event_name', $name)->whereBetween('created_at', [$from, $to]);

        $views = $events('page_view')->selectRaw('page_type, COUNT(*) AS views')->groupBy('page_type')->pluck('views', 'page_type');

        $maxScroll = $events('scroll_depth')
            ->whereNotNull('numeric_value')
            ->selectRaw('page_type, session_id, page_url, MAX(numeric_value) AS depth')
            ->groupBy('page_type', 'session_id', 'page_url');

        $scrollRows = DB::query()->fromSub($maxScroll, 'm')
            ->selectRaw('page_type, COUNT(*) AS tracked, SUM(depth >= 50) AS p50, SUM(depth >= 75) AS p75, SUM(depth >= 100) AS p100')
            ->groupBy('page_type')
            ->get()
            ->keyBy('page_type');

        $scroll = collect($views->keys())->merge($scrollRows->keys())->unique()->map(function ($type) use ($views, $scrollRows) {
            $pv  = (int) ($views[$type] ?? 0);
            $row = $scrollRows[$type] ?? null;
            $pct = fn ($n) => $pv > 0 ? round(min((int) $n, $pv) / $pv * 100, 1) : 0.0;

            return [
                'page_type'  => $type,
                'page_views' => $pv,
                'reach_50'   => $pct($row->p50 ?? 0),
                'reach_75'   => $pct($row->p75 ?? 0),
                'reach_100'  => $pct($row->p100 ?? 0),
            ];
        })->sortByDesc('page_views')->values()->all();

        $rage = $events('rage_click')
            ->selectRaw('string_value AS element, page_type, page_url, COUNT(*) AS clicks')
            ->groupBy('string_value', 'page_type', 'page_url')
            ->orderByRaw('COUNT(*) DESC')
            ->limit(15)
            ->get()
            ->map(fn ($r) => ['element' => $r->element, 'page_type' => $r->page_type, 'page_url' => $r->page_url, 'clicks' => (int) $r->clicks])
            ->all();

        $bands = KpiQuery::events(segment: true)
            ->whereIn('event_name', ['band_view', 'band_click'])
            ->whereBetween('created_at', [$from, $to])
            ->selectRaw("params->>'$.block_id' AS block_id, MAX(params->>'$.layout') AS layout, page_url, SUM(event_name = 'band_view') AS views, SUM(event_name = 'band_click') AS clicks")
            ->groupByRaw("params->>'$.block_id', page_url")
            ->havingRaw('block_id IS NOT NULL')
            ->get()
            ->map(fn ($r) => [
                'block_id'   => (int) $r->block_id,
                'layout'     => $r->layout,
                'page_url'   => $r->page_url,
                'views'      => (int) $r->views,
                'clicks'     => (int) $r->clicks,
                'click_rate' => $r->views > 0 ? round($r->clicks / $r->views * 100, 2) : null,
            ]);

        $topViewed = $bands->sortByDesc('views')->take(10)->values();
        $ignored   = $bands->where('views', '>=', 5)->where('click_rate', '<', 2)->sortBy([['click_rate', 'asc'], ['views', 'desc']])->take(10)->values();
        $details   = $this->bandDetails($topViewed->merge($ignored)->pluck('block_id')->unique()->all());
        $describe  = fn (array $row): array => $row + ($details[$row['block_id']] ?? ['owner' => null, 'owner_url' => null, 'title' => null]) + ['layout_name' => $this->layoutName($row['layout'])];
        $topViewed = $topViewed->map($describe)->all();
        $ignored   = $ignored->map($describe)->all();

        $filters = $events('filter_used')
            ->whereNotNull('params')
            ->selectRaw("params->>'$.filter' AS filter, COUNT(*) AS uses, COUNT(DISTINCT session_id) AS sessions")
            ->groupByRaw("params->>'$.filter'")
            ->havingRaw('filter IS NOT NULL')
            ->orderByRaw('COUNT(*) DESC')
            ->limit(10)
            ->get()
            ->map(fn ($r) => ['filter' => $r->filter, 'uses' => (int) $r->uses, 'sessions' => (int) $r->sessions])
            ->all();
        $attributes = $this->filterAttributes(array_column($filters, 'filter'));
        $filters    = array_map(fn (array $row): array => $row + ['attribute' => $attributes[$row['filter']] ?? null], $filters);

        $maxPage = $events('pagination_click')
            ->whereNotNull('numeric_value')
            ->selectRaw('session_id, MAX(numeric_value) AS page')
            ->groupBy('session_id');

        $pagination = DB::query()->fromSub($maxPage, 'p')
            ->selectRaw('page, COUNT(*) AS sessions')
            ->groupBy('page')
            ->orderBy('page')
            ->limit(15)
            ->get()
            ->map(fn ($r) => ['page' => (int) $r->page, 'sessions' => (int) $r->sessions])
            ->all();

        return [
            'scroll'        => $scroll,
            'rage'          => $rage,
            'bands_top'     => $topViewed,
            'bands_ignored' => $ignored,
            'filters'       => $filters,
            'pagination'    => $pagination,
            'menu'          => $this->menuNavigation($from, $to),
        ];
    }

    /**
     * Unde e pusă banda (resursa CMS: eticheta ei + titlul înregistrării, cu linkul) și titlul benzii, dacă are.
     *
     * @param  list<int>  $ids
     * @return array<int, array{owner: ?string, owner_url: ?string, title: ?string}>
     */
    private function bandDetails(array $ids): array
    {
        return BlockText::query()->with(['translations', 'blocktextable'])->whereIn('id', $ids)->get()
            ->mapWithKeys(function (BlockText $block): array {
                $owner    = $block->blocktextable;
                $resource = $owner ? Nova::resourceForModel($owner) : null;
                $title    = trim(strip_tags((string) $block->title));

                return [$block->id => [
                    'owner'     => $resource ? $resource::singularLabel().' › '.(new $resource($owner))->title() : null,
                    'owner_url' => $resource ? '/resources/'.$resource::uriKey().'/'.$owner->getKey() : null,
                    'title'     => $title !== '' ? $title : null,
                ]];
            })
            ->all();
    }

    /** Numele layoutului din traducerea aplicației („general_06 · Text stânga | Buton CTA” → „Text stânga | Buton CTA”). */
    private function layoutName(?string $layout): ?string
    {
        if (! $layout) {
            return null;
        }

        $label = (string) __($layout);

        return match (true) {
            str_contains($label, ' · ') => Str::after($label, ' · '),
            $label !== $layout          => $label,
            default                     => null,
        };
    }

    /**
     * Atributul din spatele unui filtru: `attr_{id}` (listarea Livewire) sau `filters.{slug}` (Algolia / Typesense).
     * Brandul, prețul, stocul, promoția și noutățile nu sunt atribute.
     *
     * @param  list<string>  $keys
     * @return array<string, array{id: int, name: string}>
     */
    private function filterAttributes(array $keys): array
    {
        $ids   = [];
        $slugs = [];
        foreach ($keys as $key) {
            if (preg_match('/^attr_(\d+)$/', $key, $match)) {
                $ids[$key] = (int) $match[1];
            } elseif (str_starts_with($key, 'filters.')) {
                $slugs[$key] = substr($key, 8);
            }
        }

        if ($ids === [] && $slugs === []) {
            return [];
        }

        $attributes = Attribute::query()->with('translations')->whereIn('id', $ids)->orWhereIn('slug', $slugs)->get();
        $byId       = $attributes->keyBy('id');
        $bySlug     = $attributes->keyBy('slug');
        $found      = [];
        foreach ($ids + $slugs as $key => $ref) {
            $attribute = is_int($ref) ? $byId->get($ref) : $bySlug->get($ref);
            if ($attribute) {
                $found[$key] = ['id' => (int) $attribute->id, 'name' => (string) $attribute->name];
            }
        }

        return $found;
    }

    /**
     * „Navigarea din meniu”: clickurile pe linkurile meniului principal (`menu_click`, `params = {label, path, level, menu}`):
     * linkurile cele mai folosite, ce parte din vizite folosește meniul și desktop față de mobil. Cu segmentul curent.
     *
     * @return array{clicks: int, visits_with_menu: int, visits: int, usage_rate: float, by_device: array<int, array<string, mixed>>, top_links: array<int, array<string, mixed>>}
     */
    private function menuNavigation(string $from, string $to): array
    {
        $clicks = fn () => KpiQuery::events(segment: true)->where('event_name', 'menu_click')->whereNotNull('params')->whereBetween('created_at', [$from, $to]);

        $total = $clicks()->selectRaw('COUNT(*) AS clicks, COUNT(DISTINCT session_id) AS visits')->first();

        $topLinks = $clicks()
            ->selectRaw("params->>'$.label' AS label, params->>'$.path' AS path, MIN(params->>'$.level') AS level, COUNT(*) AS clicks, COUNT(DISTINCT session_id) AS visits")
            ->groupByRaw("params->>'$.label', params->>'$.path'")
            ->orderByRaw('COUNT(*) DESC')
            ->limit(15)
            ->get()
            ->map(fn ($r) => ['label' => $r->label, 'path' => $r->path, 'level' => $r->level !== null ? (int) $r->level : null, 'clicks' => (int) $r->clicks, 'visits' => (int) $r->visits])
            ->all();

        $byDevice = $clicks()
            ->selectRaw("COALESCE(params->>'$.menu', 'desktop') AS menu, COUNT(*) AS clicks, COUNT(DISTINCT session_id) AS visits")
            ->groupByRaw("COALESCE(params->>'$.menu', 'desktop')")
            ->orderByRaw('COUNT(*) DESC')
            ->get()
            ->map(fn ($r) => ['menu' => $r->menu, 'clicks' => (int) $r->clicks, 'visits' => (int) $r->visits])
            ->all();

        $visits     = $this->sessionsIn(substr($from, 0, 10), substr($to, 0, 10));
        $withMenu   = (int) ($total->visits ?? 0);

        return [
            'clicks'           => (int) ($total->clicks ?? 0),
            'visits_with_menu' => $withMenu,
            'visits'           => $visits,
            'usage_rate'       => $visits > 0 ? round(min($withMenu, $visits) / $visits * 100, 2) : 0.0,
            'by_device'        => $byDevice,
            'top_links'        => $topLinks,
        ];
    }

    /** Evenimentele de UX (domeniul `ux` sau lista cunoscută, ca la `UxAggregator`) din interval, cu segmentul curent, din `kpi_events`. */
    private function segmentedUx(string $from, string $to): Builder
    {
        return KpiQuery::events(segment: true)
            ->whereBetween('created_at', ["{$from} 00:00:00", "{$to} 23:59:59.999"])
            ->where(fn ($q) => $q->where('event_domain', 'ux')->orWhereIn('event_name', UxAggregator::UX_EVENT_NAMES));
    }

    /** Sesiunile care au început în interval (fără trafic intern, cu segmentul curent). */
    private function sessionsIn(string $from, string $to): int
    {
        return (int) KpiQuery::sessions(segment: true)->whereBetween('started_at', ["{$from} 00:00:00", "{$to} 23:59:59.999"])->count();
    }

    private function aggregatePeriod(string $from, string $to): object
    {
        if (Segment::current()->active()) {
            return $this->segmentedUx($from, $to)->selectRaw('COUNT(*) AS total_events, COUNT(DISTINCT session_id) AS total_unique_sessions')->first() ?? (object) [];
        }

        return KpiDailyUx::query()
            ->whereBetween('date', [$from, $to])
            ->selectRaw('
                SUM(occurrences)     AS total_events,
                SUM(unique_sessions) AS total_unique_sessions
            ')
            ->first() ?? (object) [];
    }
}

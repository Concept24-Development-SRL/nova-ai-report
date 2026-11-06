<?php

namespace Concept24\NovaAiReport\Http\Controllers;

use Carbon\Carbon;
use Concept24\NovaAiReport\Http\Support\KpiQuery;
use Concept24\NovaAiReport\Http\Support\PageTitles;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;

/**
 * Timp real: ultimele 30 de minute din `kpi_events` / `kpi_sessions` (vizitatori activi, grafic pe minute, surse,
 * dispozitive, top evenimente, pagini văzute).
 */
class RealtimeController extends Controller
{
    private const WINDOW_MINUTES = 30;

    private const ACTIVE_MINUTES = 5;

    public function show(): JsonResponse
    {
        $now      = Carbon::now();
        $start    = $now->copy()->subMinutes(self::WINDOW_MINUTES);
        $activeAt = $now->copy()->subMinutes(self::ACTIVE_MINUTES);
        $range    = [$start->format('Y-m-d H:i:s.v'), $now->format('Y-m-d H:i:s.v')];

        $events = fn () => KpiQuery::events(segment: true)->whereBetween('created_at', $range);

        $activeNow = (int) $events()->where('created_at', '>=', $activeAt->format('Y-m-d H:i:s.v'))->whereNotNull('session_id')->distinct()->count('session_id');
        $active30  = (int) $events()->whereNotNull('session_id')->distinct()->count('session_id');

        $sessionIds = $events()->whereNotNull('session_id')->select('session_id')->distinct();
        $sessions   = fn () => KpiQuery::sessions(segment: true)->whereIn('session_id', $sessionIds);

        return response()->json([
            'generated_at' => $now->toIso8601String(),
            'window'       => ['minutes' => self::WINDOW_MINUTES, 'active_minutes' => self::ACTIVE_MINUTES],
            'active_now'   => $activeNow,
            'active_30'    => $active30,
            'per_minute'   => $this->perMinute($events(), $now),
            'sources'      => $sessions()
                ->selectRaw("COALESCE(source, '(direct)') AS source, COALESCE(medium, '(none)') AS medium, COUNT(*) AS sessions")
                ->groupBy('source', 'medium')->orderByRaw('COUNT(*) DESC')->limit(10)->get()
                ->map(fn ($r) => ['source' => $r->source, 'medium' => $r->medium, 'sessions' => (int) $r->sessions])->all(),
            'devices'      => $sessions()
                ->selectRaw("COALESCE(device_type, 'unknown') AS device_type, COUNT(*) AS sessions")
                ->groupBy('device_type')->orderByRaw('COUNT(*) DESC')->get()
                ->map(fn ($r) => ['device_type' => $r->device_type, 'sessions' => (int) $r->sessions])->all(),
            'top_events'   => $events()
                ->selectRaw('event_name, COUNT(*) AS occurrences')
                ->groupBy('event_name')->orderByRaw('COUNT(*) DESC')->limit(10)->get()
                ->map(fn ($r) => ['event_name' => $r->event_name, 'occurrences' => (int) $r->occurrences])->all(),
            'pages'        => $this->pages($range, $activeAt),
        ]);
    }

    /**
     * Câte un `page_view` pe fiecare dintre ultimele 30 de minute, inclusiv minutele fără vizualizări.
     *
     * @return list<array{date: string, page_views: int}>
     */
    private function perMinute($events, Carbon $now): array
    {
        $counts = $events->where('event_name', 'page_view')
            ->selectRaw("DATE_FORMAT(created_at, '%H:%i') AS minute, COUNT(*) AS views")
            ->groupBy('minute')->pluck('views', 'minute');

        $series = [];
        for ($i = self::WINDOW_MINUTES - 1; $i >= 0; $i--) {
            $label    = $now->copy()->subMinutes($i)->format('H:i');
            $series[] = ['date' => $label, 'page_views' => (int) ($counts[$label] ?? 0)];
        }

        return $series;
    }

    /**
     * @param  array{0: string, 1: string}  $range
     * @return list<array{page_url: string, title: ?string, views: int, active_now: int}>
     */
    private function pages(array $range, Carbon $activeAt): array
    {
        $since = $activeAt->format('Y-m-d H:i:s.v');

        return KpiQuery::events(segment: true)
            ->where('event_name', 'page_view')->whereBetween('created_at', $range)->whereNotNull('page_url')
            ->selectRaw('page_url, '.PageTitles::LATEST.' AS title, COUNT(*) AS views, COUNT(DISTINCT CASE WHEN created_at >= ? THEN session_id END) AS active_now', [$since])
            ->groupBy('page_url')->orderByRaw('COUNT(*) DESC')->limit(50)->get()
            ->map(fn ($r) => ['page_url' => $r->page_url, 'title' => $r->title ?: null, 'views' => (int) $r->views, 'active_now' => (int) $r->active_now])
            ->all();
    }
}

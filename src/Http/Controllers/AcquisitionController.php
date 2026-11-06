<?php

namespace Concept24\NovaAiReport\Http\Controllers;

use App\Modules\Kpi\Support\CampaignCosts;
use Carbon\Carbon;
use Concept24\NovaAiReport\Http\Support\DateRangeRequest;
use Concept24\NovaAiReport\Http\Support\KpiQuery;
use Concept24\NovaAiReport\Http\Support\Segment;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Achiziție (echivalentul secțiunii Acquisition din Google Analytics): canale (sursă / mediu), campanii (utm_campaign),
 * utilizatori noi pe sursa primei vizite și lead-uri pe sursă. Canalele vin din rollup-ul `kpi_daily_traffic`;
 * restul din `kpi_sessions` / `kpi_events` (interogările pe `kpi_events` au mereu interval pe `created_at`).
 */
class AcquisitionController extends Controller
{
    /** Evenimentele de lead numărate în raport. */
    public const LEAD_EVENTS = ['sign_up', 'newsletter_signup', 'contact_form_submit'];

    private const DIRECT = '(direct)';

    private const NONE = '(none)';

    public function show(Request $request): JsonResponse
    {
        ['from' => $from, 'to' => $to, 'compare_from' => $compareFrom, 'compare_to' => $compareTo] = DateRangeRequest::parse($request);

        $payload = [
            'period'    => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'compare'   => ['from' => $compareFrom->toDateString(), 'to' => $compareTo->toDateString()],
            'available' => Schema::hasTable('kpi_sessions') && Schema::hasTable('kpi_daily_traffic'),
            'segmented' => Segment::current()->active(),
        ];

        if (! $payload['available']) {
            return response()->json($payload + ['kpis' => [], 'channels' => [], 'campaigns' => [], 'new_users' => [], 'leads' => ['totals' => [], 'by_source' => [], 'series' => []]]);
        }

        $cur  = $this->channelTotals($from, $to);
        $prev = $this->channelTotals($compareFrom, $compareTo);

        $hasCookies = Schema::hasColumn('kpi_sessions', 'cookie_id');
        $curNew     = $hasCookies ? $this->newUsers($from, $to) : [];
        $prevNew    = $hasCookies ? $this->newUsers($compareFrom, $compareTo) : [];
        $curLeads   = $this->leadTotals($from, $to);
        $prevLeads  = $this->leadTotals($compareFrom, $compareTo);

        $newCur  = array_sum(array_column($curNew, 'new_users'));
        $newPrev = array_sum(array_column($prevNew, 'new_users'));
        $leadCur = array_sum($curLeads);
        $leadPrv = array_sum($prevLeads);

        $kpi = fn (float|int $current, float|int $previous): array => ['current' => $current, 'previous' => $previous, 'delta_pct' => DateRangeRequest::delta($current, $previous)];

        return response()->json($payload + [
            'kpis' => [
                'sessions'            => $kpi($cur['sessions'], $prev['sessions']),
                'orders'              => $kpi($cur['orders'], $prev['orders']),
                'conversion_rate'     => $kpi($cur['conversion_rate'], $prev['conversion_rate']),
                'revenue'             => $kpi($cur['revenue'], $prev['revenue']),
                'revenue_per_session' => $kpi($cur['revenue_per_session'], $prev['revenue_per_session']),
                'new_users'           => $kpi($newCur, $newPrev),
                'leads'               => $kpi($leadCur, $leadPrv),
            ],
            'channels'  => $this->channels($from, $to),
            'campaigns' => $this->campaigns($from, $to),
            'new_users' => $curNew,
            'leads'     => [
                'totals'    => collect(self::LEAD_EVENTS)->mapWithKeys(fn (string $event): array => [$event => $kpi($curLeads[$event] ?? 0, $prevLeads[$event] ?? 0)])->all(),
                'by_source' => $this->leadsBySource($from, $to),
                'series'    => $this->leadSeries($from, $to),
            ],
        ]);
    }

    /** @return array{sessions: int, orders: int, revenue: float, conversion_rate: float, revenue_per_session: float} */
    private function channelTotals(Carbon $from, Carbon $to): array
    {
        $row = Segment::current()->active()
            ? $this->segmentedSessions($from, $to)->selectRaw('COUNT(*) AS sessions, COALESCE(SUM(has_purchase), 0) AS orders, COALESCE(SUM(total_value), 0) AS revenue')->first()
            : DB::table('kpi_daily_traffic')->whereBetween('date', [$from->toDateString(), $to->toDateString()])
                ->selectRaw('COALESCE(SUM(sessions), 0) AS sessions, COALESCE(SUM(conversions), 0) AS orders, COALESCE(SUM(revenue), 0) AS revenue')->first();

        return $this->withRates((int) $row->sessions, (int) $row->orders, (float) $row->revenue);
    }

    /** @return array{sessions: int, orders: int, revenue: float, conversion_rate: float, revenue_per_session: float} */
    private function withRates(int $sessions, int $orders, float $revenue): array
    {
        return [
            'sessions'            => $sessions,
            'orders'              => $orders,
            'revenue'             => round($revenue, 2),
            'conversion_rate'     => $sessions > 0 ? round($orders / $sessions * 100, 2) : 0.0,
            'revenue_per_session' => $sessions > 0 ? round($revenue / $sessions, 2) : 0.0,
        ];
    }

    /** Sesiunile perioadei din `kpi_sessions`, cu segmentul curent (rollup-ul zilnic nu are dimensiunile lui). */
    private function segmentedSessions(Carbon $from, Carbon $to): Builder
    {
        return KpiQuery::sessions(segment: true)->whereBetween('started_at', [$from->format('Y-m-d H:i:s'), $to->format('Y-m-d H:i:s.v')]);
    }

    /** @return list<array<string, mixed>> */
    private function channels(Carbon $from, Carbon $to): array
    {
        $query = Segment::current()->active()
            ? $this->segmentedSessions($from, $to)->selectRaw("COALESCE(NULLIF(source, ''), ?) AS src, COALESCE(NULLIF(medium, ''), ?) AS med, COUNT(*) AS sessions, SUM(has_purchase) AS orders, SUM(total_value) AS revenue", [self::DIRECT, self::NONE])->orderByRaw('COUNT(*) DESC')
            : DB::table('kpi_daily_traffic')->whereBetween('date', [$from->toDateString(), $to->toDateString()])
                ->selectRaw("COALESCE(NULLIF(source, ''), ?) AS src, COALESCE(NULLIF(medium, ''), ?) AS med, SUM(sessions) AS sessions, SUM(conversions) AS orders, SUM(revenue) AS revenue", [self::DIRECT, self::NONE])->orderByRaw('SUM(sessions) DESC');

        return $query
            ->groupByRaw('src, med')
            ->limit(100)
            ->get()
            ->map(fn (object $row): array => ['source' => $row->src, 'medium' => $row->med] + $this->withRates((int) $row->sessions, (int) $row->orders, (float) $row->revenue))
            ->all();
    }

    /**
     * Sesiunile cu `utm_campaign`, plus costul importat (`CampaignCosts`) pe (sursă, campanie): cost, ROAS = venit / cost
     * și cost per comandă apar doar când perioada are costuri. Costul se atașează o singură dată pe (sursă, campanie), pe
     * rândul cu cele mai multe sesiuni; o campanie cu cost și fără sesiuni apare cu zero sesiuni. La monede amestecate
     * (`mixed_currencies`) ROAS și costul per comandă rămân null.
     *
     * @return list<array<string, mixed>>
     */
    private function campaigns(Carbon $from, Carbon $to): array
    {
        $rows = KpiQuery::sessions(segment: true)
            ->whereBetween('started_at', [$from->format('Y-m-d H:i:s'), $to->format('Y-m-d H:i:s.v')])
            ->whereNotNull('campaign')
            ->where('campaign', '!=', '')
            ->selectRaw("campaign, COALESCE(NULLIF(source, ''), ?) AS src, COALESCE(NULLIF(medium, ''), ?) AS med, COALESCE(source, '') AS raw_source, COUNT(*) AS sessions, SUM(CASE WHEN has_purchase = 1 THEN 1 ELSE 0 END) AS orders, SUM(CASE WHEN has_purchase = 1 THEN total_value ELSE 0 END) AS revenue", [self::DIRECT, self::NONE])
            ->groupByRaw('campaign, src, med, raw_source')
            ->orderByRaw('COUNT(*) DESC')
            ->limit(100)
            ->get()
            ->map(fn (object $row): array => ['campaign' => $row->campaign, 'source' => $row->src, 'medium' => $row->med, '_key' => $this->costKey((string) $row->raw_source, (string) $row->campaign)] + $this->withRates((int) $row->sessions, (int) $row->orders, (float) $row->revenue))
            ->all();

        $costs = ! Segment::current()->active() && class_exists(CampaignCosts::class) ? CampaignCosts::forPeriod($from, $to)->keyBy(fn (object $cost): string => $this->costKey($cost->source, $cost->campaign)) : collect();

        if ($costs->isEmpty()) {
            return array_map(function (array $row): array {
                unset($row['_key']);

                return $row;
            }, $rows);
        }

        $seen = [];

        foreach ($rows as &$row) {
            $cost = $costs->get($row['_key']);

            if ($cost !== null && ! isset($seen[$row['_key']])) {
                $seen[$row['_key']] = true;
                $row                = $this->withCost($row, $cost);
            } else {
                $row += ['cost' => null, 'currency' => null, 'mixed_currencies' => false, 'roas' => null, 'cost_per_order' => null];
            }
        }
        unset($row);

        foreach ($costs as $key => $cost) {
            if (! isset($seen[$key])) {
                $rows[] = $this->withCost(['campaign' => $cost->campaign, 'source' => $cost->source, 'medium' => self::NONE, '_key' => $key] + $this->withRates(0, 0, 0.0), $cost);
            }
        }

        return array_map(function (array $row): array {
            unset($row['_key']);

            return $row;
        }, $rows);
    }

    /** Moneda magazinului: cea a ultimei comenzi (venitul din rapoarte e în ea); RON dacă nu există comenzi. */
    private function storeCurrency(): string
    {
        return Cache::remember('nar:store-currency', 600, fn (): string => strtoupper((string) (DB::table('site_orders')->whereNotNull('currency')->where('currency', '!=', '')->orderByDesc('id')->value('currency') ?: 'RON')));
    }

    private function costKey(string $source, string $campaign): string
    {
        return mb_strtolower(trim($source))."\0".mb_strtolower(trim($campaign));
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function withCost(array $row, object $cost): array
    {
        $mixed    = $cost->currencies > 1;
        $mismatch = ! $mixed && strtoupper((string) $cost->currency) !== $this->storeCurrency();

        return $row + [
            'cost'             => $cost->cost,
            'currency'         => $cost->currency,
            'mixed_currencies' => $mixed,
            'other_currency'   => $mismatch,
            'roas'             => ! $mixed && ! $mismatch && $cost->cost    > 0 ? round($row['revenue'] / $cost->cost, 2) : null,
            'cost_per_order'   => ! $mixed && ! $mismatch && $row['orders'] > 0 ? round($cost->cost / $row['orders'], 2) : null,
        ];
    }

    /**
     * Utilizatorii noi: sesiunile `is_new_visitor` (prima vizită a cookie-ului, trimisă de tracker) din perioadă, pe sursa/mediul acelei sesiuni,
     * cu comenzile și venitul din sesiunile lor din aceeași perioadă (inclusiv prima).
     *
     * @return list<array<string, mixed>>
     */
    private function newUsers(Carbon $from, Carbon $to): array
    {
        $range                          = [$from->format('Y-m-d H:i:s'), $to->format('Y-m-d H:i:s.v')];
        [$segmentSql, $segmentBindings] = Segment::current()->sql('f', withVisitors: false);

        $rows = DB::select(
            "SELECT COALESCE(NULLIF(f.source, ''), ?) AS source, COALESCE(NULLIF(f.medium, ''), ?) AS medium,
                    COUNT(DISTINCT f.cookie_id) AS new_users,
                    COALESCE(SUM(CASE WHEN t.has_purchase = 1 THEN 1 ELSE 0 END), 0) AS orders,
                    COALESCE(SUM(CASE WHEN t.has_purchase = 1 THEN t.total_value ELSE 0 END), 0) AS revenue
             FROM kpi_sessions f
             LEFT JOIN kpi_sessions t ON t.cookie_id = f.cookie_id AND t.started_at BETWEEN ? AND ?".KpiQuery::internalSql('t').'
             WHERE f.cookie_id IS NOT NULL AND f.is_new_visitor = 1 AND f.started_at BETWEEN ? AND ?'.KpiQuery::internalSql('f').$segmentSql.'
             GROUP BY 1, 2
             ORDER BY new_users DESC
             LIMIT 100',
            [self::DIRECT, self::NONE, ...$range, ...$range, ...$segmentBindings],
        );

        return array_map(fn (object $row): array => [
            'source'    => $row->source,
            'medium'    => $row->medium,
            'new_users' => (int) $row->new_users,
            'orders'    => (int) $row->orders,
            'revenue'   => round((float) $row->revenue, 2),
        ], $rows);
    }

    /** @return array<string, int> numărul de evenimente de lead din perioadă, pe nume */
    private function leadTotals(Carbon $from, Carbon $to): array
    {
        if (! Schema::hasTable('kpi_events')) {
            return [];
        }

        return KpiQuery::events(segment: true)
            ->whereIn('event_name', self::LEAD_EVENTS)
            ->where('source', 'backend')
            ->whereBetween('created_at', [$from->format('Y-m-d H:i:s'), $to->format('Y-m-d H:i:s.v')])
            ->selectRaw('event_name, COUNT(*) AS total')
            ->groupBy('event_name')
            ->pluck('total', 'event_name')
            ->map(fn (mixed $total): int => (int) $total)
            ->all();
    }

    /** @return list<array<string, mixed>> */
    private function leadsBySource(Carbon $from, Carbon $to): array
    {
        if (! Schema::hasTable('kpi_events')) {
            return [];
        }

        $rows = KpiQuery::events('e', segment: true)
            ->leftJoin('kpi_sessions AS s', 's.session_id', '=', 'e.session_id')
            ->whereIn('e.event_name', self::LEAD_EVENTS)
            ->where('e.source', 'backend')
            ->whereBetween('e.created_at', [$from->format('Y-m-d H:i:s'), $to->format('Y-m-d H:i:s.v')])
            ->selectRaw("CASE WHEN s.id IS NULL THEN '(unknown)' ELSE COALESCE(NULLIF(s.source, ''), ?) END AS src, CASE WHEN s.id IS NULL THEN '(unknown)' ELSE COALESCE(NULLIF(s.medium, ''), ?) END AS med, e.event_name, COUNT(*) AS total", [self::DIRECT, self::NONE])
            ->groupByRaw('src, med, e.event_name')
            ->get();

        return $rows
            ->groupBy(fn (object $row): string => $row->src."\0".$row->med)
            ->map(function ($group): array {
                $by = $group->pluck('total', 'event_name');

                return [
                    'source'              => $group->first()->src,
                    'medium'              => $group->first()->med,
                    'sign_up'             => (int) ($by['sign_up'] ?? 0),
                    'newsletter_signup'   => (int) ($by['newsletter_signup'] ?? 0),
                    'contact_form_submit' => (int) ($by['contact_form_submit'] ?? 0),
                    'total'               => (int) $by->sum(),
                ];
            })
            ->sortByDesc('total')
            ->values()
            ->take(100)
            ->all();
    }

    /** @return list<array<string, mixed>> */
    private function leadSeries(Carbon $from, Carbon $to): array
    {
        if (! Schema::hasTable('kpi_events')) {
            return [];
        }

        return KpiQuery::events(segment: true)
            ->whereIn('event_name', self::LEAD_EVENTS)
            ->where('source', 'backend')
            ->whereBetween('created_at', [$from->format('Y-m-d H:i:s'), $to->format('Y-m-d H:i:s.v')])
            ->selectRaw("DATE(created_at) AS date, SUM(event_name = 'sign_up') AS sign_up, SUM(event_name = 'newsletter_signup') AS newsletter_signup, SUM(event_name = 'contact_form_submit') AS contact_form_submit")
            ->groupBy('date')
            ->orderBy('date')
            ->get()
            ->map(fn (object $row): array => [
                'date'                => (string) $row->date,
                'sign_up'             => (int) $row->sign_up,
                'newsletter_signup'   => (int) $row->newsletter_signup,
                'contact_form_submit' => (int) $row->contact_form_submit,
            ])
            ->all();
    }
}

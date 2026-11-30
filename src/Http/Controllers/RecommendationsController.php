<?php

namespace Concept24\NovaAiReport\Http\Controllers;

use Concept24\NovaAiReport\Contracts\RecommendationInsightsProvider;
use Concept24\NovaAiReport\Http\Support\DateRangeRequest;
use Concept24\NovaAiReport\Http\Support\KpiTables;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Tabul „Recomandări”: (1) experimentul test față de control (rata de adăugare în coș pe vizitator expus, CTR, MDE, alarma de
 * alocare), calculat de aplicație prin `RecommendationInsightsProvider`; (2) pâlnia pe bloc / strategie / sursă și trendul,
 * din rollup-ul zilnic `kpi_daily_recommendations`. Comenzile și venitul din rollup sunt ATRIBUITE clickului, nu incrementale.
 */
class RecommendationsController extends Controller
{
    private const MEASURES = ['exposures', 'exposed_visitors', 'impressions', 'clicks', 'add_to_carts', 'orders', 'units', 'revenue'];

    public function show(Request $request): JsonResponse
    {
        ['from' => $from, 'to' => $to] = DateRangeRequest::parse($request);

        $provider = app()->bound(RecommendationInsightsProvider::class) ? app(RecommendationInsightsProvider::class) : null;
        $rollup   = KpiTables::recommendationsAvailable();

        $blocks = $rollup ? $this->grouped('block_id', $from->toDateString(), $to->toDateString()) : [];

        if ($provider !== null && $blocks !== []) {
            try {
                $labels = $provider->labels(array_map(fn (array $row): int => (int) $row['key'], $blocks));
                foreach ($blocks as &$block) {
                    $block['label'] = $labels[(int) $block['key']] ?? 'Bloc #'.$block['key'];
                }
                unset($block);
            } catch (Throwable $e) {
                report($e);
            }
        }

        return response()->json([
            'available'        => true,
            'rollup_available' => $rollup,
            'period'           => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'experiment'       => $provider !== null ? $this->experiment($provider) : null,
            'totals'           => $rollup ? $this->totals($from->toDateString(), $to->toDateString()) : null,
            'by_block'         => $blocks,
            'by_strategy'      => $rollup ? $this->grouped('strategy', $from->toDateString(), $to->toDateString()) : [],
            'by_source'        => $rollup ? $this->grouped('source', $from->toDateString(), $to->toDateString()) : [],
            'trend'            => $rollup ? $this->trend($from->toDateString(), $to->toDateString()) : [],
        ]);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function experiment(RecommendationInsightsProvider $provider): ?array
    {
        try {
            return $provider->experiment();
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    /**
     * Sumele pe grup (test / control) pe tot intervalul.
     *
     * @return array{test: array<string, float|int>, control: array<string, float|int>}
     */
    private function totals(string $from, string $to): array
    {
        $out  = ['test' => $this->zero(), 'control' => $this->zero()];
        $rows = DB::table('kpi_daily_recommendations')
            ->whereBetween('date', [$from, $to])
            ->whereIn('variant', ['test', 'control'])
            ->selectRaw('variant, '.$this->sums())
            ->groupBy('variant')
            ->get();

        foreach ($rows as $row) {
            $out[$row->variant] = $this->measures($row);
        }

        return $out;
    }

    /**
     * Pâlnia pe o dimensiune: câte un rând pe cheie, cu cifrele grupurilor test și control alăturate. Rândurile de expunere
     * (`source = ''`) nu au sursă: la dimensiunea `source` expunerile rămân zero.
     *
     * @return list<array<string, mixed>>
     */
    private function grouped(string $dimension, string $from, string $to): array
    {
        abort_unless(in_array($dimension, ['block_id', 'strategy', 'source'], true), 500);

        $rows = DB::table('kpi_daily_recommendations')
            ->whereBetween('date', [$from, $to])
            ->whereIn('variant', ['test', 'control'])
            ->when($dimension === 'source', fn ($query) => $query->where('source', '<>', ''))
            ->selectRaw("{$dimension} AS dim_key, variant, ".$this->sums())
            ->groupBy($dimension, 'variant')
            ->get();

        $out = [];
        foreach ($rows as $row) {
            $key = (string) $row->dim_key;
            $out[$key] ??= ['key' => $key, 'label' => null, 'test' => $this->zero(), 'control' => $this->zero()];
            $out[$key][$row->variant] = $this->measures($row);
        }

        usort($out, fn (array $a, array $b): int => ($b['test']['impressions'] + $b['control']['impressions'] + $b['test']['exposures'] + $b['control']['exposures'])
            <=> ($a['test']['impressions'] + $a['control']['impressions'] + $a['test']['exposures'] + $a['control']['exposures']));

        return array_slice(array_values($out), 0, 100);
    }

    /**
     * Trendul pe zile: expunerile fiecărui grup și clickurile / adăugările în coș atribuite.
     *
     * @return list<array<string, mixed>>
     */
    private function trend(string $from, string $to): array
    {
        return DB::table('kpi_daily_recommendations')
            ->whereBetween('date', [$from, $to])
            ->whereIn('variant', ['test', 'control'])
            ->selectRaw("date, SUM(CASE WHEN variant = 'test' THEN exposures ELSE 0 END) AS test_exposures,
                SUM(CASE WHEN variant = 'control' THEN exposures ELSE 0 END) AS control_exposures,
                SUM(clicks) AS clicks, SUM(add_to_carts) AS add_to_carts")
            ->groupBy('date')
            ->orderBy('date')
            ->get()
            ->map(fn ($row): array => [
                'date'              => substr((string) $row->date, 0, 10),
                'test_exposures'    => (int) $row->test_exposures,
                'control_exposures' => (int) $row->control_exposures,
                'clicks'            => (int) $row->clicks,
                'add_to_carts'      => (int) $row->add_to_carts,
            ])
            ->all();
    }

    private function sums(): string
    {
        return implode(', ', array_map(fn (string $measure): string => "SUM({$measure}) AS {$measure}", self::MEASURES));
    }

    /**
     * @return array<string, float|int>
     */
    private function zero(): array
    {
        return array_fill_keys(self::MEASURES, 0);
    }

    /**
     * @return array<string, float|int>
     */
    private function measures(object $row): array
    {
        $out = [];
        foreach (self::MEASURES as $measure) {
            $out[$measure] = $measure === 'revenue' ? round((float) $row->{$measure}, 2) : (int) $row->{$measure};
        }

        return $out;
    }
}

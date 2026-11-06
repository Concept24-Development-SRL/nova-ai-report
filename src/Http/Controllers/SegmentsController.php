<?php

namespace Concept24\NovaAiReport\Http\Controllers;

use Concept24\NovaAiReport\Http\Support\DateRangeRequest;
use Concept24\NovaAiReport\Http\Support\KpiQuery;
use Concept24\NovaAiReport\Http\Support\Segment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/** Opțiunile barei de segmente: perechile sursă / mediu ale perioadei (fără trafic intern), cele mai frecvente întâi. */
class SegmentsController extends Controller
{
    private const LIMIT = 50;

    public function options(Request $request): JsonResponse
    {
        ['from' => $from, 'to' => $to] = DateRangeRequest::parse($request);

        $rows = KpiQuery::sessions()->whereBetween('started_at', [$from->format('Y-m-d H:i:s'), $to->format('Y-m-d H:i:s.v')])
            ->selectRaw("COALESCE(NULLIF(source, ''), ?) AS source, COALESCE(NULLIF(medium, ''), ?) AS medium, COUNT(*) AS sessions", [Segment::DIRECT, Segment::NONE])
            ->groupBy('source', 'medium')->orderByRaw('COUNT(*) DESC')->limit(self::LIMIT)->get();

        return response()->json([
            'sources' => $rows->map(fn ($r): array => ['source' => $r->source, 'medium' => $r->medium, 'sessions' => (int) $r->sessions])->all(),
        ]);
    }
}

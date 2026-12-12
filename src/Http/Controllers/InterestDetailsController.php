<?php

namespace Concept24\NovaAiReport\Http\Controllers;

use App\Support\AiReportAccess;
use Concept24\NovaAiReport\Contracts\InterestInsightsProvider;
use Concept24\NovaAiReport\Http\Support\DateRangeRequest;
use Concept24\NovaAiReport\Support\InterestDetails;
use Concept24\NovaAiReport\Support\InterestTrends;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Detaliile sferei interesului, la cerere (vezi InterestDetails), exportul CSV și ascunderea unei constatări.
 * Accesul se reverifică la fiecare acțiune (Super Admin sau `ai-report:access`), peste middleware-ul uneltei.
 */
class InterestDetailsController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $this->authorizeAccess($request);

        $data = $request->validate($this->rules() + [
            'section' => ['required', 'string', Rule::in(InterestDetails::SECTIONS)],
            'node'    => ['nullable', 'string', 'max:40'],
        ]);

        [$days, $to] = DateRangeRequest::window($request) ?? [(int) ($data['days'] ?? 30), null];

        return response()->json(InterestDetails::section(
            $data['section'],
            $days,
            $data['device']  ?? 'all',
            $data['visitor'] ?? 'all',
            $data['node']    ?? null,
            $to,
        ));
    }

    public function export(Request $request): StreamedResponse
    {
        $this->authorizeAccess($request);

        $data        = $request->validate($this->rules());
        [$days, $to] = DateRangeRequest::window($request) ?? [(int) ($data['days'] ?? 30), null];
        $rows        = InterestDetails::exportRows($days, $data['device'] ?? 'all', $data['visitor'] ?? 'all', $to);
        $type        = ['category' => 'categorie', 'brand' => 'brand', 'attribute_value' => 'atribut'];

        return response()->streamDownload(function () use ($rows, $type): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Interes', 'Tip', 'Grup', 'Interes (0-100)', 'Tendință %', 'Sesiuni', 'Vizitatori', 'Vizualizări', 'Coșuri', 'Dorințe', 'Comenzi', 'Conversie %'], ';');

            foreach ($rows as $row) {
                $safe = fn (string $v): string => preg_match('/^[=+\-@\t\r]/', $v) ? "'".$v : $v;

                fputcsv($out, [
                    $safe((string) $row['label']), $type[$row['dimension']]                                                         ?? $row['dimension'], $safe((string) ($row['group'] ?? '')), $row['interest'],
                    $row['trend'] === null ? '' : str_replace('.', ',', (string) $row['trend']), $row['sessions'], $row['visitors'] ?? '',
                    $row['views'], $row['carts'], $row['wishlist'], $row['purchases'], str_replace('.', ',', (string) round($row['conversion'] * 100, 2)),
                ], ';');
            }

            fclose($out);
        }, 'interese-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function dismiss(Request $request): JsonResponse
    {
        $this->authorizeAccess($request);

        $data = $request->validate(['id' => ['required', 'integer', 'min:1']]);

        if (! app()->bound(InterestInsightsProvider::class)) {
            return response()->json(['dismissed' => false]);
        }

        return response()->json(['dismissed' => app(InterestInsightsProvider::class)->dismiss((int) $data['id'], $request->user())]);
    }

    private function authorizeAccess(Request $request): void
    {
        abort_unless(! class_exists(AiReportAccess::class) || AiReportAccess::allowed($request->user()), 403);
    }

    /**
     * @return array<string, mixed>
     */
    private function rules(): array
    {
        return [
            'days'    => ['nullable', 'integer', Rule::in(InterestTrends::DAYS)],
            'device'  => ['nullable', 'string', Rule::in(InterestTrends::DEVICES)],
            'visitor' => ['nullable', 'string', Rule::in(InterestTrends::VISITORS)],
        ];
    }
}

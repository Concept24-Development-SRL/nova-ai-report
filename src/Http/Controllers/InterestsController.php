<?php

namespace Concept24\NovaAiReport\Http\Controllers;

use App\Support\AiReportAccess;
use Concept24\NovaAiReport\Http\Support\DateRangeRequest;
use Concept24\NovaAiReport\Support\InterestTrends;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;

/**
 * „Sfera interesului”: nodurile, trendurile, arcele și constatările pe perioada aleasă sus (`date_from`/`date_to`) sau pe
 * ultimele 7 / 30 / 90 de zile încheiate (`days`, cardul de pe tablou); vezi InterestTrends.
 * Accesul se reverifică aici (Super Admin sau `ai-report:access`), peste middleware-ul uneltei.
 */
class InterestsController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        abort_unless(! class_exists(AiReportAccess::class) || AiReportAccess::allowed($request->user()), 403);

        $data = $request->validate([
            'days'    => ['nullable', 'integer', Rule::in(InterestTrends::DAYS)],
            'device'  => ['nullable', 'string', Rule::in(InterestTrends::DEVICES)],
            'visitor' => ['nullable', 'string', Rule::in(InterestTrends::VISITORS)],
            'lite'    => ['nullable', 'boolean'],
        ]);

        [$days, $to] = DateRangeRequest::window($request) ?? [(int) ($data['days'] ?? 30), null];

        return response()->json(InterestTrends::overview($days, $data['device'] ?? 'all', $data['visitor'] ?? 'all', (bool) ($data['lite'] ?? false), $to));
    }
}

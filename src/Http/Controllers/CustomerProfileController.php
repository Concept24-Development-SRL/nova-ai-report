<?php

namespace Concept24\NovaAiReport\Http\Controllers;

use App\Support\AiReportAccess;
use Concept24\NovaAiReport\Contracts\CustomerProfileProvider;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * Profilul unui client (cardul de pe fișa lui), comutatorul de opoziție și agregatul din fila „Interese”. Accesul se
 * reverifică la fiecare cerere: Super Admin sau (`ai-report:access` și dreptul de a vedea clientul, politica
 * utilizatorului), peste middleware-ul uneltei. Fără furnizor legat în container răspunde `available: false`.
 */
class CustomerProfileController extends Controller
{
    public function show(Request $request, int $id): JsonResponse
    {
        $target = $this->authorizedTarget($request, $id);

        if (! app()->bound(CustomerProfileProvider::class)) {
            return response()->json(['available' => false]);
        }

        $profile = app(CustomerProfileProvider::class)->profile((int) $target->getKey());

        return response()->json(['available' => $profile !== null, 'profile' => $profile]);
    }

    public function optOut(Request $request, int $id): JsonResponse
    {
        $target = $this->authorizedTarget($request, $id);

        abort_unless(app()->bound(CustomerProfileProvider::class), 404);

        $data = $request->validate(['value' => ['required', 'boolean']]);

        $provider = app(CustomerProfileProvider::class);
        $provider->setOptOut((int) $target->getKey(), (bool) $data['value']);

        return response()->json(['available' => true, 'profile' => $provider->profile((int) $target->getKey())]);
    }

    public function aggregate(Request $request): JsonResponse
    {
        abort_unless(! class_exists(AiReportAccess::class) || AiReportAccess::allowed($request->user()), 403);

        if (! app()->bound(CustomerProfileProvider::class)) {
            return response()->json(['available' => false]);
        }

        $data = $request->validate([
            'dimension' => ['nullable', 'string', 'in:category,brand,attribute_value', 'required_with:dim_key'],
            'dim_key'   => ['nullable', 'string', 'max:191', 'required_with:dimension'],
        ]);

        $filters = isset($data['dimension'], $data['dim_key']) ? ['interest' => ['dimension' => $data['dimension'], 'dim_key' => $data['dim_key']]] : [];

        return response()->json(['available' => true] + app(CustomerProfileProvider::class)->aggregate($filters));
    }

    private function authorizedTarget(Request $request, int $id): Model
    {
        $user = $request->user();

        abort_unless($user !== null, 403);
        abort_unless(! class_exists(AiReportAccess::class) || AiReportAccess::allowed($user), 403);

        $target = $user::query()->find($id);

        abort_unless($target !== null, 404);
        abort_unless($user->can('view', $target), 403);

        return $target;
    }
}

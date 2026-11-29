<?php

namespace Concept24\NovaAiReport\Http\Controllers;

use Concept24\NovaAiReport\Models\AiReportLog;
use Concept24\NovaAiReport\Models\Prompt;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * Galeria de prompturi: fiecare utilizator vede prompturile comune și pe ale lui; un prompt personal al altcuiva nu există
 * pentru el (404). `personal: true` îl face al utilizatorului curent, `false` îl face comun.
 */
class PromptController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'prompts'       => Prompt::query()->visibleTo($request->user()?->getAuthIdentifier())->get(),
            // costul mediu al unei rulări de raport (ultimele 30 de zile), pentru costul estimat al unei alerte
            'avg_run_cost'  => round((float) AiReportLog::query()->where('created_at', '>=', now()->subDays(30))->avg('cost_usd'), 4) ?: 0.12,
            'alert_options' => Prompt::ALERT_INTERVALS,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request, 'required');

        $prompt          = new Prompt(collect($data)->except('personal')->all());
        $prompt->user_id = ! empty($data['personal']) ? $request->user()->getAuthIdentifier() : null;
        $prompt->save();

        return response()->json(['prompt' => $prompt->fresh()], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $prompt = $this->find($request, $id);
        $data   = $this->validated($request, 'sometimes');

        $prompt->fill(collect($data)->except('personal')->all());

        if (array_key_exists('personal', $data)) {
            $prompt->user_id = $data['personal'] ? $request->user()->getAuthIdentifier() : null;
        }

        $prompt->save();

        return response()->json(['prompt' => $prompt->fresh()]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $this->find($request, $id)->delete();

        return response()->json(['success' => true]);
    }

    private function find(Request $request, int $id): Prompt
    {
        return Prompt::query()->visibleTo($request->user()?->getAuthIdentifier())->findOrFail($id);
    }

    /**
     * Validează cererea; adresele destinatarilor se curăță înainte (fără spații, litere mici, fără dubluri), iar lista goală
     * se salvează ca `null`.
     *
     * @return array<string, mixed>
     */
    private function validated(Request $request, string $presence): array
    {
        if ($request->has('alert_recipients') && is_array($request->input('alert_recipients'))) {
            $list = collect($request->input('alert_recipients'))->map(fn ($email) => is_string($email) ? mb_strtolower(trim($email)) : $email)->filter(fn ($email) => $email !== '' && $email !== null)->unique()->values()->all();

            $request->merge(['alert_recipients' => $list === [] ? null : $list]);
        }

        return $request->validate($this->rules($presence));
    }

    /** @return array<string, array<int, string>> */
    private function rules(string $presence): array
    {
        return [
            'title'      => [$presence, 'string', 'max:255'],
            'content'    => [$presence, 'string', 'max:5000'],
            'category'   => ['sometimes', 'nullable', 'string', 'max:60'],
            'personal'   => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'nullable', 'integer'],
            // rulare programată: de la 5 minute la săptămânal; intervalul orar opțional (de la < până la)
            'alert_enabled'          => ['sometimes', 'boolean'],
            'alert_mode'             => ['sometimes', 'in:'.implode(',', Prompt::ALERT_MODES)],
            'alert_interval_minutes' => ['nullable', 'integer', // fără „sometimes”: altfel required_if_accepted nu se verifică când lipsește
                'in:'.implode(',', Prompt::ALERT_INTERVALS), 'required_if_accepted:alert_enabled'],
            'alert_from'           => ['sometimes', 'nullable', 'integer', 'between:0,1410', 'multiple_of:30'], // minutul din zi
            'alert_to'             => ['sometimes', 'nullable', 'integer', 'between:30,1440', 'multiple_of:30'], // „până la” ≤ „de la” = toată ziua (Prompt::nextAlertRun)
            // emailul rezultatului: cel mult 10 adrese; obligatorii când trimiterea e bifată
            'alert_email'        => ['sometimes', 'boolean'],
            'alert_recipients'   => ['nullable', 'array', 'max:10', 'required_if_accepted:alert_email'],
            'alert_recipients.*' => ['string', 'email:rfc', 'max:190'],
        ];
    }
}

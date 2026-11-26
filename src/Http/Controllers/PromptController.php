<?php

namespace Concept24\NovaAiReport\Http\Controllers;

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
        return response()->json(['prompts' => Prompt::query()->visibleTo($request->user()?->getAuthIdentifier())->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate($this->rules('required'));

        $prompt          = new Prompt(collect($data)->except('personal')->all());
        $prompt->user_id = ! empty($data['personal']) ? $request->user()->getAuthIdentifier() : null;
        $prompt->save();

        return response()->json(['prompt' => $prompt->fresh()], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $prompt = $this->find($request, $id);
        $data   = $request->validate($this->rules('sometimes'));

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

    /** @return array<string, array<int, string>> */
    private function rules(string $presence): array
    {
        return [
            'title'      => [$presence, 'string', 'max:255'],
            'content'    => [$presence, 'string', 'max:5000'],
            'category'   => ['sometimes', 'nullable', 'string', 'max:60'],
            'personal'   => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'nullable', 'integer'],
        ];
    }
}

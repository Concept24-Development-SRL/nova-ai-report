<?php

namespace Concept24\NovaAiReport\Http\Controllers;

use Concept24\NovaAiReport\Models\Prompt;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class PromptController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(['prompts' => Prompt::all()]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'title'      => ['required', 'string', 'max:255'],
            'content'    => ['required', 'string', 'max:5000'],
            'sort_order' => ['nullable', 'integer'],
        ]);

        $prompt = Prompt::create($data);

        return response()->json(['prompt' => $prompt], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $prompt = Prompt::findOrFail($id);

        $data = $request->validate([
            'title'      => ['sometimes', 'string', 'max:255'],
            'content'    => ['sometimes', 'string', 'max:5000'],
            'sort_order' => ['sometimes', 'nullable', 'integer'],
        ]);

        $prompt->update($data);

        return response()->json(['prompt' => $prompt->fresh()]);
    }

    public function destroy(int $id): JsonResponse
    {
        Prompt::findOrFail($id)->delete();

        return response()->json(['success' => true]);
    }
}

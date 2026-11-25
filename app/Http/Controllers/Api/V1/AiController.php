<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Ai\Assistant;
use App\Services\Ai\MeteredAssistant;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * AI help (plan features with monthly allowances): basic help (explain, translate),
 * writing and review. A request is checked against the allowance first and counted only
 * when an answer came back.
 */
class AiController extends Controller
{
    public function help(Request $request, Assistant $assistant): JsonResponse
    {
        $data = $request->validate([
            'mode' => ['required', Rule::in(['explain', 'translate'])],
            'question' => ['required_if:mode,explain', 'nullable', 'string', 'max:1000'],
            'context' => ['nullable', 'string', 'max:300'],
            'text' => ['required_if:mode,translate', 'nullable', 'string', 'max:500'],
            'to' => ['required_if:mode,translate', 'nullable', Rule::in(['en', 'ar'])],
        ]);

        return $this->answer($request->user(), 'ai_basic', fn () => match ($data['mode']) {
            'explain' => ['text' => $assistant->explain($data['question'], $data['context'] ?? null)],
            'translate' => ['text' => $assistant->translate($data['text'], $data['to'])],
        });
    }

    public function write(Request $request, Assistant $assistant): JsonResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(Assistant::KINDS)],
            'language' => ['required', Rule::in(['en', 'ar'])],
            'facts' => ['required', 'string', 'max:4000'],
            'draft' => ['nullable', 'string', 'max:'.Assistant::MAX_LENGTH],
        ]);

        return $this->answer($request->user(), 'ai_writing', fn () => ['text' => $assistant->write($data['kind'], $data['language'], $data['facts'], $data['draft'] ?? null)]);
    }

    public function review(Request $request, Assistant $assistant): JsonResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(Assistant::KINDS)],
            'text' => ['required', 'string', 'min:50', 'max:'.Assistant::MAX_LENGTH],
        ]);

        return $this->answer($request->user(), 'ai_review', fn () => $assistant->review($data['kind'], $data['text']));
    }

    /**
     * Checks the allowance, asks, and counts the use only when an answer came back.
     *
     * @param  Closure(): (array<string, mixed>|null)  $ask
     */
    private function answer(User $user, string $feature, Closure $ask): JsonResponse
    {
        return response()->json(['data' => app(MeteredAssistant::class)->run($user, $feature, $ask)], options: JSON_UNESCAPED_UNICODE);
    }
}

<?php

namespace App\Http\Controllers\Api\V1;

use App\Billing\Entitlements;
use App\Billing\FeatureUsage;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Models\KnowledgeQuestion;
use App\Services\Knowledge\KnowledgeAnswerer;
use App\Services\Knowledge\KnowledgeLibrary;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;

/**
 * "Ask the assistant" in the app's assistant (ADR-016): the knowledge base that answers Telegram and
 * WhatsApp. General questions are free (the hourly cap set in Admin → Knowledge applies);
 * personal ones use the plan's daily "Personal assistant in chat" allowance, shared with the
 * other channels. Questions join the library in Admin → Knowledge; a 👎 sends one for review.
 */
class AskController extends Controller
{
    /** Answers whose text comes from the knowledge base; other kinds are worded by the app. */
    private const WORDED = ['greeting', 'social', 'verified', 'general', 'personal', 'unanswered', 'off_topic'];

    /** How long an answer can be rated. */
    private const RATE_HOURS = 24;

    public function store(Request $request, KnowledgeAnswerer $knowledge): JsonResponse
    {
        $question = $request->validate(['question' => ['required', 'string', 'min:2', 'max:1000']])['question'];
        $user = $request->user();

        $answer = $knowledge->ask($question, App::getLocale(), $user, 'app:'.$user->id);
        if ($answer->kind === 'unavailable') {
            throw new ApiException('ai_unavailable', 503);
        }
        if ($answer->questionId && $answer->answered()) {
            Cache::put($this->rateKey($user->id, $answer->questionId), true, now()->addHours(self::RATE_HOURS));
        }

        $entitlements = app(Entitlements::class);
        $usage = app(FeatureUsage::class);

        return response()->json(['data' => [
            'kind' => $answer->kind,
            'text' => in_array($answer->kind, self::WORDED, true) ? $answer->text : null,
            'sources' => $answer->sources,
            'question_id' => $answer->answered() ? $answer->questionId : null,
            'allowance' => $entitlements->allows($user, 'chat_assistant')
                ? ['used' => $usage->used($user, 'chat_assistant'), 'limit' => $usage->limit($user, 'chat_assistant'), 'remaining' => $usage->remaining($user, 'chat_assistant')]
                : null,
        ]], options: JSON_UNESCAPED_UNICODE);
    }

    /** 👍 or 👎 on an answer the member was given in the last day, once. */
    public function feedback(Request $request, KnowledgeQuestion $question, KnowledgeLibrary $library): Response
    {
        $rating = $request->validate(['rating' => ['required', Rule::in(['up', 'down'])]])['rating'];
        if (! Cache::pull($this->rateKey($request->user()->id, $question->id))) {
            throw new ApiException('not_found', 404);
        }

        $rating === 'down' ? $library->rateDown($question) : $library->rateUp($question);

        return response()->noContent();
    }

    private function rateKey(int $userId, int $questionId): string
    {
        return 'saas.ask.rate.'.$userId.'.'.$questionId;
    }
}

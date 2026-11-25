<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ChatContact;
use App\Services\Knowledge\ConversationLearner;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Admin → Chats → a conversation → Learn (ADR-016): the questions the person asked and staff
 * answered, drawn out by AI for staff to check, edit and keep as verified answers.
 */
class KnowledgeLearnController extends Controller
{
    /** Where the suggestions wait in staff's session while they check them. */
    private const SESSION = 'knowledge_learn';

    public function suggest(Request $request, ChatContact $contact, ConversationLearner $learner): RedirectResponse
    {
        $pairs = $learner->suggest($contact, $request->user());
        if ($pairs === null) {
            return back()->with('status', 'learn-failed');
        }
        $request->session()->put(self::SESSION, ['contact' => $contact->id, 'pairs' => $pairs]);

        return redirect()->route('admin.knowledge.learn');
    }

    public function review(Request $request): View|RedirectResponse
    {
        $found = $request->session()->get(self::SESSION);
        if (! $found) {
            return redirect()->route('admin.knowledge.questions');
        }

        return view('admin.knowledge.learn', ['pairs' => $found['pairs'], 'contact' => ChatContact::query()->find($found['contact'])]);
    }

    public function keep(Request $request, ConversationLearner $learner): RedirectResponse
    {
        $data = $request->validate([
            'pairs' => ['array', 'max:50'],
            'pairs.*.keep' => ['nullable', 'boolean'],
            'pairs.*.question' => ['required_with:pairs.*.keep', 'nullable', 'string', 'max:1000'],
            'pairs.*.answer' => ['required_with:pairs.*.keep', 'nullable', 'string', 'max:4000'],
            'pairs.*.language' => ['required', Rule::in(['ar', 'en'])],
            'pairs.*.match' => ['nullable', 'integer'],
            'pairs.*.action' => ['nullable', Rule::in(['update', 'new'])],
        ]);
        // Only a question this review offered as the same can be updated.
        $offered = collect($request->session()->get(self::SESSION.'.pairs', []))->pluck('match.id')->filter()->map(fn ($id) => (int) $id)->all();
        $kept = array_values(array_map(
            fn (array $pair) => [
                'question' => trim($pair['question']), 'answer' => trim($pair['answer']), 'language' => $pair['language'],
                'update' => ($pair['action'] ?? null) === 'update' && in_array((int) ($pair['match'] ?? 0), $offered, true) ? (int) $pair['match'] : null,
            ],
            array_filter($data['pairs'] ?? [], fn (array $pair) => ! empty($pair['keep'])),
        ));

        $count = $learner->keep($kept, $request->user());
        $request->session()->forget(self::SESSION);

        return redirect()->route('admin.knowledge.questions', ['show' => 'verified'])->with('status', 'learned')->with('learned', $count);
    }

    public function discard(Request $request): RedirectResponse
    {
        $request->session()->forget(self::SESSION);

        return redirect()->route('admin.knowledge.questions');
    }
}

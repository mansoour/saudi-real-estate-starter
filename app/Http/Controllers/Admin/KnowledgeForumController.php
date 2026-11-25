<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ForumCategory;
use App\Models\KnowledgeQuestion;
use App\Services\Audit\AuditLogger;
use App\Services\Community\ChatQuestions;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Admin → Knowledge → Forum: chat questions (Telegram, WhatsApp, the app) on their way to the
 * forums. Staff correct the wording, title, section and label, keep or drop the answer, then
 * publish or discard; published and left-out questions stay listed.
 */
class KnowledgeForumController extends Controller
{
    public const TABS = ['review', 'published', 'skipped'];

    public function index(Request $request, ChatQuestions $questions): View
    {
        $tab = in_array($request->query('show'), self::TABS, true) ? (string) $request->query('show') : 'review';
        $statuses = ['review' => [ChatQuestions::REVIEW], 'published' => [ChatQuestions::PUBLISHED], 'skipped' => [ChatQuestions::SKIPPED, ChatQuestions::DISCARDED]][$tab];

        return view('admin.knowledge.forum', [
            'tab' => $tab,
            'questions' => KnowledgeQuestion::query()->with(['forumCategory.parent', 'forumThread'])->whereIn('forum_status', $statuses)->latest('id')->paginate(30)->withQueryString(),
            'counts' => [
                'review' => KnowledgeQuestion::query()->where('forum_status', ChatQuestions::REVIEW)->count(),
                'waiting' => KnowledgeQuestion::query()->whereNull('forum_status')->whereIn('kind', ['general', 'unanswered'])->where('status', '!=', KnowledgeQuestion::OFF_TOPIC)->count(),
            ],
            'sections' => ForumCategory::query()->whereIn('slug', array_keys($questions->sections()))->with('parent')->ordered()->get(),
            'modes' => ['answered' => $questions->mode(true), 'unanswered' => $questions->mode(false)],
        ]);
    }

    public function publish(Request $request, KnowledgeQuestion $question, ChatQuestions $questions, AuditLogger $audit): RedirectResponse
    {
        abort_unless($question->forum_status === ChatQuestions::REVIEW, 404);
        $data = $request->validate([
            'title' => ['required', 'string', 'min:8', 'max:150'],
            'question' => ['required', 'string', 'min:12', 'max:2000'],
            'category' => ['required', 'string', Rule::in(array_keys($questions->sections()))],
            'prefix' => ['nullable', 'string', 'max:40'],
            'with_answer' => ['sometimes', 'boolean'],
            'answer' => ['nullable', 'string', 'max:6000'],
        ]);
        $category = ForumCategory::query()->where('slug', $data['category'])->firstOrFail();
        $prefix = filled($data['prefix'] ?? null) ? (string) $data['prefix'] : null;
        if (($prefix !== null && ! array_key_exists($prefix, $category->prefixChoices())) || ($prefix === null && $category->prefix_required)) {
            return back()->withErrors(['prefix' => __('admin.forums.questions.prefix_invalid')])->withInput();
        }

        $question->forceFill([
            'forum_title' => $data['title'], 'forum_question' => $data['question'], 'forum_category_id' => $category->id, 'forum_prefix' => $prefix,
            'forum_with_answer' => $request->boolean('with_answer') && filled($data['answer'] ?? null), 'forum_answer' => $data['answer'] ?? $question->forum_answer,
        ])->save();
        $questions->publish($question->fresh(), $request->user());
        $audit->record('forums.telegram_question_published', $question, ['thread_id' => $question->fresh()->forum_thread_id]);

        return redirect()->route('admin.knowledge.forum')->with('status', 'published');
    }

    public function discard(Request $request, KnowledgeQuestion $question, AuditLogger $audit): RedirectResponse
    {
        abort_unless($question->forum_status === ChatQuestions::REVIEW, 404);
        $question->forceFill(['forum_status' => ChatQuestions::DISCARDED, 'forum_decided_by' => $request->user()->id, 'forum_decided_at' => now()])->save();
        $audit->record('forums.telegram_question_discarded', $question);

        return redirect()->route('admin.knowledge.forum')->with('status', 'discarded');
    }
}

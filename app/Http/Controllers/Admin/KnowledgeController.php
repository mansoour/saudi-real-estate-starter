<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Jobs\ReanswerKnowledgeQuestions;
use App\Jobs\SyncKnowledgeBase;
use App\Models\ChatMessage;
use App\Models\KnowledgeChunk;
use App\Models\KnowledgeNote;
use App\Models\KnowledgeQuestion;
use App\Models\User;
use App\Services\Ai\GeminiClient;
use App\Services\Audit\AuditLogger;
use App\Services\Knowledge\KnowledgeAnswerer;
use App\Services\Knowledge\KnowledgeIndex;
use App\Services\Knowledge\KnowledgeLibrary;
use App\Services\Knowledge\KnowledgeSettings;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Admin → Knowledge (ADR-016): what the chat assistants know and how they answer. The library
 * of questions people asked (those waiting for review first), each with every time it was
 * asked and answered; staff verify, correct or dismiss. Notes staff write; the sources and
 * their chunks, re-indexed on demand; a test that shows what a question would get and why;
 * and the answering settings.
 */
class KnowledgeController extends Controller
{
    public const FILTERS = ['review', 'unanswered', 'wrong', 'ai', 'verified', 'off_topic', 'all'];

    /** Where staff's test chat is kept in their session, and how many messages it keeps. */
    private const CHAT = 'knowledge_chat';

    private const CHAT_OPTIONS = 'knowledge_chat_options';

    private const CHAT_KEEP = 60;

    public function __construct(private readonly AuditLogger $audit) {}

    public function questions(Request $request): View
    {
        $filter = in_array($request->query('show'), self::FILTERS, true) ? $request->query('show') : 'review';
        $search = trim((string) $request->query('q', ''));

        return view('admin.knowledge.questions', [
            'filter' => $filter,
            'search' => $search,
            'counts' => KnowledgeQuestion::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')->all(),
            'questions' => KnowledgeQuestion::query()
                ->when($filter === 'review', fn ($q) => $q->needsReview())
                ->when(! in_array($filter, ['review', 'all'], true), fn ($q) => $q->where('status', $filter))
                ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->where('question', 'like', "%{$search}%")->orWhere('last_answer', 'like', "%{$search}%")))
                ->orderByDesc('last_asked_at')->paginate(30)->withQueryString(),
        ]);
    }

    /** The knowledge base brought up to date, then the unanswered questions asked again, in the background. */
    public function reanswer(): RedirectResponse
    {
        ReanswerKnowledgeQuestions::dispatch();
        $this->audit->record('knowledge.reanswer_requested');

        return back()->with('status', 'reanswer-queued');
    }

    public function question(KnowledgeQuestion $question): View
    {
        // Every time it was answered, with the message asked just before each answer.
        $answers = ChatMessage::query()->with('contact.user')->where('knowledge_question_id', $question->id)->latest('id')->limit(30)->get();
        $asked = $answers->mapWithKeys(fn (ChatMessage $answer) => [$answer->id => ChatMessage::query()->where('chat_contact_id', $answer->chat_contact_id)
            ->where('direction', ChatMessage::IN)->where('id', '<', $answer->id)->latest('id')->value('body')]);

        return view('admin.knowledge.question', ['question' => $question->load('verifier'), 'answers' => $answers, 'asked' => $asked]);
    }

    public function verify(Request $request, KnowledgeQuestion $question, KnowledgeLibrary $library): RedirectResponse
    {
        $data = $request->validate([
            'answer_ar' => ['nullable', 'required_without:answer_en', 'string', 'max:4000'],
            'answer_en' => ['nullable', 'string', 'max:4000'],
        ]);
        $library->verify($question, $data['answer_ar'] ?? null, $data['answer_en'] ?? null, $request->user());

        return redirect()->route('admin.knowledge.questions')->with('status', 'question-verified');
    }

    /** Back to AI, wrong (waits for review) or off-topic (nothing to do). */
    public function status(Request $request, KnowledgeQuestion $question, KnowledgeLibrary $library): RedirectResponse
    {
        $status = $request->validate(['status' => ['required', Rule::in([KnowledgeQuestion::AI, KnowledgeQuestion::WRONG, KnowledgeQuestion::OFF_TOPIC])]])['status'];
        $library->setStatus($question, $status, $request->user());

        return back()->with('status', 'question-'.$status);
    }

    public function destroyQuestion(KnowledgeQuestion $question, KnowledgeIndex $index): RedirectResponse
    {
        $this->audit->record('knowledge.question_removed', $question);
        $question->delete();
        $index->sync('answer', (string) $question->id);

        return redirect()->route('admin.knowledge.questions')->with('status', 'question-removed');
    }

    public function notes(): View
    {
        return view('admin.knowledge.notes', ['notes' => KnowledgeNote::query()->with('editor:id,name')->latest('updated_at')->get()]);
    }

    public function storeNote(Request $request): RedirectResponse
    {
        $note = KnowledgeNote::query()->create([...$this->note($request), 'updated_by' => $request->user()->id]);
        $this->audit->record('knowledge.note_created', $note);

        return redirect()->route('admin.knowledge.notes')->with('status', 'note-saved');
    }

    public function updateNote(Request $request, KnowledgeNote $note): RedirectResponse
    {
        $note->update([...$this->note($request), 'updated_by' => $request->user()->id]);
        $this->audit->record('knowledge.note_updated', $note);

        return redirect()->route('admin.knowledge.notes')->with('status', 'note-saved');
    }

    public function destroyNote(KnowledgeNote $note): RedirectResponse
    {
        $this->audit->record('knowledge.note_removed', $note);
        $note->delete();

        return redirect()->route('admin.knowledge.notes')->with('status', 'note-removed');
    }

    public function sources(Request $request, GeminiClient $gemini): View
    {
        $type = in_array($request->query('type'), KnowledgeChunk::SOURCES, true) ? $request->query('type') : null;
        $search = trim((string) $request->query('q', ''));

        return view('admin.knowledge.sources', [
            'type' => $type,
            'search' => $search,
            'aiReady' => $gemini->configured(),
            'stats' => KnowledgeChunk::query()->selectRaw('source_type, count(*) as chunks, count(distinct source_key) as sources, sum(case when embedded_at is null then 1 else 0 end) as pending, max(updated_at) as updated')
                ->groupBy('source_type')->get()->keyBy('source_type'),
            'chunks' => $type || $search !== ''
                ? KnowledgeChunk::query()->when($type, fn ($q) => $q->where('source_type', $type))
                    ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->where('title', 'like', "%{$search}%")->orWhere('body', 'like', "%{$search}%")))
                    ->orderBy('source_type')->orderBy('source_key')->orderBy('position')->paginate(30)->withQueryString()
                : null,
        ]);
    }

    public function reindex(): RedirectResponse
    {
        SyncKnowledgeBase::dispatch();
        $this->audit->record('knowledge.reindex_requested');

        return back()->with('status', 'reindex-queued');
    }

    public function test(Request $request, KnowledgeAnswerer $answerer, KnowledgeIndex $index, GeminiClient $gemini, KnowledgeSettings $settings): View
    {
        $data = $request->validate([
            'question' => ['nullable', 'string', 'max:1000'],
            'locale' => ['nullable', Rule::in(['ar', 'en'])],
            'member' => ['nullable', 'email'],
        ]);
        $result = null;

        if (filled($data['question'] ?? null)) {
            // Answering as a member reads their grades and applications: only for staff who may view members.
            abort_if(filled($data['member'] ?? null) && ! $request->user()->can(Permission::UsersView->value), 403);
            $member = filled($data['member'] ?? null) ? User::query()->where('email', $data['member'])->first() : null;
            if ($member) {
                app(AuditLogger::class)->record('knowledge.tested_as_member', $member);
            }
            $answer = $answerer->ask($data['question'], $data['locale'] ?? 'ar', $member, 'test:'.$request->user()->id, test: true);
            // What the search found, with how alike each piece is, to see why it answered so.
            $vector = $gemini->for('knowledge_test')->embed([$data['question']], 'RETRIEVAL_QUERY')[0] ?? null;
            $result = ['answer' => $answer, 'member' => $member, 'hits' => $vector ? $index->search($vector, 8) : [], 'threshold' => $settings->get('knowledge_match')];
        }

        return view('admin.knowledge.test', ['input' => $data, 'result' => $result, 'aiReady' => $gemini->configured()]);
    }

    /** A chat with the assistant as a member would have it, kept in this browser's session only. */
    public function chat(Request $request, GeminiClient $gemini): View
    {
        return view('admin.knowledge.chat', [
            'messages' => $request->session()->get(self::CHAT, []),
            'options' => $request->session()->get(self::CHAT_OPTIONS, ['locale' => 'ar', 'member' => '']),
            'aiReady' => $gemini->configured(),
        ]);
    }

    /**
     * Asks as a test (Admin → Knowledge → Test): nothing filed, counted or sent, no staff alerts.
     * With a member's email (staff who may view members), personal questions use their data.
     */
    public function say(Request $request, KnowledgeAnswerer $answerer): RedirectResponse
    {
        $data = $request->validate([
            'message' => ['required', 'string', 'max:1000'],
            'locale' => ['required', Rule::in(['ar', 'en'])],
            'member' => ['nullable', 'email'],
        ]);
        abort_if(filled($data['member'] ?? null) && ! $request->user()->can(Permission::UsersView->value), 403);
        $member = filled($data['member'] ?? null) ? User::query()->where('email', $data['member'])->first() : null;
        if (filled($data['member'] ?? null) && ! $member) {
            return back()->withInput()->withErrors(['member' => __('knowledge.admin.chat.no_member')]);
        }
        if ($member) {
            $this->audit->record('knowledge.tested_as_member', $member);
        }

        $answer = $answerer->ask($data['message'], $data['locale'], $member, 'test:'.$request->user()->id, test: true);
        $messages = [...$request->session()->get(self::CHAT, []),
            ['from' => 'me', 'text' => $data['message']],
            ['from' => 'assistant', 'text' => $answer->text, 'kind' => $answer->kind, 'ms' => $answer->tookMs, 'sources' => $answer->sources],
        ];
        $request->session()->put(self::CHAT, array_slice($messages, -self::CHAT_KEEP));
        $request->session()->put(self::CHAT_OPTIONS, ['locale' => $data['locale'], 'member' => $member?->email ?? '']);

        return redirect()->route('admin.knowledge.chat');
    }

    public function clearChat(Request $request): RedirectResponse
    {
        $request->session()->forget(self::CHAT);

        return redirect()->route('admin.knowledge.chat');
    }

    public function settings(KnowledgeSettings $settings): View
    {
        return view('admin.knowledge.settings', ['settings' => $settings->all(), 'defaults' => KnowledgeSettings::DEFAULTS]);
    }

    public function updateSettings(Request $request, KnowledgeSettings $settings): RedirectResponse
    {
        $data = $request->validate([
            'general_enabled' => ['boolean'],
            'personal_enabled' => ['boolean'],
            'hourly_limit' => ['required', 'integer', 'min:1', 'max:1000'],
            'pause_hours' => ['required', 'integer', 'min:0', 'max:720'],
            'feedback_gap_minutes' => ['sometimes', 'integer', 'min:0', 'max:1440'],
            'verified_match' => ['required', 'numeric', 'min:0.5', 'max:1'],
            'knowledge_match' => ['required', 'numeric', 'min:0.2', 'max:0.95'],
            'general_scope' => ['nullable', 'string', 'max:2000'],
            'personal_scope' => ['nullable', 'string', 'max:2000'],
            'instructions' => ['nullable', 'string', 'max:4000'],
        ]);
        $settings->save([...$data, 'general_enabled' => $request->boolean('general_enabled'), 'personal_enabled' => $request->boolean('personal_enabled')], $request->user());

        return back()->with('status', 'settings-saved');
    }

    /**
     * @return array<string, mixed>
     */
    private function note(Request $request): array
    {
        $data = $request->validate([
            'title_ar' => ['required', 'string', 'max:255'],
            'title_en' => ['nullable', 'string', 'max:255'],
            'body_ar' => ['required', 'string', 'max:6000'],
            'body_en' => ['nullable', 'string', 'max:6000'],
            'valid_until' => ['nullable', 'date'],
            'is_active' => ['boolean'],
        ]);

        return [...$data, 'is_active' => $request->boolean('is_active')];
    }
}

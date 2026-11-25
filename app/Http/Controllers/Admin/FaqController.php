<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Faq;
use App\Services\Audit\AuditLogger;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Common questions: add, edit, order, publish and delete, in every language.
 */
class FaqController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(): View
    {
        return view('admin.faqs.index', ['faqs' => Faq::query()->orderBy('sort_order')->orderBy('id')->get()]);
    }

    public function create(): View
    {
        return view('admin.faqs.form', [
            'faq' => new Faq(['on_home' => true, 'is_published' => true, 'sort_order' => (int) Faq::query()->max('sort_order') + 1]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $faq = new Faq;
        $this->save($request, $faq);
        $this->audit->record('faqs.created', $faq);

        return redirect()->route('admin.faqs.index')->with('status', 'saved');
    }

    public function edit(Faq $faq): View
    {
        return view('admin.faqs.form', ['faq' => $faq]);
    }

    public function update(Request $request, Faq $faq): RedirectResponse
    {
        $this->save($request, $faq);
        $this->audit->record('faqs.updated', $faq);

        return redirect()->route('admin.faqs.index')->with('status', 'saved');
    }

    public function destroy(Faq $faq): RedirectResponse
    {
        $faq->delete();
        $this->audit->record('faqs.deleted', $faq);

        return redirect()->route('admin.faqs.index')->with('status', 'deleted');
    }

    private function save(Request $request, Faq $faq): void
    {
        $data = $request->validate([
            ...Faq::localizedRules('question', max: 200),
            ...Faq::localizedRules('answer', max: 2000),
            'sort_order' => ['required', 'integer', 'min:0', 'max:1000'],
            'on_home' => ['boolean'],
            'is_published' => ['boolean'],
            'source_url' => ['nullable', 'url:https,http', 'max:500'],
        ]);

        $faq->fill([
            ...$data,
            'on_home' => $request->boolean('on_home'),
            'is_published' => $request->boolean('is_published'),
            'updated_by' => $request->user()->id,
        ])->save();
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\SendAnnouncementJob;
use App\Models\Announcement;
use App\Models\Plan;
use App\Services\Audit\AuditLogger;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Announcements to members: written in every language, sent in-app (and by email when
 * chosen) to everyone, staff, or the members of one plan.
 */
class AnnouncementController extends Controller
{
    public function index(): View
    {
        return view('admin.announcements.index', [
            'announcements' => Announcement::query()->with('author')->latest()->paginate(25),
            'plans' => Plan::query()->ordered()->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin.announcements.create', ['plans' => Plan::query()->ordered()->get()]);
    }

    public function store(Request $request, AuditLogger $audit): RedirectResponse
    {
        $audiences = ['all', 'newsletter', 'extension', 'staff', ...Plan::query()->pluck('code')->map(fn ($code) => "plan:{$code}")->all()];

        $data = $request->validate([
            ...Announcement::localizedRules('title', max: 150),
            ...Announcement::localizedRules('body', max: 2000),
            'url' => ['nullable', 'url:https,http', 'max:255'],
            'audience' => ['required', Rule::in($audiences)],
            'send_email' => ['boolean'],
        ]);

        $announcement = Announcement::query()->create([...$data, 'send_email' => $request->boolean('send_email'), 'created_by' => $request->user()->id]);
        SendAnnouncementJob::dispatch($announcement->id);

        $audit->record('announcements.sent', $announcement, [
            'audience' => $announcement->audience,
            'email' => $announcement->send_email,
            'recipients' => SendAnnouncementJob::audience($announcement->audience)->count(),
        ]);

        return redirect()->route('admin.announcements.index')->with('status', 'sent');
    }
}

<?php

namespace App\Http\Controllers;

use App\Http\Requests\ContactMessageRequest;
use App\Models\SupportConversation;
use App\Services\Inbox\Inbox;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

/**
 * Public contact form. Each message starts a conversation in the admin support inbox, where staff
 * reply by email and the person's answers come back into the same conversation.
 */
class ContactController extends Controller
{
    public function show(): View
    {
        return view('public.contact', [
            'topics' => SupportConversation::TOPICS,
        ]);
    }

    public function store(ContactMessageRequest $request): RedirectResponse
    {
        app(Inbox::class)->fromContactForm(
            $request->safe()->only(['name', 'email', 'topic', 'message']),
            $request->user(),
            false,
        );

        return redirect()->route('contact')->with('status', 'contact-sent');
    }
}

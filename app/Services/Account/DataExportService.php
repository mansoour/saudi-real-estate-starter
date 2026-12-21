<?php

namespace App\Services\Account;

use App\Models\ChatContact;
use App\Models\CustomerAddress;
use App\Models\Order;
use App\Models\Payment;
use App\Models\ProductReview;
use App\Models\SocialAccount;
use App\Models\SupportConversation;
use App\Models\User;
use App\Models\WishlistItem;
use App\Services\Audit\AuditLogger;

/**
 * Everything the site holds about a member, as portable JSON (the right to a copy of one's
 * data). Credentials, two-factor secrets and tokens are never included.
 */
class DataExportService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @return array<string, mixed>
     */
    public function export(User $user): array
    {
        $strip = fn ($model, array $hidden = []) => collect($model->attributesToArray())->except(['user_id', ...$hidden])->all();

        $data = [
            'format' => 'saas-export-v1',
            'exported_at' => now()->toIso8601String(),
            'account' => [
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'email_verified' => $user->hasVerifiedEmail(),
                'language' => $user->locale,
                'created_at' => $user->created_at?->toIso8601String(),
            ],
            // Google / Apple sign-ins linked to the account.
            'sign_in_providers' => SocialAccount::query()->where('user_id', $user->id)->get()
                ->map(fn (SocialAccount $s) => ['provider' => $s->provider, 'email' => $s->email, 'linked_at' => $s->created_at?->toIso8601String()])->all(),
            'member_profile' => $user->memberProfile ? $strip($user->memberProfile, ['id', 'avatar_path']) : null,
            'onboarding' => $user->onboardingState?->only(['answers', 'current_step', 'completed_at']),
            // The properties the member keeps and the requests they sent (without staff notes).
            'favorite_properties' => $user->favoriteProperties()->get()
                ->map(fn ($property) => ['reference' => $property->reference(), 'title' => $property->localized('title'), 'saved_at' => $property->pivot->created_at?->toIso8601String()])->all(),
            'property_requests' => $user->propertyRequests()->orderBy('id')->get()
                ->map(fn ($request) => ['reference' => $request->reference(), 'kind' => $request->kind, 'status' => $request->status, 'name' => $request->name, 'phone' => $request->phone,
                    'email' => $request->email, 'message' => $request->message, 'details' => $request->details, 'sent_at' => $request->created_at?->toIso8601String()])->all(),
            // The chat accounts linked to the account (Telegram, WhatsApp) and their chats (ADR-016).
            'chats' => ChatContact::query()->with('messages')->where('user_id', $user->id)->get()
                ->map(fn (ChatContact $t) => [
                    'channel' => $t->channel, 'username' => $t->username, 'phone' => $t->phone, 'name' => $t->displayName(), 'language' => $t->speaks(), 'linked_at' => $t->linked_at?->toIso8601String(),
                    'messages' => $t->messages->map(fn ($m) => ['from' => $m->direction === 'in' ? 'you' : 'bot', 'message' => $m->body, 'sent_at' => $m->created_at?->toIso8601String()])->all(),
                ])->all(),
            'payments' => Payment::query()->with('order:id,number')->where('user_id', $user->id)->orderBy('id')->get()
                ->map(fn (Payment $p) => ['reference' => $p->reference(), 'order' => $p->order?->number, 'amount' => (string) $p->amount, 'currency' => $p->currency, 'status' => $p->status, 'payment_method' => $p->payment_method, 'mobile' => $p->customer_mobile, 'created_at' => $p->created_at?->toIso8601String(), 'paid_at' => $p->paid_at?->toIso8601String(), 'refunded_at' => $p->refunded_at?->toIso8601String()])->all(),
            // Their support conversations: what they sent and our replies (never staff notes).
            'orders' => Order::query()->with('items')->where('user_id', $user->id)->orderBy('id')->get()
                ->map(fn (Order $o) => [
                    'number' => $o->number, 'status' => $o->status, 'payment' => $o->payment_status, 'paid_by' => $o->payment_method, 'total' => (string) $o->total, 'currency' => $o->currency,
                    'name' => $o->customer_name, 'email' => $o->customer_email, 'phone' => $o->customer_phone, 'address' => $o->shipping_address, 'note' => $o->customer_note,
                    'items' => $o->items->map(fn ($i) => ['name' => $i->displayName(), 'variant' => $i->variantLabel(), 'quantity' => $i->quantity, 'total' => (string) $i->total])->all(),
                    'placed_at' => $o->created_at?->toIso8601String(), 'paid_at' => $o->paid_at?->toIso8601String(),
                ])->all(),
            'addresses' => CustomerAddress::query()->where('user_id', $user->id)->orderBy('id')->get()
                ->map(fn (CustomerAddress $a) => ['label' => $a->label, ...$a->toShipping(), 'default' => $a->is_default])->all(),
            'wishlist' => WishlistItem::query()->with('product')->where('user_id', $user->id)->get()->map(fn (WishlistItem $w) => $w->product?->localized('name'))->filter()->values()->all(),
            'product_reviews' => ProductReview::query()->with('product')->where('user_id', $user->id)->get()
                ->map(fn (ProductReview $r) => ['product' => $r->product?->localized('name'), 'rating' => $r->rating, 'title' => $r->title, 'review' => $r->body, 'written_at' => $r->created_at?->toIso8601String()])->all(),
            'support_conversations' => SupportConversation::query()->with(['messages' => fn ($q) => $q->where('direction', '!=', 'note')])->where('user_id', $user->id)->orderBy('id')->get()
                ->map(fn (SupportConversation $c) => [
                    'subject' => $c->subject, 'email' => $c->email, 'topic' => $c->topic, 'status' => $c->status, 'started_at' => $c->created_at?->toIso8601String(),
                    'messages' => $c->messages->map(fn ($m) => ['from' => $m->direction === 'in' ? 'you' : 'support', 'message' => $m->body_text, 'sent_at' => $m->created_at?->toIso8601String()])->all(),
                ])->all(),
        ];

        $this->audit->record('account.exported', $user, actor: $user);

        return $data;
    }
}

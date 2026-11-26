<?php

namespace App\Support;

use App\Enums\Permission;
use App\Models\User;

/**
 * Admin pages that belong together, shown as one entry in the sidebar and as tabs at the top of each page.
 * A tab shows only to staff allowed to open it; the sidebar entry leads to the first allowed one.
 */
class AdminSections
{
    /**
     * @return array<string, array{label: string, icon: string, tabs: list<array{route: string, params?: array<string, string>, active: string|list<string>, label: string, icon: string, permission: Permission, tab?: string}>}>
     */
    public static function all(): array
    {
        return [
            // The store's day: orders to prepare and ship, customers' requests, and how sales go.
            'orders' => ['label' => 'admin.sections.orders', 'icon' => 'shopping-bag', 'tabs' => [
                ['route' => 'admin.store.orders.index', 'active' => 'admin.store.orders.*', 'label' => 'store.admin.nav.orders', 'icon' => 'shopping-bag', 'permission' => Permission::StoreView],
                ['route' => 'admin.store.requests.index', 'active' => 'admin.store.requests.*', 'label' => 'store.admin.nav.requests', 'icon' => 'undo-2', 'permission' => Permission::StoreView],
                ['route' => 'admin.store.sales', 'active' => 'admin.store.sales', 'label' => 'store.admin.nav.sales', 'icon' => 'chart-column', 'permission' => Permission::StoreView],
            ]],
            // What the store sells: products, how they are grouped, their stock and reviews.
            'catalog' => ['label' => 'admin.sections.catalog', 'icon' => 'package', 'tabs' => [
                ['route' => 'admin.store.products.index', 'active' => 'admin.store.products.*', 'label' => 'store.admin.nav.products', 'icon' => 'package', 'permission' => Permission::StoreView],
                ['route' => 'admin.store.categories.index', 'active' => 'admin.store.categories.*', 'label' => 'store.admin.nav.categories', 'icon' => 'folder-tree', 'permission' => Permission::ProductsManage],
                ['route' => 'admin.store.brands.index', 'active' => 'admin.store.brands.*', 'label' => 'store.admin.nav.brands', 'icon' => 'tag', 'permission' => Permission::ProductsManage],
                ['route' => 'admin.store.inventory.index', 'active' => 'admin.store.inventory.*', 'label' => 'store.admin.nav.inventory', 'icon' => 'warehouse', 'permission' => Permission::StoreView],
                ['route' => 'admin.store.reviews.index', 'active' => 'admin.store.reviews.*', 'label' => 'store.admin.nav.reviews', 'icon' => 'star', 'permission' => Permission::ProductsManage],
            ]],
            // How the store works: shipping, coupons and its settings.
            'store_setup' => ['label' => 'admin.sections.store_setup', 'icon' => 'store', 'tabs' => [
                ['route' => 'admin.store.shipping.index', 'active' => 'admin.store.shipping.*', 'label' => 'store.admin.nav.shipping', 'icon' => 'truck', 'permission' => Permission::StoreSetup],
                ['route' => 'admin.store.coupons.index', 'active' => 'admin.store.coupons.*', 'label' => 'store.admin.nav.coupons', 'icon' => 'ticket-percent', 'permission' => Permission::StoreSetup],
                ['route' => 'admin.store.settings', 'active' => 'admin.store.settings', 'label' => 'store.admin.nav.settings', 'icon' => 'sliders-horizontal', 'permission' => Permission::StoreSetup],
            ]],
            // How the site is doing: visitors, who is on now, where sign-ups come from, what AI costs.
            'insights' => ['label' => 'admin.sections.insights', 'icon' => 'chart-no-axes-combined', 'tabs' => [
                ['route' => 'admin.visits.index', 'active' => 'admin.visits.*', 'label' => 'admin.nav.visits', 'icon' => 'chart-no-axes-combined', 'permission' => Permission::UsersLive],
                ['route' => 'admin.live.index', 'active' => 'admin.live.*', 'label' => 'admin.nav.live', 'icon' => 'radio', 'permission' => Permission::UsersLive],
                ['route' => 'admin.referrals.index', 'active' => 'admin.referrals.*', 'label' => 'admin.sections.referrals', 'icon' => 'chart-pie', 'permission' => Permission::UsersView],
                ['route' => 'admin.ai-costs.index', 'active' => 'admin.ai-costs.*', 'label' => 'admin.ai_costs.title', 'icon' => 'coins', 'permission' => Permission::AiCostsView],
            ]],
            // The people: members, and the team with its roles and the alerts each role gets.
            'members' => ['label' => 'admin.nav.members', 'icon' => 'users', 'tabs' => [
                ['route' => 'admin.members.index', 'active' => 'admin.members.*', 'label' => 'admin.nav.members', 'icon' => 'users', 'permission' => Permission::UsersView],
                ['route' => 'admin.roles.index', 'active' => 'admin.roles.*', 'label' => 'admin.nav.roles', 'icon' => 'shield-check', 'permission' => Permission::RolesManage],
                ['route' => 'admin.staff-alerts.index', 'active' => 'admin.staff-alerts.*', 'label' => 'admin.nav.staff_alerts', 'icon' => 'bell-ring', 'permission' => Permission::RolesManage],
            ]],
            // Money in: plans and what members pay, from checkout to refund.
            'billing' => ['label' => 'admin.sections.billing', 'icon' => 'badge-dollar-sign', 'tabs' => [
                ['route' => 'admin.plans.index', 'active' => 'admin.plans.*', 'label' => 'admin.nav.plans', 'icon' => 'badge-dollar-sign', 'permission' => Permission::BillingView],
                ['route' => 'admin.subscriptions.index', 'active' => 'admin.subscriptions.*', 'label' => 'admin.nav.subscriptions', 'icon' => 'repeat', 'permission' => Permission::BillingView],
                ['route' => 'admin.payments.index', 'active' => 'admin.payments.*', 'label' => 'admin.nav.payments', 'icon' => 'receipt', 'permission' => Permission::BillingView],
                ['route' => 'admin.cancellations.index', 'active' => 'admin.cancellations.*', 'label' => 'admin.sections.cancellations', 'icon' => 'circle-x', 'permission' => Permission::BillingView],
                ['route' => 'admin.checkouts.index', 'active' => 'admin.checkouts.*', 'label' => 'admin.checkouts.title', 'icon' => 'shopping-cart', 'permission' => Permission::BillingView],
                ['route' => 'admin.usage-packs.index', 'active' => 'admin.usage-packs.*', 'label' => 'admin.sections.usage_packs', 'icon' => 'package-plus', 'permission' => Permission::BillingManage],
                ['route' => 'admin.payment-accounts.index', 'active' => 'admin.payment-accounts.*', 'label' => 'admin.sections.payment_accounts', 'icon' => 'landmark', 'permission' => Permission::BillingManage],
            ]],
            // Bringing people in: discounts, partners, tracked links and the newsletter.
            'marketing' => ['label' => 'admin.sections.marketing', 'icon' => 'rocket', 'tabs' => [
                ['route' => 'admin.promo-codes.index', 'active' => 'admin.promo-codes.*', 'label' => 'admin.sections.promo_codes', 'icon' => 'ticket-percent', 'permission' => Permission::BillingView],
                ['route' => 'admin.partners.index', 'active' => 'admin.partners.*', 'label' => 'admin.sections.partners', 'icon' => 'handshake', 'permission' => Permission::BillingView],
                ['route' => 'admin.campaign-links.index', 'active' => 'admin.campaign-links.*', 'label' => 'admin.campaign_links.title', 'icon' => 'link', 'permission' => Permission::UsersView],
                ['route' => 'admin.newsletter.index', 'active' => 'admin.newsletter.*', 'label' => 'admin.nav.newsletter', 'icon' => 'mail-plus', 'permission' => Permission::UsersView],
            ]],
            'knowledge' => ['label' => 'knowledge.admin.nav.title', 'icon' => 'brain', 'tabs' => [
                ['route' => 'admin.knowledge.questions', 'active' => 'admin.knowledge.questions*', 'label' => 'knowledge.admin.nav.questions', 'icon' => 'messages-square', 'permission' => Permission::KnowledgeManage],
                ['route' => 'admin.knowledge.forum', 'active' => 'admin.knowledge.forum*', 'label' => 'knowledge.admin.nav.forum', 'icon' => 'message-circle-question', 'permission' => Permission::ForumsModerate],
                ['route' => 'admin.knowledge.notes', 'active' => 'admin.knowledge.notes', 'label' => 'knowledge.admin.nav.notes', 'icon' => 'notebook-pen', 'permission' => Permission::KnowledgeManage],
                ['route' => 'admin.knowledge.sources', 'active' => 'admin.knowledge.sources', 'label' => 'knowledge.admin.nav.sources', 'icon' => 'library', 'permission' => Permission::KnowledgeManage],
                ['route' => 'admin.knowledge.chat', 'active' => 'admin.knowledge.chat', 'label' => 'knowledge.admin.nav.chat', 'icon' => 'bot-message-square', 'permission' => Permission::KnowledgeManage],
                ['route' => 'admin.knowledge.test', 'active' => 'admin.knowledge.test', 'label' => 'knowledge.admin.nav.test', 'icon' => 'flask-conical', 'permission' => Permission::KnowledgeManage],
                ['route' => 'admin.knowledge.settings', 'active' => 'admin.knowledge.settings', 'label' => 'knowledge.admin.nav.settings', 'icon' => 'sliders-horizontal', 'permission' => Permission::KnowledgeManage],
            ]],
            'chats' => ['label' => 'chats.admin.nav.title', 'icon' => 'messages-square', 'tabs' => [
                ['route' => 'admin.chats.inbox', 'active' => ['admin.chats.inbox', 'admin.chats.show'], 'label' => 'chats.admin.nav.inbox', 'icon' => 'inbox', 'permission' => Permission::ChatsInbox],
                ['route' => 'admin.chats.contacts', 'active' => 'admin.chats.contacts', 'label' => 'chats.admin.nav.contacts', 'icon' => 'user-round-check', 'permission' => Permission::ChatsInbox],
                ['route' => 'admin.chats.answers', 'active' => 'admin.chats.answers', 'label' => 'chats.admin.nav.answers', 'icon' => 'message-square-reply', 'permission' => Permission::ChatsManage],
                ['route' => 'admin.chats.channels', 'active' => 'admin.chats.channels', 'label' => 'chats.admin.nav.channels', 'icon' => 'toggle-right', 'permission' => Permission::ChatsManage],
            ]],
            'telegram' => ['label' => 'telegram.admin.nav.title', 'icon' => 'send', 'tabs' => [
                ['route' => 'admin.telegram.bots', 'active' => 'admin.telegram.bots', 'label' => 'telegram.admin.nav.bots', 'icon' => 'bot', 'permission' => Permission::TelegramManage],
                ['route' => 'admin.telegram.chats', 'active' => 'admin.telegram.chats', 'label' => 'telegram.admin.nav.chats', 'icon' => 'users-round', 'permission' => Permission::TelegramManage],
                ['route' => 'admin.telegram.templates', 'active' => 'admin.telegram.templates', 'label' => 'telegram.admin.nav.templates', 'icon' => 'file-pen-line', 'permission' => Permission::TelegramManage],
                ['route' => 'admin.telegram.broadcasts', 'active' => 'admin.telegram.broadcasts', 'label' => 'telegram.admin.nav.broadcasts', 'icon' => 'megaphone', 'permission' => Permission::TelegramManage],
                ['route' => 'admin.telegram.posts', 'active' => 'admin.telegram.posts', 'label' => 'telegram.admin.nav.posts', 'icon' => 'scroll-text', 'permission' => Permission::TelegramManage],
            ]],
            'extension' => ['label' => 'admin.nav.extension', 'icon' => 'puzzle', 'tabs' => [
                ['route' => 'admin.extension.index', 'active' => 'admin.extension.index', 'label' => 'admin.sections.extension_overview', 'icon' => 'layout-dashboard', 'permission' => Permission::UsersActivity],
                ['route' => 'admin.extension.removals', 'active' => 'admin.extension.removals', 'label' => 'admin.extension_removals.title', 'icon' => 'log-out', 'permission' => Permission::UsersActivity],
                ['route' => 'admin.extension.settings', 'active' => 'admin.extension.settings', 'label' => 'admin.nav.settings', 'icon' => 'settings', 'permission' => Permission::SettingsManage],
            ]],
        ];
    }

    /**
     * The section's tabs this member may open, each marked when it is the current page.
     *
     * @return list<array{url: string, label: string, icon: string, current: bool}>
     */
    public static function tabs(string $section, ?User $user, ?string $currentTab = null): array
    {
        $tabs = [];
        foreach (self::all()[$section]['tabs'] as $tab) {
            if (! $user?->can($tab['permission']->value)) {
                continue;
            }
            $tabs[] = [
                'route' => $tab['route'],
                'url' => route($tab['route'], $tab['params'] ?? []),
                'label' => __($tab['label']),
                'icon' => $tab['icon'],
                'current' => request()->routeIs($tab['active']) && (! isset($tab['tab']) || $tab['tab'] === $currentTab),
            ];
        }

        return $tabs;
    }

    /** Where the section's sidebar entry leads: its first page this member may open. */
    public static function firstUrl(string $section, ?User $user): ?string
    {
        foreach (self::all()[$section]['tabs'] as $tab) {
            if ($user?->can($tab['permission']->value)) {
                return route($tab['route'], $tab['params'] ?? []);
            }
        }

        return null;
    }

    /** Whether the current page belongs to the section. */
    public static function isCurrent(string $section): bool
    {
        return collect(self::all()[$section]['tabs'])->contains(fn ($tab) => request()->routeIs($tab['active']));
    }
}

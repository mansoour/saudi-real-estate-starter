<?php

namespace App\Enums;

/**
 * Stable permission names. Code authorizes by these (via `can:` / Gate / policies),
 * never by role names. New permissions are added through additive migrations.
 */
enum Permission: string
{
    case AdminAccess = 'admin.access';
    case UsersView = 'users.view';
    case UsersManage = 'users.manage';
    case UsersLive = 'users.live';
    case UsersActivity = 'users.activity';
    case AiCostsView = 'ai_costs.view';
    case RolesManage = 'roles.manage';
    case TranslationsEdit = 'translations.edit';
    case TranslationsPublish = 'translations.publish';
    case LocalesManage = 'locales.manage';
    case BillingView = 'billing.view';
    case BillingManage = 'billing.manage';
    case FeaturesManage = 'features.manage';
    case SupportAccess = 'support.access';
    case SettingsManage = 'settings.manage';
    case BrandingManage = 'branding.manage';
    case IntegrationsManage = 'integrations.manage';
    case EmailTemplatesManage = 'email_templates.manage';
    case EmailsView = 'emails.view';
    case HealthView = 'health.view';
    case AuditView = 'audit.view';
    case PagesManage = 'pages.manage';
    case BlogManage = 'blog.manage';
    case TestimonialsManage = 'testimonials.manage';
    case FaqsManage = 'faqs.manage';
    case AnnouncementsSend = 'announcements.send';
    case NoticesManage = 'notices.manage';
    case TelegramManage = 'telegram.manage';
    case ChatsInbox = 'chats.inbox';
    case ChatsManage = 'chats.manage';
    case KnowledgeManage = 'knowledge.manage';
    case PropertiesManage = 'properties.manage';
    case RequestsManage = 'requests.manage';
    case StoreView = 'store.view';
    case OrdersManage = 'store.orders';
    case RefundsManage = 'store.refunds';
    case ProductsManage = 'store.products';
    case StoreSetup = 'store.setup';

    /** Groups in the order the roles page shows them. */
    public const GROUPS = ['general', 'properties', 'store', 'members', 'content', 'messages', 'system'];

    public function group(): string
    {
        return match ($this) {
            self::AdminAccess => 'general',
            self::PropertiesManage, self::RequestsManage => 'properties',
            self::StoreView, self::OrdersManage, self::RefundsManage, self::ProductsManage, self::StoreSetup => 'store',
            self::UsersView, self::UsersManage, self::UsersLive, self::UsersActivity, self::AiCostsView, self::RolesManage,
            self::BillingView, self::BillingManage, self::FeaturesManage => 'members',
            self::PagesManage, self::BlogManage, self::TestimonialsManage,
            self::FaqsManage, self::TranslationsEdit, self::TranslationsPublish, self::LocalesManage, self::KnowledgeManage => 'content',
            self::AnnouncementsSend, self::SupportAccess, self::EmailTemplatesManage, self::EmailsView, self::NoticesManage, self::TelegramManage, self::ChatsInbox, self::ChatsManage => 'messages',
            self::SettingsManage, self::BrandingManage, self::IntegrationsManage, self::HealthView, self::AuditView => 'system',
        };
    }

    /**
     * Every permission by group, in the roles page order.
     *
     * @return array<string, list<self>>
     */
    public static function grouped(): array
    {
        $groups = array_fill_keys(self::GROUPS, []);
        foreach (self::cases() as $permission) {
            $groups[$permission->group()][] = $permission;
        }

        return $groups;
    }

    public function labelKey(): string
    {
        return 'admin.permissions.'.str_replace('.', '_', $this->value);
    }

    public function hintKey(): string
    {
        return 'admin.permission_hints.'.str_replace('.', '_', $this->value);
    }
}

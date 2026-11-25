<?php

namespace App\Services\Telegram\App\Sections;

use App\Billing\Entitlements;
use App\Onboarding\GettingStarted;
use App\Services\Telegram\App\Screen;
use App\Services\Telegram\App\Section;

/**
 * The app's menu in the chat: the getting-started checklist, then each section. Sections
 * whose feature is switched off are left out; one outside the member's plan is marked as
 * locked.
 */
class HomeSection extends Section
{
    /**
     * Each section: [section, label, feature].
     *
     * @var list<array{0: string, 1: string, 2: string|null}>
     */
    private const LINKS = [
        ['tsk', 'app.tabs.tasks', 'tasks'],
        ['ai', 'app.tabs.assistant', 'ai_basic'],
        ['dev', 'app.tabs.devices', 'extension'],
    ];

    private const ICONS = ['tsk' => '✅', 'ai' => '✨', 'dev' => '💻'];

    public function __construct(
        private readonly Entitlements $entitlements,
        private readonly GettingStarted $gettingStarted,
    ) {}

    public function key(): string
    {
        return 'home';
    }

    public function forGuests(): bool
    {
        return true;
    }

    public function needsVerifiedEmail(): bool
    {
        return false;
    }

    public function show(string $action, string $argument): Screen
    {
        if (! $this->user) {
            return $this->screen(__('telegram.app.home.title'), [e(__('telegram.app.home.guest'))], [
                [[__('telegram.app.buttons.start'), $this->appPage('start')]],
                [[__('telegram.bot.buttons.link'), $this->page(route('telegram.connect'))]],
            ]);
        }

        $lines = [e(__('telegram.app.home.intro')), '', '<b>'.e(__('app.home.getting_started.title')).'</b>'];
        foreach ($this->gettingStarted->for($this->user) as $item) {
            $lines[] = $this->mark($item['done']).' '.e(__('app.home.getting_started.items.'.$item['key']));
        }

        $buttons = [];
        foreach (self::LINKS as [$section, $label, $feature]) {
            if ($feature !== null && ! $this->entitlements->enabled($feature)) {
                continue;
            }
            $locked = $feature !== null && ! $this->entitlements->allows($this->user, $feature);
            $buttons[] = [self::ICONS[$section].' '.__($label).($locked ? ' 🔒' : ''), 'a:'.$section];
        }

        return $this->screen(__('telegram.app.home.title'), $lines, [...array_chunk($buttons, 3), $this->onWebsite('')]);
    }
}

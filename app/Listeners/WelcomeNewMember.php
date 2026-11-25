<?php

namespace App\Listeners;

use App\Billing\FeatureUsage;
use App\Models\User;
use App\Notifications\MemberNotification;
use App\Notifications\StaffAlerts;
use Illuminate\Auth\Events\Registered;

/**
 * A welcome for the new member (saying until when the free month runs, on the free plan), and
 * an alert for staff who follow sign-ups.
 */
class WelcomeNewMember
{
    public function __construct(private readonly FeatureUsage $usage) {}

    public function handle(Registered $event): void
    {
        $user = $event->user;

        if (! $user instanceof User) {
            return;
        }

        $trial = $this->usage->trialSummary($user);
        $user->notify(new MemberNotification('welcome', $trial && ! $trial['ended'] && $trial['ends_on'] ? ['trial_ends' => $trial['ends_on']] : [], route('dashboard')));
        StaffAlerts::send('staff_new_member', ['name' => $user->name, 'email' => $user->email, 'method' => ucfirst((string) ($user->signup_method ?: 'email'))], route('admin.members.show', $user), except: $user);
    }
}

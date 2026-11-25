<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Security\TwoFactorService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('saas:reset-two-factor {email : Account email}')]
#[Description('Remove two-factor sign-in from an account that lost its authenticator and recovery codes (audited)')]
class ResetTwoFactorCommand extends Command
{
    public function handle(TwoFactorService $twoFactor): int
    {
        $user = User::query()->where('email', $this->argument('email'))->first();

        if ($user === null) {
            $this->error('No account uses that email address.');

            return self::FAILURE;
        }

        $twoFactor->reset($user, 'console');

        $this->info("Two-factor sign-in removed from account #{$user->id}. They must set it up again at their next admin visit.");

        return self::SUCCESS;
    }
}

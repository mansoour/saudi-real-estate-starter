<?php

namespace App\View\Components;

use Illuminate\View\Component;
use Illuminate\View\View;

class GuestLayout extends Component
{
    /**
     * @param  'login'|'register'|'forgot'|null  $authPage  the sign-in, sign-up or forgotten-password page: a split layout with its background picture
     */
    public function __construct(public ?string $authPage = null) {}

    /**
     * Get the view / contents that represents the component.
     */
    public function render(): View
    {
        return view('layouts.guest');
    }
}

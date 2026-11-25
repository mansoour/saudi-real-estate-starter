<?php

namespace App\Http\Controllers;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;

abstract class Controller
{
    // Laravel 13's skeleton no longer includes this; every controller relies on $this->authorize().
    use AuthorizesRequests;
}

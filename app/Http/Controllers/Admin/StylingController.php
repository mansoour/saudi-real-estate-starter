<?php

namespace App\Http\Controllers\Admin;

use App\Branding\Styling;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateStylingRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class StylingController extends Controller
{
    public function edit(): RedirectResponse
    {
        return to_route('admin.branding.edit')->withFragment('styling');
    }

    public function update(UpdateStylingRequest $request, Styling $styling): RedirectResponse
    {
        $styling->save($request->validated(), $request->user());

        return to_route('admin.branding.edit')->withFragment('styling')->with('status', 'styling-saved');
    }

    public function reset(Request $request, Styling $styling): RedirectResponse
    {
        $styling->save($styling->defaults(), $request->user());

        return to_route('admin.branding.edit')->withFragment('styling')->with('status', 'styling-saved');
    }
}

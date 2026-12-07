<?php

namespace App\Http\Controllers;

use App\Services\ParentScreenSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The "language and text size" menu on a parent's screens: saves the choice and returns to the same page. */
class ParentScreenController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        ParentScreenSettings::save($request->user(), $request->validate(ParentScreenSettings::rules()));

        return back();
    }
}

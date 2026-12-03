<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

class ProfileController extends Controller
{
    /**
     * Profile picture and two-factor authentication settings.
     */
    public function show(Request $request): View
    {
        return view('profile.show', ['user' => $request->user()]);
    }
}

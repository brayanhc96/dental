<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\PinLogin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PinLoginController extends Controller
{
    public function __invoke(Request $request, PinLogin $pinLogin): RedirectResponse
    {
        $request->validate([
            'email' => ['required', 'email'],
            'pin' => ['required', 'regex:/^\d{4,6}$/'],
        ], [
            'pin.regex' => 'El PIN debe tener de 4 a 6 dígitos.',
        ]);

        $pinLogin->attempt($request->string('email')->toString(), $request->string('pin')->toString());
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard'));
    }
}

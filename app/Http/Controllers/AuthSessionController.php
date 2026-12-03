<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AuthSessionController extends Controller
{
    public function create(): View
    {
        return view('auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate(
            ['email' => ['required', 'email'], 'password' => ['required', 'string']],
            ['email.required' => '請輸入電子郵件。', 'email.email' => '電子郵件格式有誤。', 'password.required' => '請輸入密碼。'],
        );

        if (! Auth::attempt($credentials)) {
            throw ValidationException::withMessages(['email' => '電子郵件或密碼有誤。']);
        }

        $request->session()->regenerate();

        return redirect()->intended(route('calendar'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}

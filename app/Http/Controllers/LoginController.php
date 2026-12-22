<?php

namespace App\Http\Controllers;

use App\Http\Requests\LoginRequest;
use App\Services\AuthService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function show(): View|RedirectResponse
    {
        if (auth()->check()) {
            return redirect()->route('dashboard');
        }

        return view('auth.login');
    }

    public function store(LoginRequest $request, AuthService $auth): RedirectResponse
    {
        $username = $request->string('username')->toString();
        $ip = (string) $request->ip();

        if (($seconds = $auth->lockedFor($username, $ip)) > 0) {
            return back()->withInput($request->only('username'))->withErrors([
                'username' => "Terlalu banyak percobaan masuk. Coba lagi dalam {$seconds} detik.",
            ]);
        }

        if (! $auth->attempt($username, $request->string('password')->toString(), $ip)) {
            return back()->withInput($request->only('username'))->withErrors([
                'username' => 'Nama pengguna atau kata sandi salah.',
            ]);
        }

        return redirect()->intended(route('dashboard'));
    }

    public function destroy(AuthService $auth): RedirectResponse
    {
        $auth->logout();

        return redirect()->route('login');
    }
}

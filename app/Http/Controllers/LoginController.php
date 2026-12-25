<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * BUC-0, SUC-0, KUC-0: Melakukan Login.
 *
 * Boundary: HalamanLogin (auth.login). Kontrol: Validasi Kredensial, lalu Muat Dashboard per peran.
 * Entity: User, dengan peran buyer, seller, atau kurir.
 */
class LoginController extends Controller
{
    private const ROLES = ['buyer', 'seller', 'kurir'];

    /**
     * 1. bukaAplikasi() -> 1.1 displayLoginScreen().
     */
    public function displayLoginScreen(Request $request, string $role): View|RedirectResponse
    {
        abort_unless(in_array($role, self::ROLES, true), 404);

        if ($request->user()) {
            return redirect()->route($request->user()->homeRoute());
        }

        return view('auth.login', ['role' => $role]);
    }

    /**
     * POST /login/{role} memanggil submitLogin() dengan email dan password.
     */
    public function submitLogin(Request $request, string $role): RedirectResponse
    {
        abort_unless(in_array($role, self::ROLES, true), 404);

        $kredensial = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = $this->verifikasiKredensial($request, $kredensial, $role);

        $request->session()->regenerate();

        // Dashboard dimuat oleh route tujuan sesuai peran.
        return redirect()->intended(route($user->homeRoute()));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('splash');
    }

    /**
     * verifikasiKredensial() memeriksa email, password, dan peran User.
     *
     * @param  array{email: string, password: string}  $kredensial
     */
    private function verifikasiKredensial(Request $request, array $kredensial, string $role): User
    {
        if (! Auth::attempt($kredensial)) {
            throw ValidationException::withMessages([
                'email' => 'Email atau password salah.',
            ]);
        }

        $user = $request->user();

        if ($user->role !== $role) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            throw ValidationException::withMessages([
                'email' => 'Akun ini terdaftar sebagai '.$user->role.', bukan '.$role.'.',
            ]);
        }

        return $user;
    }
}

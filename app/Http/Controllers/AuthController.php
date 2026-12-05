<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use App\Models\User;

class AuthController extends Controller
{
    /**
     * Show login form.
     */
    public function showLoginForm()
    {
        if (Auth::check()) {
            return redirect()->route('dashboard');
        }

        return view('auth.login', [
            'demoAccounts' => config('waf.show_demo_accounts')
                ? User::where('status', 'active')->orderBy('id')->get(['name', 'email', 'role'])
                : collect(),
            'roles' => config('waf.roles'),
        ]);
    }

    /**
     * Handle authentication attempt.
     */
    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $remember = $request->boolean('remember');

        // Accounts deactivated by an admin (status = inactive) cannot sign in.
        if (Auth::attempt($credentials + ['status' => 'active'], $remember)) {
            $request->session()->regenerate();

            /** @var User $user */
            $user = Auth::user();
            $user->update([
                'last_login_at' => now(),
            ]);

            return redirect()->intended(route('dashboard'))
                ->with('success', 'Selamat datang kembali, ' . $user->name);
        }

        return back()->withErrors([
            'email' => 'Email atau kata sandi yang Anda masukkan tidak valid.',
        ])->onlyInput('email');
    }

    public function showRegisterForm()
    {
        return view('auth.register');
    }

    /**
     * Pendaftaran terbuka. Peran selalu 'user' dan tidak pernah dibaca dari request.
     */
    public function register(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:150', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(8)],
            'plan' => ['nullable', Rule::in(array_keys(config('waf.plans')))],
        ], [
            'email.unique' => 'Email ini sudah terdaftar. Silakan masuk.',
            'email.lowercase' => 'Tulis email dengan huruf kecil.',
            'password.confirmed' => 'Konfirmasi kata sandi tidak sama.',
            'password.min' => 'Kata sandi minimal 8 karakter.',
        ]);

        $plan = $data['plan'] ?? 'free';
        unset($data['plan']); // paket berbayar baru aktif setelah halaman pembayaran simulasi

        $user = User::create($data + ['role' => 'user', 'status' => 'active', 'last_login_at' => now()]);

        Auth::login($user);
        $request->session()->regenerate();

        return $plan === 'free' ? redirect()->route('dashboard') : redirect()->route('plans.checkout', $plan);
    }

    /**
     * Handle user logout.
     */
    public function logout(Request $request)
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('info', 'Sesi Anda telah berakhir. Silakan login kembali.');
    }
}


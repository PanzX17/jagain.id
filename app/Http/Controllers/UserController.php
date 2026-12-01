<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UserController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('createUser', [
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:150', 'unique:users,email'],
            'password' => ['required', Password::min(8)],
            'role' => ['required', Rule::in(array_keys(config('waf.roles')))],
        ]);

        User::create($data + ['status' => 'active']);

        return redirect(route('dashboard') . '#users')->with('status', "Pengguna {$data['email']} berhasil ditambahkan.");
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate([
            'role' => ['required', Rule::in(array_keys(config('waf.roles')))],
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ]);

        // Prevent an admin from locking themselves (and possibly everyone) out.
        if ($user->is($request->user()) && ($data['role'] !== $user->role || $data['status'] !== 'active')) {
            return redirect(route('dashboard') . '#users')
                ->with('error', 'Anda tidak dapat mengubah peran atau menonaktifkan akun Anda sendiri.');
        }

        $user->update($data);

        return redirect(route('dashboard') . '#users')->with('status', "Akses {$user->email} diperbarui.");
    }
}

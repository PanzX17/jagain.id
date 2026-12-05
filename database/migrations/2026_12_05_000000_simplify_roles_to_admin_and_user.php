<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Peran lama digabung menjadi 'user' (hanya data milik sendiri).
        DB::table('users')->whereIn('role', ['analyst', 'developer', 'auditor'])->update(['role' => 'user']);
    }

    public function down(): void
    {
        // Peran asal tidak disimpan, jadi tidak dapat dipulihkan.
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Website yang dinonaktifkan otomatis karena paket diturunkan. Dipulihkan sendiri saat paket naik lagi.
        Schema::table('api_clients', function (Blueprint $table) {
            $table->boolean('plan_locked')->default(false)->after('enabled');
        });
    }

    public function down(): void
    {
        Schema::table('api_clients', function (Blueprint $table) {
            $table->dropColumn('plan_locked');
        });
    }
};

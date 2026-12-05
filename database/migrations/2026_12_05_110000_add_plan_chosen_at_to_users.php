<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // null = belum pernah memilih paket, jadi halaman paket muncul setelah masuk.
        Schema::table('users', fn (Blueprint $table) => $table->timestamp('plan_chosen_at')->nullable());
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('plan_chosen_at'));
    }
};

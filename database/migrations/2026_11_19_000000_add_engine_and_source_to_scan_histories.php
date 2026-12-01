<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('scan_histories', function (Blueprint $table) {
            // Which detector produced the verdict: 'model' (FastAPI Random Forest) or 'heuristic' (regex fallback).
            $table->string('engine', 20)->nullable()->after('action');
            // Where the scan came from: 'dashboard' or 'api' (external website).
            $table->string('source', 20)->nullable()->after('engine');
            $table->string('method', 10)->nullable()->after('endpoint');
            $table->foreignId('user_id')->nullable()->after('source')->constrained()->nullOnDelete();
            $table->index('created_at');
            $table->index('attack_type');
        });
    }

    public function down(): void
    {
        Schema::table('scan_histories', function (Blueprint $table) {
            $table->dropConstrainedForeignId('user_id');
            $table->dropIndex(['created_at']);
            $table->dropIndex(['attack_type']);
            $table->dropColumn(['engine', 'source', 'method']);
        });
    }
};

<?php

use App\Services\DatasetManager;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('datasets', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('filename', 190)->unique();   // file inside Dataset/
            $table->string('text_column', 120);
            $table->string('label_column', 120);
            $table->string('category', 80)->nullable();  // e.g. "SQL Injection" (informational)
            $table->text('description')->nullable();
            $table->boolean('enabled')->default(true);   // included in the next training run
            $table->unsignedInteger('rows')->default(0);
            $table->unsignedInteger('normal_rows')->default(0);
            $table->unsignedInteger('attack_rows')->default(0);
            $table->unsignedInteger('empty_rows')->default(0);
            $table->unsignedBigInteger('size_bytes')->default(0);
            $table->string('sha256', 64)->nullable();
            $table->json('columns')->nullable();          // CSV header, for the edit form
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('api_clients', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('domain', 190)->nullable();
            $table->string('key_prefix', 12);             // shown in the UI so keys can be told apart
            $table->string('key_hash', 64)->unique();     // sha256 of the full key; the key itself is never stored
            $table->boolean('enabled')->default(true);
            $table->timestamp('last_used_at')->nullable();
            $table->unsignedBigInteger('request_count')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('scan_histories', function (Blueprint $table) {
            $table->foreignId('api_client_id')->nullable()->after('user_id')->constrained()->nullOnDelete();
        });

        // Register the two datasets the original model was trained on, so nothing changes until the user does.
        app(DatasetManager::class)->registerExisting([
            ['file' => 'Modified_SQL_Dataset.csv', 'name' => 'SQL Injection', 'text' => 'Query', 'label' => 'Label', 'category' => 'SQL Injection'],
            ['file' => 'XSS_dataset.csv', 'name' => 'Cross-Site Scripting', 'text' => 'Sentence', 'label' => 'Label', 'category' => 'Cross-Site Scripting (XSS)'],
        ]);
    }

    public function down(): void
    {
        Schema::table('scan_histories', function (Blueprint $table) {
            $table->dropConstrainedForeignId('api_client_id');
        });
        Schema::dropIfExists('api_clients');
        Schema::dropIfExists('datasets');
    }
};

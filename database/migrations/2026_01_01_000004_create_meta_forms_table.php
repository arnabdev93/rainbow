<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('meta_forms', function (Blueprint $table) {
            $table->id();
            $table->string('meta_form_id', 100)->unique();
            $table->string('meta_page_id', 100)->nullable()->index();
            $table->string('name', 200);
            $table->string('status', 30)->default('ACTIVE');
            $table->unsignedInteger('leads_count')->default(0);
            $table->boolean('is_sync_enabled')->default(true);
            $table->foreignId('project_id')->nullable()->constrained('projects')->nullOnDelete();
            $table->foreignId('manager_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('questions')->nullable();
            $table->json('field_mapping')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('meta_forms');
    }
};

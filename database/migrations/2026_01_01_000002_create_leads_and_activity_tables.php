<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $table->string('lead_code', 30)->unique();
            $table->string('client_name', 150);
            $table->string('phone', 30)->index();
            $table->string('email', 150)->nullable();
            $table->foreignId('lead_source_id')->nullable()->constrained('lead_sources')->nullOnDelete();
            $table->string('source_name', 80)->default('Meta')->index();
            $table->decimal('budget', 15, 2)->nullable();
            $table->string('budget_text', 100)->nullable();
            $table->string('preferred_location', 150)->nullable();
            $table->string('property_type', 80)->nullable();
            $table->foreignId('project_id')->nullable()->constrained('projects')->nullOnDelete();
            $table->foreignId('manager_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('agent_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('lead_status_id')->constrained('lead_statuses');
            $table->json('tags')->nullable();
            $table->string('meta_lead_id', 100)->nullable()->unique();
            $table->string('campaign_name', 150)->nullable()->index();
            $table->string('ad_set_name', 150)->nullable();
            $table->string('ad_name', 150)->nullable();
            $table->string('form_name', 150)->nullable();
            $table->json('form_answers')->nullable();
            $table->timestamp('assigned_at')->nullable();
            $table->timestamp('first_response_at')->nullable();
            $table->boolean('is_duplicate_flagged')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('lead_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->constrained('leads')->cascadeOnDelete();
            $table->string('action_type', 50)->index();
            $table->text('old_value')->nullable();
            $table->text('new_value')->nullable();
            $table->text('note')->nullable();
            $table->foreignId('performed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('performed_by_name', 120);
            $table->string('performed_role', 40);
            $table->timestamp('created_at')->useCurrent()->index();
        });

        Schema::create('lead_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->constrained('leads')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('author_name', 120);
            $table->text('body');
            $table->timestamps();
        });

        Schema::create('call_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->constrained('leads')->cascadeOnDelete();
            $table->foreignId('agent_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('call_time')->index();
            $table->timestamp('logged_at')->useCurrent();
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->string('outcome', 30)->index(); // connected, not_answered, busy, wrong_number
            $table->text('note')->nullable();
            $table->string('provider', 30)->default('phone');
            $table->timestamps();
        });

        Schema::create('follow_ups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->constrained('leads')->cascadeOnDelete();
            $table->foreignId('agent_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('due_at')->index();
            $table->string('status', 20)->default('open')->index(); // open, done, rescheduled
            $table->text('note')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('site_visits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->constrained('leads')->cascadeOnDelete();
            $table->foreignId('project_id')->nullable()->constrained('projects')->nullOnDelete();
            $table->foreignId('agent_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('scheduled_at')->index();
            $table->string('status', 20)->default('scheduled')->index(); // scheduled, done, missed, canceled
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_visits');
        Schema::dropIfExists('follow_ups');
        Schema::dropIfExists('call_logs');
        Schema::dropIfExists('lead_notes');
        Schema::dropIfExists('lead_logs');
        Schema::dropIfExists('leads');
    }
};

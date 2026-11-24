<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('user_code', 30)->unique()->after('id');
            $table->string('phone', 30)->nullable()->unique()->after('email');
            $table->string('role', 30)->default('agent')->index()->after('phone'); // super_admin, manager, agent
            $table->foreignId('manager_id')->nullable()->after('role')->constrained('users')->nullOnDelete();
            $table->boolean('panel_access')->default(true)->after('manager_id');
            $table->json('permissions')->nullable()->after('panel_access');
            $table->string('status', 20)->default('active')->index()->after('permissions'); // active, blocked
            $table->string('avatar')->nullable()->after('status');
            $table->boolean('must_change_password')->default(false)->after('avatar');
        });

        Schema::create('lead_statuses', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('name', 50)->unique();
            $table->string('type', 20)->default('open'); // open, won, lost
            $table->string('color', 30)->default('#206bc4');
            $table->string('dashboard_card', 30)->nullable(); // new_leads, contacted, follow_up, site_visit, booked
            $table->string('capi_event', 50)->nullable(); // Lead, Qualified Lead, Site Visit, Booked
            $table->unsignedInteger('sort_order')->default(0);
            $table->string('description', 200)->nullable();
            $table->boolean('is_default')->default(false);
            $table->boolean('is_system')->default(false);
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('lead_sources', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80)->unique();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->boolean('auto_assign_enabled')->default(false);
            $table->timestamps();
        });

        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120)->unique();
            $table->string('location', 150)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('crm_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 100)->unique();
            $table->longText('value')->nullable();
            $table->string('group', 50)->default('general')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_settings');
        Schema::dropIfExists('projects');
        Schema::dropIfExists('lead_sources');
        Schema::dropIfExists('lead_statuses');

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('manager_id');
            $table->dropColumn([
                'user_code', 'phone', 'role', 'panel_access',
                'permissions', 'status', 'avatar', 'must_change_password',
            ]);
        });
    }
};

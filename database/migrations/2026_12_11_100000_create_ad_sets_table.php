<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ad_sets', function (Blueprint $table) {
            $table->id();
            $table->string('meta_adset_id', 100)->nullable()->unique();
            $table->string('name', 200)->index();
            $table->string('meta_campaign_id', 100)->nullable();
            $table->string('campaign_name', 200)->nullable();
            $table->string('ad_account_id', 100)->nullable();
            $table->string('status', 30)->default('ACTIVE');          // Meta effective_status (or ACTIVE/PAUSED for manual)
            $table->string('source', 20)->default('manual');          // meta | manual | auto
            $table->foreignId('manager_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('project_id')->nullable()->constrained('projects')->nullOnDelete();
            $table->boolean('is_auto_assign_enabled')->default(true);
            $table->text('notes')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();
        });

        Schema::table('leads', function (Blueprint $table) {
            $table->foreignId('ad_set_id')->nullable()->after('ad_set_name')->constrained('ad_sets')->nullOnDelete();
            $table->string('meta_adset_id', 100)->nullable()->after('ad_set_id')->index();
        });

        // Backfill: turn the ad set names already stored on existing leads into AdSet rows and link the leads.
        $names = DB::table('leads')
            ->whereNotNull('ad_set_name')
            ->where('ad_set_name', '!=', '')
            ->distinct()
            ->pluck('ad_set_name');

        foreach ($names as $name) {
            $campaign = DB::table('leads')->where('ad_set_name', $name)->whereNotNull('campaign_name')->value('campaign_name');

            $id = DB::table('ad_sets')->insertGetId([
                'name' => $name,
                'campaign_name' => $campaign,
                'status' => 'ACTIVE',
                'source' => 'auto',
                'is_auto_assign_enabled' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('leads')->where('ad_set_name', $name)->update(['ad_set_id' => $id]);
        }
    }

    public function down(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->dropConstrainedForeignId('ad_set_id');
            $table->dropColumn('meta_adset_id');
        });

        Schema::dropIfExists('ad_sets');
    }
};

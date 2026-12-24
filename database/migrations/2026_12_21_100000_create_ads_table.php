<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ads', function (Blueprint $table) {
            $table->id();
            $table->string('meta_ad_id', 100)->nullable()->unique();
            $table->string('name', 200)->index();
            $table->foreignId('ad_set_id')->nullable()->constrained('ad_sets')->nullOnDelete();
            $table->string('meta_adset_id', 100)->nullable();
            $table->string('meta_campaign_id', 100)->nullable();
            $table->string('campaign_name', 200)->nullable();
            $table->string('ad_account_id', 100)->nullable();
            $table->string('status', 30)->default('ACTIVE');          // Meta effective_status (or ACTIVE/PAUSED/ARCHIVED for manual)
            $table->string('source', 20)->default('manual');          // meta | manual | auto
            $table->foreignId('manager_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('agent_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('project_id')->nullable()->constrained('projects')->nullOnDelete();
            $table->boolean('is_auto_assign_enabled')->default(true);
            $table->text('notes')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();
        });

        Schema::table('leads', function (Blueprint $table) {
            $table->foreignId('ad_id')->nullable()->after('ad_name')->constrained('ads')->nullOnDelete();
            $table->string('meta_ad_id', 100)->nullable()->after('ad_id')->index();
        });

        // Backfill: turn the ad names already stored on existing leads into Ad rows and link the leads.
        $names = DB::table('leads')
            ->whereNotNull('ad_name')
            ->where('ad_name', '!=', '')
            ->distinct()
            ->pluck('ad_name');

        foreach ($names as $name) {
            $sample = DB::table('leads')->where('ad_name', $name)->orderByDesc('id')->first(['campaign_name', 'ad_set_id']);

            $id = DB::table('ads')->insertGetId([
                'name' => $name,
                'ad_set_id' => $sample->ad_set_id ?? null,
                'campaign_name' => $sample->campaign_name ?? null,
                'status' => 'ACTIVE',
                'source' => 'auto',
                'is_auto_assign_enabled' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('leads')->where('ad_name', $name)->update(['ad_id' => $id]);
        }
    }

    public function down(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->dropConstrainedForeignId('ad_id');
            $table->dropColumn('meta_ad_id');
        });

        Schema::dropIfExists('ads');
    }
};

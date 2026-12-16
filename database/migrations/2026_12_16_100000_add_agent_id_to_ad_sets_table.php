<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ad_sets', function (Blueprint $table) {
            $table->foreignId('agent_id')->nullable()->after('manager_id')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('ad_sets', function (Blueprint $table) {
            $table->dropConstrainedForeignId('agent_id');
        });
    }
};

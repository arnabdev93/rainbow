<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Which import produced the data: 'lead' (Lead Import) or 'my_data' (My Data import)
        Schema::table('import_jobs', function (Blueprint $table) {
            $table->string('record_type', 20)->default('lead')->index();
        });

        Schema::table('leads', function (Blueprint $table) {
            // 'lead' = normal lead (Meta, manual, lead import), 'my_data' = third-party record
            $table->string('record_type', 20)->default('lead')->index();
            // The import that created this row (plain indexed column, no foreign key)
            $table->unsignedBigInteger('import_job_id')->nullable()->index();
            // Duplicate-phone lookups are always filtered by type
            $table->index(['record_type', 'phone'], 'leads_record_type_phone_index');
        });
    }

    public function down(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->dropIndex('leads_record_type_phone_index');
            $table->dropColumn(['record_type', 'import_job_id']);
        });

        Schema::table('import_jobs', function (Blueprint $table) {
            $table->dropColumn('record_type');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('lead_interest_forms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->unique()->constrained();
            $table->foreignId('agent_id')->constrained('users');
            $table->string('purpose', 30);
            $table->string('property_type', 30);
            $table->string('bedroom_type', 30);
            $table->string('budget', 50);
            $table->string('timeline', 30);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('lead_interest_forms');
    }
};

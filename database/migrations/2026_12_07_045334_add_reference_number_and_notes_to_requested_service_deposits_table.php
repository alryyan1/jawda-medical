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
        Schema::table('requested_service_deposits', function (Blueprint $table) {
            $table->string('reference_number')->nullable()->after('payment_method_id');
            $table->text('notes')->nullable()->after('reference_number');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('requested_service_deposits', function (Blueprint $table) {
            $table->dropColumn(['reference_number', 'notes']);
        });
    }
};

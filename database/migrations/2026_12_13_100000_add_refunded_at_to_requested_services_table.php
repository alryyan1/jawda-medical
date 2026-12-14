<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('requested_services', function (Blueprint $table) {
            $table->timestamp('refunded_at')->nullable()->after('is_paid');
        });
    }

    public function down(): void
    {
        Schema::table('requested_services', function (Blueprint $table) {
            $table->dropColumn('refunded_at');
        });
    }
};

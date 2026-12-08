<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The sender's phone (optional), so an admin can check a stable's correction with them first. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('content_reports', 'phone')) {
            return;
        }

        Schema::table('content_reports', function (Blueprint $table) {
            $table->string('phone', 30)->nullable()->after('details');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('content_reports', 'phone')) {
            Schema::table('content_reports', fn (Blueprint $table) => $table->dropColumn('phone'));
        }
    }
};

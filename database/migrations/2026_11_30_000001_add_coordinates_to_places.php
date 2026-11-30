<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// The directory places' map pins (read from `map_link`; `php artisan places:locate` fills existing ones).
return new class extends Migration
{
    private const TABLES = ['stables', 'clinics', 'centers', 'shops'];

    public function up(): void
    {
        // every table exists in production; tests build only the ones they use
        foreach (array_filter(self::TABLES, fn (string $table) => Schema::hasTable($table)) as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->decimal('latitude', 10, 7)->nullable()->after('map_link');
                $table->decimal('longitude', 10, 7)->nullable()->after('latitude');
            });
        }
    }

    public function down(): void
    {
        foreach (array_filter(self::TABLES, fn (string $table) => Schema::hasTable($table)) as $table) {
            Schema::table($table, fn (Blueprint $table) => $table->dropColumn(['latitude', 'longitude']));
        }
    }
};

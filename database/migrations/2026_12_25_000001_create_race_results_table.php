<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The official finishing places of the races in prediction forms, one row per race whatever the number
 * of forms using it. Points are worked out from here, never stored, so a corrected result corrects them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('race_results', function (Blueprint $table) {
            $table->id();
            // the racing source's race id (racing/results/{race})
            $table->unsignedBigInteger('race_id')->unique();
            $table->date('race_date');
            // the source's horse id => finishing place
            $table->json('places');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('race_results');
    }
};

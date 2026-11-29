<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A campaign's riding rules for the player (admin → Games → the campaign → Race and rules): whip strikes
 * per race, seconds between strikes, the whip only in the last metres, and one horse type for everyone.
 * Null = the game's own rule (5 strikes, 1.1 s apart, anywhere; the player picks the type).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('game_campaigns', function (Blueprint $table) {
            $table->unsignedTinyInteger('whip_strikes')->nullable()->after('difficulty');
            $table->decimal('whip_gap', 3, 1)->nullable()->after('whip_strikes');
            $table->unsignedSmallInteger('whip_from_metres')->nullable()->after('whip_gap');
            $table->string('horse_style', 20)->nullable()->after('whip_from_metres');
        });
    }

    public function down(): void
    {
        Schema::table('game_campaigns', function (Blueprint $table) {
            $table->dropColumn(['whip_strikes', 'whip_gap', 'whip_from_metres', 'horse_style']);
        });
    }
};

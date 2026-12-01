<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * How a campaign reaches people: push and/or WhatsApp, SMS, email (null = push only, like every
 * campaign before this and the automatic ones). PushCampaign::DELIVERY_CHANNELS.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('push_campaigns', function (Blueprint $table) {
            $table->json('delivery_channels')->nullable()->after('channel');
        });
    }

    public function down(): void
    {
        Schema::table('push_campaigns', function (Blueprint $table) {
            $table->dropColumn('delivery_channels');
        });
    }
};

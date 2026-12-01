<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * When a new channel video was sent to the WhatsApp groups (App\Services\YouTube\GroupVideoSender):
 * once it shows on the website, which can be long after it was found.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('youtube_channel_videos', function (Blueprint $table) {
            $table->timestamp('group_sent_at')->nullable()->after('notified_at');
        });

        // videos found before this are done with: never send the groups a backlog
        DB::table('youtube_channel_videos')->update(['group_sent_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('youtube_channel_videos', function (Blueprint $table) {
            $table->dropColumn('group_sent_at');
        });
    }
};

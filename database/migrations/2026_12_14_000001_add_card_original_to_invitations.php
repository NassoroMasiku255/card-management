<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invitations', function (Blueprint $table) {
            $table->string('card_original_path')->nullable()->after('card_image_path');
            $table->string('card_stamped_type', 16)->nullable()->after('card_original_path');
        });
    }

    public function down(): void
    {
        Schema::table('invitations', function (Blueprint $table) {
            $table->dropColumn(['card_original_path', 'card_stamped_type']);
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->string('single_card_template_path')->nullable()->after('cover_image');
            $table->string('double_card_template_path')->nullable()->after('single_card_template_path');
            $table->boolean('stamp_guest_name')->default(false)->after('double_card_template_path');
        });

        Schema::table('invitations', function (Blueprint $table) {
            $table->boolean('stamp_guest_name')->nullable()->after('card_type_override');
            $table->boolean('card_stamped_with_name')->nullable()->after('card_stamped_type');
            $table->string('card_stamped_source')->nullable()->after('card_stamped_with_name');
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn([
                'single_card_template_path',
                'double_card_template_path',
                'stamp_guest_name',
            ]);
        });

        Schema::table('invitations', function (Blueprint $table) {
            $table->dropColumn([
                'stamp_guest_name',
                'card_stamped_with_name',
                'card_stamped_source',
            ]);
        });
    }
};

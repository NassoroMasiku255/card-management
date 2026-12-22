<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->string('card_template_path')->nullable()->after('cover_image');
        });

        DB::table('events')
            ->whereNull('card_template_path')
            ->where(function ($query) {
                $query->whereNotNull('single_card_template_path')
                    ->orWhereNotNull('double_card_template_path');
            })
            ->update([
                'card_template_path' => DB::raw('COALESCE(single_card_template_path, double_card_template_path)'),
            ]);

        Schema::table('guests', function (Blueprint $table) {
            $table->boolean('invitation_eligible_override')->default(false)->after('paid_amount');
        });
    }

    public function down(): void
    {
        Schema::table('guests', function (Blueprint $table) {
            $table->dropColumn('invitation_eligible_override');
        });

        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn('card_template_path');
        });
    }
};

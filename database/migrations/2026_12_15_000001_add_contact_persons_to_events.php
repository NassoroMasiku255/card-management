<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->string('contact_1_name')->nullable();
            $table->string('contact_1_phone', 30)->nullable();
            $table->string('contact_2_name')->nullable();
            $table->string('contact_2_phone', 30)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn(['contact_1_name', 'contact_1_phone', 'contact_2_name', 'contact_2_phone']);
        });
    }
};

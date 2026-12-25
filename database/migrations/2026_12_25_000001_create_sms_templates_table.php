<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sms_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('label');
            $table->string('message_type', 32)->default('custom');
            $table->text('body');
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['message_type', 'is_active']);
        });

        Schema::table('sms_messages', function (Blueprint $table) {
            $table->foreignId('sms_template_id')->nullable()->after('invitation_id')->constrained('sms_templates')->nullOnDelete();
            $table->string('template_name')->nullable()->after('sms_template_id');
        });

        $now = now();

        DB::table('sms_templates')->insert([
            [
                'name' => 'default_reminder',
                'label' => 'Payment Reminder (Default)',
                'message_type' => 'reminder',
                'body' => "Habari {guest_name}, tunakushukuru kwa ahadi yako ya TZS {amount} kwa ajili ya {event_name}.\nTunakukumbusha kwa upole kutuma mchango wako kabla ya tarehe {event_date}.{payment_section}Mungu akubariki sana.",
                'is_default' => true,
                'is_active' => true,
                'created_by' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'default_invitation',
                'label' => 'Event Invitation (Default)',
                'message_type' => 'invitation',
                'body' => 'Ndugu/Rafiki {guest_name}, Salamu nyingi kutoka kwetu! Kwa neema ya Mungu, tunakualika katika {event_name} tarehe {event_date}, {location}, saa {event_time}. Tunakualika kwa upendo kuungana nasi katika siku hii maalum. Uwepo wako utaongeza furaha yetu. Namba ya mualika: {guest_id}. Ona muliko wako: {invitation_link}',
                'is_default' => true,
                'is_active' => true,
                'created_by' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'default_event_thank_you',
                'label' => 'Post-Event Thank You (Default)',
                'message_type' => 'event_thank_you',
                'body' => "ASANTE KWA KUWA SEHEMU YA TUKIO LETU MAALUM!\n\nMpendwa {guest_name},\n\nKwa niaba ya timu ya {event_name}, tunapenda kukushukuru kwa dhati kwa kuwa sehemu ya tukio hili maalum. Uwepo wako, msaada, na ushiriki wako umefanya tukio hili kuwa la kukumbukwa, na tunakuthamini sana.\n\nTunatumaini ulifurahia na kujenga kumbukumbu nzuri. Iwapo wewe, familia yako, au marafiki zako mtahitaji huduma zetu siku zijazo, tutafurahi kuwasaidia.\n\nWasiliana Nasi:\n+255750960863\n+255679038385",
                'is_default' => true,
                'is_active' => true,
                'created_by' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);
    }

    public function down(): void
    {
        Schema::table('sms_messages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('sms_template_id');
            $table->dropColumn('template_name');
        });

        Schema::dropIfExists('sms_templates');
    }
};

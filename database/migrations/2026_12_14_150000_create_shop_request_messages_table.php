<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Aracı mail: misafir ile satıcı TripSpoiler'ın adresi üzerinden yazışır, gerçek adresleri birbirine görünmez.
 * Her iletilen mesajın metni şifreli saklanır (panelde yazışma geçmişi); ek dosyaların yalnızca adı ve boyutu
 * tutulur, dosyanın kendisi saklanmaz. Talep silinince (12 ay) mesajları da silinir.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shop_request_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_request_id')->constrained()->cascadeOnDelete();
            $table->string('direction', 10);            // guest (misafir → satıcı), seller (satıcı → misafir)
            $table->longText('body');                   // şifreli
            $table->text('attachments')->nullable();    // şifreli JSON: [{name, size}]
            $table->boolean('forwarded')->default(true);
            $table->timestamps();
        });

        Schema::table('shop_requests', function (Blueprint $table) {
            $table->timestamp('seller_notified_at')->nullable()->after('seller_replied_at'); // talep satıcıya iletildi
            $table->timestamp('last_message_at')->nullable()->after('seller_notified_at');
        });
    }

    public function down(): void
    {
        Schema::table('shop_requests', fn (Blueprint $table) => $table->dropColumn(['seller_notified_at', 'last_message_at']));
        Schema::dropIfExists('shop_request_messages');
    }
};

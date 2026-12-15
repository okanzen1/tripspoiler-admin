<?php

namespace Tests\Feature;

use App\Mail\ShopRelayMail;
use App\Models\ShopProduct;
use App\Models\ShopRequest;
use App\Models\ShopSeller;
use App\Models\User;
use App\Services\Mailbox\Mailbox;
use App\Services\Shop\ShopRelay;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Fakes\FakeMailbox;
use Tests\TestCase;

class ShopRelayTest extends TestCase
{
    use RefreshDatabase;

    private FakeMailbox $mailbox;
    private ShopRequest $item;

    protected function setUp(): void
    {
        parent::setUp();

        config(['mailbox.username' => 'info@tripspoiler.com', 'mailbox.password' => 'secret']);
        Mail::fake();
        $this->mailbox = new FakeMailbox();
        $this->app->instance(Mailbox::class, $this->mailbox);
        User::factory()->admin()->create();

        $seller = ShopSeller::create(['name' => 'Atelier Nur', 'contact_email' => 'orders@atelier.test', 'active' => true]);
        $product = ShopProduct::create(['shop_seller_id' => $seller->id, 'name' => ['en' => 'Silk Dress'], 'slug' => 'silk-dress']);
        $this->item = ShopRequest::create([
            'shop_product_id' => $product->id, 'shop_seller_id' => $seller->id, 'product_name' => 'Silk Dress',
            'name' => 'Ayşe Yılmaz', 'email' => 'ayse@guest.test', 'phone' => '+49 151 999',
            'details' => ['country' => 'Germany', 'quantity' => 1, 'measurements' => '170 cm', 'message' => 'Ready in March?'],
            'locale' => 'de', 'status' => 'new', 'consented_at' => now(),
        ]);
    }

    private function relay(): ShopRelay
    {
        return app(ShopRelay::class);
    }

    public function test_new_request_goes_to_seller_without_guest_contact_and_only_once(): void
    {
        $this->assertSame(1, $this->relay()->notifyNew());
        $this->assertSame(0, $this->relay()->notifyNew());

        Mail::assertSent(ShopRelayMail::class, function (ShopRelayMail $mail) {
            if ($mail->toAddress !== 'orders@atelier.test') {
                return false;
            }
            $this->assertStringContainsString('[' . $this->item->reference . ']', $mail->subjectLine);
            $this->assertStringContainsString('Ready in March?', $mail->bodyText);
            $this->assertStringContainsString('170 cm', $mail->bodyText);
            $this->assertStringNotContainsString('ayse@guest.test', $mail->bodyText);
            $this->assertStringNotContainsString('999', $mail->bodyText);

            return true;
        });
        // bize kopya: köşeli parantezsiz konu (aracı sistem işlemez)
        Mail::assertSent(ShopRelayMail::class, fn (ShopRelayMail $mail) => $mail->toAddress === 'info@tripspoiler.com' && !str_contains($mail->subjectLine, '['));
        Mail::assertSentCount(2);
        $this->assertNotNull($this->item->fresh()->seller_notified_at);
    }

    public function test_seller_reply_is_forwarded_to_guest_in_her_language_and_removed_from_inbox(): void
    {
        $this->mailbox->add('INBOX', 7, [
            'from' => ['name' => 'Nur', 'email' => 'Orders@Atelier.test'],
            'subject' => 'Re: [' . $this->item->reference . '] New request: Silk Dress / Yeni talep',
            'text' => "Yes, ready by March 10.\n\nOn Mon, 14 Dec 2026 TripSpoiler <info@tripspoiler.com> wrote:\n> Hello Atelier Nur,\n> Guest: Ayşe",
        ]);

        $this->assertSame(['forwarded' => 1, 'skipped' => 0], $this->relay()->processInbox());

        Mail::assertSent(ShopRelayMail::class, function (ShopRelayMail $mail) {
            $this->assertSame('ayse@guest.test', $mail->toAddress);
            $this->assertSame('Atelier Nur via TripSpoiler', $mail->fromName);
            $this->assertStringContainsString('[' . $this->item->reference . ']', $mail->subjectLine);
            $this->assertStringContainsString('hat auf Ihre Anfrage', $mail->bodyText); // misafirin dili (de)
            $this->assertStringContainsString('Yes, ready by March 10.', $mail->bodyText);
            $this->assertStringNotContainsString('orders@atelier.test', mb_strtolower($mail->bodyText));
            $this->assertStringNotContainsString('Guest: Ayşe', $mail->bodyText); // alıntı atıldı

            return true;
        });
        $this->assertArrayNotHasKey(7, $this->mailbox->messages['INBOX']);
        $item = $this->item->fresh();
        $this->assertSame('replied', $item->status);
        $this->assertNotNull($item->seller_replied_at);
        $this->assertSame('Yes, ready by March 10.', $item->messages->first()->body);
        $this->assertStringNotContainsString('March', (string) DB::table('shop_request_messages')->value('body'));
    }

    public function test_guest_reply_is_forwarded_to_seller_with_her_address_hidden(): void
    {
        $this->item->update(['status' => 'replied']);
        $this->mailbox->add('INBOX', 8, [
            'from' => ['name' => 'Ayşe', 'email' => 'ayse@guest.test'],
            'subject' => 'AW: [' . $this->item->reference . '] Atelier Nur: Silk Dress',
            'text' => "Great, here are my measurements.\nAyşe — ayse@guest.test",
        ]);

        $this->relay()->processInbox();

        Mail::assertSent(ShopRelayMail::class, function (ShopRelayMail $mail) {
            $this->assertSame('orders@atelier.test', $mail->toAddress);
            $this->assertSame('Ayşe via TripSpoiler', $mail->fromName);
            $this->assertStringContainsString('Great, here are my measurements.', $mail->bodyText);
            $this->assertStringNotContainsString('ayse@guest.test', $mail->bodyText);

            return true;
        });
        $this->assertSame('talking', $this->item->fresh()->status);
    }

    public function test_unknown_sender_and_mail_without_reference_are_left_alone(): void
    {
        $this->mailbox->add('INBOX', 9, ['from' => ['name' => 'X', 'email' => 'stranger@else.test'], 'subject' => 'Re: [' . $this->item->reference . '] hi']);
        $this->mailbox->add('INBOX', 10, ['from' => ['name' => 'Partner', 'email' => 'partner@gyg.test'], 'subject' => 'Your monthly report']);
        $this->mailbox->add('INBOX', 11, ['from' => ['name' => 'Us', 'email' => 'info@tripspoiler.com'], 'subject' => '[' . $this->item->reference . '] Silk Dress']);

        $this->assertSame(['forwarded' => 0, 'skipped' => 2], $this->relay()->processInbox());
        $this->assertSame(['forwarded' => 0, 'skipped' => 0], $this->relay()->processInbox()); // bir kez

        Mail::assertNothingSent();
        $this->assertSame([9, 10, 11], array_keys($this->mailbox->messages['INBOX']));
        $this->assertSame(1, DB::table('notifications')->count()); // eşleşmeyen için tek bildirim
    }

    public function test_command_does_nothing_without_mailbox_settings(): void
    {
        config(['mailbox.password' => null]);
        $this->artisan('shop:relay')->assertSuccessful();
        Mail::assertNothingSent();
        $this->assertNull($this->item->fresh()->seller_notified_at);
    }

    public function test_quoted_history_is_cut_from_replies(): void
    {
        $this->assertSame('Danke!', ShopRelay::cleanBody("Danke!\n\nAm 14.12.2026 schrieb TripSpoiler <info@tripspoiler.com>:\n> alt", null));
        $this->assertSame('Tamam', ShopRelay::cleanBody("Tamam\n\n14 Ara 2026 Pzt tarihinde TripSpoiler şunu yazdı:\n> eski", null));
        $this->assertSame("Hello\nthere", ShopRelay::cleanBody(null, '<p>Hello</p><div>there</div><blockquote>x</blockquote>From: a@b.test'));
    }
}

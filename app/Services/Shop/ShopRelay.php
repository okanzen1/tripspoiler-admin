<?php

namespace App\Services\Shop;

use App\Mail\ShopRelayMail;
use App\Models\ShopRequest;
use App\Models\ShopRequestMessage;
use App\Services\Mailbox\Mailbox;
use App\Support\Notify;
use App\Support\Privacy;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Mağaza aracı maili (GetYourGuide gibi): misafir ile satıcı kurum adresi (info@) üzerinden yazışır, ikisi de
 * birbirinin gerçek e-postasını görmez.
 *
 * 1) Yeni talep → satıcıya (İngilizce + Türkçe; misafirin e-postası / telefonu yok) ve bize kopya (konusu köşeli
 *    parantezsiz, sistem onu işlemez). Misafire onay maili site gönderir (kendi dilinde).
 * 2) Gelen kutusunda konusunda "[MG-12345]" olan e-postalar: gönderen misafirse satıcıya, satıcıysa misafire iletilir;
 *    metin panelde şifreli saklanır, e-posta kutudan silinir. Gönderen ikisi de değilse dokunulmaz, bir kez bildirilir.
 *    Konusunda talep numarası olmayan e-postalara hiç dokunulmaz.
 * Gönderilen kopyalar "Gönderilenler"e eklenmez (alıcı adresleri orada açıkta kalmasın).
 */
class ShopRelay
{
    private const SKIPPED = 'shop-relay:skipped';

    public function __construct(private Mailbox $mailbox) {}

    public static function enabled(): bool
    {
        return filled(config('mailbox.username')) && filled(config('mailbox.password'));
    }

    /** @return array{notified: int, forwarded: int, skipped: int} */
    public function run(): array
    {
        return ['notified' => $this->notifyNew(), ...$this->processInbox()];
    }

    /** Henüz satıcıya iletilmemiş talepler (son 7 gün) */
    public function notifyNew(): int
    {
        $count = 0;
        $items = ShopRequest::whereNull('seller_notified_at')->where('created_at', '>=', now()->subDays(7))
            ->with('seller')->orderBy('id')->limit(20)->get();

        foreach ($items as $item) {
            try {
                if ($item->seller && filled($item->seller->contact_email)) {
                    $this->send(new ShopRelayMail(
                        $item->seller->contact_email,
                        'TripSpoiler',
                        "[{$item->reference}] New request: {$item->product_name} / Yeni talep",
                        $this->sellerNewRequestText($item),
                    ));
                }
                // satıcıya gitti: bir daha gönderilmesin (kopya gönderilemese bile)
                $item->forceFill(['seller_notified_at' => now()])->save();
                $count++;
                // bize kopya: konuda köşeli parantez yok, aracı sistem bunu işlemez
                rescue(fn () => $this->send(new ShopRelayMail(
                    (string) config('mailbox.username'),
                    'TripSpoiler Mağaza',
                    "Mağaza talebi {$item->reference} (kopya): {$item->product_name}",
                    $this->adminCopyText($item),
                )));
            } catch (Throwable $e) {
                Log::warning('Mağaza talebi satıcıya iletilemedi.', ['id' => $item->id, 'error' => $e->getMessage()]);
            }
        }

        return $count;
    }

    /** @return array{forwarded: int, skipped: int} */
    public function processInbox(): array
    {
        $forwarded = 0;
        $skippedNow = 0;
        $skipped = (array) Cache::get(self::SKIPPED, []);

        foreach ($this->mailbox->searchSubject('INBOX', (string) config('shop.subject_marker')) as $uid) {
            if (in_array($uid, $skipped, true)) {
                continue;
            }
            try {
                $result = $this->handle($uid);
            } catch (Throwable $e) {
                Log::warning('Mağaza aracı maili işlenemedi.', ['uid' => $uid, 'error' => $e->getMessage()]);
                $result = null; // bir sonraki turda yeniden denenir
            }
            if ($result === true) {
                $forwarded++;
            } elseif ($result === false) {
                $skipped[] = $uid;
                $skippedNow++;
            }
        }

        Cache::forever(self::SKIPPED, array_slice($skipped, -1000));

        return ['forwarded' => $forwarded, 'skipped' => $skippedNow];
    }

    /** true = iletildi, false = bizim değil / eşleşmedi (dokunulmaz), null = hata (yeniden denenir) */
    private function handle(int $uid): ?bool
    {
        $mail = $this->mailbox->message('INBOX', $uid);
        if (!$mail) {
            return false;
        }

        $from = mb_strtolower((string) ($mail['from']['email'] ?? ''));
        $relay = mb_strtolower((string) config('mailbox.username'));
        if ($from === '' || $from === $relay) {
            return false; // kendi gönderdiğimiz (geri dönen) e-posta
        }

        $reference = preg_match('/\[(MG-\d{5})\]/i', (string) $mail['subject'], $m) ? strtoupper($m[1]) : null;
        $item = $reference ? ShopRequest::with('seller')->where('reference', $reference)->first() : null;

        $direction = match (true) {
            $item === null => null,
            Privacy::hash($from) === $item->email_hash => 'guest',
            $item->seller && mb_strtolower((string) $item->seller->contact_email) === $from => 'seller',
            default => null,
        };

        if ($direction === null) {
            // talep numarası var ama gönderen ne misafir ne satıcı: dokunma, bir kez haber ver
            Notify::admins('shop', __('Eşleşmeyen mağaza e-postası'), Str::limit((string) $mail['subject'], 120) . ' — ' . __('E-posta sayfasında duruyor; iletilmedi.'), route('mailbox.index'));

            return false;
        }

        $body = self::cleanBody($mail['text'] ?? null, $mail['html'] ?? null);
        // misafirin kendi adresi (imza vb.) satıcıya gitmesin
        if ($direction === 'guest') {
            $body = str_ireplace($item->email, '[e-mail hidden by TripSpoiler]', $body);
        }
        [$files, $names, $tooBig] = $this->attachments($uid, (array) ($mail['attachments'] ?? []));

        $sellerName = $item->seller?->name ?? 'Seller';
        if ($direction === 'seller') {
            $notes = config('shop.guest_notes.' . $item->locale) ?? config('shop.guest_notes.en');
            $replace = fn (string $text) => strtr($text, [':seller' => $sellerName, ':ref' => $item->reference, ':product' => $item->product_name]);
            $text = $replace($notes['header']) . "\n\n" . ($body !== '' ? $body : '…') . ($tooBig ? "\n\n(" . $tooBig . ')' : '') . "\n\n—\n" . $replace($notes['footer']);
            $this->send(new ShopRelayMail($item->email, "{$sellerName} via TripSpoiler", "[{$item->reference}] {$sellerName}: {$item->product_name}", $text, $files));
        } else {
            if (!$item->seller || blank($item->seller->contact_email)) {
                Notify::admins('shop', __('Satıcının e-postası yok: :ref', ['ref' => $item->reference]), __('Misafirin mesajı iletilemedi; E-posta sayfasında duruyor.'), route('shop-requests.show', $item));

                return false;
            }
            $text = "Message from {$item->name} about {$item->product_name} ({$item->reference}):\n"
                . "{$item->name} adlı misafirden mesaj:\n\n" . ($body !== '' ? $body : '…') . ($tooBig ? "\n\n(" . $tooBig . ')' : '')
                . "\n\n—\n" . self::sellerHint($item->reference);
            $this->send(new ShopRelayMail($item->seller->contact_email, "{$item->firstName()} via TripSpoiler", "[{$item->reference}] Re: {$item->product_name}", $text, $files));
        }

        ShopRequestMessage::create(['shop_request_id' => $item->id, 'direction' => $direction, 'body' => $body, 'attachments' => $names ?: null]);

        $status = match (true) {
            $direction === 'seller' && $item->status === 'new' => 'replied',
            $item->status === 'new' => 'new', // misafir ek bilgi yazdı, satıcı henüz cevap vermedi
            default => 'talking',
        };
        $item->forceFill([
            'status' => $status,
            'seller_replied_at' => $direction === 'seller' ? ($item->seller_replied_at ?? now()) : $item->seller_replied_at,
            'last_message_at' => now(),
        ])->save();

        Notify::everyone('shop', $direction === 'seller'
            ? __('Satıcı cevap verdi: :ref', ['ref' => $item->reference])
            : __('Misafir yazdı: :ref', ['ref' => $item->reference]), $item->product_name, route('shop-requests.show', $item));

        // iletildi: e-posta kutudan kalkar (metni panelde şifreli)
        $this->mailbox->delete('INBOX', [$uid]);

        return true;
    }

    /**
     * @param  list<array{index: int, name: string, mime: string, size: int, inline: bool}>  $list
     * @return array{0: list<array{name: string, mime: string, content: string}>, 1: list<array{name: string, size: int}>, 2: ?string}
     */
    private function attachments(int $uid, array $list): array
    {
        $files = [];
        $names = [];
        $total = 0;
        $tooBig = null;
        foreach ($list as $attachment) {
            if (!empty($attachment['inline'])) {
                continue; // imza logoları vb.
            }
            if ($total + (int) $attachment['size'] > (int) config('shop.attachments_max_bytes')) {
                $tooBig = 'Some attachments were too large to forward / Bazı ekler çok büyük olduğu için iletilemedi';
                continue;
            }
            $file = $this->mailbox->attachment('INBOX', $uid, (int) $attachment['index']);
            if ($file) {
                $files[] = $file;
                $names[] = ['name' => $file['name'], 'size' => strlen($file['content'])];
                $total += strlen($file['content']);
            }
        }

        return [$files, $names, $tooBig];
    }

    /**
     * E-postanın yeni yazılan kısmı: alıntılanan eski yazışma ("On … wrote:", "> …", "Gönderen:" …) atılır,
     * HTML düz metne çevrilir.
     */
    public static function cleanBody(?string $text, ?string $html): string
    {
        if (blank($text)) {
            // alıntılanan eski yazışma (blockquote, Gmail / Outlook alıntı kutusu) metne girmesin
            $html = preg_replace(['~<blockquote\b.*?</blockquote>~is', '~<div[^>]+(gmail_quote|divRplyFwdMsg|OutlookMessageHeader)[^>]*>.*$~is', '~<(style|script|head)\b.*?</\1>~is'], '', (string) $html);
        }
        $body = filled($text) ? (string) $text : html_entity_decode(strip_tags(preg_replace('~<(br|/p|/div|/li|/tr|/h[1-6])\b[^>]*>~i', "\n", (string) $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $lines = preg_split('/\R/u', str_replace("\u{00A0}", ' ', $body));

        $kept = [];
        foreach ($lines as $line) {
            if (preg_match('/^\s*(On\s.+wrote:|Le\s.+a écrit\s?:|Am\s.+schrieb.*:|El\s.+escribió:|Il giorno\s.+ha scritto:|Em\s.+escreveu:|.+tarihinde.+yazdı:|-{2,}\s*(Original Message|Orijinal ileti|Forwarded message)|_{8,}|(From|Gönderen|Von|De|Da)\s?:\s.+@)/iu', $line)) {
                break;
            }
            if (str_starts_with(ltrim($line), '>')) {
                continue;
            }
            $kept[] = rtrim($line);
        }

        return Str::limit(trim(preg_replace("/\n{3,}/", "\n\n", implode("\n", $kept))), 20000, '…');
    }

    private function sellerNewRequestText(ShopRequest $item): string
    {
        $d = (array) $item->details;
        $rows = collect(['country' => 'Country / Ülke', 'quantity' => 'Quantity / Adet', 'size' => 'Size / Beden', 'color' => 'Colour / Renk', 'measurements' => 'Measurements / Ölçüler'])
            ->filter(fn ($label, $key) => filled($d[$key] ?? null))
            ->map(fn ($label, $key) => "{$label}: {$d[$key]}")->implode("\n");

        return "Hello {$item->seller?->name},\n"
            . "Merhaba {$item->seller?->name},\n\n"
            . "You have a new request through TripSpoiler.\n"
            . "TripSpoiler üzerinden yeni bir talebiniz var.\n\n"
            . "Product / Ürün: {$item->product_name}\n"
            . "Request number / Talep no: {$item->reference}\n"
            . "Guest / Misafir: {$item->name}\n"
            . ($rows !== '' ? $rows . "\n" : '')
            . (filled($d['message'] ?? null) ? "\nMessage / Mesaj:\n{$d['message']}\n" : '')
            . "\n—\n" . self::sellerHint($item->reference);
    }

    private static function sellerHint(string $reference): string
    {
        return "To answer, simply reply to this email (keep [{$reference}] in the subject). Your reply reaches the guest through TripSpoiler. "
            . "The guest's email address and phone number are kept private. TripSpoiler does not sell this product: price, payment and shipping are agreed between you and the guest.\n"
            . "Cevaplamak için bu e-postayı yanıtlayın (konudaki [{$reference}] kalsın). Cevabınız misafire TripSpoiler üzerinden ulaşır. "
            . "Misafirin e-postası ve telefonu gizli tutulur. TripSpoiler bu ürünü satmaz: fiyat, ödeme ve kargo sizinle misafir arasında konuşulur.";
    }

    private function adminCopyText(ShopRequest $item): string
    {
        $d = (array) $item->details;
        $lines = collect(\App\Models\ShopRequest::DETAIL_LABELS)->filter(fn ($l, $k) => filled($d[$k] ?? null))->map(fn ($l, $k) => "{$l}: {$d[$k]}")->implode("\n");

        return "Yeni mağaza talebi {$item->reference}\n\n"
            . "Ürün: {$item->product_name}\nSatıcı: " . ($item->seller?->name ?? '—') . "\n"
            . "Misafir: {$item->name} <{$item->email}>" . ($item->phone ? " · {$item->phone}" : '') . "\n"
            . "Site dili: " . strtoupper($item->locale) . "\n\n{$lines}\n\n"
            . "Panel: " . route('shop-requests.show', $item) . "\n"
            . "(Bu bir kopyadır; yazışma kendiliğinden misafir ile satıcı arasında iletilir.)";
    }

    private function send(ShopRelayMail $mail): void
    {
        // Gönderilenler'e kopya eklenmez: alıcıların gerçek adresleri orada açıkta kalmasın
        Mail::mailer('mailbox')->send($mail);
    }
}

<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Mağaza aracı maili: kurum adresinden (info@) gider, cevap da aynı adrese döner. Gönderen adı
 * "Satıcı via TripSpoiler" gibi; gerçek e-posta adresleri hiçbir tarafa görünmez. Düz metin + aynı metnin HTML'i.
 */
class ShopRelayMail extends Mailable
{
    use Queueable;

    /** @param  list<array{name: string, mime: string, content: string}>  $files */
    public function __construct(
        public string $toAddress,
        public string $fromName,
        public string $subjectLine,
        public string $bodyText,
        public array $files = [],
    ) {}

    public function envelope(): Envelope
    {
        $relay = (string) config('mailbox.username');

        return new Envelope(
            from: new Address($relay, $this->fromName),
            to: [$this->toAddress],
            replyTo: [new Address($relay, $this->fromName)],
            subject: $this->subjectLine,
        );
    }

    public function content(): Content
    {
        return new Content(
            htmlString: '<div style="font-family:Arial,sans-serif;font-size:14px;line-height:1.55;white-space:pre-wrap;color:#0f172a">' . e($this->bodyText) . '</div>',
            text: 'mail.mailbox-plain',
            with: ['body' => $this->bodyText],
        );
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        return array_map(fn (array $file) => Attachment::fromData(fn () => $file['content'], $file['name'])->withMime($file['mime']), $this->files);
    }
}

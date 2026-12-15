<?php

/*
|--------------------------------------------------------------------------
| Mağaza aracı maili (App\Services\Shop\ShopRelay)
|--------------------------------------------------------------------------
|
| Misafir ile satıcı kurum adresi (config mailbox.username, info@) üzerinden yazışır. Sistem gelen kutusunda
| yalnızca konusunda "[MG-12345]" olan e-postalara dokunur: gerçek adresleri gizleyerek karşı tarafa iletir,
| metni panelde şifreli saklar ve e-postayı kutudan siler. Konusunda talep numarası olmayan e-postalar olduğu
| gibi kalır. Satıcıya giden mailler İngilizce + Türkçe; misafire giden notlar misafirin site dilinde.
|
*/

return [
    // Konudaki işaret: "[MG-12345]"
    'subject_marker' => '[MG-',

    // İletilen ekler: toplam en fazla (bayt); fazlası iletilmez, mesajda not düşülür
    'attachments_max_bytes' => 10 * 1024 * 1024,

    // Misafire iletilen satıcı mesajının üstündeki not (misafirin dili; yoksa İngilizce)
    'guest_notes' => [
        'en' => ['header' => ':seller replied to your request :ref (:product).', 'footer' => "To answer, simply reply to this email. Your email address is not shared with the seller.\nTripSpoiler is not the seller: price, payment and shipping are agreed with :seller."],
        'tr' => ['header' => ':seller, :ref numaralı talebinize cevap verdi (:product).', 'footer' => "Cevaplamak için bu e-postayı yanıtlamanız yeterli. E-posta adresiniz satıcıyla paylaşılmaz.\nSatıcı TripSpoiler değildir: fiyat, ödeme ve kargo :seller ile konuşulur."],
        'de' => ['header' => ':seller hat auf Ihre Anfrage :ref (:product) geantwortet.', 'footer' => "Um zu antworten, antworten Sie einfach auf diese E-Mail. Ihre E-Mail-Adresse wird nicht an den Verkäufer weitergegeben.\nTripSpoiler ist nicht der Verkäufer: Preis, Zahlung und Versand werden mit :seller vereinbart."],
        'fr' => ['header' => ':seller a répondu à votre demande :ref (:product).', 'footer' => "Pour répondre, répondez simplement à cet e-mail. Votre adresse e-mail n'est pas communiquée au vendeur.\nTripSpoiler n'est pas le vendeur : prix, paiement et livraison se règlent avec :seller."],
        'es' => ['header' => ':seller ha respondido a tu solicitud :ref (:product).', 'footer' => "Para contestar, responde a este correo. Tu dirección de correo no se comparte con el vendedor.\nTripSpoiler no es el vendedor: precio, pago y envío se acuerdan con :seller."],
        'it' => ['header' => ':seller ha risposto alla tua richiesta :ref (:product).', 'footer' => "Per rispondere, rispondi a questa email. Il tuo indirizzo email non viene condiviso con il venditore.\nTripSpoiler non è il venditore: prezzo, pagamento e spedizione si concordano con :seller."],
        'pt' => ['header' => ':seller respondeu ao seu pedido :ref (:product).', 'footer' => "Para responder, basta responder a este e-mail. Seu endereço de e-mail não é compartilhado com o vendedor.\nA TripSpoiler não é a vendedora: preço, pagamento e envio são combinados com :seller."],
        'ru' => ['header' => ':seller ответил на ваш запрос :ref (:product).', 'footer' => "Чтобы ответить, просто ответьте на это письмо. Ваш e-mail не передаётся продавцу.\nTripSpoiler не является продавцом: цена, оплата и доставка согласуются с :seller."],
        'ja' => ['header' => ':sellerからリクエスト :ref（:product）への返信が届きました。', 'footer' => "返信するには、このメールにそのまま返信してください。メールアドレスは販売者に共有されません。\nTripSpoilerは販売者ではありません。価格・支払い・配送は:sellerと決めてください。"],
        'zh' => ['header' => ':seller 已回复您的请求 :ref（:product）。', 'footer' => "如需回复，直接回复此邮件即可。您的邮箱不会提供给卖家。\nTripSpoiler 不是卖家：价格、付款和配送请与 :seller 商定。"],
        'ko' => ['header' => ':seller에서 요청 :ref(:product)에 답장했습니다.', 'footer' => "답장하려면 이 이메일에 회신하세요. 이메일 주소는 판매자에게 공유되지 않습니다.\nTripSpoiler는 판매자가 아닙니다: 가격, 결제, 배송은 :seller와 정합니다."],
        'ar' => ['header' => 'رد :seller على طلبك :ref (:product).', 'footer' => "للرد، ما عليك سوى الرد على هذا البريد. لا تتم مشاركة بريدك الإلكتروني مع البائع.\nTripSpoiler ليس البائع: يتم الاتفاق على السعر والدفع والشحن مع :seller."],
    ],
];

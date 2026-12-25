<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Services\Buffer;
use App\Services\TikTok;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

/**
 * Yönetim › TikTok: uygulama bilgileri, alan adı doğrulama dosyası, "TikTok'a bağlan".
 * Herkese açık paylaşım Buffer üzerinden gider (App\Services\Buffer): buraya yalnızca Buffer anahtarı yapıştırılır.
 * Bağlıyken Yönetim › Social Media'daki planlı TikTok paylaşımları saatinde kendiliğinden gider (App\Services\Social\SocialPublisher).
 */
class TikTokController extends Controller
{
    public function __construct(private TikTok $tiktok) {}

    public function index()
    {
        $privacy = null;
        $infoError = null;
        if (!Buffer::connected() && TikTok::connected()) {
            try {
                $privacy = $this->tiktok->creatorInfo()['privacy_level_options'] ?? [];
            } catch (\Throwable $e) {
                $infoError = $e->getMessage();
            }
        }

        return view('admin.tiktok.index', [
            'buffer' => Buffer::connected(),
            'bufferAccount' => Buffer::account(),
            'hasApp' => TikTok::hasApp(),
            'clientKey' => TikTok::clientKey(),
            'connected' => TikTok::connected(),
            'account' => TikTok::account(),
            'redirectUri' => TikTok::redirectUri(),
            'mediaPrefix' => TikTok::mediaPrefix(),
            'verifyFiles' => TikTok::verifyFiles(),
            'privacy' => $privacy,
            'infoError' => $infoError,
        ]);
    }

    /** Buffer API anahtarı: denenir, TikTok kanalı bulunursa şifreli saklanır */
    public function saveBuffer(Request $request, Buffer $buffer)
    {
        $data = $request->validate(['buffer_key' => ['required', 'string', 'max:500', 'regex:/^\S+$/']], ['buffer_key.regex' => __('Anahtarda boşluk olmamalı.')]);
        try {
            $buffer->connect($data['buffer_key']);
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', __('Buffer bağlandı; planlı TikTok paylaşımları saatinde herkese açık gider.'));
    }

    public function disconnectBuffer(Buffer $buffer)
    {
        $buffer->disconnect();

        return back()->with('success', __('Buffer bağlantısı kaldırıldı.'));
    }

    /** TikTok uygulamasının client key / secret'ı (secret şifreli; boşsa eskisi kalır) */
    public function saveApp(Request $request)
    {
        $data = $request->validate([
            'client_key' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9]+$/'],
            'client_secret' => [TikTok::clientSecret() ? 'nullable' : 'required', 'string', 'max:200'],
        ], ['client_key.regex' => __('Client key yalnızca harf ve rakamlardan oluşur.')]);
        Setting::put('tiktok_client_key', trim($data['client_key']));
        if (filled($data['client_secret'] ?? null)) {
            Setting::put('tiktok_client_secret', Crypt::encryptString(trim($data['client_secret'])));
        }

        return back()->with('success', __('Kaydedildi.'));
    }

    /** TikTok'un verdiği alan adı doğrulama dosyası (tiktokXXXX.txt); sitenin kökünde sunulur */
    public function saveVerifyFile(Request $request)
    {
        $request->validate(['file' => ['required', 'file', 'max:4']]);
        $file = $request->file('file');
        $name = (string) $file->getClientOriginalName();
        $content = trim((string) file_get_contents($file->getRealPath()));
        if (!preg_match('/^tiktok[A-Za-z0-9]{4,80}\.txt$/', $name) || !str_starts_with($content, 'tiktok-developers-site-verification=') || strlen($content) > 200) {
            return back()->with('error', __('Bu TikTok\'un doğrulama dosyası değil. TikTok\'tan indirdiğin "tiktok….txt" dosyasını seç.'));
        }
        TikTok::addVerifyFile($name, $content);

        return back()->with('success', __('Dosya yüklendi. Şimdi TikTok\'ta "Verify" düğmesine bas.'));
    }

    public function connect(Request $request)
    {
        abort_unless(TikTok::hasApp(), 404);
        $state = Str::random(40);
        $request->session()->put('tiktok_state', $state);

        return redirect()->away($this->tiktok->authorizeUrl($state));
    }

    public function callback(Request $request)
    {
        $state = $request->session()->pull('tiktok_state');
        if (!$state || !hash_equals($state, (string) $request->query('state'))) {
            return redirect()->route('tiktok.index')->with('error', __('Bağlantı doğrulanamadı, tekrar dene.'));
        }
        if (!$request->filled('code')) {
            return redirect()->route('tiktok.index')->with('error', __('TikTok izni verilmedi: :reason', ['reason' => (string) $request->query('error_description', $request->query('error', '-'))]));
        }
        try {
            $this->tiktok->connect((string) $request->query('code'));
        } catch (\Throwable $e) {
            return redirect()->route('tiktok.index')->with('error', $e->getMessage());
        }

        return redirect()->route('tiktok.index')->with('success', __('TikTok bağlandı; planlı TikTok paylaşımları saatinde gider.'));
    }

    public function disconnect()
    {
        $this->tiktok->disconnect();

        return back()->with('success', __('TikTok bağlantısı kaldırıldı.'));
    }

    /** Herkese açık: https://admin…/tiktokXXXX.txt (TikTok alan adı doğrulaması) */
    public function verifyFile(string $name)
    {
        $content = TikTok::verifyFiles()[$name . '.txt'] ?? null;
        abort_unless($content !== null, 404);

        return response($content, 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}

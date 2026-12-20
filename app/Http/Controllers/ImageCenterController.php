<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Yönetim › Resim üretim merkezi: ChatGPT ve Gemini ne kadar resim üretti, takıldı mı, hata verdi mi;
 * sıra ve araç kartları (tarayıcıdaki sıra, resources/js/image-center.js) ve betiği kur / güncelle.
 */
class ImageCenterController extends Controller
{
    public const ENGINES = ['chatgpt' => 'ChatGPT', 'gemini' => 'Gemini'];

    public function index()
    {
        $ready = Schema::hasTable('image_generation_logs');
        $counts = fn ($since) => $ready
            ? DB::table('image_generation_logs')->where('created_at', '>=', $since)
                ->selectRaw('engine, status, count(*) as total')->groupBy('engine', 'status')->get()
                ->groupBy('engine')->map(fn ($rows) => $rows->pluck('total', 'status'))
            : collect();

        return view('admin.image-center.index', [
            'engines' => self::ENGINES,
            'today' => $counts(now()->startOfDay()),
            'week' => $counts(now()->subDays(7)->startOfDay()),
            'logs' => $ready ? DB::table('image_generation_logs')->orderByDesc('id')->limit(100)->get() : collect(),
            'version' => preg_match('/@version\s+([\d.]+)/', (string) @file_get_contents(public_path('tripspoiler-chatgpt.user.js')), $m) ? $m[1] : null,
        ]);
    }

    /** Yönetim kartındaki kısa durum: bugün kaç resim */
    public static function stat(): string
    {
        if (!Schema::hasTable('image_generation_logs')) {
            return __('Resim üretimi');
        }
        $saved = DB::table('image_generation_logs')->where('created_at', '>=', now()->startOfDay())->where('status', 'saved')->count();

        return __('Bugün :n resim', ['n' => $saved]);
    }
}

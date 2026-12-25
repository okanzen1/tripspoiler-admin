<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Sayfalar listesine Oteller (/hotels): SEO, üst fotoğraf (genel + şehir şehir), başlık yazıları, bölümler ve sorular panelden.
 * SEO ve başlık yazıları boş başlar: sitede 12 dilde hazır yazı var (genel sayfa ve şehir sayfası ayrı), panelde o görünür.
 * Sayfa zaten varsa dokunulmaz: panelde kaydedilen yazı ezilmez.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('pages')->where('key', 'hotels')->exists()) {
            return;
        }

        DB::table('pages')->insert([
            'key' => 'hotels',
            'name' => 'Oteller',
            'path' => '/hotels',
            'sort_order' => (int) DB::table('pages')->max('sort_order') + 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('pages')->where('key', 'hotels')->delete();
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Sayfalar listesine İş birliği (/collaborate): tur/ürün listelemek, misafir yazı yazmak isteyenler (para yok).
 * SEO boş başlar: sitede 12 dilde varsayılanı var (sitedeki lang/{dil}/collaborate-page.php); panelde yazılırsa o kullanılır.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!DB::table('pages')->where('key', 'collaborate')->exists()) {
            DB::table('pages')->insert([
                'key' => 'collaborate',
                'name' => 'İş birliği',
                'path' => '/collaborate',
                'sort_order' => (int) DB::table('pages')->max('sort_order') + 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('pages')->where('key', 'collaborate')->delete();
    }
};

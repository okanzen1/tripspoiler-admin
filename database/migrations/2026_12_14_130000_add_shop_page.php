<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Sayfalar listesine Mağaza (/shop): SEO, üst fotoğraf, başlık yazıları ve alt bölümler panelden.
 * SEO boş başlar: sitede 12 dilde varsayılanı var (sitedeki lang/{dil}/shop-page.php); panelde yazılırsa o kullanılır.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!DB::table('pages')->where('key', 'shop')->exists()) {
            DB::table('pages')->insert([
                'key' => 'shop',
                'name' => 'Mağaza',
                'path' => '/shop',
                'sort_order' => (int) DB::table('pages')->max('sort_order') + 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('pages')->where('key', 'shop')->delete();
    }
};

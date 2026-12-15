<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * Panel bildirimlerinin başlık ve metni şifrelenir (misafirin adı, e-postası, yorumu olabiliyordu).
 * Tür ve bağlantı açık kalır. Yeni bildirimler zaten şifreli yazılır (App\Notifications\PanelNotice).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('notifications')->orderBy('id')->chunk(500, function ($rows) {
            foreach ($rows as $row) {
                $data = json_decode((string) $row->data, true);
                if (!is_array($data) || isset($data['secret'])) {
                    continue;
                }
                $secret = Crypt::encryptString(json_encode(['title' => $data['title'] ?? '', 'body' => $data['body'] ?? null], JSON_UNESCAPED_UNICODE));
                DB::table('notifications')->where('id', $row->id)->update(['data' => json_encode(['kind' => $data['kind'] ?? 'system', 'secret' => $secret, 'url' => $data['url'] ?? null])]);
            }
        });
    }

    public function down(): void
    {
        // geri alınmaz: açık metne dönülmez
    }
};

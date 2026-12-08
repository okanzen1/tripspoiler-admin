<?php

namespace App\Http\Controllers;

use App\Models\ImageHistory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Banner resim geçmişi: "Önceki resimler" altındaki "Bunu kullan" düğmesi. Seçilen resim alanına geri konur;
 * o an kullanılan resim de geçmişte kalır. Hiçbir dosya silinmez.
 */
class ImageHistoryController extends Controller
{
    public function apply(Request $request)
    {
        $data = $request->validate(['id' => ['required', 'integer', 'exists:image_history,id']]);
        $item = ImageHistory::findOrFail($data['id']);

        if (!Storage::disk('media')->exists($item->path)) {
            return back()->with('error', __('Bu resmin dosyası bulunamadı.'));
        }

        $item->apply();

        return back()->with('success', __('Resim değiştirildi. Sitede hemen görünür; eski resim "Önceki resimler" altında duruyor.'));
    }
}

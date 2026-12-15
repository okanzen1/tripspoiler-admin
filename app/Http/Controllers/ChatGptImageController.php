<?php

namespace App\Http\Controllers;

use App\Support\QuickCover;
use Illuminate\Http\Request;

/**
 * ChatGPT'de üretilen resim panele kendiliğinden gelir: Tampermonkey betiği resmi imzalı adrese gönderir (store),
 * panel satırı resmin değiştiğini status ile görüp yeniler.
 */
class ChatGptImageController extends Controller
{
    public function store(Request $request, string $type, int $id)
    {
        $model = QuickCover::find($type, $id);
        $request->validate(['image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:' . QuickCover::maxKb($type)]]);
        QuickCover::save($model, $request->file('image'));

        return response()->json(['message' => __('Kapak kaydedildi.'), 'url' => QuickCover::url($model)]);
    }

    public function status(string $type, int $id)
    {
        return response()->json(['url' => QuickCover::url(QuickCover::find($type, $id))]);
    }
}

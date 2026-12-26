<?php

namespace App\Http\Controllers;

use App\Support\FeatureIcons;
use App\Support\SiteGuide;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Yönetim › Site düzeni › Site kılavuzu: sitenin sağındaki yuvarlak düğmeler (App\Support\SiteGuide).
 */
class SiteGuideController extends Controller
{
    public function index()
    {
        $config = SiteGuide::config();
        $texts = \App\Models\SectionText::whereIn('key', array_map(fn ($key) => 'dock_' . $key, array_keys($config['custom'])))->get()->keyBy('key');

        return view('admin.site-guide.index', compact('config', 'texts'));
    }

    public function toggleAll(Request $request)
    {
        $active = SiteGuide::toggleAll();

        return $this->toggled($request, $active, __($active ? 'Site kılavuzu açıldı; sitede görünüyor.' : 'Site kılavuzu kapatıldı; sitede görünmüyor.'));
    }

    public function toggle(Request $request, string $key)
    {
        abort_unless(in_array($key, SiteGuide::config()['order'], true), 404);
        $active = SiteGuide::toggle($key);

        return $this->toggled($request, $active, __($active ? 'Düğme açıldı.' : 'Düğme pasife alındı.'));
    }

    public function order(Request $request)
    {
        $data = $request->validate(['order' => ['required', 'array', 'max:50'], 'order.*' => ['string', 'max:40']]);
        SiteGuide::reorder($data['order']);

        return response()->json(['ok' => true]);
    }

    public function create()
    {
        return view('admin.site-guide.form', ['key' => null, 'text' => null, 'active' => true, 'item' => ['link' => '', 'icon' => 'star', 'color' => 'indigo']]);
    }

    public function store(Request $request)
    {
        if (count(SiteGuide::config()['custom']) >= SiteGuide::MAX_CUSTOM) {
            return back()->withInput()->withErrors(['name' => __('En fazla :max düğme ekleyebilirsin; önce birini sil.', ['max' => SiteGuide::MAX_CUSTOM])]);
        }
        $key = $this->save($request, null);

        return redirect()->route('site-guide.edit', $key)->with('success', __('Düğme eklendi.') . ' ' . __('Şimdi yukarıdaki Çeviriler kutusundan diğer dillere çevirebilirsin.'));
    }

    public function edit(string $key)
    {
        $config = SiteGuide::config();
        $item = $config['custom'][$key] ?? abort(404);

        return view('admin.site-guide.form', ['key' => $key, 'text' => SiteGuide::text($key), 'active' => !in_array($key, $config['off'], true), 'item' => $item]);
    }

    public function update(Request $request, string $key)
    {
        abort_unless(isset(SiteGuide::config()['custom'][$key]), 404);
        $this->save($request, $key);

        return redirect()->route('site-guide.index')->with('success', __('Düğme güncellendi.'));
    }

    public function destroy(string $key)
    {
        // Hazır düğmeler silinmez, yalnızca pasife alınır
        abort_unless(isset(SiteGuide::config()['custom'][$key]), 404);
        SiteGuide::delete($key);

        return redirect()->route('site-guide.index')->with('success', __('Düğme silindi.'));
    }

    private function toggled(Request $request, bool $active, string $message)
    {
        return $request->expectsJson() ? response()->json(['active' => $active, 'message' => $message]) : back()->with('success', $message);
    }

    private function save(Request $request, ?string $key): string
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:40'],
            'link' => ['required', 'string', 'max:500', fn ($attribute, $value, $fail) => SiteGuide::validLink(trim((string) $value)) ?: $fail(__('Bağlantı https:// ya da / ile başlamalı.'))],
            'icon' => ['required', Rule::in(array_keys(FeatureIcons::ICONS))],
            'color' => ['required', Rule::in(array_keys(SiteGuide::COLORS))],
            'active' => ['nullable'],
        ], [], ['name' => __('ad'), 'link' => __('bağlantı')]);

        return SiteGuide::save($key, trim($data['name']), SiteGuide::normalizeLink($data['link']), $data['icon'], $data['color'], $request->boolean('active'));
    }
}

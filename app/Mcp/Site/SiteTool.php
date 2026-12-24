<?php

namespace App\Mcp\Site;

use App\Mcp\Tools\PanelTool;
use App\Models\Language;

/**
 * Herkese açık site bağlantısının (SiteServer) araçlarının tabanı: sadece okur, sadece sitede yayında olanı gösterir,
 * bağlantılar sitenin (tripspoiler.com) adresleridir. Panelle ilgili hiçbir bilgi (düzenleme linki, taslak) vermez.
 */
abstract class SiteTool extends PanelTool
{
    /** Başlık ek açıklamalarda da (annotations.title): Claude bağlayıcı dizini başlığı orada arar */
    public function annotations(): array
    {
        return ['title' => $this->title()] + parent::annotations();
    }

    protected function locale(?string $locale): string
    {
        $locale = strtolower(trim((string) $locale));

        return $locale !== '' && Language::targets()->pluck('code')->push(Language::SOURCE)->contains($locale) ? $locale : Language::SOURCE;
    }

    /** Sitedeki sayfa adresi (config/site.php paths) */
    protected function siteUrl(string $type, string $slug, string $locale): string
    {
        return config('site.url').strtr(config("site.paths.{$type}"), ['{locale}' => $locale, '{slug}' => $slug]);
    }

    /** Kaydın o dildeki adresi (aktivite / blog: dile göre slug, yoksa İngilizce slug) */
    protected function slug(\Illuminate\Database\Eloquent\Model $model, string $locale): string
    {
        $slugs = (array) ($model->slugs ?? []);

        return is_string($slugs[$locale] ?? null) && $slugs[$locale] !== '' ? $slugs[$locale] : (string) $model->slug;
    }

    /** HTML'den düz, kısa metin */
    protected function plain(?string $html, int $limit = 600): ?string
    {
        $text = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace(['</p>', '</li>', '<br>'], [' ', '; ', ' '], (string) $html)))));

        return $text === '' ? null : \Illuminate\Support\Str::limit($text, $limit);
    }

    /** Arama sözcükleri (LIKE için kaçışlı) */
    protected function like(string $search): string
    {
        return '%'.addcslashes(trim($search), '%_\\').'%';
    }

    /** Aramadaki anlamlı sözcükler (küçük harf; "to", "the", "in" gibi dolgu sözcükler atılır) */
    protected function words(string $search): array
    {
        $stop = ['the', 'and', 'for', 'from', 'with', 'what', 'how', 'best', 'tour', 'tours', 'ticket', 'tickets', 'things', 'thing', 'do', 'in', 'to', 'of', 'a', 'an', 'at', 'on', 'is', 'are', 'my', 'me', 'i'];
        $words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower(trim($search)), -1, PREG_SPLIT_NO_EMPTY);
        $words = array_values(array_unique(array_filter($words, fn ($w) => mb_strlen($w) >= 2 && ! in_array($w, $stop, true))));

        // Hepsi dolgu sözcükse (ör. "tours") aramayı boşaltma, ilk sözcükle ara
        return $words ?: array_slice(preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower(trim($search)), -1, PREG_SPLIT_NO_EMPTY), 0, 1);
    }

    /**
     * Her sözcük, verilen JSON çeviri alanlarından (ve düz sütunlardan) en az birinde geçmeli. Büyük/küçük harf duyarsız:
     * canlıda JSON alanı ikili karşılaştırılıyor, "airport" "Airport"u bulmuyordu.
     *
     * @param  array<int, array{0:string,1:?string}>  $fields  [sütun, dil anahtarı] — dil null ise düz sütun
     */
    protected function matchWords($query, array $fields, string $search, bool $all = true): void
    {
        // Testler SQLite'ta: orada JSON_UNQUOTE yok, json_extract zaten düz metin döner
        $json = $query->getConnection()->getDriverName() === 'sqlite' ? 'LOWER(json_extract(`%s`, ?))' : 'LOWER(JSON_UNQUOTE(JSON_EXTRACT(`%s`, ?)))';
        $match = function ($q, string $word) use ($fields, $json) {
            $like = '%'.addcslashes($word, '%_\\').'%';
            $q->where(function ($q) use ($fields, $like, $json) {
                foreach ($fields as [$column, $key]) {
                    $key === null
                        ? $q->orWhereRaw("LOWER(`{$column}`) LIKE ?", [$like])
                        : $q->orWhereRaw(sprintf($json, $column).' LIKE ?', ['$."'.$key.'"', $like]);
                }
            });
        };

        // $all: her sözcük geçmeli; değilse (ilk arama boş dönünce ikinci deneme) sözcüklerden biri yeter
        $all
            ? collect($this->words($search))->each(fn ($word) => $match($query, $word))
            : $query->where(fn ($q) => collect($this->words($search))->each(fn ($word) => $q->orWhere(fn ($q) => $match($q, $word))));
    }

    /**
     * İkinci denemede (sözcüklerden biri yeter) sonuçları en çok sözcüğü tutana göre sıralar; hiç tutmayan ve
     * en iyisinin yarısından azını tutan sonuçlar atılır ("city" geçen alakasız yazılar öne çıkmasın)
     */
    protected function rank(array $items, string $search, array $keys, int $limit): array
    {
        $words = $this->words($search);
        $scored = array_map(function ($item) use ($words, $keys) {
            $text = mb_strtolower(implode(' ', array_map(fn ($k) => (string) ($item[$k] ?? ''), $keys)));

            return [count(array_filter($words, fn ($w) => str_contains($text, $w))), $item];
        }, $items);
        $best = max(array_column($scored, 0) ?: [0]);
        $kept = array_filter($scored, fn ($row) => $row[0] > 0 && $best <= $row[0] * 2);
        usort($kept, fn ($a, $b) => $b[0] <=> $a[0]);

        return array_slice(array_column($kept, 1), 0, $limit);
    }
}

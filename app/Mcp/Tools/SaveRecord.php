<?php

namespace App\Mcp\Tools;

use App\Mcp\Support\ContentTypes;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Create a record (no id) or update one (with id; only the given fields change). Use for anything in the panel: FAQs, reviews, announcements, steps, features, section texts, home hero texts, page SEO, page banners, cities, countries, guide sections, partners, redirects, languages, users… Translatable fields: plain string = English; {"tr": "...", "de": "..."} sets those languages directly. Image fields: give an image URL. For an attraction, fields.faqs = [{"question","answer"}] adds FAQs to it in the same call. Only do what the user asked.')]
class SaveRecord extends PanelTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'type' => $schema->string()->required()->description('Content type (describe-content lists them)'),
            'id' => $schema->string()->description('Record to update (id, slug, key or English title). Empty = create new.'),
            'fields' => $schema->object()->required()->description('Field values, e.g. {"question": "...", "answer": "...", "activity_id": 12}'),
        ];
    }

    protected function run(Request $request): array
    {
        $type = (string) $request->get('type');
        $fields = (array) $request->get('fields', []);
        if (!$fields) {
            throw new \RuntimeException('Give at least one field.');
        }

        // Yer (attraction) kaydında SSS'ler aynı çağrıda eklenebilir: fields.faqs = [{question, answer}]
        $faqs = $type === 'attraction' && is_array($fields['faqs'] ?? null) ? $fields['faqs'] : [];
        unset($fields['faqs']);
        if (!$fields && !$faqs) {
            throw new \RuntimeException('Give at least one field.');
        }

        $id = (string) $request->get('id');
        // Bölüm yazısı anahtarla (ör. "about_story") verilir; henüz kaydı yoksa oluşturulur
        $model = match (true) {
            $id === '' => ContentTypes::model($type),
            $type === 'section_text' && !is_numeric($id) => \App\Models\SectionText::for($id),
            default => ContentTypes::find($type, $id),
        };
        $created = !$model->exists;
        $warnings = $fields ? ContentTypes::fill($type, $model, $fields) : [];
        $model->save();
        $order = $faqs ? (int) \App\Models\Faq::where('attraction_id', $model->id)->max('sort_order') : 0;
        foreach ($faqs as $faq) {
            if (filled($faq['question'] ?? null) && filled($faq['answer'] ?? null)) {
                \App\Models\Faq::create(['attraction_id' => $model->id, 'question' => ['en' => trim($faq['question'])], 'answer' => ['en' => trim($faq['answer'])], 'sort_order' => ++$order, 'active' => true]);
            }
        }

        return array_filter([
            'result' => $created ? 'created' : 'updated',
            'record' => ContentTypes::present($type, $model->fresh(), full: true),
            'warnings' => $warnings ?: null,
            'faqs_added' => $faqs ? count($faqs) : null,
            'note' => array_intersect(array_keys($fields), $model->translatable ?? []) ? 'English changed: run translate to update the other languages if the user wants.' : null,
        ]);
    }
}

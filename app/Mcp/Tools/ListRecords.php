<?php

namespace App\Mcp\Tools;

use App\Mcp\Support\ContentTypes;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
#[Description('List or search records of a content type (activity, blog, faq, review, announcement, step, feature, section_text, page, city, partner, redirect, user… see describe-content). Returns id, title, status and the panel edit_url.')]
class ListRecords extends PanelTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'type' => $schema->string()->required()->description('Content type, e.g. "faq"'),
            'search' => $schema->string()->description('Words to look for in the title/name'),
            'where' => $schema->object()->description('Exact filters, e.g. {"active": true, "city_id": 3, "page_key": "home"}; for activities also {"without_blog": true}'),
            'limit' => $schema->integer()->description('Default 30, max 200'),
            'offset' => $schema->integer(),
            'without_blog' => $schema->boolean()->description('Activities only: true = only activities not linked to any blog post (no blog lists them as a related tour)'),
        ];
    }

    protected function run(Request $request): array
    {
        $type = (string) $request->get('type');
        $spec = ContentTypes::spec($type);
        $model = ContentTypes::model($type);
        $query = $model->newQuery();

        if (filled($search = trim((string) $request->get('search')))) {
            $query->where(function ($q) use ($spec, $model, $search) {
                foreach ($spec['search'] as $field) {
                    // Şifreli alan (ad, e-posta): veritabanı arayamaz, çözülmüş halinde bakılır
                    if (str_starts_with((string) ($model->getCasts()[$field] ?? ''), 'encrypted')) {
                        $q->orWhereIn($model->getKeyName(), $model->newQuery()->get()
                            ->filter(fn ($row) => str_contains(mb_strtolower((string) $row->{$field}), mb_strtolower($search)))->modelKeys());
                        continue;
                    }
                    $column = in_array($field, $model->translatable ?? [], true) ? "{$field}->en" : $field;
                    $q->orWhere($column, 'like', "%{$search}%");
                }
            });
        }
        $where = (array) $request->get('where', []);
        $withoutBlog = $request->get('without_blog') === true || ($where['without_blog'] ?? null) === true;
        unset($where['without_blog']);
        foreach ($where as $field => $value) {
            if (!in_array($field, $model->getFillable(), true) || in_array($field, $spec['hidden'] ?? [], true)) {
                throw new \RuntimeException("Cannot filter by \"{$field}\".");
            }
            is_bool($value) ? $query->where($field, $value) : ($value === null ? $query->whereNull($field) : $query->where($field, $value));
        }

        if ($withoutBlog) {
            if (!method_exists($model, 'blogs')) {
                throw new \RuntimeException('"without_blog" only works for activities.');
            }
            $query->doesntHave('blogs');
        }

        $total = (clone $query)->count();
        $limit = min(200, max(1, (int) ($request->get('limit') ?: 30)));
        $orderBy = in_array('sort_order', $model->getFillable(), true) ? 'sort_order' : $model->getKeyName();
        $rows = $query->orderBy($orderBy)->orderBy($model->getKeyName())->skip((int) $request->get('offset', 0))->take($limit)->get();

        return ['total' => $total, 'records' => $rows->map(fn ($row) => ContentTypes::present($type, $row))->all()];
    }
}

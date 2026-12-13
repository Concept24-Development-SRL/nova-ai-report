<?php

namespace Concept24\NovaAiReport\Http\Support;

use App\Modules\Blocktext\Models\BlockText;
use Illuminate\Support\Str;
use Laravel\Nova\Nova;

class BandDetails
{
    /**
     * Completează rândurile de benzi (`block_id`, `layout`) cu locul benzii (resursa CMS: eticheta ei + titlul
     * înregistrării, cu linkul), titlul benzii și numele layoutului, ca în toate tabelele de benzi ale raportului.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    public static function describe(array $rows): array
    {
        $details = self::details(array_values(array_unique(array_column($rows, 'block_id'))));

        return array_map(fn (array $row): array => $row
            + ($details[$row['block_id']] ?? ['owner' => null, 'owner_url' => null, 'title' => null])
            + ['layout_name' => self::layoutName($row['layout'] ?? null)], $rows);
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, array{owner: ?string, owner_url: ?string, title: ?string}>
     */
    private static function details(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return BlockText::query()->with(['translations', 'blocktextable'])->whereIn('id', $ids)->get()
            ->mapWithKeys(function (BlockText $block): array {
                $owner    = $block->blocktextable;
                $resource = $owner ? Nova::resourceForModel($owner) : null;
                $title    = trim(strip_tags((string) $block->title));

                return [$block->id => [
                    'owner'     => $resource ? $resource::singularLabel().' › '.(new $resource($owner))->title() : null,
                    'owner_url' => $resource ? '/resources/'.$resource::uriKey().'/'.$owner->getKey() : null,
                    'title'     => $title !== '' ? $title : null,
                ]];
            })
            ->all();
    }

    /** Numele layoutului din traducerea aplicației („general_06 · Text stânga | Buton CTA” → „Text stânga | Buton CTA”). */
    private static function layoutName(?string $layout): ?string
    {
        if (! $layout) {
            return null;
        }

        $label = (string) __($layout);

        return match (true) {
            str_contains($label, ' · ') => Str::after($label, ' · '),
            $label !== $layout          => $label,
            default                     => null,
        };
    }
}

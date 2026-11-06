<?php

namespace Concept24\NovaAiReport\Http\Support;

class ProductNames
{
    /**
     * @param  array<int>  $ids
     * @return array<int, string>
     */
    public static function for(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        try {
            /** @var class-string $productClass */
            $productClass = 'App\\Modules\\Catalog\\Models\\Product';

            return class_exists($productClass) ? $productClass::whereIn('id', $ids)->get()->mapWithKeys(fn ($p) => [$p->id => $p->title])->all() : [];
        } catch (\Throwable) {
            return [];
        }
    }
}

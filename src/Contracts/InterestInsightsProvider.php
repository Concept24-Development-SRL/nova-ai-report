<?php

namespace Concept24\NovaAiReport\Contracts;

use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Constatările despre interese („Atlas a observat”), oferite de aplicație: pachetul nu știe de unde vin. Fără implementare
 * legată în container, sfera nu arată constatări.
 */
interface InterestInsightsProvider
{
    /**
     * `id` identifică constatarea la `dismiss()`; `tag` e eticheta scurtă colorată („+41% · 30 zile”, „cerere neacoperită”),
     * `tone` = `warn` | `bad` | `info`; `url` e un link în CMS (deschiderea constatării), `prompt` întrebarea pentru Atlas.
     *
     * @return list<array{id: int|null, rule: string, title: string, detail: string, tag: string|null, tone: string, prompt: string|null, url: string|null}>
     */
    public function forUser(Authenticatable $user): array;

    /**
     * Ascunde o constatare pentru toată echipa („Ascunde”); reapare când problema revine. Întoarce `false` când constatarea
     * nu există, e deja închisă sau utilizatorul nu o poate vedea.
     */
    public function dismiss(int $id, Authenticatable $user): bool;
}

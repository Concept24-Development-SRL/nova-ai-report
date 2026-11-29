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
     * @return list<array{rule: string, title: string, detail: string, prompt: string|null, url: string|null}>
     */
    public function forUser(Authenticatable $user): array;
}

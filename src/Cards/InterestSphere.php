<?php

namespace Concept24\NovaAiReport\Cards;

use Laravel\Nova\Card;

/**
 * „Sfera interesului” pe un tablou Nova (tabloul principal al aplicației). Componenta Vue `interest-sphere-card` vine din
 * bundle-ul pachetului și citește același endpoint ca fila „Interese”: `nova-vendor/nova-ai-report/kpi/interests`.
 */
class InterestSphere extends Card
{
    public $width = 'full';

    public function component(): string
    {
        return 'interest-sphere-card';
    }
}

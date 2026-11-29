<?php

namespace Concept24\NovaAiReport\Cards;

use Laravel\Nova\Card;

/**
 * „Profilul clientului” pe fișa unui client (card Nova doar pe detaliu). Componenta Vue `customer-profile-card` vine din
 * bundle-ul pachetului și citește `nova-vendor/nova-ai-report/customer-profile/{id}`; vizibilitatea (Super Admin sau
 * `ai-report:access` + dreptul de a vedea clientul) se reverifică în controller.
 */
class CustomerProfile extends Card
{
    public $width = 'full';

    /** Nova filtrează cardurile resursei după acest câmp (lista / detaliul): cardul apare doar pe detaliu. */
    public $onlyOnDetail = true;

    public function jsonSerialize(): array
    {
        return array_merge(['onlyOnDetail' => $this->onlyOnDetail, 'uriKey' => $this->uriKey()], parent::jsonSerialize());
    }

    public function component(): string
    {
        return 'customer-profile-card';
    }

    public function uriKey(): string
    {
        return 'customer-profile';
    }
}

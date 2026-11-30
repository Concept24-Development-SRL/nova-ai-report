<?php

namespace Concept24\NovaAiReport\Contracts;

/**
 * Profilul clientului („Profilul clientului” pe fișa din CMS și secțiunea „Profilele clienților” din fila Interese),
 * oferit de aplicație: pachetul nu știe de unde vin cifrele. Fără implementare legată în container, cardul și secțiunea
 * răspund „indisponibil”. Pachetul nu citește niciodată tabelele de profil direct.
 */
interface CustomerProfileProvider
{
    /**
     * Profilul unui client; `null` când clientul nu are profil și nici opoziție / refuz de cookie.
     *
     * Cheile: `behaviour`, `stage`, `segment`, `rfm` ({r,f,m} sau null), `orders_count`, `orders_value`, `first_order_at`,
     * `last_order_at`, `first_seen_at`, `last_seen_at`, `device`, `source`, `region`, `price_band`, `price_typical`,
     * `opt_out`, `statistics_refused`, `personal_use_allowed`, `email_marketing_allowed`, `computed_at` și `interests`:
     * listă de {id, label, dimension, interest 0-100, score, views, carts, wishlist, purchases} gata de desenat în sferă.
     *
     * @return array<string, mixed>|null
     */
    public function profile(int $userId): ?array;

    /** Comută opoziția la profilare; activarea șterge interesele, profilul și legăturile (regula aplicației). */
    public function setOptOut(int $userId, bool $optOut): void;

    /**
     * Construiește la cerere profilul unui singur client. Rezultatul: `built`, `empty` (nici comenzi, nici navigare),
     * `staff` (cont de personal) sau `opt_out` (opoziție). Cheia `build_state` din `profile()` spune ce e posibil
     * (`ok`, `statistics_refused`, `opt_out`, `staff`).
     *
     * @return array{result: string}
     */
    public function build(int $userId): array;

    /**
     * Previzualizarea profilului unui cont (cel de personal nu are profil): același calcul ca `build()`, dar nu se salvează
     * nimic. Rezultatul: `built`, `empty` sau `opt_out` (fără previzualizare, opoziția se respectă) și `profile` în forma
     * din `profile()` (`null` la `opt_out`).
     *
     * @return array{result: string, profile: array<string, mixed>|null}
     */
    public function preview(int $userId): array;

    /**
     * Agregatul pe clienții cu profil, fără persoane: `total`, `segments` [{segment, customers, orders_value, with_consent}],
     * `stages` [{stage, customers}], `top_interests_by_segment` {segment: [{dimension, dim_key, label, customers}]},
     * `risk` {at_risk, lost: {customers, value}}, `min_cell`, `suppressed_cells`, iar cu filtrul `interest`
     * (['dimension' => …, 'dim_key' => …]) și `interested` {customers, with_consent, with_email_consent}. Celulele sub
     * prag sunt omise de aplicație.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function aggregate(array $filters = []): array;
}

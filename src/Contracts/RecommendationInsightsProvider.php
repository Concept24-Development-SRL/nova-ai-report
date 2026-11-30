<?php

namespace Concept24\NovaAiReport\Contracts;

/**
 * Experimentul recomandărilor (test față de control) și numele blocurilor, oferite de aplicație: pachetul nu știe cum se
 * alocă vizitatorii și nici ce sunt blocurile. Fără implementare legată în container, tabul „Recomandări” arată doar rollup-ul
 * zilnic (`kpi_daily_recommendations`), fără verdict.
 */
interface RecommendationInsightsProvider
{
    /**
     * Raportul experimentului, la cerere (aplicația îl ține în cache). Forma:
     *
     * - `status`: `ready` | `collecting` (cohorte închise prea puține) | `no_experiment` (fără perioadă / procent 0);
     * - `period`: `{started_at, cohort_closed_until, control_percent}`;
     * - `groups`: `{test: {visitors}, control: {visitors}}`, `excluded_mixed` (vizitatori în ambele grupuri, excluși);
     * - `primary`: `{add_to_cart_rate: Metric, ctr: Metric}`; `secondary`: `{order_rate: Metric, revenue_per_visitor: Metric}`;
     *   un `Metric` are `kind` (`proportion` | `mean`), `test`, `control` ({n, value, ci: [min, max]}), `diff`, `diff_ci`, `relative_diff`,
     *   `p_value`, `mde` ({absolute, relative}) și `significant`;
     * - `srm`: `{expected_control_percent, observed_control_percent, n_test, n_control, chi2, p_value, alarm}`;
     * - `verdict`: `{tone: good|bad|neutral|warn, headline, detail}`;
     * - `generated_at`;
     * - `labels`: `{strategies: {valoare: etichetă}, sources: {valoare: etichetă}}` (aplicația le citește din `Strategy::label()` /
     *   `RelationSource::label()`; fila le folosește în locul dicționarului local, care rămâne rezervă).
     *
     * @return array<string, mixed>
     */
    public function experiment(): array;

    /**
     * Numele blocurilor: `block_id` → „Recomandare › Bandă”.
     *
     * @param  list<int>  $blockIds
     * @return array<int, string>
     */
    public function labels(array $blockIds): array;
}

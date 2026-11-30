<?php

namespace Concept24\NovaAiReport\Http\Support;

use Illuminate\Support\Facades\Schema;

class KpiTables
{
    /** @var array<int, string> */
    public const REQUIRED = [
        'kpi_events', 'kpi_sessions', 'kpi_daily_sales', 'kpi_daily_traffic',
        'kpi_daily_ux', 'kpi_daily_products', 'kpi_daily_funnels', 'kpi_daily_pages', 'kpi_daily_events',
    ];

    /** Rollup-ul intereselor (sfera interesului): apare cu migrarea modulului Kpi, dar nu condiționează restul rapoartelor. */
    public const INTERESTS = 'kpi_daily_interests';

    /** Rollup-ul recomandărilor (tabul „Recomandări”): apare cu migrarea modulului Kpi, dar nu condiționează restul rapoartelor. */
    public const RECOMMENDATIONS = 'kpi_daily_recommendations';

    /**
     * Whether the Kpi module's tables exist (the module can be off or not migrated).
     * `nova-ai-report.kpi_force_unavailable` simulates their absence (tests).
     */
    public static function available(): bool
    {
        if (config('nova-ai-report.kpi_force_unavailable')) {
            return false;
        }

        foreach (self::REQUIRED as $table) {
            if (! Schema::hasTable($table)) {
                return false;
            }
        }

        return true;
    }

    /** Tabelele KPI și rollup-ul intereselor există. */
    public static function interestsAvailable(): bool
    {
        return self::available() && Schema::hasTable(self::INTERESTS);
    }

    /** Tabelele KPI și rollup-ul recomandărilor există. */
    public static function recommendationsAvailable(): bool
    {
        return self::available() && Schema::hasTable(self::RECOMMENDATIONS);
    }
}

<?php

namespace Concept24\NovaAiReport;

use Illuminate\Http\Request;
use Laravel\Nova\Menu\MenuSection;
use Laravel\Nova\Nova;
use Laravel\Nova\Tool;

class NovaAiReport extends Tool
{
    public function boot(): void
    {
        self::registerAssets();
    }

    /**
     * Scriptul și stilul pachetului (fila AI Report și cardul sferei de pe tabloul principal). Se înregistrează la fiecare
     * cerere Nova, nu doar când unealta e vizibilă, ca un card să aibă componenta și pentru cine n-are meniul AI Report.
     */
    public static function registerAssets(): void
    {
        // Nova servește scriptul la /nova-api/scripts/{nume}, fără versiune, doar cu Last-Modified: browserul îl poate ține
        // ore întregi după o actualizare. Numele poartă amprenta conținutului, deci adresa se schimbă la fiecare versiune.
        $js  = __DIR__.'/../dist/js/nova-ai-report.js';
        $css = __DIR__.'/../dist/css/nova-ai-report.css';

        Nova::script('nova-ai-report-'.substr((string) md5_file($js), 0, 10), $js);
        Nova::style('nova-ai-report-'.substr((string) md5_file($css), 0, 10), $css);
    }

    public function menu(Request $request): MenuSection
    {
        return MenuSection::make('AI Report', [])
            ->path('/nova-ai-report')
            ->icon('chart-bar');
    }
}

<?php

namespace Concept24\NovaAiReport;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Laravel\Nova\Menu\MenuSection;
use Laravel\Nova\Nova;
use Laravel\Nova\Tool;

class NovaAiReport extends Tool
{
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

        Nova::script('nova-ai-report-'.self::fingerprint($js), $js);
        Nova::style('nova-ai-report-'.self::fingerprint($css), $css);
    }

    /** Amprenta unui fișier, recalculată doar când i se schimbă data modificării (nu o citire completă la fiecare cerere). */
    private static function fingerprint(string $file): string
    {
        $key = 'nova-ai-report:asset:'.md5($file).':'.(int) @filemtime($file);

        return Cache::remember($key, now()->addDay(), fn (): string => substr((string) md5_file($file), 0, 10));
    }

    public function menu(Request $request): MenuSection
    {
        return MenuSection::make('AI Report', [])
            ->path('/nova-ai-report')
            ->icon('chart-bar');
    }
}

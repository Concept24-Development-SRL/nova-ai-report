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
        Nova::script('nova-ai-report', __DIR__.'/../dist/js/nova-ai-report.js');
        Nova::style('nova-ai-report', __DIR__.'/../dist/css/nova-ai-report.css');
    }

    public function menu(Request $request): MenuSection
    {
        return MenuSection::make('KPI Reports', [])
            ->path('/nova-ai-report')
            ->icon('chart-bar');
    }
}

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Programul unui prompt se ține în minute (`alert_interval_minutes`), ca să permită și rulări la 5 sau 30 de minute;
 * valorile în ore (`alert_interval_hours`, 2.0.0) se mută × 60, apoi coloana veche dispare.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('nova_ai_report_prompts', function (Blueprint $table) {
            $table->unsignedSmallInteger('alert_interval_minutes')->nullable()->after('alert_mode');
        });

        if (Schema::hasColumn('nova_ai_report_prompts', 'alert_interval_hours')) {
            DB::table('nova_ai_report_prompts')->whereNotNull('alert_interval_hours')->update(['alert_interval_minutes' => DB::raw('alert_interval_hours * 60')]);

            Schema::table('nova_ai_report_prompts', function (Blueprint $table) {
                $table->dropColumn('alert_interval_hours');
            });
        }
    }

    public function down(): void
    {
        Schema::table('nova_ai_report_prompts', function (Blueprint $table) {
            $table->unsignedSmallInteger('alert_interval_hours')->nullable()->after('alert_mode');
        });

        DB::table('nova_ai_report_prompts')->whereNotNull('alert_interval_minutes')->update(['alert_interval_hours' => DB::raw('GREATEST(1, ROUND(alert_interval_minutes / 60))')]);

        Schema::table('nova_ai_report_prompts', function (Blueprint $table) {
            $table->dropColumn('alert_interval_minutes');
        });
    }
};

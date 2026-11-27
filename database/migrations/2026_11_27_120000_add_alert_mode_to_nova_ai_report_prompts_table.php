<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tipul unui prompt programat: `alert` = se semnalează doar când condiția e îndeplinită (verdict ALERTĂ / OK), `report` =
 * rezultatul se livrează la fiecare rulare (ex. rezumatul zilei, raportul săptămânal).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('nova_ai_report_prompts', function (Blueprint $table) {
            $table->string('alert_mode', 10)->default('alert')->after('alert_enabled');
        });
    }

    public function down(): void
    {
        Schema::table('nova_ai_report_prompts', function (Blueprint $table) {
            $table->dropColumn('alert_mode');
        });
    }
};

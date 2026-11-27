<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Un prompt din galerie poate rula ca alertă: la `alert_interval_hours` ore (minimum 1; 24 = zilnic, 168 = săptămânal,
 * lunea), doar între orele `alert_from` și `alert_to` (gol = toată ziua). Aplicația gazdă îl rulează când `alert_next_run_at`
 * a trecut și scrie rezultatul ultimei rulări (`alert_last_*`).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('nova_ai_report_prompts', function (Blueprint $table) {
            $table->boolean('alert_enabled')->default(false)->after('user_id');
            $table->unsignedSmallInteger('alert_interval_hours')->nullable()->after('alert_enabled');
            $table->unsignedTinyInteger('alert_from')->nullable()->after('alert_interval_hours');
            $table->unsignedTinyInteger('alert_to')->nullable()->after('alert_from');
            $table->timestamp('alert_next_run_at')->nullable()->after('alert_to');
            $table->timestamp('alert_last_run_at')->nullable()->after('alert_next_run_at');
            $table->string('alert_last_status', 10)->nullable()->after('alert_last_run_at');
            $table->text('alert_last_summary')->nullable()->after('alert_last_status');
            $table->index(['alert_enabled', 'alert_next_run_at']);
        });
    }

    public function down(): void
    {
        Schema::table('nova_ai_report_prompts', function (Blueprint $table) {
            $table->dropIndex(['alert_enabled', 'alert_next_run_at']);
            $table->dropColumn(['alert_enabled', 'alert_interval_hours', 'alert_from', 'alert_to', 'alert_next_run_at', 'alert_last_run_at', 'alert_last_status', 'alert_last_summary']);
        });
    }
};

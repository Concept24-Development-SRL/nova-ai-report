<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Intervalul orar al unui prompt programat (`alert_from` / `alert_to`) se ține în minute din zi, din 30 în 30 (08:30 = 510,
 * 24:00 = 1440); orele de până acum se înmulțesc cu 60.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('nova_ai_report_prompts', function (Blueprint $table) {
            $table->unsignedSmallInteger('alert_from')->nullable()->change();
            $table->unsignedSmallInteger('alert_to')->nullable()->change();
        });

        DB::table('nova_ai_report_prompts')->whereNotNull('alert_from')->update(['alert_from' => DB::raw('alert_from * 60')]);
        DB::table('nova_ai_report_prompts')->whereNotNull('alert_to')->update(['alert_to' => DB::raw('alert_to * 60')]);
    }

    public function down(): void
    {
        DB::table('nova_ai_report_prompts')->whereNotNull('alert_from')->update(['alert_from' => DB::raw('FLOOR(alert_from / 60)')]);
        DB::table('nova_ai_report_prompts')->whereNotNull('alert_to')->update(['alert_to' => DB::raw('CEIL(alert_to / 60)')]);

        Schema::table('nova_ai_report_prompts', function (Blueprint $table) {
            $table->unsignedTinyInteger('alert_from')->nullable()->change();
            $table->unsignedTinyInteger('alert_to')->nullable()->change();
        });
    }
};

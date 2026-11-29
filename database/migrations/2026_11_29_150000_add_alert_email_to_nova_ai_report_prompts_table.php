<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('nova_ai_report_prompts', 'alert_email')) {
            return;
        }

        Schema::table('nova_ai_report_prompts', function (Blueprint $table) {
            $table->boolean('alert_email')->default(false)->after('alert_to');
            $table->json('alert_recipients')->nullable()->after('alert_email');
        });
    }

    public function down(): void
    {
        Schema::table('nova_ai_report_prompts', function (Blueprint $table) {
            $table->dropColumn(['alert_email', 'alert_recipients']);
        });
    }
};

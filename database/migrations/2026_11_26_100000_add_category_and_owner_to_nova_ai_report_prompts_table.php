<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Categoria promptului (galeria grupată, filtrul) și proprietarul unui prompt personal (`user_id` gol = comun echipei).
 * Prompturile existente primesc categoria din prefixul titlului („Vânzări: …” → „Vânzări”), convenția bibliotecii de până acum.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('nova_ai_report_prompts', function (Blueprint $table) {
            $table->string('category', 60)->nullable()->after('content');
            $table->foreignId('user_id')->nullable()->after('category')->constrained('users')->cascadeOnDelete();
            $table->index('category');
        });

        DB::table('nova_ai_report_prompts')->where('title', 'like', '%:%')->get(['id', 'title'])->each(function ($row) {
            $category = trim(mb_substr(strstr($row->title, ':', true), 0, 60));

            if ($category !== '') {
                DB::table('nova_ai_report_prompts')->where('id', $row->id)->update(['category' => $category]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('nova_ai_report_prompts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('user_id');
            $table->dropIndex(['category']);
            $table->dropColumn('category');
        });
    }
};

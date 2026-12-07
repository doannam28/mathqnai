<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exam_attempts', function (Blueprint $table) {
            if (!Schema::hasColumn('exam_attempts', 'practice_mode')) {
                $table->string('practice_mode', 20)
                    ->default('topic')
                    ->after('taxonomy_item_id');
            }
        });

        DB::table('exam_attempts')
            ->whereNull('practice_mode')
            ->where('type', 1)
            ->where(function ($query) {
                $query->where('topic_title', 'like', 'Luyện đề cuối HK%')
                    ->orWhere('topic_title', 'like', 'Luyen de cuoi HK%')
                    ->orWhere('topic_title', 'like', 'luyện đề cuối hk%')
                    ->orWhere('topic_title', 'like', 'luyen de cuoi hk%');
            })
            ->update(['practice_mode' => 'semester']);

        DB::table('exam_attempts')
            ->whereNull('practice_mode')
            ->where('type', 1)
            ->update(['practice_mode' => 'topic']);
    }

    public function down(): void
    {
        Schema::table('exam_attempts', function (Blueprint $table) {
            if (Schema::hasColumn('exam_attempts', 'practice_mode')) {
                $table->dropColumn('practice_mode');
            }
        });
    }
};

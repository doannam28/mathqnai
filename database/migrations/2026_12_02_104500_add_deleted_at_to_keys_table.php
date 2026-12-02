<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('keys', function (Blueprint $table) {
            if (!Schema::hasColumn('keys', 'deleted_at')) {
                $table->softDeletes();
            }
        });
    }

    public function down(): void
    {
        Schema::table('keys', function (Blueprint $table) {
            if (Schema::hasColumn('keys', 'deleted_at')) {
                $table->dropSoftDeletes();
            }
        });
    }
};

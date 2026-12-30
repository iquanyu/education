<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Phase 4 切片 8：跨课程转班记录迁移课次（老仓 class_transfers.lessons_moved 口径）
        Schema::table('class_transfers', function (Blueprint $table) {
            $table->unsignedInteger('lessons_moved')->default(0)->after('to_course_id');
        });
    }

    public function down(): void
    {
        Schema::table('class_transfers', function (Blueprint $table) {
            $table->dropColumn('lessons_moved');
        });
    }
};

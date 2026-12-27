<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (Schema::getTableListing() as $name) {
            if (! preg_match('/^posts_\d+$/', $name)) {
                continue;
            }
            // 给存量行保留 HTML，之后未声明格式的写入默认按纯文本处理。
            if (! Schema::hasColumn($name, 'content_version')) {
                Schema::table($name, fn (Blueprint $table) => $table->unsignedTinyInteger('content_version')->default(0));
            }
            DB::statement("ALTER TABLE $name ALTER COLUMN content_version SET DEFAULT 1");
        }
    }

    public function down(): void
    {
        foreach (Schema::getTableListing() as $name) {
            if (preg_match('/^posts_\d+$/', $name) && Schema::hasColumn($name, 'content_version')) {
                Schema::table($name, fn (Blueprint $table) => $table->dropColumn('content_version'));
            }
        }
    }
};

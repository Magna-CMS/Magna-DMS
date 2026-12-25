<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A comment may sit on a folder instead of a document: exactly one of
 * `document_id` / `folder_id` is set.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dms_comments', function (Blueprint $table): void {
            $table->string('document_id', 26)->nullable()->change();
            $table->string('folder_id', 26)->nullable()->index();
        });
    }

    public function down(): void
    {
        DB::table('dms_comments')->whereNotNull('folder_id')->delete();

        Schema::table('dms_comments', function (Blueprint $table): void {
            $table->dropIndex(['folder_id']);
            $table->dropColumn('folder_id');
            $table->string('document_id', 26)->nullable(false)->change();
        });
    }
};

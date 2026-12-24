<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A host record this workspace stands for ("practice" / its id), so a
        // host can find-or-create one workspace per record without a foreign key.
        Schema::table('dms_workspaces', function (Blueprint $table): void {
            $table->string('external_type', 40)->nullable();
            $table->string('external_id', 100)->nullable();
            $table->unique(['external_type', 'external_id']);
        });

        // A client is a label on a top-level folder; sub-folders inherit it.
        Schema::table('dms_folders', function (Blueprint $table): void {
            $table->string('client_ref', 100)->nullable()->index();
            $table->string('client_name', 200)->nullable();
        });

        // Which optional features a plan carries; null = all of them.
        Schema::table('dms_quota_grants', function (Blueprint $table): void {
            $table->json('features')->nullable();
        });

        Schema::create('dms_comments', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->string('workspace_id', 26)->index();
            $table->string('document_id', 26)->index();
            $table->string('user_id', 40)->nullable();
            $table->text('body');
            // Ids of the workspace members the comment names, not their names.
            $table->json('mentions')->nullable();
            $table->timestamp('edited_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dms_comments');

        Schema::table('dms_quota_grants', function (Blueprint $table): void {
            $table->dropColumn('features');
        });

        Schema::table('dms_folders', function (Blueprint $table): void {
            $table->dropIndex(['client_ref']);
            $table->dropColumn(['client_ref', 'client_name']);
        });

        Schema::table('dms_workspaces', function (Blueprint $table): void {
            $table->dropUnique(['external_type', 'external_id']);
            $table->dropColumn(['external_type', 'external_id']);
        });
    }
};

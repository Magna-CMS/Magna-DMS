<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /*
     * workspace_id is deliberately NOT a foreign key on the content tables: the
     * tenant is whatever the bound TenantContext says it is, so a host that
     * brings its own tenancy can bind it without these tables changing.
     */
    /** @var list<string> */
    private const TABLES = [
        'dms_workspaces', 'dms_workspace_members', 'dms_folders', 'dms_documents',
        'dms_document_versions', 'dms_assignments', 'dms_access_log', 'dms_quota_grants', 'dms_settings',
    ];

    public function up(): void
    {
        // This migration runs once, on a database that has never held Magna DMS.
        // A dms_* table already there belongs to another package that picked the
        // same prefix; creating over it would fail half way, and dropping it
        // would destroy someone else's data, so refuse before touching anything.
        $taken = array_values(array_filter(self::TABLES, static fn (string $table): bool => Schema::hasTable($table)));

        if ($taken !== []) {
            throw new RuntimeException(
                'Magna DMS cannot install: table(s) '.implode(', ', $taken).' already exist and were not created by it. '
                .'Another package is using the dms_ prefix; remove or rename those tables, or uninstall the other package, then migrate again.'
            );
        }

        Schema::create('dms_workspaces', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->string('name', 200);
            $table->string('created_by', 40)->nullable();
            $table->timestamps();
        });

        Schema::create('dms_workspace_members', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->string('workspace_id', 26)->index();
            $table->string('user_id', 40)->index();
            $table->string('role', 20);
            $table->timestamps();

            $table->unique(['workspace_id', 'user_id']);
        });

        Schema::create('dms_folders', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->string('workspace_id', 26)->index();
            $table->string('parent_id', 26)->nullable()->index();
            $table->string('name', 200);
            // Stable key for folders another plugin finds-or-creates through the
            // ManagedFolderStorage contract: the keys of the path down to this
            // folder, hashed when long.
            $table->string('system_key', 150)->nullable();
            $table->string('created_by', 40)->nullable();
            $table->timestamps();

            $table->unique(['workspace_id', 'system_key']);
        });

        Schema::create('dms_documents', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->string('workspace_id', 26)->index();
            $table->string('folder_id', 26)->index();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('document_type', 20)->default('other');
            $table->string('current_version_id', 26)->nullable();
            $table->string('uploaded_by', 40)->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('dms_document_versions', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->string('workspace_id', 26)->index();
            $table->string('document_id', 26);
            $table->unsignedInteger('version_number');
            $table->string('storage_path', 500);
            $table->string('file_name');
            $table->unsignedBigInteger('file_size');
            $table->string('mime_type', 150);
            $table->string('sha256', 64);
            $table->string('change_summary', 500)->nullable();
            $table->string('uploaded_by', 40)->nullable();
            $table->timestamps();

            $table->unique(['document_id', 'version_number']);
        });

        Schema::create('dms_assignments', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->string('workspace_id', 26)->index();
            $table->string('assignable_type', 20);
            $table->string('assignable_id', 26);
            $table->string('user_id', 40);
            $table->string('permission', 20);
            $table->string('assigned_by', 40)->nullable();
            $table->timestamps();

            $table->unique(['assignable_type', 'assignable_id', 'user_id']);
            $table->index(['workspace_id', 'user_id']);
        });

        Schema::create('dms_access_log', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->string('workspace_id', 26)->index();
            $table->string('document_id', 26)->nullable()->index();
            $table->string('user_id', 40)->nullable();
            $table->string('action', 20);
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->nullable();
        });

        // Plans are data: a workspace-level grant is a row here.
        Schema::create('dms_quota_grants', function (Blueprint $table): void {
            $table->string('workspace_id', 26)->primary();
            $table->boolean('enabled')->default(true);
            // null = unlimited
            $table->unsignedBigInteger('storage_mb')->nullable();
            $table->unsignedBigInteger('files')->nullable();
            $table->string('note', 500)->nullable();
            $table->string('granted_by', 40)->nullable();
            $table->timestamps();
        });

        Schema::create('dms_settings', function (Blueprint $table): void {
            $table->string('key', 100)->primary();
            $table->text('value')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['dms_workspace_members', 'dms_workspaces', 'dms_settings', 'dms_quota_grants', 'dms_access_log', 'dms_assignments', 'dms_document_versions', 'dms_documents', 'dms_folders'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};

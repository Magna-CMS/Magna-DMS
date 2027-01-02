<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A document is visible to a client only while it names that client here.
        Schema::table('dms_documents', function (Blueprint $table): void {
            $table->string('shared_client_ref', 100)->nullable();
            $table->dateTime('shared_at')->nullable();
            $table->string('shared_by', 40)->nullable();
            $table->index(['workspace_id', 'shared_client_ref']);
        });
    }

    public function down(): void
    {
        Schema::table('dms_documents', function (Blueprint $table): void {
            $table->dropIndex(['workspace_id', 'shared_client_ref']);
            $table->dropColumn(['shared_client_ref', 'shared_at', 'shared_by']);
        });
    }
};

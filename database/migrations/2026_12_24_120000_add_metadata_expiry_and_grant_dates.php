<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A client folder carries the facts a "project page" shows.
        Schema::table('dms_folders', function (Blueprint $table): void {
            $table->text('description')->nullable();
            $table->string('status', 20)->default('active');
            $table->date('starts_at')->nullable();
            $table->date('expires_at')->nullable()->index();
        });

        // Per-file expiry (an agreement, a licence). `expiry_notified_at` is the
        // scanner's memory so the host hears of each expiry once.
        Schema::table('dms_documents', function (Blueprint $table): void {
            $table->date('expires_at')->nullable()->index();
            $table->timestamp('expiry_notified_at')->nullable();
        });

        // A grant on a folder may be time-limited.
        Schema::table('dms_assignments', function (Blueprint $table): void {
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamp('expiry_notified_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('dms_assignments', function (Blueprint $table): void {
            $table->dropIndex(['expires_at']);
            $table->dropColumn(['expires_at', 'expiry_notified_at']);
        });

        Schema::table('dms_documents', function (Blueprint $table): void {
            $table->dropIndex(['expires_at']);
            $table->dropColumn(['expires_at', 'expiry_notified_at']);
        });

        Schema::table('dms_folders', function (Blueprint $table): void {
            $table->dropIndex(['expires_at']);
            $table->dropColumn(['description', 'status', 'starts_at', 'expires_at']);
        });
    }
};

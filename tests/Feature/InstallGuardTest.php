<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use Magna\Testing\PluginTestCase;

/** The first migration refuses a database where another package already owns dms_* tables. */
uses(PluginTestCase::class);

function dmsFirstMigration(): Migration
{
    $migration = require __DIR__.'/../../database/migrations/2026_12_24_100000_create_dms_tables.php';

    return $migration;
}

beforeEach(function (): void {
    test()->enablePlugin('magna-cms/dms');
});

it('refuses to install over dms tables that already exist, naming them', function (): void {
    expect(Schema::hasTable('dms_folders'))->toBeTrue();

    expect(fn () => dmsFirstMigration()->up())
        ->toThrow(RuntimeException::class, 'dms_folders');
});

it('creates nothing and drops nothing when it refuses', function (): void {
    Schema::dropIfExists('dms_settings');

    try {
        dmsFirstMigration()->up();
    } catch (RuntimeException) {
        // expected: the other tables are still there
    }

    expect(Schema::hasTable('dms_settings'))->toBeFalse()
        ->and(Schema::hasTable('dms_folders'))->toBeTrue();
});

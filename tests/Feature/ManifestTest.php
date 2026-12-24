<?php

declare(strict_types=1);

/**
 * The fork is a clean product: no trace of the client plugin it started from.
 */
$root = dirname(__DIR__, 2);

it('declares the magna-cms/dms package', function () use ($root): void {
    $composer = json_decode((string) file_get_contents($root.'/composer.json'), true);
    $manifest = json_decode((string) file_get_contents($root.'/magna.json'), true);

    expect($composer['name'])->toBe('magna-cms/dms')
        ->and($composer['autoload']['psr-4'])->toBe(['Magna\\Dms\\' => 'src/'])
        ->and($manifest['name'])->toBe('magna-cms/dms')
        ->and($manifest['entry'])->toBe('Magna\\Dms\\MagnaDmsPlugin')
        ->and($manifest)->not->toHaveKey('requires');
});

it('keeps every manifest table listed for uninstall', function () use ($root): void {
    $manifest = json_decode((string) file_get_contents($root.'/magna.json'), true);
    $migrations = '';

    foreach (glob($root.'/database/migrations/*.php') ?: [] as $file) {
        $migrations .= (string) file_get_contents($file);
    }

    preg_match_all("/Schema::create\('([a-z_]+)'/", $migrations, $created);

    expect($manifest['uninstall']['tables'])->toEqualCanonicalizing($created[1]);
});

it('carries no reference to the client plugin it was forked from', function () use ($root): void {
    $needle = 'ro'.'ya';
    $hits = [];

    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));

    foreach ($iterator as $file) {
        $path = str_replace('\\', '/', (string) $file);

        if (str_contains($path, '/vendor/') || str_contains($path, '/node_modules/') || str_contains($path, '/.git/') || $file->getFilename() === basename(__FILE__)) {
            continue;
        }

        if (stripos((string) file_get_contents($path), $needle) !== false || stripos($path, $needle) !== false) {
            $hits[] = substr($path, strlen($root));
        }
    }

    expect($hits)->toBe([]);
});

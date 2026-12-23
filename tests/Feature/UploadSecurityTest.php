<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Magna\Dms\Models\DocumentVersion;
use Magna\Testing\PluginTestCase;

require_once __DIR__.'/../Support/helpers.php';

/**
 * The repository refuses server scripts and native executables on the way in.
 * Files are stored under a generated name and only streamed back as
 * attachments, so this is defence in depth.
 */
uses(PluginTestCase::class);

beforeEach(function (): void {
    dmsBoot();
    dmsGrant('01WORKSPACEAAAAAAAAAAAAAAAAA');
    [, $this->token] = dmsMember('01WORKSPACEAAAAAAAAAAAAAAAAA');
    $this->folder = dmsFolder('01WORKSPACEAAAAAAAAAAAAAAAAA');
});

it('refuses blocked extensions', function (string $name): void {
    $this->withToken($this->token)
        ->postJson('/api/v1/dms/folders/'.$this->folder->id.'/documents', ['file' => UploadedFile::fake()->create($name, 4)])
        ->assertStatus(422)->assertJsonValidationErrors('file');

    expect(DocumentVersion::acrossAllWorkspaces()->count())->toBe(0);
    expect(Storage::disk('magna_dms')->allFiles())->toBe([]);
})->with(['shell.php', 'run.exe', 'x.PHTML', 'deploy.sh', 'payload.js', 'macro.vbs']);

it('accepts ordinary office and image files', function (string $name): void {
    $this->withToken($this->token)
        ->postJson('/api/v1/dms/folders/'.$this->folder->id.'/documents', ['file' => UploadedFile::fake()->create($name, 4)])
        ->assertCreated();
})->with(['a.pdf', 'sheet.xlsx', 'scan.jpg', 'ledger.csv', 'photo.webp']);

it('refuses a file over the size cap', function (): void {
    config(['dms.max_upload_kilobytes' => 10]);

    $this->withToken($this->token)
        ->postJson('/api/v1/dms/folders/'.$this->folder->id.'/documents', ['file' => UploadedFile::fake()->create('big.pdf', 50)])
        ->assertStatus(422);
});

it('requires a file', function (): void {
    $this->withToken($this->token)
        ->postJson('/api/v1/dms/folders/'.$this->folder->id.'/documents', ['title' => 'no file'])
        ->assertStatus(422)->assertJsonValidationErrors('file');
});

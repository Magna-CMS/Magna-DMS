<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Magna\Dms\Http\Controllers\AssignmentController;
use Magna\Dms\Http\Controllers\ClientController;
use Magna\Dms\Http\Controllers\CommentController;
use Magna\Dms\Http\Controllers\DocumentController;
use Magna\Dms\Http\Controllers\DownloadController;
use Magna\Dms\Http\Controllers\EntitlementController;
use Magna\Dms\Http\Controllers\ExpiringController;
use Magna\Dms\Http\Controllers\FolderController;
use Magna\Dms\Http\Controllers\MeController;
use Magna\Dms\Http\Controllers\RecycleBinController;
use Magna\Dms\Http\Controllers\ReportController;
use Magna\Dms\Http\Controllers\SearchController;
use Magna\Dms\Http\Controllers\SummaryController;
use Magna\Dms\Http\Controllers\UsageController;
use Magna\Dms\Http\Controllers\VersionController;
use Magna\Dms\Http\Controllers\WorkspaceController;
use Magna\Dms\Http\Controllers\WorkspaceMemberController;

/*
|--------------------------------------------------------------------------
| Magna DMS API
|--------------------------------------------------------------------------
| Core mounts this file at /api/v1/dms with the 'api' middleware group.
|
| Every route sits behind `magna.api:management` (bearer token). The workspace
| routes need only a signed-in user (that is how a first workspace is made);
| everything else is also behind `dms.entitled`: the caller must belong to a
| workspace and that workspace must hold the `documents` feature. Plans are
| data; the default plan is on and unlimited.
|
| Route-model binding runs before the token authenticates, so it resolves any
| workspace's row; DocumentAccess is what answers 404 for another workspace's.
*/

Route::middleware('magna.api:management')->group(function (): void {
    Route::get('/me', MeController::class)->name('dms.me');

    Route::get('/workspaces', [WorkspaceController::class, 'index'])->name('dms.workspaces.index');
    Route::post('/workspaces', [WorkspaceController::class, 'store'])->name('dms.workspaces.store');
    Route::get('/workspaces/{workspace}', [WorkspaceController::class, 'show'])->name('dms.workspaces.show');
    Route::put('/workspaces/{workspace}', [WorkspaceController::class, 'update'])->name('dms.workspaces.update');

    // What the plan allows. Not behind dms.entitled: a workspace with no plan reads this to learn its upsell.
    Route::get('/workspaces/{workspace}/entitlements', EntitlementController::class)->name('dms.workspaces.entitlements');
    Route::get('/workspaces/{workspace}/summary', SummaryController::class)->name('dms.workspaces.summary');
    Route::get('/workspaces/{workspace}/members', [WorkspaceMemberController::class, 'index'])->name('dms.workspaces.members.index');
    Route::post('/workspaces/{workspace}/members', [WorkspaceMemberController::class, 'store'])->name('dms.workspaces.members.store');
    Route::put('/workspaces/{workspace}/members/{userId}', [WorkspaceMemberController::class, 'update'])->name('dms.workspaces.members.update');
    Route::delete('/workspaces/{workspace}/members/{userId}', [WorkspaceMemberController::class, 'destroy'])->name('dms.workspaces.members.destroy');
});

Route::middleware(['magna.api:management', 'dms.entitled'])->group(function (): void {
    Route::get('/usage', UsageController::class)->name('dms.usage');
    Route::get('/expiring', ExpiringController::class)->name('dms.expiring');
    Route::get('/reports', ReportController::class)->name('dms.reports');

    Route::get('/clients', [ClientController::class, 'index'])->name('dms.clients.index');
    Route::post('/clients', [ClientController::class, 'store'])->name('dms.clients.store');
    Route::get('/clients/{client}/overview', [ClientController::class, 'overview'])->name('dms.clients.overview');
    Route::get('/folders', [FolderController::class, 'index'])->name('dms.folders.index');
    Route::post('/folders', [FolderController::class, 'store'])->name('dms.folders.store');
    Route::get('/folders/{folder}', [FolderController::class, 'show'])->name('dms.folders.show');
    Route::put('/folders/{folder}', [FolderController::class, 'update'])->name('dms.folders.update');
    Route::delete('/folders/{folder}', [FolderController::class, 'destroy'])->name('dms.folders.destroy');

    Route::get('/folders/{folder}/documents', [DocumentController::class, 'index'])->name('dms.documents.index');
    Route::post('/folders/{folder}/documents', [DocumentController::class, 'store'])->name('dms.documents.store');
    Route::get('/documents/{document}', [DocumentController::class, 'show'])->name('dms.documents.show');
    Route::put('/documents/{document}', [DocumentController::class, 'update'])->name('dms.documents.update');
    Route::delete('/documents/{document}', [DocumentController::class, 'destroy'])->name('dms.documents.destroy');

    Route::get('/documents/{document}/versions', [VersionController::class, 'index'])->name('dms.documents.versions.index');
    Route::post('/documents/{document}/versions', [VersionController::class, 'store'])->name('dms.documents.versions.store');

    // The only path to the stored bytes: authorised, logged, streamed.
    Route::get('/documents/{document}/download', DownloadController::class)->name('dms.documents.download');

    Route::get('/folders/{folder}/assignments', [AssignmentController::class, 'folderIndex'])->name('dms.folders.assignments.index');
    Route::post('/folders/{folder}/assignments', [AssignmentController::class, 'folderStore'])->name('dms.folders.assignments.store');
    Route::delete('/folders/{folder}/assignments/{userId}', [AssignmentController::class, 'folderDestroy'])->name('dms.folders.assignments.destroy');
    Route::get('/documents/{document}/assignments', [AssignmentController::class, 'documentIndex'])->name('dms.documents.assignments.index');
    Route::post('/documents/{document}/assignments', [AssignmentController::class, 'documentStore'])->name('dms.documents.assignments.store');
    Route::delete('/documents/{document}/assignments/{userId}', [AssignmentController::class, 'documentDestroy'])->name('dms.documents.assignments.destroy');

    Route::get('/search', SearchController::class)->middleware('throttle:60,1')->name('dms.search');

    Route::get('/recycle-bin', [RecycleBinController::class, 'index'])->name('dms.recycle-bin.index');
    Route::post('/recycle-bin/{documentId}/restore', [RecycleBinController::class, 'restore'])->name('dms.recycle-bin.restore');
    Route::delete('/recycle-bin/{documentId}', [RecycleBinController::class, 'purge'])->name('dms.recycle-bin.purge');
});

// Staff comments are an optional plan feature, so a plan without it answers 402.
Route::middleware(['magna.api:management', 'dms.entitled:documents.comments'])->group(function (): void {
    Route::get('/documents/{document}/comments', [CommentController::class, 'index'])->name('dms.documents.comments.index');
    Route::post('/documents/{document}/comments', [CommentController::class, 'store'])->name('dms.documents.comments.store');
    Route::get('/folders/{folder}/comments', [CommentController::class, 'folderIndex'])->name('dms.folders.comments.index');
    Route::post('/folders/{folder}/comments', [CommentController::class, 'folderStore'])->name('dms.folders.comments.store');
    Route::put('/comments/{comment}', [CommentController::class, 'update'])->name('dms.comments.update');
    Route::delete('/comments/{comment}', [CommentController::class, 'destroy'])->name('dms.comments.destroy');
});

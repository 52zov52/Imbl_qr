<?php

use App\Http\Controllers\Admin\AnalyticsController;
use App\Http\Controllers\Admin\AuditController;
use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\BackupController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\EditorApiController;
use App\Http\Controllers\Admin\MediaController;
use App\Http\Controllers\Admin\PageController;
use App\Http\Controllers\Admin\QrController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\TemplateController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Public\CatalogController;
use App\Http\Controllers\Public\HomeController;
use App\Http\Controllers\Public\PageController as PublicPageController;
use App\Http\Controllers\Public\QrController as PublicQrController;
use App\Http\Controllers\Public\SitemapController;
use Illuminate\Support\Facades\Route;

Route::middleware('visitor')->group(function (): void {
    Route::get('/', [HomeController::class, 'index'])->name('home');
    Route::get('/catalog', [CatalogController::class, 'index'])->name('catalog');
    Route::get('/p/{publicId}', [PublicPageController::class, 'show'])->name('public.page');
    Route::get('/qr/{publicId}.{format}', [PublicQrController::class, 'image'])
        ->where('format', 'png|svg|pdf')
        ->name('public.qr.image');
    Route::get('/q/{token}', [PublicQrController::class, 'scan'])->name('public.qr');
    Route::get('/sitemap.xml', [SitemapController::class, 'index'])->name('sitemap');
    Route::get('/robots.txt', fn () => response(
        'User-agent: *'.PHP_EOL
        .'Allow: /'.PHP_EOL
        .'Disallow: /admin'.PHP_EOL
        .'Disallow: /q/'.PHP_EOL
        .'Sitemap: '.url('/sitemap.xml').PHP_EOL,
        200,
        ['Content-Type' => 'text/plain; charset=UTF-8'],
    ));
});

Route::get('/admin/login', [AuthController::class, 'showLogin'])->name('admin.login')->middleware('guest');
Route::post('/admin/login', [AuthController::class, 'login'])->middleware(['guest', 'throttle:login'])->name('admin.login.submit');
Route::post('/admin/logout', [AuthController::class, 'logout'])->middleware('auth')->name('admin.logout');

Route::middleware(['auth', 'admin', 'password.changed'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function (): void {
        Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

        Route::get('/password', [AuthController::class, 'showChangePassword'])->name('password.edit');
        Route::put('/password', [AuthController::class, 'updateChangePassword'])->name('password.update');

        Route::get('/pages', [PageController::class, 'index'])->name('pages.index');
        Route::get('/pages/create', [PageController::class, 'create'])->name('pages.create');
        Route::post('/pages', [PageController::class, 'store'])->name('pages.store');
        Route::get('/pages/{page}/edit', [PageController::class, 'edit'])->name('pages.edit');
        Route::get('/pages/{page}/editor', [PageController::class, 'editor'])->name('pages.editor');
        Route::get('/pages/{page}/preview', [PageController::class, 'preview'])->name('pages.preview');
        Route::put('/pages/{page}', [PageController::class, 'update'])->name('pages.update');
        Route::post('/pages/{page}/publish', [PageController::class, 'publish'])->name('pages.publish');
        Route::post('/pages/{page}/status', [PageController::class, 'changeStatus'])->name('pages.status');
        Route::post('/pages/{page}/duplicate', [PageController::class, 'duplicate'])->name('pages.duplicate');
        Route::post('/pages/{page}/versions/{version}/restore', [PageController::class, 'restoreVersion'])->name('pages.versions.restore');
        Route::delete('/pages/{page}', [PageController::class, 'destroy'])->name('pages.destroy');
        Route::post('/pages/trashed/{page}/restore', [PageController::class, 'restoreDeleted'])->name('pages.restore');

        Route::get('/pages/{page}/qr', [QrController::class, 'show'])->name('pages.qr');
        Route::put('/pages/{page}/qr', [QrController::class, 'update'])->name('pages.qr.update');
        Route::get('/pages/{page}/qr/{format}', [QrController::class, 'image'])
            ->where('format', 'png|svg|pdf')
            ->name('pages.qr.image');

        Route::get('/media', [MediaController::class, 'index'])->name('media.index');
        Route::post('/media', [MediaController::class, 'store'])->name('media.store')->middleware('throttle:uploads');
        Route::delete('/media/{asset}', [MediaController::class, 'destroy'])->name('media.destroy');

        Route::get('/templates', [TemplateController::class, 'index'])->name('templates.index');
        Route::get('/templates/create', [TemplateController::class, 'create'])->name('templates.create');
        Route::post('/templates', [TemplateController::class, 'store'])->name('templates.store');
        Route::get('/templates/{template}/edit', [TemplateController::class, 'edit'])->name('templates.edit');
        Route::put('/templates/{template}', [TemplateController::class, 'update'])->name('templates.update');
        Route::delete('/templates/{template}', [TemplateController::class, 'destroy'])->name('templates.destroy');

        Route::get('/analytics', [AnalyticsController::class, 'index'])->name('analytics.index');
        Route::get('/analytics/export', [AnalyticsController::class, 'export'])->name('analytics.export');

        Route::middleware('superadmin')->group(function (): void {
            Route::get('/users', [UserController::class, 'index'])->name('users.index');
            Route::get('/users/create', [UserController::class, 'create'])->name('users.create');
            Route::post('/users', [UserController::class, 'store'])->name('users.store');
            Route::get('/users/{user}/edit', [UserController::class, 'edit'])->name('users.edit');
            Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');
            Route::post('/users/{user}/reset-password', [UserController::class, 'resetPassword'])->name('users.password');
            Route::post('/users/{user}/block', [UserController::class, 'block'])->name('users.block');
            Route::post('/users/{user}/unblock', [UserController::class, 'unblock'])->name('users.unblock');
            Route::delete('/users/{user}', [UserController::class, 'destroy'])->name('users.destroy');

            Route::get('/settings', [SettingsController::class, 'index'])->name('settings.index');
            Route::put('/settings', [SettingsController::class, 'update'])->name('settings.update');

            Route::get('/audit', [AuditController::class, 'index'])->name('audit.index');

            Route::get('/backups', [BackupController::class, 'index'])->name('backups.index');
            Route::post('/backups', [BackupController::class, 'store'])->name('backups.store');
            Route::get('/backups/{backup}/download', [BackupController::class, 'download'])->name('backups.download');
            Route::delete('/backups/{backup}', [BackupController::class, 'destroy'])->name('backups.destroy');
        });
    });

Route::middleware(['auth', 'admin', 'password.changed'])
    ->prefix('api/v1/admin')
    ->name('api.v1.admin.')
    ->group(function (): void {
        Route::get('/pages/{page}/editor/document', [EditorApiController::class, 'getDocument'])->name('pages.editor.document');
        Route::post('/pages/{page}/editor/lock', [EditorApiController::class, 'acquireLock'])->name('pages.editor.lock');
        Route::post('/pages/{page}/editor/heartbeat', [EditorApiController::class, 'heartbeat'])->name('pages.editor.heartbeat');
        Route::delete('/pages/{page}/editor/lock', [EditorApiController::class, 'releaseLock'])->name('pages.editor.unlock');
        // Beacon/unload sends a POST with keepalive; the DELETE route stays for API clients.
        Route::post('/pages/{page}/editor/lock/release', [EditorApiController::class, 'releaseLock'])->name('pages.editor.unlock-beacon');
        Route::put('/pages/{page}/editor/document', [EditorApiController::class, 'saveDocument'])->name('pages.editor.save')->middleware('throttle:editor-writes');
        Route::post('/pages/{page}/editor/publish', [EditorApiController::class, 'publish'])->name('pages.editor.publish');

        Route::get('/media', [MediaController::class, 'index'])->name('media.index');
        Route::post('/media', [MediaController::class, 'store'])->name('media.store')->middleware('throttle:uploads');
    });

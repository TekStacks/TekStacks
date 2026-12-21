<?php

use App\Http\Controllers\Install\InstallAddressController;
use App\Http\Controllers\Install\InstallCompanyController;
use App\Http\Controllers\Install\InstallDatabaseController;
use App\Http\Controllers\Install\InstallGateController;
use App\Http\Controllers\Install\InstallImportController;
use App\Http\Controllers\Install\InstallMailController;
use App\Http\Controllers\Install\InstallRedisController;
use App\Http\Controllers\Install\InstallRestoreController;
use App\Http\Controllers\Install\InstallStorageController;
use App\Http\Middleware\EnsureInstallOpen;
use App\Http\Middleware\EnsureInstallUnlocked;
use Illuminate\Support\Facades\Route;

/*
 * The browser installer, mounted by bootstrap/app.php only while the install is unsealed with a token on disk
 * (App\Install\InstallWindow). EnsureInstallOpen is the 404 backstop for a route cache built while it was open.
 */
Route::middleware(['web', EnsureInstallOpen::class])->prefix('install')->name('install.')->group(function (): void {
    Route::get('/', [InstallGateController::class, 'show'])->name('gate');
    Route::post('/', [InstallGateController::class, 'unlock'])->name('unlock');

    // Each step past the gate, only in a browser session the token unlocked.
    Route::middleware(EnsureInstallUnlocked::class)->group(function (): void {
        Route::post('start', [InstallGateController::class, 'start'])->name('start');
        Route::post('change', [InstallGateController::class, 'change'])->name('change');
        Route::get('database', [InstallDatabaseController::class, 'show'])->name('database.show');
        Route::post('database', [InstallDatabaseController::class, 'store'])->name('database');
        Route::post('address', [InstallAddressController::class, 'store'])->name('address');
        Route::get('redis', [InstallRedisController::class, 'show'])->name('redis.show');
        Route::post('redis', [InstallRedisController::class, 'store'])->name('redis');
        Route::post('redis/skip', [InstallRedisController::class, 'skip'])->name('redis.skip');
        Route::post('mail', [InstallMailController::class, 'store'])->name('mail');
        Route::post('mail/skip', [InstallMailController::class, 'skip'])->name('mail.skip');
        Route::post('storage', [InstallStorageController::class, 'store'])->name('storage');
        Route::post('storage/local', [InstallStorageController::class, 'local'])->name('storage.local');
        Route::post('company', [InstallCompanyController::class, 'store'])->name('company');
        Route::post('restore/piece', [InstallRestoreController::class, 'piece'])->name('restore.piece');
        Route::post('restore', [InstallRestoreController::class, 'store'])->name('restore');
        Route::post('import/piece', [InstallImportController::class, 'piece'])->name('import.piece');
        Route::post('import', [InstallImportController::class, 'store'])->name('import');
        Route::post('import/finish', [InstallImportController::class, 'finish'])->name('import.finish');
    });
});

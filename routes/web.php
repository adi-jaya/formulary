<?php

declare(strict_types=1);

use App\Http\Controllers\FormularyManagementController;
use App\Http\Controllers\PasscodeAuthController;
use App\Http\Controllers\PrincipalOfferAdminController;
use App\Http\Controllers\PrincipalPortalController;
use App\Http\Controllers\ProposalController;
use App\Http\Controllers\ProposalExportController;
use App\Http\Controllers\ProposalItemController;
use App\Http\Controllers\ProposalRecapController;
use App\Http\Controllers\ProposalReviewController;
use App\Http\Controllers\SuggestionController;
use Illuminate\Support\Facades\Route;

Route::get('/gate', [PasscodeAuthController::class, 'showGate'])->name('auth.gate');
Route::post('/auth/passcode', [PasscodeAuthController::class, 'verify'])
    ->middleware('throttle:15,1')
    ->name('auth.passcode.verify');
Route::post('/auth/logout', [PasscodeAuthController::class, 'logout'])->name('auth.logout');
Route::post('/auth/reviewer-name', [PasscodeAuthController::class, 'updateReviewerName'])
    ->middleware(['formulary.auth', 'formulary.admin'])
    ->name('auth.reviewer-name.update');
Route::get('/auth/keep-alive', [PasscodeAuthController::class, 'keepAlive'])
    ->middleware(['formulary.auth', 'throttle:30,1'])
    ->name('auth.keep-alive');

Route::middleware(['formulary.auth', 'formulary.admin'])->prefix('management')->name('management.')->group(function (): void {
    Route::get('/', [FormularyManagementController::class, 'index'])->name('index');
    Route::put('/period', [FormularyManagementController::class, 'updatePeriod'])->name('period.update');
    Route::post('/passcodes/generate-all', [FormularyManagementController::class, 'generateAllPasscodes'])->name('passcodes.generate-all');
    Route::post('/passcodes/{doctor}/regenerate', [FormularyManagementController::class, 'regeneratePasscode'])->name('passcodes.regenerate');
    Route::patch('/passcodes/{doctor}/wa-status', [FormularyManagementController::class, 'updateWaStatus'])->name('passcodes.wa-status');
    Route::post('/sync-sik2', [FormularyManagementController::class, 'syncSik2'])->name('sync-sik2');
});

Route::middleware(['formulary.auth', 'formulary.doctor'])->group(function (): void {
    Route::get('/', [ProposalController::class, 'create'])->name('proposals.create');
    Route::post('/proposals', [ProposalController::class, 'store'])
        ->middleware('throttle:30,1')
        ->name('proposals.store');
});

Route::middleware('formulary.auth')->group(function (): void {
    Route::get('/recap', [ProposalRecapController::class, 'index'])->name('proposals.index');
    Route::post('/proposals/items', [ProposalItemController::class, 'store'])->name('proposals.items.store');
    Route::patch('/proposals/items/{item}', [ProposalItemController::class, 'update'])->name('proposals.items.update');
    Route::delete('/proposals/items/{item}', [ProposalItemController::class, 'destroy'])->name('proposals.items.destroy');
});

Route::patch('/proposals/items/{item}/review', [ProposalReviewController::class, 'update'])
    ->middleware(['formulary.auth', 'formulary.admin'])
    ->name('proposals.items.review');

Route::prefix('exports')->middleware(['formulary.auth', 'formulary.admin'])->name('exports.')->group(function (): void {
    Route::get('/batch.xlsx', [ProposalExportController::class, 'batchXlsx'])->name('batch.xlsx');
    Route::get('/principle', [ProposalExportController::class, 'principle'])->name('principle');
});

Route::prefix('api/suggestions')->middleware('formulary.auth')->group(function (): void {
    Route::get('/doctors', [SuggestionController::class, 'doctors'])
        ->middleware('formulary.admin')
        ->name('suggestions.doctors');
    Route::get('/medicines', [SuggestionController::class, 'medicines'])->name('suggestions.medicines');
    Route::get('/principals', [SuggestionController::class, 'principals'])->name('suggestions.principals');
});

Route::middleware(['formulary.auth', 'formulary.admin'])
    ->prefix('principle-offers')
    ->name('principle-offers.')
    ->group(function (): void {
        Route::get('/', [PrincipalOfferAdminController::class, 'index'])->name('index');
        Route::put('/period-settings', [PrincipalOfferAdminController::class, 'updatePeriodSettings'])->name('period-settings.update');
        Route::post('/invitations/generate-all', [PrincipalOfferAdminController::class, 'generateAllInvitations'])->name('invitations.generate-all');
        Route::post('/invitations/regenerate', [PrincipalOfferAdminController::class, 'regenerateInvitation'])->name('invitations.regenerate');
        Route::patch('/invitations/{invitation}/wa-status', [PrincipalOfferAdminController::class, 'updateWaStatus'])->name('invitations.wa-status');
        Route::patch('/invitations/{invitation}/access', [PrincipalOfferAdminController::class, 'updateAccess'])->name('invitations.access');
        Route::put('/contacts', [PrincipalOfferAdminController::class, 'saveContact'])->name('contacts.save');
        Route::get('/invitations/{invitation}', [PrincipalOfferAdminController::class, 'show'])->name('invitations.show');
        Route::post('/invitations/{invitation}/apply', [PrincipalOfferAdminController::class, 'applyToRecap'])->name('invitations.apply');
    });

Route::prefix('penawaran')
    ->name('portal.principle.')
    ->group(function (): void {
        Route::get('/{token}', [PrincipalPortalController::class, 'show'])
            ->middleware('throttle:60,1')
            ->name('show');
        Route::post('/{token}/save', [PrincipalPortalController::class, 'save'])
            ->middleware('throttle:30,1')
            ->name('save');
        Route::get('/{token}/export.xlsx', [PrincipalPortalController::class, 'exportXlsx'])
            ->middleware('throttle:20,1')
            ->name('export.xlsx');
    });

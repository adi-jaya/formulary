<?php

declare(strict_types=1);

use App\Http\Controllers\FormularyManagementController;
use App\Http\Controllers\PasscodeAuthController;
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

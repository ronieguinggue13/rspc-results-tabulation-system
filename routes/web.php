<?php

use App\Http\Controllers\ContestantRegistrationController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\JudgeScoreSheetController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/dashboard', DashboardController::class)
    ->middleware(['auth', 'verified'])
    ->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

Route::middleware(['auth', 'verified', 'role:super_admin|RTWG_admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('/registrations', [ContestantRegistrationController::class, 'index'])
            ->name('registrations.index');
        Route::post('/registrations/import', [ContestantRegistrationController::class, 'import'])
            ->name('registrations.import');
        Route::get('/contests/{contest}/registrations', [ContestantRegistrationController::class, 'show'])
            ->name('registrations.show');
        Route::get('/contests/{contest}/registrations/create', [ContestantRegistrationController::class, 'create'])
            ->name('registrations.create');
        Route::post('/contests/{contest}/registrations', [ContestantRegistrationController::class, 'store'])
            ->name('registrations.store');
    });

Route::middleware(['auth', 'verified', 'role:judge'])
    ->prefix('judge')
    ->name('judge.')
    ->group(function () {
        Route::get('/score-sheets', [JudgeScoreSheetController::class, 'index'])
            ->name('score-sheets.index');
        Route::get('/contests/{contest}/phases/{phase?}', [JudgeScoreSheetController::class, 'edit'])
            ->whereNumber('phase')
            ->name('score-sheets.edit');
        Route::post('/contests/{contest}/phases/{phase?}', [JudgeScoreSheetController::class, 'update'])
            ->whereNumber('phase')
            ->name('score-sheets.update');
    });

require __DIR__.'/auth.php';

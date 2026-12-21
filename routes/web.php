<?php

use App\Http\Controllers\AcademyActivityController;
use App\Http\Controllers\AcademyBrandingController;
use App\Http\Controllers\AcademyCertificateController;
use App\Http\Controllers\AcademyCliniquingController;
use App\Http\Controllers\AcademyController;
use App\Http\Controllers\AcademyLibraryController;
use App\Http\Controllers\AcademyLearnerFlagController;
use App\Http\Controllers\AcademyRegistrarController;
use App\Http\Controllers\AdminScoreEntryController;
use App\Http\Controllers\AdminSettingController;
use App\Http\Controllers\BroadcastSpecialAwardsDashboardController;
use App\Http\Controllers\CoachSchoolController;
use App\Http\Controllers\ContestantPenaltyController;
use App\Http\Controllers\ContestantRegistrationController;
use App\Http\Controllers\ContestAssignmentController;
use App\Http\Controllers\CriterionController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EventStandingDashboardController;
use App\Http\Controllers\JudgeScoreSheetController;
use App\Http\Controllers\LearnerContestantController;
use App\Http\Controllers\MasterlistController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PublicResultsController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ScannedScoreSheetController;
use App\Http\Controllers\SchoolPaperDashboardController;
use App\Http\Controllers\SchoolPaperOffenseController;
use App\Http\Controllers\SpecialAwardOverrideController;
use App\Http\Controllers\SpecialAwardPublicationController;
use App\Http\Controllers\StandingPublicationController;
use App\Http\Controllers\TabulationController;
use App\Http\Controllers\ValidatorController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/dashboard', DashboardController::class)
    ->middleware(['auth', 'verified'])
    ->name('dashboard');

Route::middleware(['auth', 'verified', 'role:super_admin|RTWG_admin|registrar'])->prefix('academy')->name('academy.')->group(function () {
    Route::get('/', [AcademyController::class, 'index'])->name('index');
    Route::get('/logo', [AcademyController::class, 'logo'])->name('logo');
    Route::get('/branding/{asset}', [AcademyBrandingController::class, 'show'])->name('branding.show');
    Route::post('/learner-flags', [AcademyLearnerFlagController::class, 'update'])->name('learner-flags.update');
    Route::get('/library', [AcademyLibraryController::class, 'index'])->name('library.index');
    Route::post('/library', [AcademyLibraryController::class, 'store'])->name('library.store');
    Route::get('/library/{item}', [AcademyLibraryController::class, 'download'])->name('library.download');
    Route::post('/library/{item}/inspect', [AcademyLibraryController::class, 'inspect'])->name('library.inspect');
    Route::get('/library/{item}/page/{page}', [AcademyLibraryController::class, 'page'])->whereNumber('page')->name('library.page');
});

Route::middleware(['auth', 'verified', 'role:super_admin|registrar'])->prefix('academy')->name('academy.')->group(function () {
    Route::get('/activities', [AcademyActivityController::class, 'index'])->name('activities.index');
    Route::post('/activities', [AcademyActivityController::class, 'store'])->name('activities.store');
    Route::get('/activities/{activity}', [AcademyActivityController::class, 'show'])->name('activities.show');
    Route::post('/activities/{activity}/current', [AcademyActivityController::class, 'setCurrent'])->name('activities.current');
    Route::post('/activities/{activity}/attendance', [AcademyActivityController::class, 'attendance'])->name('activities.attendance');
    Route::get('/activities/{activity}/attendance-sheet', [AcademyActivityController::class, 'attendanceSheet'])->name('activities.attendance-sheet');
    Route::match(['get', 'post'], '/activities/{activity}/meal-attendance-sheet', [AcademyActivityController::class, 'mealAttendanceSheet'])->name('activities.meal-attendance-sheet');
    Route::post('/activities/{activity}/exclude', [AcademyActivityController::class, 'exclude'])->name('activities.exclude');
    Route::post('/activities/{activity}/restore', [AcademyActivityController::class, 'restore'])->name('activities.restore');
    Route::get('/registrar', [AcademyRegistrarController::class, 'index'])->name('registrar.index');
    Route::get('/registrar/attendance', [AcademyRegistrarController::class, 'attendance'])->name('registrar.attendance');
    Route::match(['get', 'post'], '/registrar/id-cards', [AcademyRegistrarController::class, 'idCards'])->name('registrar.id-cards');
    Route::post('/registrar/twgs', [AcademyRegistrarController::class, 'storeTwg'])->name('registrar.twgs.store');
    Route::post('/registrar/twgs/import', [AcademyRegistrarController::class, 'importTwgs'])->name('registrar.twgs.import');
    Route::put('/registrar/twgs/{twg}', [AcademyRegistrarController::class, 'updateTwg'])->name('registrar.twgs.update');
    Route::delete('/registrar/twgs/{twg}', [AcademyRegistrarController::class, 'destroyTwg'])->name('registrar.twgs.destroy');
    Route::post('/registrar/checklist', [AcademyRegistrarController::class, 'updateChecklist'])->name('registrar.checklist.update');
    Route::post('/branding/{asset}', [AcademyBrandingController::class, 'upload'])->name('branding.upload');
});

Route::middleware(['auth', 'verified', 'role:super_admin|RTWG_admin'])->prefix('academy')->name('academy.')->group(function () {
    Route::get('/cliniquing', [AcademyCliniquingController::class, 'index'])->name('cliniquing.index');
    Route::patch('/cliniquing/{contest}/{contestant}/{teamMember?}', [AcademyCliniquingController::class, 'update'])->name('cliniquing.update');
});

Route::middleware(['auth', 'verified', 'role:super_admin'])->prefix('academy')->name('academy.')->group(function () {
    Route::post('/logo', [AcademyController::class, 'uploadLogo'])->name('logo.upload');
    Route::post('/event-field', [AcademyController::class, 'updateEventField'])->name('event-field.update');
    Route::get('/certificates', [AcademyCertificateController::class, 'create'])->name('certificates.create');
    Route::post('/certificates/print', [AcademyCertificateController::class, 'print'])->name('certificates.print');
    Route::get('/activities/{activity}/certificates', [AcademyCertificateController::class, 'activity'])->name('certificates.activity');
    Route::post('/activities/{activity}/certificates', [AcademyCertificateController::class, 'printActivity'])->name('certificates.activity.print');
});

Route::get('/dashboard/school-papers', SchoolPaperDashboardController::class)
    ->middleware(['auth', 'verified', 'role:super_admin|RTWG_admin|tabulator'])
    ->name('dashboard.school-papers');

Route::get('/dashboard/school-papers/report', [SchoolPaperDashboardController::class, 'report'])
    ->middleware(['auth', 'verified', 'role:super_admin|RTWG_admin|tabulator'])
    ->name('dashboard.school-papers.report');

Route::middleware(['auth', 'verified', 'role:super_admin|RTWG_admin|tabulator'])
    ->prefix('dashboards')
    ->name('dashboards.')
    ->group(function () {
        Route::get('/individual', [EventStandingDashboardController::class, 'individual'])
            ->name('individual');
        Route::get('/group', [EventStandingDashboardController::class, 'group'])
            ->name('group');
        Route::get('/combined', [EventStandingDashboardController::class, 'combined'])
            ->name('combined');
        Route::get('/broadcast-special-awards', BroadcastSpecialAwardsDashboardController::class)
            ->name('broadcast-special-awards');
        Route::get('/broadcast-special-awards/print', [BroadcastSpecialAwardsDashboardController::class, 'printBroadcast'])
            ->name('broadcast-special-awards.print');
        Route::get('/publishing-special-awards', [BroadcastSpecialAwardsDashboardController::class, 'publishing'])
            ->name('publishing-special-awards');
        Route::get('/publishing-special-awards/print', [BroadcastSpecialAwardsDashboardController::class, 'printPublishing'])
            ->name('publishing-special-awards.print');
        Route::get('/{type}/standings/print', [EventStandingDashboardController::class, 'report'])
            ->whereIn('type', ['individual', 'group', 'combined'])
            ->name('standings.print');
        Route::get('/{type}/standings/excel', [EventStandingDashboardController::class, 'export'])
            ->whereIn('type', ['individual', 'group', 'combined'])
            ->name('standings.excel');
    });

Route::middleware(['auth', 'verified', 'role:super_admin|judge'])->group(function () {
    Route::get('/contests/{contest}/scanned-score-sheets', [ScannedScoreSheetController::class, 'index'])
        ->name('scanned-score-sheets.index');
    Route::get('/scanned-score-sheets/{scan}', [ScannedScoreSheetController::class, 'download'])
        ->name('scanned-score-sheets.download');
});

Route::post('/contests/{contest}/scanned-score-sheets', [ScannedScoreSheetController::class, 'store'])
    ->middleware(['auth', 'verified', 'role:super_admin'])
    ->name('scanned-score-sheets.store');

Route::middleware(['auth', 'verified', 'role:validator|super_admin|RTWG_admin'])
    ->prefix('validator')
    ->name('validator.')
    ->group(function () {
        Route::get('/', [ValidatorController::class, 'index'])
            ->name('index');
        Route::get('/categories/results', [ValidatorController::class, 'printCategoryResults'])
            ->name('categories.results');
        Route::get('/categories/phase-comparison', [ValidatorController::class, 'printCategoryComparisons'])
            ->name('categories.phase-comparison');
        Route::post('/contests/{contest}/confirm', [ValidatorController::class, 'confirm'])
            ->name('confirm');
        Route::post('/contests/{contest}/publish', [ValidatorController::class, 'publish'])
            ->name('publish');
        Route::post('/contests/{contest}/unlock', [ValidatorController::class, 'unlock'])
            ->name('unlock');
        Route::get('/contests/{contest}/ties', [ValidatorController::class, 'ties'])
            ->name('ties');
        Route::post('/contests/{contest}/ties/{rankSum}', [ValidatorController::class, 'resolveTie'])
            ->whereNumber('rankSum')
            ->name('ties.resolve');
        Route::delete('/contests/{contest}/ties/{rankSum}', [ValidatorController::class, 'reopenTie'])
            ->whereNumber('rankSum')
            ->name('ties.reopen');
        Route::post('/contests/{contest}/phases/{phase}/verify', [ValidatorController::class, 'verifyPhase'])
            ->whereNumber('phase')
            ->name('phase.verify');
        Route::post('/contests/{contest}/phases/{phase}/retract', [ValidatorController::class, 'retractPhase'])
            ->whereNumber('phase')
            ->name('phase.retract');
        Route::get('/contests/{contest}/phases/{phase}/preview', [ValidatorController::class, 'previewPhase'])
            ->whereNumber('phase')
            ->name('phase.preview');
        Route::get('/contests/{contest}/group-preview', [ValidatorController::class, 'previewGroup'])
            ->name('group.preview');
        Route::get('/contests/{contest}/phases/compare', [ValidatorController::class, 'comparePhases'])
            ->name('phase.compare');
        Route::get('/contests/{contest}/phases/compare/print', [ValidatorController::class, 'printPhaseComparison'])
            ->name('phase.compare.print');
        Route::get('/contests/{contest}/phases/{phase}/results', [ValidatorController::class, 'printPhaseResults'])
            ->whereNumber('phase')
            ->name('phase.results');
        Route::get('/contests/{contest}/results', [ValidatorController::class, 'printFinalResults'])
            ->name('results');
        Route::get('/contests/{contest}/preliminary-ranking', [ValidatorController::class, 'printPreliminaryRanking'])
            ->name('ranking.print');
        Route::get('/blind-codes', [ValidatorController::class, 'printBlindCodes'])
            ->name('blind-codes');
        Route::get('/blind-code-stickers', [ValidatorController::class, 'printBlindCodeStickers'])
            ->name('blind-code-stickers');
        Route::get('/contests/{contest}/phase-2-codes', [ValidatorController::class, 'printPhaseTwoCodes'])
            ->name('phase-two-codes');
    });

Route::middleware('cache.headers:private;no_store')->group(function () {
    Route::get('/results', [PublicResultsController::class, 'index'])
        ->name('public.results.index');
    Route::get('/results/presentation', [PublicResultsController::class, 'presentation'])
        ->middleware(['auth', 'verified', 'role:presenter'])
        ->name('public.results.presentation');
    Route::get('/results/{contest}', [PublicResultsController::class, 'show'])
        ->name('public.results.show');
});

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

Route::middleware(['auth', 'verified', 'role:super_admin|RTWG_admin|registrar'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('/learners', [LearnerContestantController::class, 'index'])
            ->name('learners.index');
        Route::post('/learners', [LearnerContestantController::class, 'store'])
            ->name('learners.store');
        Route::post('/learners/{learnerContestant}/history', [LearnerContestantController::class, 'addHistory'])
            ->name('learners.history.store');
        Route::get('/registrations', [ContestantRegistrationController::class, 'index'])
            ->name('registrations.index');
        Route::get('/registrations/print-batch', [ContestantRegistrationController::class, 'printBatch'])
            ->name('registrations.print-batch');
        Route::get('/registrations/print-individual-blind-codes', [ContestantRegistrationController::class, 'printIndividualBlindCodes'])
            ->name('registrations.print-individual-blind-codes');
        Route::get('/registrations/print-group-blind-codes', [ContestantRegistrationController::class, 'printGroupBlindCodes'])
            ->name('registrations.print-group-blind-codes');
        Route::post('/registrations/import', [ContestantRegistrationController::class, 'import'])
            ->name('registrations.import');
        Route::delete('/registrations/bulk-clear', [ContestantRegistrationController::class, 'clearSelected'])
            ->name('registrations.bulk-clear');
        Route::get('/contests/{contest}/registrations', [ContestantRegistrationController::class, 'show'])
            ->name('registrations.show');
        Route::get('/contests/{contest}/registrations/print', [ContestantRegistrationController::class, 'printList'])
            ->name('registrations.print');
        Route::get('/contests/{contest}/registrations/print-phase-codes', [ContestantRegistrationController::class, 'printPhaseCodes'])
            ->name('registrations.print-phase-codes');
        Route::post('/contests/{contest}/registrations/print-phase-codes', [ContestantRegistrationController::class, 'regeneratePhaseCodes'])
            ->name('registrations.regenerate-phase-codes');
        Route::get('/contests/{contest}/registrations/group-roster.xlsx', [ContestantRegistrationController::class, 'exportGroupRoster'])
            ->name('registrations.group-roster-export');
        Route::delete('/contests/{contest}/registrations/entries', [ContestantRegistrationController::class, 'clearSelectedEntries'])
            ->name('registrations.entries.clear');
        Route::get('/contests/{contest}/registrations/create', [ContestantRegistrationController::class, 'create'])
            ->name('registrations.create');
        Route::post('/contests/{contest}/registrations', [ContestantRegistrationController::class, 'store'])
            ->name('registrations.store');
        Route::get('/contests/{contest}/registrations/{contestant}/edit', [ContestantRegistrationController::class, 'edit'])
            ->name('registrations.edit');
        Route::get('/contests/{contest}/registrations/{contestant}/coach-schools', [CoachSchoolController::class, 'edit'])
            ->name('registrations.coach-schools.edit');
        Route::patch('/contests/{contest}/registrations/{contestant}/coach-schools', [CoachSchoolController::class, 'updateTeam'])
            ->name('registrations.coach-schools.update');
        Route::put('/contests/{contest}/registrations/{contestant}', [ContestantRegistrationController::class, 'update'])
            ->name('registrations.update');
        Route::delete('/contests/{contest}/registrations/{contestant}', [ContestantRegistrationController::class, 'destroy'])
            ->name('registrations.destroy');
        Route::delete('/contests/{contest}/registrations', [ContestantRegistrationController::class, 'clear'])
            ->name('registrations.clear');
        Route::post('/contests/{contest}/registrations/no-entry/{division}', [ContestantRegistrationController::class, 'markNoEntry'])
            ->name('registrations.no-entry');
        Route::post('/contests/{contest}/registrations/{contestant}/absent', [ContestantRegistrationController::class, 'markContestantAbsent'])
            ->name('registrations.absent');
        Route::post('/contests/{contest}/registrations/{contestant}/team-members/{teamMember}/absent', [ContestantRegistrationController::class, 'markTeamMemberAbsent'])
            ->name('registrations.team-members.absent');
        Route::post('/contests/{contest}/registrations/{contestant}/disqualify-no-entry', [ContestantRegistrationController::class, 'disqualifyAndMarkNoEntry'])
            ->name('registrations.disqualify-no-entry');
        Route::post('/contests/{contest}/registrations/{contestant}/disqualify-replacement', [ContestantRegistrationController::class, 'removeDisqualifiedForReplacement'])
            ->name('registrations.disqualify-replacement');
    });

Route::middleware(['auth', 'verified', 'role:super_admin|RTWG_admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('/assignments', [ContestAssignmentController::class, 'index'])
            ->name('assignments.index');
        Route::get('/assignments/by-event', [ContestAssignmentController::class, 'byEvent'])
            ->name('assignments.by-event');
        Route::post('/assignments/by-event/{category}', [ContestAssignmentController::class, 'assignByEvent'])
            ->name('assignments.by-event.store');
        Route::post('/assignments/event-wide', [ContestAssignmentController::class, 'assignEventWide'])
            ->name('assignments.event-wide');
        Route::delete('/assignments/event-wide/{judge}', [ContestAssignmentController::class, 'stopEventWide'])
            ->name('assignments.event-wide.destroy');
        Route::post('/contests/{contest}/assignments', [ContestAssignmentController::class, 'update'])
            ->name('assignments.update');
        Route::delete('/contests/{contest}/judges/{judge}/phases/{phase}', [ContestAssignmentController::class, 'unassignJudge'])
            ->whereNumber(['phase', 'judge'])
            ->name('assignments.judges.destroy');
        Route::get('/contests/{contest}/scores', [AdminScoreEntryController::class, 'edit'])
            ->name('scores.edit');
        Route::post('/contests/{contest}/scores', [AdminScoreEntryController::class, 'update'])
            ->name('scores.update');
        Route::get('/tabulation', [TabulationController::class, 'index'])
            ->name('tabulation.index');
        Route::get('/contests/{contest}/tabulation', [TabulationController::class, 'show'])
            ->name('tabulation.show');
        Route::get('/contests/{contest}/tabulation/phases/print', [TabulationController::class, 'printPhaseComparison'])
            ->name('tabulation.phases.print');
        Route::post('/contests/{contest}/tabulation/recompute', [TabulationController::class, 'recompute'])
            ->name('tabulation.recompute');
        Route::post('/contests/{contest}/tabulation/recompute-now', [TabulationController::class, 'recomputeNow'])
            ->name('tabulation.recompute-now');
        Route::post('/contests/{contest}/tabulation/phases', [TabulationController::class, 'updateIndividualPhases'])
            ->name('tabulation.phases.update');
        Route::patch('/contests/{contest}/tabulation/contestants/{contestant}/selections/{teamMember?}', [TabulationController::class, 'updateWinnerSelections'])
            ->name('tabulation.selections');
        Route::post('/contests/{contest}/status', [TabulationController::class, 'changeStatus'])
            ->name('contest.status');
        Route::post('/contests/{contest}/public-results', [TabulationController::class, 'changePublicResultsAccess'])
            ->name('contest.public-results');
        Route::post('/contests/{contest}/special-awards/publication', [SpecialAwardPublicationController::class, 'update'])
            ->name('special-awards.publication');
        Route::post('/standings/publication', [StandingPublicationController::class, 'update'])
            ->name('standings.publication');
        Route::get('/criteria', [CriterionController::class, 'index'])
            ->name('criteria.index');
        Route::post('/categories/{category}/criteria', [CriterionController::class, 'update'])
            ->name('criteria.update');
        Route::middleware('role:super_admin')->group(function () {
            Route::patch('/contests/{contest}/special-awards/rank', [SpecialAwardOverrideController::class, 'rank'])
                ->name('special-awards.rank');
            Route::patch('/contests/{contest}/special-awards/role', [SpecialAwardOverrideController::class, 'role'])
                ->name('special-awards.role');
            Route::get('/settings', [AdminSettingController::class, 'index'])
                ->name('settings.index');
            Route::post('/settings/placement-points', [AdminSettingController::class, 'updatePlacementPoints'])
                ->name('settings.placement-points');
            Route::post('/settings/users', [AdminSettingController::class, 'storeUser'])
                ->name('settings.users.store');
            Route::put('/settings/users/{user}', [AdminSettingController::class, 'updateUser'])
                ->name('settings.users.update');
            Route::post('/settings/users/{user}/events', [AdminSettingController::class, 'assignJudgeEvents'])
                ->name('settings.users.events');
            Route::delete('/settings/users/{user}', [AdminSettingController::class, 'destroyUser'])
                ->name('settings.users.destroy');
        });
        Route::post('/contests/{contest}/contestants/{contestant}/penalty', [ContestantPenaltyController::class, 'update'])
            ->name('contestants.penalty');
        Route::post('/contestants/{contestant}/school-paper-offenses', [SchoolPaperOffenseController::class, 'store'])
            ->name('contestants.school-paper-offense');
        Route::get('/reports', [ReportController::class, 'index'])
            ->name('reports.index');
        Route::get('/reports/top-five', [ReportController::class, 'topFive'])
            ->name('reports.top-five');
        Route::get('/reports/memo-ready', [ReportController::class, 'memoReady'])
            ->name('reports.memo-ready');
        Route::get('/reports/cliniquing', [ReportController::class, 'cliniquing'])
            ->name('reports.cliniquing');
        Route::get('/reports/cliniquing.xlsx', [ReportController::class, 'cliniquingExcel'])
            ->name('reports.cliniquing.xlsx');
        Route::get('/reports/national-qualifiers', [ReportController::class, 'nationalQualifiers'])
            ->name('reports.national-qualifiers');
        Route::get('/contests/{contest}/reports/official', [ReportController::class, 'contestPreview'])
            ->name('reports.contest.preview');
        Route::middleware('role:super_admin')->group(function () {
            Route::patch('/contests/{contest}/reports/official/{contestant}/rank', [ReportController::class, 'updateAnnouncedRank'])
                ->name('reports.contest.rank');
            Route::patch('/contests/{contest}/reports/qualifiers/{contestant}/{teamMember}/role', [ReportController::class, 'updateQualifierRole'])
                ->name('reports.qualifiers.role');
            Route::patch('/contests/{contest}/reports/qualifiers/{contestant}/exclusion/{teamMember?}', [ReportController::class, 'updateQualifierExclusion'])
                ->name('reports.qualifiers.exclusion');
        });
        Route::get('/reports/masterlists', [ReportController::class, 'masterlists'])
            ->name('reports.masterlists');
        Route::post('/reports/masterlists/{kind}', [MasterlistController::class, 'store'])
            ->whereIn('kind', ['school', 'coach', 'role', 'learner'])
            ->name('reports.masterlists.store');
        Route::patch('/reports/masterlists/learner-details/{contestant}/{teamMember?}', [MasterlistController::class, 'updateLearner'])
            ->name('reports.masterlists.learners.details');
        Route::delete('/reports/masterlists/schools', [MasterlistController::class, 'removeSchool'])
            ->name('reports.masterlists.schools.remove');
        Route::delete('/reports/masterlists/coaches', [MasterlistController::class, 'removeCoach'])
            ->name('reports.masterlists.coaches.remove');
        Route::delete('/reports/masterlists/learners/{learner}', [MasterlistController::class, 'removeLearner'])
            ->name('reports.masterlists.learners.remove');
        Route::patch('/reports/masterlists/learners/{learner}', [MasterlistController::class, 'updateUnusedLearner'])
            ->name('reports.masterlists.learners.update');
        Route::patch('/reports/masterlists/coaches/school', [CoachSchoolController::class, 'updateMasterlist'])
            ->name('reports.masterlists.coaches.school');
        Route::patch('/reports/masterlists/schools/merge', [ReportController::class, 'mergeSchools'])
            ->name('reports.masterlists.schools.merge');
        Route::patch('/reports/masterlists/roles/merge', [ReportController::class, 'mergeRoles'])
            ->name('reports.masterlists.roles.merge');
        Route::patch('/reports/masterlists/{kind}', [ReportController::class, 'updateMasterlist'])
            ->whereIn('kind', ['school', 'school-paper', 'learner', 'coach', 'role'])
            ->name('reports.masterlists.update');
        Route::get('/id-cards', [ReportController::class, 'idCards'])
            ->name('reports.id-cards');
        Route::post('/id-cards/flags', [AcademyLearnerFlagController::class, 'updateCard'])
            ->name('reports.id-cards.flags');
        Route::get('/contests/{contest}/id-cards/learner-coach', [ReportController::class, 'learnerCoachCards'])
            ->name('reports.learner-coach-cards');
        Route::get('/id-cards/officials', [ReportController::class, 'officialCards'])
            ->name('reports.official-cards');
        Route::get('/contests/{contest}/reports/official.pdf', [ReportController::class, 'contestPdf'])
            ->name('reports.contest.pdf');
        Route::get('/contests/{contest}/reports/official.xlsx', [ReportController::class, 'contestExcel'])
            ->name('reports.contest.xlsx');
        Route::get('/contests/{contest}/judges/{judge}/sheets/{phase?}.pdf', [ReportController::class, 'judgeSheetPdf'])
            ->name('reports.judge.pdf');
        Route::get('/contests/{contest}/judges/{judge}/sheets/{phase?}.xlsx', [ReportController::class, 'judgeSheetExcel'])
            ->name('reports.judge.xlsx');
        Route::get('/divisions/{division}/reports/consolidated.pdf', [ReportController::class, 'divisionPdf'])
            ->name('reports.division.pdf');
        Route::get('/divisions/{division}/reports/consolidated.xlsx', [ReportController::class, 'divisionExcel'])
            ->name('reports.division.xlsx');
        Route::get('/reports/standings.pdf', [ReportController::class, 'standingsPdf'])
            ->name('reports.standings.pdf');
        Route::get('/reports/standings.xlsx', [ReportController::class, 'standingsExcel'])
            ->name('reports.standings.xlsx');
        Route::get('/reports/certificates.pdf', [ReportController::class, 'certificatesPdf'])
            ->name('reports.certificates.pdf');
        Route::get('/reports/certificates.xlsx', [ReportController::class, 'certificatesExcel'])
            ->name('reports.certificates.xlsx');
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

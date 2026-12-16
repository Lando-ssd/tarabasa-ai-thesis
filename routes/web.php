<?php

use App\Http\Controllers\ActivityController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\AdminPracticeController;
use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BadgeController;
use App\Http\Controllers\BookshelfController;
use App\Http\Controllers\ClassController;
use App\Http\Controllers\ForgotPasswordController;
use App\Http\Controllers\GameController;
use App\Http\Controllers\GmailAuthorizationController;
use App\Http\Controllers\LearnerAuthController;
use App\Http\Controllers\LearnerController;
use App\Http\Controllers\LearnerDiagnosticController;
use App\Http\Controllers\LearnerPhotoController;
use App\Http\Controllers\LearnerReadingController;
use App\Http\Controllers\LearnerWordsController;
use App\Http\Controllers\LicenseController;
use App\Http\Controllers\PlanController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PracticeMaterialController;
use App\Http\Controllers\ParentDashboardController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PromotionController;
use App\Http\Controllers\RepositoryController;
use App\Http\Controllers\ScoringController;
use App\Http\Controllers\TeacherDashboardController;
use Illuminate\Support\Facades\Route;

// Real homepage — role select screen, replaces Laravel's default welcome page.
Route::get('/', function () {
    return view('landing');
})->name('landing');

// The privacy page: public, plain words, and the address Google asks for to publish the Gmail sender.
Route::view('/privacy', 'privacy')->name('privacy');
// The other legal documents (same layout, same version number in config/legal.php): Terms of Use, Cookie Policy, Refund Policy and the
// Parent and Guardian Consent notice. Public, no sign in, linked from the footer and from every place a person is asked to agree.
Route::view('/terms', 'legal.terms')->name('terms');
Route::view('/cookies', 'legal.cookies')->name('cookies');
Route::view('/refunds', 'legal.refunds')->name('refunds');
Route::view('/parent-consent', 'legal.consent')->name('consent');
// How TaraBasa decides: every rule the app uses about a child, a class or an activity, with its numbers and sources (public).
Route::get('/how-it-works', [\App\Http\Controllers\HowItWorksController::class, 'show'])->name('how-it-works');

// A child's photo (kept in the database). Not behind `auth` because a child's own sign in and a phone's token are allowed too: the
// controller decides who may see which child, and answers "not found" to everyone else. A page of children asks once per child.
Route::get('/photos/learner/{learner}', [LearnerPhotoController::class, 'show'])->middleware('throttle:600,1,web-photos-learner')->name('photos.learner');
// A Teacher's or Parent's own photo: only the person it belongs to can open it (a web session or their own phone token); everyone else gets "not found".
Route::get('/photos/user/{user}', [\App\Http\Controllers\UserPhotoController::class, 'show'])->middleware('throttle:600,1,web-photos-user')->name('photos.user');
// A teacher's own picture on a story: the teacher, the children it reaches and their parents (session or phone token); else "not found".
Route::get('/photos/activity/{activity}', [\App\Http\Controllers\ActivityPhotoController::class, 'show'])->whereNumber('activity')->middleware('throttle:600,1,web-photos-activity')->name('photos.activity');

Route::get('/register/teacher', [AuthController::class, 'showTeacherRegister'])->name('register.teacher');
Route::post('/register/teacher', [AuthController::class, 'storeTeacher'])->name('register.teacher.submit');

Route::get('/register/parent', [AuthController::class, 'showParentRegister'])->name('register.parent');
Route::post('/register/parent', [AuthController::class, 'storeParent'])->name('register.parent.submit');

Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->name('login.submit');
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

Route::get('/forgot-password', [ForgotPasswordController::class, 'showRequestForm'])->name('password.request');
Route::post('/forgot-password', [ForgotPasswordController::class, 'sendResetLink'])->name('password.email');
Route::get('/reset-password/{token}', [ForgotPasswordController::class, 'showResetForm'])->name('password.reset');
Route::post('/reset-password', [ForgotPasswordController::class, 'reset'])->name('password.update');

Route::get('/auth/google/redirect', [AuthController::class, 'redirectToGoogle'])->name('auth.google.redirect');
Route::get('/auth/google/callback', [AuthController::class, 'handleGoogleCallback'])->name('auth.google.callback');

// One-time manual setup tool, not part of any user-facing flow — see
// GmailAuthorizationController's own doc comment.
// Admin only: it used to be open to anyone, and it printed a URL parameter back into the page
// (an injection hole), so it is behind the Admin login now and escapes everything it prints.
Route::middleware(['auth', 'admin'])->group(function () {
    Route::get('/internal/gmail-authorize', [GmailAuthorizationController::class, 'redirect'])->name('internal.gmail-authorize.redirect');
    Route::get('/internal/gmail-authorize/callback', [GmailAuthorizationController::class, 'callback'])->name('internal.gmail-authorize.callback');
});

// Mark-as-read is shared plumbing for both Teacher and Parent Notifications
// screens — ownership (recipient_user_id === current user) is checked
// inside the controller itself, so this only needs a real session, not a
// specific role.
Route::middleware(['auth', 'parent.language'])->group(function () {
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'markRead'])->name('notifications.read');
    Route::post('/notifications/mark-all-read', [NotificationController::class, 'markAllRead'])->name('notifications.mark-all-read');

    // My Profile — Teacher + Parent share this exact same underlying
    // User data (first/last/middle_initial/contact_number/password), so
    // the mutating actions live here rather than duplicated per role;
    // the GET routes stay role-scoped below so each role's own styled
    // view is reached from its own dashboard nav.
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password.update');
    // Their own photo (the page shrinks it to a square first; only they can ever see it).
    Route::post('/profile/photo', [ProfileController::class, 'updatePhoto'])->middleware('throttle:20,1,web-profile-photo')->name('profile.photo');
    Route::delete('/profile/photo', [ProfileController::class, 'removePhoto'])->name('profile.photo.remove');
    Route::put('/profile/grades', [ProfileController::class, 'updateGrades'])->name('profile.grades.update');
    Route::delete('/profile/grades/request', [ProfileController::class, 'cancelGradeRequest'])->name('profile.grades.cancel');
    // A Teacher or Parent deletes their own account (password again).
    Route::post('/profile/archive', [ProfileController::class, 'archive'])->middleware('throttle:10,1,archive-account')->name('profile.archive');
});

// Learner Login — Learner Actor Prompt Steps 1-2. Code entry only (typing
// the learnerCode, standing in for a QR scan); the avatar-tap variant for
// when a Parent is already logged in on the device is a later enhancement
// to this same screen, not built here. A separate 'learner' auth guard
// (config/auth.php) keeps this session independent of any Parent/Teacher/
// Admin session active in the same browser.
Route::get('/learner/login', [LearnerAuthController::class, 'showLogin'])->name('learner.login');
Route::post('/learner/login', [LearnerAuthController::class, 'login'])->name('learner.login.submit');

Route::middleware('learner.auth')->prefix('learner')->name('learner.')->group(function () {
    // Slice 4 — the first-login diagnostic. Deliberately NOT gated by
    // 'learner.diagnostic' — this is how a Learner completes it, so it
    // can't require itself to already be complete.
    Route::get('/diagnostic', [LearnerDiagnosticController::class, 'show'])->name('diagnostic.show');
    Route::get('/diagnostic/passage', [LearnerDiagnosticController::class, 'passage'])->name('diagnostic.passage');
    Route::post('/diagnostic/record', [LearnerDiagnosticController::class, 'submitRecording'])->name('diagnostic.record');

    // The passage-text size control lives on both reading screens
    // (diagnostic-passage, before the diagnostic is complete, and
    // activity-found, after) — not gated by 'learner.diagnostic' so it
    // works on both.
    Route::post('/reading-preferences/font-step', [LearnerAuthController::class, 'updateReadingFontStep'])->name('reading-preferences.font-step');

    // Wakes the scoring service as a reading or speaking screen opens (see ReadingAiClient::wake()).
    Route::get('/warm', [LearnerReadingController::class, 'warm'])->middleware('throttle:learner-warm')->name('warm');

    // Asked by the recording page before it sends a recording (see ReadingAiClient::isReady).
    Route::get('/ready', [LearnerReadingController::class, 'ready'])->middleware('throttle:learner-ready')->name('ready');

    // After a recording is sent it is scored in the background (App\Services\BackgroundScoring): the page asks "is it done?"
    // every couple of seconds, then opens the result. Outside 'learner.diagnostic' because the first reading check is scored this way too.
    Route::get('/scoring/{job}/status', [ScoringController::class, 'status'])->middleware('throttle:scoring-status')->name('scoring.status');
    Route::get('/scoring/{job}/result', [ScoringController::class, 'result'])->middleware('throttle:scoring-status')->name('scoring.result');

    Route::middleware('learner.diagnostic')->group(function () {
        Route::get('/dashboard', [LearnerAuthController::class, 'dashboard'])->name('dashboard');
        // Step 3 "Finding what to read" — resolves real Teacher assignments
        // (direct-to-Learner, then Class, then Class's Group tag — first
        // matching priority level wins). Repository-unlocked content (Parent
        // side) isn't built yet. Still stops short of the actual read-aloud/
        // AI-scoring UI (Sprint 4 Slices 2-3) with an honest note.
        Route::get('/activity/start', [LearnerAuthController::class, 'findActivity'])->name('activity.find');
        Route::get('/activity/{activity}', [LearnerAuthController::class, 'showActivity'])->name('activity.show');
        // Slice 2 — real audio capture + Reading-api integration. Ownership
        // is re-checked inside the controller via the same Activity model
        // method showActivity() uses, not duplicated.
        Route::post('/activity/{activity}/record', [LearnerReadingController::class, 'submitRecording'])->name('activity.record');
        // The practice tries before a real reading: scored for feedback only, nothing saved (two tries).
        Route::post('/activity/{activity}/practice', [LearnerReadingController::class, 'submitPractice'])->name('activity.practice');

        // Practice Games — standalone free-play, no points/scoring/
        // ReadingSession impact, deliberately kept separate from the real
        // reading-achievement system (see GameController's own doc block).
        Route::get('/games', [GameController::class, 'index'])->name('games.index');
        // Every game is a read-aloud game (Balloon Pop, Word Train, Sentence Stars).
        Route::get('/games/balloon-pop', [GameController::class, 'balloonPop'])->name('games.balloon-pop');
        Route::get('/games/word-train', [GameController::class, 'wordTrain'])->name('games.word-train');
        Route::get('/games/sentence-stars', [GameController::class, 'sentenceStars'])->name('games.sentence-stars');
        Route::get('/games/syllable-steps', [GameController::class, 'syllableSteps'])->name('games.syllable-steps');
        Route::get('/games/sound-hunt', [GameController::class, 'soundHunt'])->name('games.sound-hunt');
        // The two games they replaced (spelling and card matching were not reading): an old link or bookmark lands on the Games page.
        Route::redirect('/games/word-builder', '/learner/games')->name('games.word-builder.old');
        Route::redirect('/games/letter-match', '/learner/games')->name('games.letter-match.old');
        // Something read aloud (a word, a row, a sentence) checked by the same service that scores readings. Practice only: nothing is saved.
        // "My words": the words a child missed, practised one at a time (App\Services\MyWords).
        Route::get('/games/my-words', [LearnerWordsController::class, 'index'])->name('my-words.index');
        Route::get('/games/my-words/practise', [LearnerWordsController::class, 'practise'])->name('my-words.practise');
        Route::post('/games/my-words/{entry}/try', [LearnerWordsController::class, 'attempt'])->whereNumber('entry')->middleware(['throttle:learner-game-check', 'scoring.slots'])->name('my-words.try');
        Route::post('/games/check-text', [GameController::class, 'checkText'])->middleware(['throttle:learner-game-check', 'scoring.slots'])->name('games.check-text');
        Route::post('/games/check-word', [GameController::class, 'checkWord'])->middleware(['throttle:learner-game-check', 'scoring.slots'])->name('games.check-word');
        Route::post('/games/{game}/finish', [GameController::class, 'finish'])->middleware('throttle:30,1,web-games-finish')->name('games.finish');

        Route::get('/badges', [BadgeController::class, 'index'])->name('badges.index');

        // My Bookshelf: the list is its own page again; re-reading is a real
        // task-flow screen (free practice, never scored).
        Route::get('/bookshelf', [BookshelfController::class, 'index'])->name('bookshelf.index');
        Route::get('/books/{slug}', [BookshelfController::class, 'library'])->name('library.show');
        Route::get('/bookshelf/{activity}/reread', [BookshelfController::class, 'reread'])->name('bookshelf.reread');
        Route::post('/bookshelf/{activity}/reread', [BookshelfController::class, 'submitReread'])->name('bookshelf.reread.submit');
    });

    Route::post('/logout', [LearnerAuthController::class, 'logout'])->name('logout');
});

// No `auth` here on purpose: the link must work from any browser or phone, whoever is (or is not) signed in.
Route::get('/email/verify/{id}/{hash}', [AuthController::class, 'verifyEmail'])
    ->middleware(['signed', 'throttle:20,1,web-email-verify'])
    ->whereNumber('id')
    ->name('verification.verify');

// "Send the link again" for someone who cannot sign in yet (so has no session). Same answer for every address.
Route::post('/email/resend', [AuthController::class, 'resendVerification'])
    ->middleware('throttle:10,1,web-email-resend')
    ->name('verification.resend');

// Admin Dashboard — 'auth' confirms a real session, 'admin' confirms
// user_type = Admin. A Teacher or Parent hitting these URLs directly
// gets a 403 from EnsureUserIsAdmin, not just a hidden nav link.
Route::middleware(['auth', 'admin'])->prefix('admin')->name('admin.')->group(function () {
    // The five Admin screens (Overview keeps its old name, "admin.dashboard", because the sign in sends the Admin there).
    Route::get('/dashboard', [AdminController::class, 'dashboard'])->name('dashboard');
    Route::get('/approvals', [AdminController::class, 'approvals'])->name('approvals');
    Route::get('/accounts', [AdminController::class, 'accounts'])->name('accounts');
    Route::get('/health', [AdminController::class, 'health'])->name('health');
    Route::get('/log', [AdminController::class, 'log'])->name('log');

    // Practice material: the reading topics (with the expert each was chosen with) and the starter words and sentences every class begins
    // with (App\Services\PracticeMaterial). Every change reaches every child, so each is written to the activity log.
    Route::get('/practice', [AdminPracticeController::class, 'index'])->name('practice');
    Route::post('/practice/topics', [AdminPracticeController::class, 'storeTopic'])->middleware('throttle:60,1,admin-practice')->name('practice.topics.store');
    Route::post('/practice/topics/{topic}/expert', [AdminPracticeController::class, 'recordExpert'])->whereNumber('topic')->middleware('throttle:60,1,admin-practice')->name('practice.topics.expert');
    Route::post('/practice/starter/{kind}', [AdminPracticeController::class, 'storeStarter'])->middleware('throttle:120,1,admin-practice')->name('practice.starter.store');
    Route::delete('/practice/starter/{item}', [AdminPracticeController::class, 'destroyStarter'])->whereNumber('item')->middleware('throttle:120,1,admin-practice')->name('practice.starter.destroy');
    Route::post('/practice/starter/{item}/topic', [AdminPracticeController::class, 'starterTopic'])->whereNumber('item')->middleware('throttle:120,1,admin-practice')->name('practice.starter.topic');

    // The license check (TeacherLicenseService): look at the photos, then approve, ask for one photo again, or reject.
    Route::get('/teachers/{teacher}/license/{kind}', [LicenseController::class, 'document'])->whereIn('kind', ['id', 'selfie', 'school'])->name('teachers.license.document');
    Route::post('/teachers/{teacher}/activate', [LicenseController::class, 'approve'])->name('teachers.activate');
    Route::post('/teachers/{teacher}/license/photo', [LicenseController::class, 'askPhoto'])->name('teachers.license.photo');
    Route::post('/teachers/{teacher}/reject', [LicenseController::class, 'reject'])->name('teachers.reject');
    Route::post('/teachers/{teacher}/reopen', [AdminController::class, 'reopenTeacher'])->name('teachers.reopen');
    // An approved teacher asked to handle another grade: the Admin confirms it with the school, or declines with a reason.
    Route::post('/teachers/{teacher}/grades/approve', [AdminController::class, 'approveGrades'])->middleware('throttle:60,1,admin-grades')->name('teachers.grades.approve');
    Route::post('/teachers/{teacher}/grades/decline', [AdminController::class, 'declineGrades'])->middleware('throttle:60,1,admin-grades')->name('teachers.grades.decline');
    Route::post('/users/{user}/toggle-status', [AdminController::class, 'toggleUserStatus'])->name('users.toggle-status');
    Route::post('/users/{user}/resend-verification', [AdminController::class, 'resendVerification'])->middleware('throttle:20,1,web-users-resend-verification')->name('users.resend-verification');
    // The Admin confirms an email address themselves (reason required, written to the activity log).
    Route::post('/users/{user}/confirm-email', [AdminController::class, 'confirmEmail'])->middleware('throttle:30,1,web-users-confirm-email')->name('users.confirm-email');
    // The Admin deletes a Teacher or Parent account on request (reason required, written to the activity log without a name).
    Route::post('/users/{user}/delete', [AdminController::class, 'deleteAccount'])->middleware('throttle:30,1,erase-admin')->name('users.delete');
    // Asks the three teammate services, from this server, whether they answer (see App\Services\ServiceCheck).
    Route::post('/service-check', [AdminController::class, 'checkServices'])->name('service-check');
});

// Class Management — 'teacher' confirms user_type = Teacher (blocks Parent/
// Admin). The index route has NO 'teacher.active' guard: a Pending Teacher
// can still view this page (locked/explained), per the Admin Actor Prompt's
// "approval gates touching real students, not visibility" rule. Only the
// mutating 'store' route carries that guard — the actual security boundary.
Route::middleware(['auth', 'teacher'])->prefix('teacher')->name('teacher.')->group(function () {
    // The license check: sent after the email is confirmed, from the Unlock window (no 'teacher.active': it is how a teacher gets there).
    Route::post('/license', [LicenseController::class, 'submit'])->middleware('throttle:10,1,teacher-license')->name('license.submit');
    Route::post('/license/resend', [LicenseController::class, 'resend'])->middleware('throttle:10,1,teacher-license-resend')->name('license.resend');
    Route::post('/welcomed', [LicenseController::class, 'welcomed'])->middleware('throttle:20,1,teacher-welcomed')->name('welcomed');
    // The demo checkout for a plan (pretend money; TeacherPlanService checks the license is verified).
    Route::post('/plan/pay', [PlanController::class, 'pay'])->middleware('throttle:10,1,teacher-plan-pay')->name('plan.pay');

    Route::get('/classes', [ClassController::class, 'index'])->name('classes.index');
    Route::post('/classes', [ClassController::class, 'store'])->middleware('teacher.active')->name('classes.store');
    Route::put('/classes/{class}', [ClassController::class, 'update'])->middleware('teacher.active')->name('classes.update');
    // The first and last day of a school year, typed by the teacher (App\Support\SchoolYears).
    Route::get('/school-years/check', [ClassController::class, 'checkYearDates'])->middleware(['teacher.active', 'throttle:120,1,check-school-year'])->name('school-years.check');
    Route::put('/school-years/{label}', [ClassController::class, 'changeYearDates'])->where('label', '\d{4}-\d{4}')->middleware('teacher.active')->name('school-years.update');
    Route::post('/classes/{class}/join-learner', [ClassController::class, 'joinLearner'])->middleware('teacher.active')->name('classes.join-learner');
    // Asked as a code is typed: can it be added to this class? (yes or no, with the reason; nothing is changed)
    Route::post('/classes/{class}/check-learner', [ClassController::class, 'checkLearner'])->middleware(['teacher.active', 'throttle:120,1,check-learner'])->name('classes.check-learner');
    // Assign an Approved activity to a whole class, from the class window.
    Route::post('/classes/{class}/assign-activity', [ClassController::class, 'assignActivity'])->middleware('teacher.active')->name('classes.assign-activity');
    Route::post('/classes/{class}/learners/{learner}/move', [ClassController::class, 'moveLearner'])->middleware('teacher.active')->name('classes.move-learner');
    Route::delete('/classes/{class}/learners/{learner}', [ClassController::class, 'removeLearner'])->middleware('teacher.active')->name('classes.remove-learner');
    Route::post('/classes/{class}/learners/{learner}/words/{entry}/remove', [ClassController::class, 'removeWord'])->whereNumber('entry')->middleware('teacher.active')->name('classes.words.remove');
    Route::post('/classes/{class}/learners/{learner}/words/{entry}/restore', [ClassController::class, 'restoreWord'])->whereNumber('entry')->middleware('teacher.active')->name('classes.words.restore');
    Route::post('/classes/{class}/archive', [ClassController::class, 'archive'])->middleware('teacher.active')->name('classes.archive');
    Route::post('/classes/archived/{classId}/restore', [ClassController::class, 'restore'])->whereNumber('classId')->middleware('teacher.active')->name('classes.restore');

    // Activity Generation — Teacher Actor Prompt Step 7. Generate has NO
    // 'teacher.active' guard: a Pending Teacher can use their 2 free
    // credits (Step 3). My Activities' index is viewable while Pending too
    // (same pattern as Class Management), but its mutating actions
    // (approve/edit/reject) are Active-gated, since "everything else" is
    // locked while Pending per Step 3.
    Route::get('/activities/generate', [ActivityController::class, 'create'])->name('activities.create');
    Route::post('/activities/generate', [ActivityController::class, 'generate'])->name('activities.generate');
    Route::get('/activities', [ActivityController::class, 'index'])->name('activities.index');
    // Wakes the generator (it sleeps when idle) as the Generate window opens.
    Route::get('/activities/warm', [ActivityController::class, 'warm'])->name('activities.warm');
    // The lines a class's readings say, shown in the Generate window before the teacher presses Generate.
    Route::get('/activities/basis', [ActivityController::class, 'basis'])->name('activities.basis');
    // A "Generate activities" request is written in the background: the Activities page asks how
    // far it has got, and dismisses the notice once the teacher has seen how it ended. Read and
    // acknowledge only, so no 'teacher.active' guard (the request itself needs no approval).
    Route::get('/activities/generations/{generation}', [ActivityController::class, 'generationStatus'])->name('activities.generation');
    Route::post('/activities/generations/{generation}/dismiss', [ActivityController::class, 'dismissGeneration'])->name('activities.generation.dismiss');
    // One activity's window (fetched when a card opens): read-only, so no 'teacher.active' guard.
    Route::get('/activities/{activity}/window', [ActivityController::class, 'window'])->name('activities.window');
    // Drag and drop / "Move to": put a Draft in a level (approving it), re-level an Approved
    // one, or reject a Draft. Restore brings a rejected one back (and is what Undo calls).
    Route::post('/activities/{activity}/place', [ActivityController::class, 'place'])->middleware('teacher.active')->name('activities.place');
    Route::post('/activities/{activity}/restore', [ActivityController::class, 'restore'])->middleware('teacher.active')->name('activities.restore');
    Route::post('/activities/{activity}/approve', [ActivityController::class, 'approve'])->middleware('teacher.active')->name('activities.approve');
    Route::put('/activities/{activity}', [ActivityController::class, 'update'])->middleware('teacher.active')->name('activities.update');
    Route::post('/activities/{activity}/picture', [ActivityController::class, 'picture'])->middleware('teacher.active')->name('activities.picture');
    Route::post('/activities/{activity}/photo', [ActivityController::class, 'photo'])->middleware(['teacher.active', 'throttle:30,1,web-activity-photo'])->name('activities.photo');
    Route::post('/activities/{activity}/reject', [ActivityController::class, 'reject'])->middleware('teacher.active')->name('activities.reject');
    Route::post('/activities/{activity}/assign', [ActivityController::class, 'assign'])->middleware('teacher.active')->name('activities.assign');
    // Share to Repository — Teacher Actor Prompt Step 8's second required
    // action on an Approved card, same Active-gating as Assign.
    Route::post('/activities/{activity}/share', [ActivityController::class, 'shareToRepository'])->middleware('teacher.active')->name('activities.share');

    // Analytics — Teacher Actor Prompt Step 10. Read-only, so no
    // 'teacher.active' guard, same rule as Class Management's index.
    Route::get('/analytics', [AnalyticsController::class, 'teacherIndex'])->name('analytics.index');
    // The class report as a spreadsheet (CSV), for the school's own reading report. Read-only.
    Route::get('/analytics/report', [AnalyticsController::class, 'teacherReport'])->middleware('throttle:20,1,web-analytics-report')->name('analytics.report');

    // Grade Promotions — Teacher Actor Prompt Step 9. Viewable while
    // Pending, same rule as Class Management's index; only the mutating
    // release/claim actions are Active-gated.
    Route::get('/promotions', [PromotionController::class, 'index'])->name('promotions.index');
    Route::post('/promotions/{learner}/release', [PromotionController::class, 'release'])->middleware('teacher.active')->name('promotions.release');
    Route::post('/promotions/{record}/claim', [PromotionController::class, 'claim'])->middleware('teacher.active')->name('promotions.claim');

    // Practice material: the words and sentences the games use for this teacher's class (App\Services\PracticeMaterial). A Pending Teacher
    // can look; changing the list needs approval like everything else that reaches real learners.
    Route::get('/practice', [PracticeMaterialController::class, 'index'])->name('practice.index');
    Route::post('/practice/words', [PracticeMaterialController::class, 'storeWord'])->middleware(['teacher.active', 'throttle:120,1,teacher-practice'])->name('practice.words.store');
    Route::post('/practice/sentences', [PracticeMaterialController::class, 'storeSentence'])->middleware(['teacher.active', 'throttle:120,1,teacher-practice'])->name('practice.sentences.store');
    Route::delete('/practice/items/{item}', [PracticeMaterialController::class, 'destroy'])->whereNumber('item')->middleware(['teacher.active', 'throttle:120,1,teacher-practice'])->name('practice.items.destroy');
    Route::post('/practice/items/{item}/hide', [PracticeMaterialController::class, 'hide'])->whereNumber('item')->middleware(['teacher.active', 'throttle:120,1,teacher-practice'])->name('practice.items.hide');
    Route::post('/practice/items/{item}/unhide', [PracticeMaterialController::class, 'unhide'])->whereNumber('item')->middleware(['teacher.active', 'throttle:120,1,teacher-practice'])->name('practice.items.unhide');
    Route::post('/practice/items/{item}/topic', [PracticeMaterialController::class, 'topic'])->whereNumber('item')->middleware(['teacher.active', 'throttle:120,1,teacher-practice'])->name('practice.items.topic');

    // Notifications — Teacher Actor Prompt Step 11.
    Route::get('/notifications', [NotificationController::class, 'teacherIndex'])->name('notifications.index');
    // What a Teacher does about an alert (see App\Services\TeacherAlerts): mark it handled, or give
    // the suggested activity to that learner (which touches a real learner, so it needs approval).
    Route::post('/alerts/{learner}/handled', [NotificationController::class, 'handled'])->name('alerts.handled');
    Route::post('/alerts/{learner}/assign', [NotificationController::class, 'assignSuggested'])->middleware('teacher.active')->name('alerts.assign');

    // My Profile — not spec'd in any actor prompt, a genuinely missing
    // feature built from reasonable judgment (see ProfileController).
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');

    // The real Teacher Dashboard — post-login landing for this role.
    // Read-only, viewable regardless of Active/Pending status (each linked
    // page handles its own status-gating internally).
    Route::get('/dashboard', [TeacherDashboardController::class, 'index'])->name('dashboard');
});

// Learner Account Creation — Parent Actor Prompt Steps 3-5. A Parent's own
// account has zero verification gate (unlike Teacher), so there's no
// active/pending split here — every mutating action here needs only 'parent'.
Route::middleware(['auth', 'parent', 'parent.language'])->prefix('parent')->name('parent.')->group(function () {
    // The language and text size of the parent's own screens.
    Route::post('/preferences', [\App\Http\Controllers\ParentScreenController::class, 'update'])->name('preferences');

    Route::get('/children', [LearnerController::class, 'index'])->name('children.index');
    Route::get('/children/create', [LearnerController::class, 'create'])->name('children.create');
    Route::post('/children', [LearnerController::class, 'store'])->name('children.store');
    Route::get('/children/link', [LearnerController::class, 'showLink'])->name('children.link');
    Route::post('/children/link', [LearnerController::class, 'storeLink'])->name('children.link.submit');
    // The child's printable card with their QR code (only for a child the Parent is linked to).
    Route::get('/children/{learner}/card', [LearnerController::class, 'card'])->whereNumber('learner')->name('children.card');
    // A guardian makes a new PIN for a child who forgot theirs.
    Route::post('/children/{learner}/words/{entry}/remove', [LearnerController::class, 'removeWord'])->whereNumber('learner')->whereNumber('entry')->middleware('throttle:60,1,web-children-words')->name('children.words.remove');
    Route::post('/children/{learner}/words/{entry}/restore', [LearnerController::class, 'restoreWord'])->whereNumber('learner')->whereNumber('entry')->middleware('throttle:60,1,web-children-words')->name('children.words.restore');
    Route::post('/children/{learner}/pin', [LearnerController::class, 'resetPin'])->whereNumber('learner')->middleware('throttle:20,1,web-children-pin')->name('children.pin');
    // A guardian removes a child's profile (password again; with another guardian linked it only unlinks this one).
    Route::post('/children/{learner}/archive', [LearnerController::class, 'archiveChild'])->whereNumber('learner')->middleware('throttle:20,1,archive-child')->name('children.archive');
    Route::post('/children/{learner}/restore', [LearnerController::class, 'restoreChild'])->whereNumber('learner')->middleware('throttle:20,1,archive-child')->name('children.restore');

    // Progress — Parent Actor Prompt Step 7.
    Route::get('/progress', [AnalyticsController::class, 'parentIndex'])->name('progress');

    // Browse & Unlock the Open Repository — Parent Actor Prompt Step 6.
    Route::get('/repository', [RepositoryController::class, 'index'])->name('repository.index');
    Route::post('/repository/{listing}/unlock', [RepositoryController::class, 'unlock'])->name('repository.unlock');
    Route::post('/repository/{listing}/rate', [RepositoryController::class, 'rate'])->name('repository.rate');

    // Test payments for a paid activity (config/payments.php, off by default). One parent sees only their own.
    Route::post('/repository/{listing}/pay', [\App\Http\Controllers\PaymentController::class, 'start'])->whereNumber('listing')->middleware('throttle:parent-payments')->name('payments.start');
    Route::get('/payments', [\App\Http\Controllers\PaymentController::class, 'index'])->name('payments.index');
    Route::get('/payments/{reference}/back', [\App\Http\Controllers\PaymentController::class, 'back'])->where('reference', '[A-Za-z0-9-]+')->name('payments.back');
    Route::get('/payments/{reference}/cancelled', [\App\Http\Controllers\PaymentController::class, 'cancelled'])->where('reference', '[A-Za-z0-9-]+')->name('payments.cancelled');
    Route::get('/payments/{reference}/status', [\App\Http\Controllers\PaymentController::class, 'status'])->where('reference', '[A-Za-z0-9-]+')->middleware('throttle:60,1,web-payments-status')->name('payments.status');
    // TaraBasa's own demo checkout (PAYMENTS_MODE=demo): choose, the pretend step, then the answer. Not found unless the demo is the mode that runs.
    Route::get('/payments/{reference}/demo', [\App\Http\Controllers\PaymentController::class, 'demo'])->where('reference', '[A-Za-z0-9-]+')->name('payments.demo');
    Route::get('/payments/{reference}/demo/step', [\App\Http\Controllers\PaymentController::class, 'demoStep'])->where('reference', '[A-Za-z0-9-]+')->name('payments.demo.step');
    Route::post('/payments/{reference}/demo/pay', [\App\Http\Controllers\PaymentController::class, 'demoPay'])->where('reference', '[A-Za-z0-9-]+')->middleware('throttle:parent-payments')->name('payments.demo.pay');

    // Notifications — Parent Actor Prompt Step 8.
    Route::get('/notifications', [NotificationController::class, 'parentIndex'])->name('notifications.index');

    // My Profile — not spec'd in any actor prompt, a genuinely missing
    // feature built from reasonable judgment (see ProfileController).
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');

    // The real Parent Dashboard — post-login landing for this role.
    Route::get('/dashboard', [ParentDashboardController::class, 'index'])->name('dashboard');
});

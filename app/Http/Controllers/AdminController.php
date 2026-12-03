<?php

namespace App\Http\Controllers;

use App\Console\Commands\SyncAdminAccount;
use App\Models\AdminAction;
use App\Models\Teacher;
use App\Models\User;
use App\Services\DataErasureService;
use App\Services\GradeChangeService;
use App\Services\ServiceCheck;
use App\Services\TeacherLicenseService;
use App\Support\AdminHealth;
use App\Support\EmailAddress;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

/**
 * The Admin screens: Overview, Approvals, Accounts, System health and Activity log (Admin Actor Prompt, Section 3).
 *
 * The Admin surface stays small and auditable on purpose (Section 1): accounts, never learners or content. Every
 * rule that matters is checked here on the server, not only hidden in the page: only a Pending teacher can be
 * approved or rejected, only a Rejected one can be reopened, approval needs a verified email, an Admin account can
 * never be the target of anything, and every change is written to the Activity log with the Admin's name.
 */
class AdminController extends Controller
{
    /**
     * What the Admin picks when confirming someone's email address themselves (the person has not opened our link).
     * Kept in the Activity log next to the Admin's name. "Other" needs a note.
     */
    public const CONFIRM_REASONS = [
        'I spoke with them',
        'I checked with their school',
        'Their email blocks our messages',
        'Other',
    ];

    private const PER_PAGE = 25;


    /** Overview: what needs the Admin today, then the numbers, then the latest Admin actions. */
    public function dashboard(Request $request): View
    {
        $pending = Teacher::with('user')->where('status', 'Pending')->where('license_status', 'review')->get();
        $cards = collect(AdminHealth::cards());
        $mail = $cards->firstWhere('key', 'mail');
        $others = $cards->where('state', 'problem')->where('key', '!=', 'mail');

        $needs = [];

        if ($pending->isNotEmpty()) {
            $n = $pending->count();
            $needs[] = [
                'tone' => 'blue', 'icon' => 'user-circle', 'href' => route('admin.approvals'),
                'title' => $n.' teacher'.($n === 1 ? '' : 's').' sent a license',
                'text' => 'Compare the photos with the details and check PRC, then approve, ask for a new photo, or reject.',
            ];
        }

        $gradeRequests = GradeChangeService::pendingCount();

        if ($gradeRequests > 0) {
            $needs[] = [
                'tone' => 'blue', 'icon' => 'users-three', 'href' => route('admin.approvals', ['tab' => 'grades']),
                'title' => $gradeRequests.' grade '.($gradeRequests === 1 ? 'request' : 'requests').' waiting',
                'text' => 'An approved teacher asked to handle another grade. Check with the school, then approve or decline.',
            ];
        }

        if ($mail && $mail['state'] === 'problem') {
            $needs[] = [
                'tone' => 'red', 'icon' => 'envelope-simple', 'href' => route('admin.health'),
                'title' => 'Verification emails may not be going out',
                'text' => $mail['headline'].' New teachers and parents cannot verify their email until this is fixed.',
            ];
        }

        if ($others->isNotEmpty()) {
            $names = $others->pluck('title')->implode(', ');
            $needs[] = [
                'tone' => 'red', 'icon' => 'shield-check', 'href' => route('admin.health'),
                'title' => $others->count() === 1 ? 'One service has a problem' : $others->count().' services have a problem',
                'text' => $names.'. Open System health to see what it said.',
            ];
        }

        // The Admin password this code used to be created with is public (it was in the repository). While it is
        // still in use the Overview says so, loudly.
        $publishedPassword = Hash::check(SyncAdminAccount::PUBLISHED_PASSWORD, (string) $request->user()->password);

        if ($publishedPassword) {
            $needs[] = [
                'tone' => 'amber', 'icon' => 'shield-check', 'href' => null,
                'title' => 'This Admin account still uses the password that was written in the code',
                'text' => 'Anyone who has read the code can sign in as Admin. Set ADMIN_PASSWORD (12 or more characters) in the host settings and redeploy.',
            ];
        }

        $people = User::where('user_type', '!=', 'Admin');

        return view('admin.overview', [
            'needs' => $needs,
            'waitingCount' => $pending->count(),
            'activeTeacherCount' => Teacher::where('status', 'Active')->count(),
            'parentCount' => (clone $people)->where('user_type', 'Parent')->count(),
            'totalAccountCount' => (clone $people)->count(),
            'latest' => AdminAction::orderByDesc('id')->limit(3)->get(),
        ]);
    }

    /**
     * Approvals: teachers waiting for the school check, the ones already rejected (who can be reopened), and approved teachers who asked
     * to handle another grade (the Admin confirms it with the school, as at sign up).
     */
    public function approvals(Request $request, TeacherLicenseService $licenses): View
    {
        // Photos of decided licenses go after 30 days (said at sign up). Done here because the free host runs no timer.
        $licenses->prune();

        $tab = in_array($request->query('tab'), ['rejected', 'grades', 'photo'], true) ? $request->query('tab') : 'waiting';
        $licensed = fn (string $state) => Teacher::with(['user', 'licenseDocuments:id,teacher_id,kind,mime,bytes'])->where('status', 'Pending')->where('license_status', $state);

        $teachers = match ($tab) {
            'grades' => GradeChangeService::pending(),
            'rejected' => Teacher::with('user')->where('status', 'Rejected')->orderByDesc('license_decided_at')->limit(100)->get(),
            'photo' => $licensed('resend')->orderBy('license_sent_at')->limit(100)->get(),
            default => $licensed('review')->orderBy('license_sent_at')->limit(100)->get(),
        };

        // The one being looked at: the one asked for, or the first in the list.
        $selected = $tab === 'waiting' ? ($teachers->firstWhere('id', (int) $request->query('t')) ?? $teachers->first()) : null;
        $sameNumber = $selected && $selected->license_no
            ? Teacher::where('license_no', $selected->license_no)->where('id', '!=', $selected->id)->count()
            : 0;

        return view('admin.approvals', [
            'tab' => $tab,
            'teachers' => $teachers,
            'selected' => $selected,
            'sameNumber' => $sameNumber,
            // Registration numbers that another account also sent: shown as "possible duplicate" in the list.
            'dupNumbers' => Teacher::whereIn('license_no', $teachers->pluck('license_no')->filter())->groupBy('license_no')->havingRaw('count(*) > 1')->pluck('license_no')->all(),
            'waitingCount' => Teacher::where('status', 'Pending')->where('license_status', 'review')->count(),
            'photoCount' => Teacher::where('status', 'Pending')->where('license_status', 'resend')->count(),
            'rejectedCount' => Teacher::where('status', 'Rejected')->count(),
            'gradeCount' => GradeChangeService::pendingCount(),
            'reasons' => TeacherLicenseService::REJECT_REASONS,
            'photoReasons' => TeacherLicenseService::PHOTO_REASONS,
            'gradeReasons' => GradeChangeService::DECLINE_REASONS,
            'confirmReasons' => self::CONFIRM_REASONS,
        ]);
    }

    /** Confirm the grades an approved teacher asked to add: from now on they can open classes for them. */
    public function approveGrades(Request $request, Teacher $teacher, GradeChangeService $grades): RedirectResponse
    {
        return redirect()->route('admin.approvals', ['tab' => 'grades'])->with('status', $grades->approve($request->user(), $teacher));
    }

    /** Decline it, with a reason the teacher is told. Their grades stay as they were. */
    public function declineGrades(Request $request, Teacher $teacher, GradeChangeService $grades): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'in:'.implode(',', GradeChangeService::DECLINE_REASONS)],
            'note' => [($request->input('reason') === 'Other' ? 'required' : 'nullable'), 'string', 'max:140'],
        ], [
            'reason.required' => 'Pick a reason. The teacher will see it.',
            'reason.in' => 'Pick one of the listed reasons.',
            'note.required' => 'Add a short note when the reason is "Other".',
        ]);

        return redirect()->route('admin.approvals', ['tab' => 'grades'])->with('status', $grades->decline($request->user(), $teacher, $data['reason'], $data['note'] ?? null));
    }

    /** Accounts: every teacher and parent, one search, one filter, a page at a time. */
    public function accounts(Request $request): View
    {
        $filter = in_array($request->query('filter'), ['teachers', 'parents', 'inactive'], true) ? $request->query('filter') : 'all';
        $q = is_string($request->query('q')) ? trim($request->query('q')) : '';

        // Admin never appears in its own list (Rule 1): structurally excluded by this query, not just hidden in the view.
        $base = User::where('user_type', '!=', 'Admin');

        $accounts = (clone $base)
            ->with('teacher')
            ->when($filter === 'teachers', fn ($query) => $query->where('user_type', 'Teacher'))
            ->when($filter === 'parents', fn ($query) => $query->where('user_type', 'Parent'))
            ->when($filter === 'inactive', fn ($query) => $query->where('status', 'Inactive'))
            ->when($q !== '', fn ($query) => $query->where(function ($w) use ($q) {
                $like = '%'.str_replace(['%', '_'], '', $q).'%'; // wildcards typed by the user mean nothing
                $w->where('first_name', 'like', $like)->orWhere('last_name', 'like', $like)->orWhere('email', 'like', $like);
            }))
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return view('admin.accounts', [
            'accounts' => $accounts,
            'filter' => $filter,
            'q' => $q,
            'confirmReasons' => self::CONFIRM_REASONS,
            'eraseReasons' => DataErasureService::ADMIN_REASONS,
            'counts' => [
                'all' => (clone $base)->count(),
                'teachers' => (clone $base)->where('user_type', 'Teacher')->count(),
                'parents' => (clone $base)->where('user_type', 'Parent')->count(),
                'inactive' => (clone $base)->where('status', 'Inactive')->count(),
            ],
        ]);
    }

    /** System health: a card per service, what went wrong in the last 14 days, and the technical details. */
    public function health(): View
    {
        $check = AdminHealth::latestCheck();

        return view('admin.health', [
            'cards' => AdminHealth::cards(),
            'checkedAt' => $check?->created_at,
            'checkSummary' => $check?->what,
            'technical' => $check?->body,
            'problems' => AdminHealth::problems(),
            'wakeUrls' => AdminHealth::wakeUrls(),
            'gmailConfigured' => config('services.gmail_send.client_id') && config('services.gmail_send.client_secret'),
        ]);
    }

    /** Activity log: everything the Admin did to an account, newest first. */
    public function log(): View
    {
        return view('admin.log', ['actions' => AdminAction::orderByDesc('id')->paginate(30)]);
    }

    /**
     * "Check the services now": asks the activity generator, the reading checker and the adaptive recommender from
     * this very server whether they answer, and writes the result to the diary shown on System health. The page wakes
     * the sleeping services from the Admin's own browser first (a request from this server does not wake them).
     */
    public function checkServices(ServiceCheck $check): RedirectResponse
    {
        // A sleeping free service can take a minute to answer its first request.
        set_time_limit(300);

        // One check at a time, and not again within a minute (it asks three outside services and writes a row).
        if (! Cache::add('service-check-running', true, 60)) {
            return redirect()->route('admin.health')->with('status', 'A check ran a moment ago. Please wait a minute, then look at the cards below.');
        }

        $result = $check->runAndRecord();

        return redirect()->route('admin.health')->with('status', $result['summary']);
    }

    /** Bring a rejected teacher back to where they can send the license again without changing it (a wrong click). */
    public function reopenTeacher(Request $request, Teacher $teacher): RedirectResponse
    {
        $teacher->loadMissing('user');
        $name = trim($teacher->user->first_name.' '.$teacher->user->last_name);

        if ($teacher->status !== 'Rejected') {
            return back()->withErrors(['admin' => "{$name} was not rejected, so there is nothing to reopen."]);
        }

        // Back in the waiting list when the photos are still here; otherwise the teacher sends the license again.
        $hasPhotos = $teacher->licenseDocuments()->exists();
        $teacher->update(['status' => 'Pending', 'rejection_reason' => null, 'license_status' => $hasPhotos ? 'review' : null, 'license_decided_at' => null]);
        AdminAction::record($request->user(), 'reopened', $teacher->user, $teacher->school_name);

        return back()->with('status', $hasPhotos ? "{$name} is back in the waiting list." : "{$name} can send the license again.");
    }

    /**
     * Flips a User's account status Active <-> Inactive. Applies to Teachers and Parents alike. Structurally cannot
     * target an Admin (Rule 1): guarded here too, not just by the query that built the list. An optional note is kept
     * in the Activity log.
     */
    public function toggleUserStatus(Request $request, User $user): RedirectResponse
    {
        abort_if($user->user_type === 'Admin', 403, 'Admin accounts cannot be toggled.');

        $data = $request->validate(['note' => ['nullable', 'string', 'max:140']]);

        $user->update([
            'status' => $user->status === 'Active' ? 'Inactive' : 'Active',
        ]);

        AdminAction::record($request->user(), $user->status === 'Inactive' ? 'deactivated' : 'activated', $user, null, $data['note'] ?? null);

        return back()->with('status', "{$user->first_name} {$user->last_name} is now {$user->status}.");
    }

    /**
     * Sends the verification email again, for a person who says it never arrived (it matters most when email was
     * broken for a while). Never for an Admin, and never for someone who is already verified.
     */
    public function resendVerification(Request $request, User $user): RedirectResponse
    {
        abort_if($user->user_type === 'Admin', 403);

        $name = trim($user->first_name.' '.$user->last_name);

        if ($user->email_verified_at !== null) {
            return back()->withErrors(['admin' => "{$name} has already verified their email."]);
        }

        // Once a minute per person: the button cannot be used to fill someone's inbox.
        if (! Cache::add('admin-resend-verification:'.$user->id, true, 60)) {
            return back()->withErrors(['admin' => "An email was just sent to {$name}. Please wait a minute before sending it again."]);
        }

        try {
            $user->sendEmailVerificationNotification();
        } catch (\Throwable $e) {
            return back()->withErrors(['admin' => "The email could not be sent ({$name}). Open System health to see if email sending is working."]);
        }

        AdminAction::record($request->user(), 'resent', $user);

        // The masked address is shown so the Admin can see WHICH inbox to look in (and spot a card that belongs to another address).
        return back()->with('status', "Verification email sent to {$name} at ".EmailAddress::mask($user->email).'. It can take a minute and may land in spam.');
    }

    /**
     * The Admin confirms a person's email address themselves, for someone who cannot open our link (the email never
     * arrives, or their provider blocks it) and whose address the Admin has checked another way. The reason is
     * required and the action is written to the Activity log with the Admin's name. Never for an Admin account and
     * never for an address that is already confirmed.
     */
    public function confirmEmail(Request $request, User $user): RedirectResponse
    {
        abort_if($user->user_type === 'Admin', 403);

        $name = trim($user->first_name.' '.$user->last_name);

        if ($user->email_verified_at !== null) {
            return back()->withErrors(['admin' => "{$name} has already confirmed their email."]);
        }

        $data = $request->validate([
            'reason' => ['required', 'string', 'in:'.implode(',', self::CONFIRM_REASONS)],
            'note' => [$request->input('reason') === 'Other' ? 'required' : 'nullable', 'string', 'max:140'],
        ], [
            'reason.required' => 'Pick how you checked their address.',
            'reason.in' => 'Pick one of the listed reasons.',
            'note.required' => 'Add a short note for "Other".',
        ]);

        if ($user->markEmailAsVerified()) {
            event(new \Illuminate\Auth\Events\Verified($user));
        }

        AdminAction::record($request->user(), 'confirmed_email', $user, $data['reason'], $data['note'] ?? null);

        return back()->with('status', "{$name}'s email is confirmed. They can log in now.");
    }

    /**
     * Deletes a Teacher or Parent account on request (the Privacy page says a person can ask the administrator). DataErasureService holds
     * every rule and says what goes with it. A reason is required and kept in the activity log; the log keeps no name.
     */
    public function deleteAccount(Request $request, User $user, DataErasureService $erasure): RedirectResponse
    {
        abort_if($user->user_type === 'Admin', 403);

        $data = $request->validate([
            'reason' => ['required', 'string', 'in:'.implode(',', DataErasureService::ADMIN_REASONS)],
            'note' => [$request->input('reason') === 'Other' ? 'required' : 'nullable', 'string', 'max:140'],
        ], [
            'reason.required' => 'Pick why you are deleting this account.',
            'reason.in' => 'Pick one of the listed reasons.',
            'note.required' => 'Add a short note for "Other".',
        ]);

        return back()->with('status', $erasure->deleteByAdmin($request->user(), $user, $data['reason'], $data['note'] ?? null));
    }
}

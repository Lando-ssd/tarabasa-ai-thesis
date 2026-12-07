<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AccountProfileService;
use App\Services\ArchiveService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function __construct(private readonly AccountProfileService $profile, private readonly ArchiveService $archive) {}

    /**
     * Genuinely missing feature — no actor prompt mentions a Profile
     * screen at all, so this is built from reasonable judgment rather
     * than a quoted spec. Shared by Teacher and Parent (identical
     * underlying User fields); each role gets its own view matching
     * their established color identity, same pattern as
     * Dashboard/Notifications/Analytics already do.
     *
     * Two things deliberately locked, flagged as decisions rather than
     * silently allowed:
     * - Email is not editable here. It's the login identity; changing it
     *   would need its own re-verification flow (a new email is unproven
     *   until confirmed), which is a separate feature, not a form field.
     * - A Teacher's school_name/employee_id are not editable here either.
     *   Both went through real Admin verification (Admin Actor Prompt) —
     *   letting a Teacher silently change verified credentials after
     *   approval would undermine that check. Shown read-only with a note
     *   to contact the Admin instead of a re-verification flow, since no
     *   actor prompt describes one.
     */
    private const NAME_REGEX = '/^[\p{L}\s\'\-]+$/u';

    public function edit(Request $request): View
    {
        $user = $request->user();
        $view = $user->user_type === 'Teacher' ? 'teacher.profile' : 'parent.profile';

        return view($view, [
            'user' => $user,
            'teacher' => $user->user_type === 'Teacher' ? $user->teacher : null,
            // What archiving the account would do, told on the screen before the button.
            'archive' => $this->archive->accountImpact($user),
        ]);
    }

    /** The person's own photo. The page shrinks it to a square first; the server still checks that it is a real, small picture. */
    public function updatePhoto(Request $request): RedirectResponse
    {
        $user = $this->photoOwner($request);

        $request->validate($this->profile->photoRules(), $this->profile->photoMessages());

        $this->profile->setPhoto($user, $request->file('photo'));

        return back()->with('status', __('Photo saved.'));
    }

    public function removePhoto(Request $request): RedirectResponse
    {
        $this->profile->removePhoto($this->photoOwner($request));

        return back()->with('status', __('Photo removed.'));
    }

    /** Only a Teacher or a Parent has a profile photo. Anyone else who reaches this address (a child's session, an Administrator) is turned away. */
    private function photoOwner(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && in_array($user->user_type, ['Teacher', 'Parent'], true), 403);

        return $user;
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate($this->profile->profileRules(), $this->profile->profileMessages());

        $this->profile->updateProfile($request->user(), $validated);

        return back()->with('status', __('Profile updated.'));
    }

    /**
     * Which grades a Teacher handles (one grade, or several, with a separate class for each). Class creation offers only these. Existing
     * classes are never touched by a change here, and a class is still only for its own grade, so a teacher who handles more grades just
     * opens more classes.
     */
    public function updateGrades(Request $request): RedirectResponse
    {
        abort_unless($request->user()->user_type === 'Teacher', 403);

        $validated = $request->validate($this->profile->gradesRules(), [
            'grades_request_note.max' => 'Keep that note under 300 characters.',
        ]);

        return back()->with('status', $this->profile->updateGrades($request->user()->teacher, $validated));
    }

    /** A Teacher takes back their own open request for more grades. */
    public function cancelGradeRequest(Request $request): RedirectResponse
    {
        abort_unless($request->user()->user_type === 'Teacher', 403);

        return back()->with('status', $this->profile->cancelGradeRequest($request->user()->teacher));
    }

    /**
     * A Teacher or Parent archives their own account (hidden and signed out everywhere; signing in again brings it back, see
     * ArchiveService). Nothing is erased: that is for the Admin, on a written request. This signs the browser out afterwards.
     */
    public function archive(Request $request): RedirectResponse
    {
        // Only a Teacher or a Parent has an account to archive here (never the Admin, and never a child's sign in).
        abort_unless($request->user() instanceof \App\Models\User && $request->user()->user_type !== 'Admin', 403);

        $this->archive->archiveAccount($request->user());

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/')->with('status', __('Your account is archived. Sign in again to bring it back.'));
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $this->profile->changePassword($request->user(), $request->validate($this->profile->passwordRules()));

        return back()->with('status', __('Password changed.'));
    }
}

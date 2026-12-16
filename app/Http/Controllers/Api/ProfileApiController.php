<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\AccountProfileService;
use App\Services\ArchiveService;
use App\Support\NameSuffix;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * A Teacher's or Parent's own details in the phone app: their name and contact number, their password, and (a Teacher) the grades they handle.
 * A thin wrapper over AccountProfileService, the same code the website's Profile page calls. The email and a Teacher's school and employee ID
 * are not editable here, as on the website (the Admin verified them).
 */
class ProfileApiController extends Controller
{
    public function __construct(private readonly AccountProfileService $profile) {}

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate($this->profile->profileRules(), $this->profile->profileMessages());
        $this->profile->updateProfile($request->user(), $validated);

        return response()->json(['message' => __('Profile updated.'), 'account' => $this->payload($request->user()->refresh())]);
    }

    /** The person's own photo (the phone shrinks it to a square first). Only they can ever see it again; see UserPhotoController. */
    public function photo(Request $request): JsonResponse
    {
        $request->validate($this->profile->photoRules(), $this->profile->photoMessages());
        $this->profile->setPhoto($request->user(), $request->file('photo'));

        return response()->json(['message' => __('Photo saved.'), 'account' => $this->payload($request->user()->refresh())]);
    }

    public function removePhoto(Request $request): JsonResponse
    {
        $this->profile->removePhoto($request->user());

        return response()->json(['message' => __('Photo removed.'), 'account' => $this->payload($request->user()->refresh())]);
    }

    public function password(Request $request): JsonResponse
    {
        $this->profile->changePassword($request->user(), $request->validate($this->profile->passwordRules()));

        return response()->json(['message' => __('Password changed.')]);
    }

    public function grades(Request $request): JsonResponse
    {
        abort_unless($request->user()->user_type === 'Teacher', 403);

        $message = $this->profile->updateGrades($request->user()->teacher, $request->validate($this->profile->gradesRules()));

        return response()->json(['message' => $message, 'account' => $this->payload($request->user()->refresh())]);
    }

    /** A Teacher takes back their own open request for more grades. */
    public function cancelGrades(Request $request): JsonResponse
    {
        abort_unless($request->user()->user_type === 'Teacher', 403);

        $message = $this->profile->cancelGradeRequest($request->user()->teacher);

        return response()->json(['message' => $message, 'account' => $this->payload($request->user()->refresh())]);
    }

    /** What archiving this account would do, in plain sentences. Shown before the button. */
    public function archiveInfo(Request $request, ArchiveService $archive): JsonResponse
    {
        return response()->json(['lines' => $archive->accountImpact($request->user())['lines']]);
    }

    /** Archives the signed in Teacher's or Parent's own account. Every token goes with it, so the app signs out. Signing in again brings it back. */
    public function archive(Request $request, ArchiveService $archive): JsonResponse
    {
        abort_if($request->user()->user_type === 'Admin', 403);

        $archive->archiveAccount($request->user());

        return response()->json(['message' => __('Your account is archived. Sign in again to bring it back.')]);
    }

    /** The same account shape sign in gives (AccountApiController), so the app can replace what it holds. */
    private function payload($user): array
    {
        $base = [
            'id' => $user->id,
            'role' => strtolower((string) $user->user_type),
            'firstName' => $user->first_name,
            'middleInitial' => $user->middle_initial,
            'lastName' => $user->last_name,
            'surname' => NameSuffix::split($user->last_name)[0],
            'suffix' => NameSuffix::split($user->last_name)[1],
            'email' => $user->email,
            'contactNumber' => $user->contact_number,
            'photoUrl' => $user->photoUrl(),
        ];

        if ($user->user_type === 'Teacher') {
            $t = $user->teacher;
            $base['teacher'] = AccountApiController::teacherPayload($t);
        }

        return $base;
    }
}

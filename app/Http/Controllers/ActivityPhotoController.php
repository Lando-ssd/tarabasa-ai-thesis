<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\ActivityPhoto;
use App\Models\Learner;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

/**
 * Hands out a teacher's own picture for a story (see App\Services\ActivityPhotos). There is no public address for it. It is
 * shown only to:
 *  - the teacher who made the activity;
 *  - a child the activity is given to, or who has already read it (the Bookshelf), and that child's parents or guardians.
 * A shared activity never shows it to a child or a parent. Anyone else, the Admin included, gets "not found" (never
 * "forbidden"). The website signs in with its session and the phone app with its token; both come here.
 */
class ActivityPhotoController extends Controller
{
    public function show(Request $request, Activity $activity): Response
    {
        abort_unless($activity->photo_version && $this->mayView($activity), 404);

        $etag = '"activity-photo-'.$activity->id.'-'.$activity->photo_version.'"';
        $headers = ['ETag' => $etag, 'Cache-Control' => 'private, max-age=3600'];

        // The browser already has this very picture: say so without sending it again.
        if (in_array($etag, array_map('trim', explode(',', (string) $request->header('If-None-Match'))), true)) {
            return response('', 304, $headers);
        }

        $photo = ActivityPhoto::where('activity_id', $activity->id)->first();
        $bytes = $photo ? base64_decode($photo->data, true) : false;

        abort_if($bytes === false, 404);

        return response($bytes, 200, $headers + [
            'Content-Type' => 'image/jpeg',
            'Content-Disposition' => 'inline',
            'Content-Length' => (string) strlen($bytes),
        ]);
    }

    private function mayView(Activity $activity): bool
    {
        foreach ([Auth::guard('learner')->user(), Auth::guard('web')->user(), Auth::guard('sanctum')->user()] as $who) {
            if ($who instanceof Learner && $this->childMayView($who, $activity)) {
                return true;
            }
            if ($who instanceof User && $this->adultMayView($who, $activity)) {
                return true;
            }
        }

        return false;
    }

    private function childMayView(Learner $learner, Activity $activity): bool
    {
        if ($activity->shared_to_repository) {
            return false;
        }

        return ($activity->status === 'Approved' && $activity->isAssignedToLearner($learner))
            || $activity->hasCompletedPracticeReadingFor($learner);
    }

    private function adultMayView(User $user, Activity $activity): bool
    {
        // A deactivated account may still hold a phone token until its next call; it does not see pictures meanwhile.
        if (($user->status ?? 'Active') !== 'Active') {
            return false;
        }

        if ($user->user_type === 'Teacher') {
            $teacherId = $user->teacher?->id;

            return $teacherId !== null && $activity->created_by_teacher_id !== null && (int) $activity->created_by_teacher_id === (int) $teacherId;
        }

        if ($user->user_type === 'Parent') {
            return (bool) $user->parentProfile?->learners->contains(fn (Learner $child) => $this->childMayView($child, $activity));
        }

        return false;
    }
}

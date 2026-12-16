<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\ActivityPhoto;
use App\Models\Teacher;
use App\Models\User;
use App\Support\ActivityPictures;
use App\Support\PhotoFrame;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A teacher's own photo or drawing on a story: the rules, for the website and the phone app. It takes the place of the built-in
 * symbol. A story only, never a shared activity (a Repository listing is the same activity row, so the picture would go to every
 * family that unlocks it), at most config('activity_photos.per_teacher') of them, and the box that says the teacher may use it is
 * written down like the other consent boxes.
 */
class ActivityPhotos
{
    public function rules(): array
    {
        return [
            'photo' => ['required', 'file', 'max:'.config('activity_photos.max_upload_kb')],
            'confirm' => ['accepted'],
        ];
    }

    public function messages(): array
    {
        return [
            'photo.required' => 'Choose a picture first.',
            'photo.max' => 'That picture is too large. Choose a smaller one.',
            'photo.uploaded' => 'The picture could not be sent. Try a smaller one.',
            'confirm.accepted' => 'Tick the box to say you may use this picture.',
        ];
    }

    /** Why this activity cannot take a picture of the teacher's own, or null when it can. */
    public static function refusal(Activity $activity): ?string
    {
        if (! ActivityPictures::takesStoryPicture($activity)) {
            return 'Only a story can have a picture of your own.';
        }
        if ($activity->shared_to_repository) {
            return 'A shared activity keeps built-in pictures only, so a picture of your own cannot be added.';
        }

        return null;
    }

    /** How many pictures of their own a teacher keeps. */
    public function used(Teacher $teacher): int
    {
        return ActivityPhoto::whereIn('activity_id', Activity::where('created_by_teacher_id', $teacher->id)->select('id'))->count();
    }

    public function save(User $user, Activity $activity, UploadedFile $file, string $channel): string
    {
        abort_if($activity->status === 'Rejected', 403, 'Restore a rejected activity before changing its picture.');
        if ($why = self::refusal($activity)) {
            throw ValidationException::withMessages(['photo' => $why]);
        }

        $jpeg = PhotoFrame::prepare((string) $file->get());
        $max = (int) config('activity_photos.per_teacher');

        DB::transaction(function () use ($user, $activity, $jpeg, $channel, $max) {
            // Counted while the teacher's row is held, so two uploads at once cannot both take the last place.
            $teacher = Teacher::whereKey($user->teacher->id)->lockForUpdate()->firstOrFail();
            $has = ActivityPhoto::where('activity_id', $activity->id)->exists();
            if (! $has && $this->used($teacher) >= $max) {
                throw ValidationException::withMessages(['photo' => "You already keep {$max} pictures of your own. Remove one to add another."]);
            }

            ActivityPhoto::updateOrCreate(['activity_id' => $activity->id], ['mime' => 'image/jpeg', 'data' => base64_encode($jpeg), 'updated_at' => now()]);
            // The version only ever grows, so a changed picture always has a new address.
            $activity->update(['photo_version' => max(time(), (int) $activity->photo_version + 1), 'picture' => null]);
            ConsentService::record($user, ConsentService::ACTIVITY_PICTURE, true, null, $channel);
        });

        return 'Picture saved.';
    }

    public function remove(Activity $activity): void
    {
        ActivityPhoto::where('activity_id', $activity->id)->delete();

        if ($activity->photo_version !== null) {
            $activity->update(['photo_version' => null]);
        }
    }
}

<?php

namespace App\Services;

use App\Models\AdminAction;
use App\Models\LicenseDocument;
use App\Models\Notification;
use App\Models\Teacher;
use App\Models\User;
use App\Notifications\LicenseDecision;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * The license check (the panel's revision, December 2026). A teacher signs up without it, confirms the email, looks
 * around, then sends the PRC license: the Registration No., the expiry date, a photo of the PRC ID and a photo of the
 * teacher holding it (a school ID or certificate is optional). The Administrator compares the photos with the details,
 * checks the name and number on PRC's own verification page by hand, and approves, asks for one photo again, or rejects
 * with a reason. Nothing here is automatic: no face matching and no automatic PRC lookup.
 *
 * The website and the phone API both call this class, so the two cannot disagree.
 */
class TeacherLicenseService
{
    /** What the Administrator picks when rejecting. The teacher sees it and can send the license again. */
    public const REJECT_REASONS = [
        'The Registration No. was not found on PRC verification',
        'The ID does not match the person',
        'The card is expired',
        'Duplicate account',
        'Other',
    ];

    /** What the Administrator picks when one photo has to be taken again. */
    public const PHOTO_REASONS = [
        'The photo is blurry',
        'Part of the card is cut off',
        'Glare hides the details',
        'The face or the card cannot be seen',
    ];

    /** The biggest file kept, after the browser or the phone has made it smaller. */
    private const MAX_KB = 3072;

    public function rules(): array
    {
        $image = ['file', 'mimetypes:image/jpeg,image/png,image/webp', 'max:'.self::MAX_KB];

        return [
            'license_no' => ['required', 'string', 'regex:/^[0-9]{4,10}$/'],
            'license_valid_until' => ['required', 'date', 'after:today', 'before:+11 years'],
            'id_photo' => ['required', ...$image],
            'selfie_photo' => ['required', ...$image],
            'school_file' => ['nullable', 'file', 'mimetypes:image/jpeg,image/png,image/webp,application/pdf', 'max:'.self::MAX_KB],
            'license_consent' => ['accepted'],
        ];
    }

    public function messages(): array
    {
        return [
            'license_no.required' => 'Type the Registration No. printed on your PRC ID.',
            'license_no.regex' => 'Type the Registration No. as printed on the card, numbers only.',
            'license_valid_until.required' => 'Type the date your PRC ID is valid until.',
            'license_valid_until.after' => 'This card has expired. Renew it with PRC first, then send the new card.',
            'license_valid_until.before' => 'Check the year of the expiry date.',
            'id_photo.required' => 'Add a photo of the front of your PRC ID.',
            'selfie_photo.required' => 'Add a photo of you holding your PRC ID.',
            'id_photo.mimetypes' => 'The photo must be a jpg, png or webp picture.',
            'selfie_photo.mimetypes' => 'The photo must be a jpg, png or webp picture.',
            'school_file.mimetypes' => 'The school file must be a picture or a PDF.',
            'id_photo.max' => 'That photo is too large. Take it again, or choose a smaller one.',
            'selfie_photo.max' => 'That photo is too large. Take it again, or choose a smaller one.',
            'school_file.max' => 'That file is too large. Choose one under 3 MB.',
            'license_consent.accepted' => 'Tick the box to agree, so the Administrator may look at your ID photos.',
        ];
    }

    /**
     * The first sending, or a new one after a rejection. Replaces anything sent before and puts the teacher in the
     * Administrator's waiting list.
     *
     * @param  array<string, UploadedFile|null>  $files  id_photo, selfie_photo, school_file
     */
    public function submit(Teacher $teacher, array $validated, array $files, string $channel = 'web'): void
    {
        if (! in_array($teacher->licenseState(), ['none', 'rejected'], true)) {
            throw ValidationException::withMessages(['license' => $teacher->licenseState() === 'verified'
                ? 'Your license is already verified.'
                : 'Your license is already with the Administrator.']);
        }

        DB::transaction(function () use ($teacher, $validated, $files, $channel) {
            LicenseDocument::where('teacher_id', $teacher->id)->delete();
            $this->store($teacher, 'id', $files['id_photo']);
            $this->store($teacher, 'selfie', $files['selfie_photo']);
            if (! empty($files['school_file'])) {
                $this->store($teacher, 'school', $files['school_file']);
            }

            $teacher->update([
                'status' => 'Pending',
                'rejection_reason' => null,
                'license_status' => 'review',
                'license_no' => $validated['license_no'],
                'license_valid_until' => $validated['license_valid_until'],
                'license_sent_at' => now(),
                'license_decided_at' => null,
                'license_note' => null,
            ]);

            ConsentService::record($teacher->user, ConsentService::LICENSE_PHOTOS, true, null, $channel);
        });
    }

    /** Sends again the one photo the Administrator asked for. The rest of the license stays as it was. */
    public function resend(Teacher $teacher, UploadedFile $file): void
    {
        if ($teacher->licenseState() !== 'resend') {
            throw ValidationException::withMessages(['license' => 'No new photo was asked for.']);
        }

        $kind = $this->askedKind($teacher);

        DB::transaction(function () use ($teacher, $file, $kind) {
            $this->store($teacher, $kind, $file);
            $teacher->update(['license_status' => 'review', 'license_sent_at' => now(), 'license_note' => null]);
        });
    }

    /** Which photo the Administrator asked for again ('id' or 'selfie'), from the note kept with the request. */
    public function askedKind(Teacher $teacher): string
    {
        return str_starts_with((string) $teacher->license_note, 'id|') ? 'id' : 'selfie';
    }

    /** The reason given with the request for a new photo, or with a rejection. */
    public function note(Teacher $teacher): ?string
    {
        if ($teacher->licenseState() === 'rejected') {
            return $teacher->rejection_reason;
        }

        $note = (string) $teacher->license_note;

        return $note === '' ? null : (str_contains($note, '|') ? explode('|', $note, 2)[1] : $note);
    }

    public function approve(User $admin, Teacher $teacher): string
    {
        $name = $this->waiting($teacher);

        if ($teacher->user->email_verified_at === null) {
            throw ValidationException::withMessages(['admin' => "{$name} has not confirmed the email yet. Ask them to open the link we sent, or confirm it yourself in Accounts, then approve."]);
        }

        $teacher->update(['status' => 'Active', 'license_status' => 'approved', 'license_decided_at' => now(), 'license_note' => null, 'rejection_reason' => null]);
        AdminAction::record($admin, 'approved', $teacher->user, $teacher->school_name, 'License checked');
        $this->tell($teacher, Notification::TYPE_LICENSE_APPROVED, 'Your license is verified. Choose a plan to open classes, AI activities and analytics.');

        return "{$name} approved.";
    }

    public function askForPhoto(User $admin, Teacher $teacher, string $kind, string $reason): string
    {
        $name = $this->waiting($teacher);
        abort_unless(in_array($kind, ['id', 'selfie'], true) && in_array($reason, self::PHOTO_REASONS, true), 422);

        $teacher->update(['license_status' => 'resend', 'license_note' => $kind.'|'.$reason, 'license_decided_at' => null]);
        AdminAction::record($admin, 'asked_photo', $teacher->user, $teacher->school_name, LicenseDocument::KINDS[$kind].': '.$reason);
        $this->tell($teacher, Notification::TYPE_LICENSE_PHOTO, 'Please send a new '.mb_strtolower(LicenseDocument::KINDS[$kind]).'. '.$reason.'. Everything else is fine.');

        return "A new photo was asked from {$name}.";
    }

    public function reject(User $admin, Teacher $teacher, string $reason): string
    {
        $name = $this->waiting($teacher);

        $teacher->update(['status' => 'Rejected', 'license_status' => 'rejected', 'rejection_reason' => mb_substr($reason, 0, 200), 'license_decided_at' => now(), 'license_note' => null]);
        AdminAction::record($admin, 'rejected', $teacher->user, $teacher->school_name, $reason);
        $this->tell($teacher, Notification::TYPE_LICENSE_REJECTED, 'Your license was not approved. Reason: '.rtrim($reason, '.').'. You can fix it and send it again.');

        return "{$name} rejected.";
    }

    /**
     * Deletes the license photos once the decision is older than config('plans.license_photo_days') days. The number,
     * the expiry date and the decision stay. Runs when the Administrator opens Approvals and at every start of the server.
     */
    public function prune(): int
    {
        $before = now()->subDays((int) config('plans.license_photo_days', 30));
        $ids = Teacher::whereNotNull('license_decided_at')->where('license_decided_at', '<', $before)->pluck('id');

        return $ids->isEmpty() ? 0 : LicenseDocument::whereIn('teacher_id', $ids)->delete();
    }

    public function photoReasons(): array
    {
        return self::PHOTO_REASONS;
    }

    public function rejectRules(): array
    {
        return [
            'reason' => ['required', 'string', Rule::in(self::REJECT_REASONS)],
            'note' => ['nullable', 'string', 'max:140', 'required_if:reason,Other'],
        ];
    }

    /** The teacher's name, or a refusal when the license is not waiting for a decision. */
    private function waiting(Teacher $teacher): string
    {
        $teacher->loadMissing('user');
        $name = trim($teacher->user->first_name.' '.$teacher->user->last_name);

        if ($teacher->licenseState() !== 'review') {
            throw ValidationException::withMessages(['admin' => "{$name} has no license waiting for a decision. Nothing was changed."]);
        }

        return $name;
    }

    private function store(Teacher $teacher, string $kind, UploadedFile $file): void
    {
        $bytes = (string) file_get_contents($file->getRealPath());
        $mime = (string) $file->getMimeType();

        if ($bytes === '' || ! in_array($mime, LicenseDocument::TYPES, true)) {
            throw ValidationException::withMessages([$kind === 'school' ? 'school_file' : $kind.'_photo' => 'That file could not be read. Try another one.']);
        }

        LicenseDocument::updateOrCreate(
            ['teacher_id' => $teacher->id, 'kind' => $kind],
            ['mime' => $mime, 'bytes' => strlen($bytes), 'data' => base64_encode($bytes), 'created_at' => now()],
        );
    }

    /** An alert in the app, and an email that may fail without undoing the decision. */
    private function tell(Teacher $teacher, string $type, string $message): void
    {
        $teacher->loadMissing('user');
        Notification::create(['recipient_user_id' => $teacher->user_id, 'type' => $type, 'message' => $message]);

        try {
            $teacher->user->notify(new LicenseDecision($type, $message));
        } catch (Throwable $e) {
            Log::warning('License decision email failed to send.', ['teacher_id' => $teacher->id, 'error' => $e->getMessage()]);
        }
    }
}

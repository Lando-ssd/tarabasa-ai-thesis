<?php

namespace App\Http\Controllers;

use App\Models\LicenseDocument;
use App\Models\Teacher;
use App\Services\TeacherLicenseService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The license check on the website: the teacher sends the license (or one photo again), and the Administrator looks at
 * the photos and decides. The rules are in TeacherLicenseService, which the phone API calls too.
 */
class LicenseController extends Controller
{
    public function __construct(private TeacherLicenseService $licenses) {}

    public function submit(Request $request): RedirectResponse
    {
        $request->merge(['form' => 'license']);
        $data = $request->validate($this->licenses->rules(), $this->licenses->messages());

        $this->licenses->submit($request->user()->teacher, $data, [
            'id_photo' => $request->file('id_photo'),
            'selfie_photo' => $request->file('selfie_photo'),
            'school_file' => $request->file('school_file'),
        ]);

        return back()->with('status', 'Your license was sent. The Administrator checks it, usually within 2 school days.')->with('unlock', 'sent');
    }

    public function resend(Request $request): RedirectResponse
    {
        $request->merge(['form' => 'license']);
        $request->validate(['photo' => ['required', 'file', 'mimetypes:image/jpeg,image/png,image/webp', 'max:3072']], [
            'photo.required' => 'Add the new photo first.',
            'photo.mimetypes' => 'The photo must be a jpg, png or webp picture.',
            'photo.max' => 'That photo is too large. Take it again, or choose a smaller one.',
        ]);

        $this->licenses->resend($request->user()->teacher, $request->file('photo'));

        return back()->with('status', 'Your new photo was sent. The Administrator checks it soon.')->with('unlock', 'sent');
    }

    /** The welcome window opens once, on the first log in. */
    public function welcomed(Request $request): Response
    {
        $request->user()->teacher->update(['welcomed_at' => now()]);

        return response()->noContent();
    }

    /** One license photo, for the Administrator only (the route is behind 'admin'). Never cached. */
    public function document(Teacher $teacher, string $kind): Response
    {
        $doc = LicenseDocument::where('teacher_id', $teacher->id)->where('kind', $kind)->first();
        $bytes = $doc ? base64_decode($doc->data, true) : false;

        abort_if($bytes === false || ! in_array($doc->mime, LicenseDocument::TYPES, true), 404);

        return response($bytes, 200, [
            'Content-Type' => $doc->mime,
            'Content-Disposition' => 'inline',
            'Content-Length' => (string) strlen($bytes),
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function approve(Request $request, Teacher $teacher): RedirectResponse
    {
        return back()->with('status', $this->licenses->approve($request->user(), $teacher));
    }

    public function askPhoto(Request $request, Teacher $teacher): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', 'in:id,selfie'],
            'reason' => ['required', 'string', 'in:'.implode(',', TeacherLicenseService::PHOTO_REASONS)],
        ], ['reason.required' => 'Pick what is wrong with the photo. The teacher will see it.']);

        return back()->with('status', $this->licenses->askForPhoto($request->user(), $teacher, $data['kind'], $data['reason']));
    }

    public function reject(Request $request, Teacher $teacher): RedirectResponse
    {
        $data = $request->validate($this->licenses->rejectRules(), [
            'reason.required' => 'Pick a reason. The teacher will see it.',
            'reason.in' => 'Pick one of the listed reasons.',
            'note.required_if' => 'Add a short note when the reason is "Other".',
        ]);

        $note = trim((string) ($data['note'] ?? ''));
        $reason = $data['reason'] === 'Other' ? $note : $data['reason'].($note !== '' ? ': '.$note : '');

        return back()->with('status', $this->licenses->reject($request->user(), $teacher, $reason));
    }
}

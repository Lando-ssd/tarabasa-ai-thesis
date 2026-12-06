<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\ScoringJob;
use App\Services\BackgroundScoring;
use App\Services\LearnerDiagnosticService;
use App\Services\ReadingAiClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The first reading check on the child's own account (December 2026): ten letters, ten words, then the Grade 1, 2 and 3
 * stories with five questions each. A thin wrapper: the rules live in LearnerDiagnosticService, shared with the phone API
 * (Api\LearnerDiagnosticApiController).
 */
class LearnerDiagnosticController extends Controller
{
    /**
     * Intro screen — Part 4.1: never use the word "test," frame this as
     * "Let's Read Together."
     *
     * This no longer writes the reading passages itself. That is a real
     * Gemini call of 55 to 105 seconds, and doing it here meant a new
     * learner stared at a blank page for a minute before the welcome could
     * even appear. passage() (the "I'm Ready" button) already calls
     * ensureBundleGenerated(), so the wait now happens there, on the intro
     * screen with a loading state. What gets generated is unchanged.
     */
    public function show(Request $request): View
    {
        $learner = $request->user('learner');

        return view('learner.diagnostic-intro', [
            'learner' => $learner,
            // Every child starts with letters (December 2026): the welcome says letters, words, then stories.
            'startsWithLetters' => true,
        ]);
    }

    /**
     * The current part of the check (letters, words or a story), as the
     * tracked state says.
     */
    public function passage(Request $request, LearnerDiagnosticService $service): View|RedirectResponse
    {
        $learner = $request->user('learner');

        // A child who has finished the first check goes home: asking for a passage again (the browser's back button) must not
        // open a second check, which would lock her out of every other page until she read it and could place her again.
        if ($service->hasGenuinelyCompletedDiagnostic($learner)) {
            return redirect()->route('learner.dashboard');
        }

        $state = $service->ensureBundleGenerated($learner);

        $activity = Activity::findOrFail($service->currentActivityId($state));

        $present = $service->presentation($activity);

        return view('learner.diagnostic-passage', [
            'activity' => $activity,
            'learner' => $learner,
            'passageNumber' => $service->itemNumber($state),
            'maxPassages' => LearnerDiagnosticService::MAX_PASSAGES,
            // Letters, words or a story, with the wording that fits it.
            'present' => $present,
            // A story's five questions, asked right after it is read and sent with the recording (never the answers).
            'questions' => $present['part'] === 'story' ? $service->questionsFor($activity) : [],
        ]);
    }

    /** One item of the first reading check. Scored in the background like any reading (see LearnerReadingController::submitRecording). */
    public function submitRecording(Request $request, ReadingAiClient $readingAi, LearnerDiagnosticService $service, BackgroundScoring $scoring): View|JsonResponse
    {
        $learner = $request->user('learner');
        $state = $service->diagnosticState($learner);

        // A check saved by an older version of the app (before December 2026) has no current item: it is as good as none.
        abort_if($state === null || $service->currentActivityId($state) === 0, 403, 'No diagnostic in progress.');

        $activity = Activity::findOrFail($service->currentActivityId($state));

        $validated = $request->validate([
            'audio' => ['required', 'file', 'max:15360'],
            'client_key' => ['nullable', 'string', 'max:64'],
            // A story's answers: the picked choice per question, and which ones were answered after looking back at the story.
            'answers' => ['nullable', 'array', 'max:10'],
            'answers.*' => ['nullable', 'string', 'max:200'],
            'looked_back' => ['nullable', 'array', 'max:10'],
        ]);
        $params = ['answers' => $validated['answers'] ?? [], 'looked_back' => $validated['looked_back'] ?? []];

        if ($request->expectsJson()) {
            return $scoring->submit($request, ScoringJob::DIAGNOSTIC, $learner, $activity, $validated['audio'], $params);
        }

        $outcome = $service->recordAttempt($learner, $state, $activity, $validated['audio'], $readingAi, $params['answers'], $params['looked_back']);

        return $this->renderRecording($outcome);
    }

    /** The screen after one item of the check: try again, keep going, or the finished result. */
    public function renderRecording(array $outcome): View
    {
        return match ($outcome['status']) {
            'unclear' => view('learner.reading-unclear', ['activity' => null, 'final' => $outcome['final'], 'isDiagnostic' => true]),
            'continue' => view('learner.diagnostic-encourage', [
                'message' => $outcome['message'],
                'passagesDone' => $outcome['passagesDone'],
                'maxPassages' => $outcome['maxPassages'],
            ]),
            'finished' => view('learner.diagnostic-results', [
                'learner' => $outcome['learner'] ?? request()->user('learner'),
                'finalLevel' => $outcome['finalLevel'],
                'resultLabel' => $outcome['resultLabel'],
                'newBadges' => $outcome['newBadges'],
            ]),
        };
    }
}

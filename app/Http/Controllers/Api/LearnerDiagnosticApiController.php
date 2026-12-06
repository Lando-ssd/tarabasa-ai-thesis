<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\SerializesLearner;
use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Services\LearnerDiagnosticService;
use App\Services\ReadingAiClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Mobile Learner API: the first reading check (letters, words, then stories with questions; see LearnerDiagnosticService). Thin JSON wrappers
 * over LearnerDiagnosticService, the exact same logic
 * LearnerDiagnosticController (web) calls — see docs/HISTORY.md's "Mobile API
 * layer" entry. NOT gated by 'learner.diagnostic.api' (see routes/api.php)
 * — this is how a Learner completes it, so it can't require itself to
 * already be complete.
 */
class LearnerDiagnosticApiController extends Controller
{
    use SerializesLearner;

    public function passage(Request $request, LearnerDiagnosticService $service): JsonResponse
    {
        $learner = $request->user();

        // A child who has finished the first check must not start another one by asking for a passage again (the Android back
        // button, a stale screen): ensureBundleGenerated() would open a new check, which locks her out of every other screen
        // until she reads it and can place her again. A check that is still in progress is not "completed", so it carries on.
        if ($service->hasGenuinelyCompletedDiagnostic($learner)) {
            return response()->json(['error' => 'diagnostic_done', 'message' => 'Your reading check is already done.'], 409);
        }

        $state = $service->ensureBundleGenerated($learner);

        $activity = Activity::findOrFail($service->currentActivityId($state));
        $present = $service->presentation($activity);

        return response()->json([
            'activity' => [
                'id' => $activity->id,
                'title' => $activity->title,
                'passageText' => $activity->passage_text,
                // 'letters' (say each letter's name) or 'passage' (read the words or the story).
                'kind' => $present['kind'],
                // Since December 2026: 'letters', 'words' or 'story', and a story's five questions (never the answers). A phone app
                // that shows them sends the answers with the recording and `with_questions=1`; an older one reads them as before.
                'part' => $present['part'],
                'label' => $present['label'],
                'prompt' => $present['prompt'],
                'letters' => $present['letters'],
                'questions' => $present['part'] === 'story' ? $service->questionsFor($activity) : [],
            ],
            'passageNumber' => $service->itemNumber($state),
            'maxPassages' => LearnerDiagnosticService::MAX_PASSAGES,
        ]);
    }

    public function submitRecording(Request $request, ReadingAiClient $readingAi, LearnerDiagnosticService $service): JsonResponse
    {
        $learner = $request->user();
        $state = $service->diagnosticState($learner);

        // A check saved by an older version of the app (before December 2026) has no current item: it is as good as none.
        abort_if($state === null || $service->currentActivityId($state) === 0, 403, 'No diagnostic in progress.');

        $activity = Activity::findOrFail($service->currentActivityId($state));

        $validated = $request->validate([
            'audio' => ['required', 'file', 'max:15360'],
            'with_questions' => ['nullable', 'boolean'],
            'answers' => ['nullable', 'array', 'max:10'],
            'answers.*' => ['nullable', 'string', 'max:200'],
            'looked_back' => ['nullable', 'array', 'max:10'],
        ]);

        // A phone app built before December 2026 cannot show a story's questions: its stories are judged on the word reading
        // alone, and the teacher's record says the questions were not asked.
        $withQuestions = $request->boolean('with_questions') || array_key_exists('answers', $validated);

        $outcome = $service->recordAttempt(
            $learner, $state, $activity, $validated['audio'], $readingAi,
            $validated['answers'] ?? [], $validated['looked_back'] ?? [], $withQuestions, 'phone',
        );

        if ($outcome['status'] === 'finished') {
            return response()->json([
                'status' => 'finished',
                'finalLevel' => $outcome['finalLevel'],
                'resultLabel' => $outcome['resultLabel'],
                'newBadges' => $this->newBadgesPayload($outcome['newBadges']),
            ]);
        }

        return response()->json($outcome);
    }
}

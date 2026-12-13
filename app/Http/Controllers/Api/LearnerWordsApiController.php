<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PersonalWordBank;
use App\Services\MyWords;
use App\Services\ReadingAiClient;
use App\Services\WordBank;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Mobile Learner API: "My words". The rules are in App\Services\MyWords, the same ones the website uses. */
class LearnerWordsApiController extends Controller
{
    /** The same number of words in one sitting as the website. */
    private const PER_SITTING = 10;

    public function index(Request $request, MyWords $words): JsonResponse
    {
        $learner = $request->user();

        return response()->json([
            'toPractise' => $words->toPractise($learner)->values(),
            'learned' => $words->learned($learner, forApp: true)->values(),
            'dotsToLearn' => WordBank::MASTERED_AFTER,
            'perSitting' => self::PER_SITTING,
        ]);
    }

    /** One try at one of the child's own words. (Not called `try`: that is a PHP word.) */
    public function attempt(Request $request, PersonalWordBank $entry, MyWords $words, ReadingAiClient $readingAi): JsonResponse
    {
        abort_unless($entry->learner_id === $request->user()->id && $entry->removed_at === null, 404);

        $data = $request->validate(['audio' => ['required', 'file', 'max:2048']]);

        return response()->json($words->attempt($request->user(), $entry, $data['audio'], $readingAi, forApp: true));
    }
}

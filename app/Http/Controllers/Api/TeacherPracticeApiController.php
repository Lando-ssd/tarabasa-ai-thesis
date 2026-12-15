<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PracticeItem;
use App\Services\PracticeMaterial;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The phone app's version of the Teacher's "Practice words" page: the same lists and the same rules as the website, because both call
 * App\Services\PracticeMaterial. Looking is open to a Pending Teacher; every change needs an Active one ('teacher.active').
 * A refusal is the usual JSON 422 with the reason in plain words.
 */
class TeacherPracticeApiController extends Controller
{
    public function __construct(private PracticeMaterial $material)
    {
    }

    public function index(Request $request): JsonResponse
    {
        return response()->json($this->payload($request));
    }

    public function storeWord(Request $request): JsonResponse
    {
        $data = $request->validate(['word' => ['required', 'string', 'max:40'], 'topic' => ['nullable', 'string', 'max:40']]);

        $item = $this->material->addWord($request->user()->teacher, $data['word'], $data['topic'] ?? null);

        return response()->json(['message' => 'Added "'.$item->text.'" to Level '.$item->level.'.'] + $this->payload($request), 201);
    }

    public function storeSentence(Request $request): JsonResponse
    {
        $data = $request->validate(['sentence' => ['required', 'string', 'max:200']]);

        $item = $this->material->addSentence($request->user()->teacher, $data['sentence']);

        return response()->json(['message' => 'Added to Level '.$item->level.'.'] + $this->payload($request), 201);
    }

    public function destroy(Request $request, PracticeItem $item): JsonResponse
    {
        $this->material->remove($request->user()->teacher, $item);

        return response()->json(['message' => 'Removed.'] + $this->payload($request));
    }

    public function hide(Request $request, PracticeItem $item): JsonResponse
    {
        $this->material->hide($request->user()->teacher, $item);

        return response()->json(['message' => 'Hidden for your class.'] + $this->payload($request));
    }

    public function unhide(Request $request, PracticeItem $item): JsonResponse
    {
        $this->material->unhide($request->user()->teacher, $item);

        return response()->json(['message' => 'Brought back.'] + $this->payload($request));
    }

    public function topic(Request $request, PracticeItem $item): JsonResponse
    {
        // "present": the field may be null or empty (no topic) but a request that leaves it out is refused instead of clearing the topic.
        $data = $request->validate(['topic' => ['present', 'nullable', 'string', 'max:40']]);

        $this->material->setTopic($item, $data['topic'] ?? null, $request->user()->teacher);

        return response()->json(['message' => 'Topic saved.'] + $this->payload($request));
    }

    /** The whole screen's data, sent again after every change so the app shows what the server now holds. */
    private function payload(Request $request): array
    {
        $teacher = $request->user()->teacher;
        $view = $this->material->forTeacher($teacher);

        return [
            'words' => $view['words'],
            'sentences' => $view['sentences'],
            'topics' => $view['topics'],
            'topicOptions' => collect($this->material->topicOptions())->map(fn ($name, $key) => ['key' => $key, 'label' => $name])->values()->all(),
            'counts' => $view['counts'],
            'limits' => $view['limits'],
            'levels' => [
                'words' => array_map(fn ($l) => \App\Support\PracticeRules::wordLevelLabel($l), [1 => 1, 2 => 2, 3 => 3]),
                'sentences' => array_map(fn ($l) => \App\Support\PracticeRules::sentenceLevelLabel($l), [1 => 1, 2 => 2, 3 => 3]),
            ],
            'canChange' => $teacher->status === 'Active',
        ];
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\PersonalWordBank;
use App\Services\MyWords;
use App\Services\ReadingAiClient;
use App\Services\WordBank;
use App\Support\WordPictures;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The child's "My words" pages (website). The rules are in App\Services\MyWords. */
class LearnerWordsController extends Controller
{
    /** The most words one sitting goes through; the rest are waiting next time. */
    private const PER_SITTING = 10;

    public function index(Request $request, MyWords $words): View
    {
        $learner = $request->user('learner');

        return view('learner.games.my-words', [
            'tab' => $request->query('tab') === 'learned' ? 'learned' : 'practise',
            'toPractise' => $words->toPractise($learner),
            'learned' => $words->learned($learner),
            'dotsToLearn' => WordBank::MASTERED_AFTER,
        ]);
    }

    /** One word at a time. ?word= starts the sitting at that word (the "Say it" button on its card). */
    public function practise(Request $request, MyWords $words): View|RedirectResponse
    {
        $list = $words->toPractise($request->user('learner'))->values();

        if ($list->isEmpty()) {
            return redirect()->route('learner.my-words.index');
        }

        $start = max(0, (int) $list->search(fn (array $w) => $w['id'] === (int) $request->query('word')));

        return view('learner.games.my-words-practise', [
            'words' => $list->slice($start)->concat($list->slice(0, $start))->take(self::PER_SITTING)
                ->map(fn (array $w) => [
                    'word' => $w['word'],
                    'dots' => $w['dots'],
                    // Only whether there is one: the picture itself is sent after a try.
                    'hasPicture' => WordPictures::url($w['word']) !== null,
                    'url' => route('learner.my-words.try', $w['id']),
                ])->values(),
            'dotsToLearn' => WordBank::MASTERED_AFTER,
        ]);
    }

    /** One try, checked by the same listening service as the games. (Not called `try`: that is a PHP word.) */
    public function attempt(Request $request, PersonalWordBank $entry, MyWords $words, ReadingAiClient $readingAi): JsonResponse
    {
        $learner = $request->user('learner');
        abort_unless($entry->learner_id === $learner->id && $entry->removed_at === null, 404);

        $data = $request->validate(['audio' => ['required', 'file', 'max:2048']]);

        return response()->json($words->attempt($learner, $entry, $data['audio'], $readingAi));
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\GamePlay;
use App\Services\MyWords;
use App\Services\PracticeGameService;
use App\Services\ReadingAiClient;
use App\Support\ReadingLevel;
use App\Support\SoundHunt;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Practice Games: standalone free-play reading practice, deliberately outside the manuscript's "gameType attached to a
 * Teacher-approved Activity" model (see the Activity Generation provisional-conflict note in docs/HISTORY.md: same root cause,
 * gemini_activity_gen's real API has no game_type/content JSON concept to build that model against). No points, no scoring,
 * no ReadingSession row: a clean separation from the real reading-achievement system, confirmed with the user before
 * building. The one thing a finished session reports to the server is a `game_plays` row (see finish()), which exists only
 * so the ten Games badges can be earned.
 *
 * Every game ends with the child reading something out loud, and the same speech checker that scores readings listens.
 * Balloon Pop is one word, Word Train a row of words (or letters, for a child still on the letters step), Sentence Stars a
 * sentence, and Syllable Steps a longer word taught in parts and then read inside a sentence (website only for now). The first
 * three were three different things before (Word Builder spelled with taps, Letter Match matched cards); the team
 * decided Practice Games should only ever be reading.
 *
 * The rules (the three levels of each game, what a game offers, whether something read aloud was heard, how a finished game is
 * reported) live in App\Services\PracticeGameService, shared with the phone app's API
 * (App\Http\Controllers\Api\LearnerGamesApiController), so the two can never disagree. This controller only renders the
 * website's pages from them.
 *
 * Each game has 3 difficulty levels built from data this app already owns (the child's step on the reading path, their own
 * missed words and their main kind of mistake). The reading step only picks the STARTING level; real in-session performance
 * can move a child up from there within one sitting, but never back down: a child who is struggling just holds at their level.
 */
class GameController extends Controller
{
    public function index(Request $request, PracticeGameService $games, MyWords $myWords): View
    {
        $learner = $request->user('learner');

        return view('learner.games.index', [
            'wordsToPractise' => $myWords->count($learner),
            'wordsLearned' => $myWords->learnedCount($learner),
            'recommendedGame' => $learner->recommendedGameFocus(true, true),
            // Syllable Steps has no word level for a child still on the Letters step, so its card is not shown to them.
            'showSyllableSteps' => $games->syllableStartLevel($learner) !== null,
            // Sound Hunt is for every child. Its card is only hidden (by the page) on a device that has no way to make a sound.
            'soundHuntHasClips' => SoundHunt::clips() !== [],
            // A child on the Letters step (or with no step yet) is told Sound Hunt suits them; the others get a plain "New" tag.
            'goodForYou' => SoundHunt::goodForYou(ReadingLevel::rung($learner)),
        ]);
    }

    /**
     * Balloon Pop: a balloon shows a word and the child says it out loud to pop it. All 3 levels' words are sent up front (the
     * child's real Struggling words for that level's length, the words that practise their kind of mistake, and that level's
     * full list) so levelling up or retrying mid-session is an instant client-side pick, never a server round-trip.
     */
    public function balloonPop(Request $request, PracticeGameService $games): View
    {
        $learner = $request->user('learner');

        return view('learner.games.balloon-pop', [
            'levels' => $games->wordLevels($learner),
            'startLevel' => $games->startLevel($learner),
        ]);
    }

    /** Word Train: a row of cars, each one a word (or a letter), and the child reads the whole row to make the train roll. */
    public function wordTrain(Request $request, PracticeGameService $games): View
    {
        $learner = $request->user('learner');

        return view('learner.games.word-train', $games->trainLevels($learner) + [
            'startLevel' => $games->startLevel($learner),
        ]);
    }

    /** Sentence Stars: the child reads a sentence out loud to catch a star. */
    public function sentenceStars(Request $request, PracticeGameService $games): View
    {
        $learner = $request->user('learner');

        return view('learner.games.sentence-stars', [
            'levels' => $games->sentenceLevels($learner),
            'startLevel' => $games->startLevel($learner),
        ]);
    }

    /**
     * Syllable Steps: the syllable method (config/syllable_method.php) as a game. A longer word is heard in its parts, tapped once for
     * each part, joined by tapping the parts in order, and then read inside a sentence: only that last step uses the microphone and
     * only the sentence is checked, because the parts are not words (see SyllableMethod). Free play like the other games.
     *
     * Not offered to a child still on the Letters step (no word level yet): they are sent back to the Games page, never shown an error.
     */
    public function syllableSteps(Request $request, PracticeGameService $games): View|RedirectResponse
    {
        $learner = $request->user('learner');
        $startLevel = $games->syllableStartLevel($learner);

        if ($startLevel === null) {
            return redirect()->route('learner.games.index');
        }

        return view('learner.games.syllable-steps', [
            'levels' => $games->syllableLevels($learner),
            'startLevel' => $startLevel,
            'repeat' => (int) config('syllable_method.repeat', 4),
        ]);
    }

    /**
     * Sound Hunt: listen and tap, no microphone (config/sound_hunt.php). Tara asks which of three words rhymes with, starts like or ends like a
     * word; each card says its word when tapped. Free play like the other games. Every question is built here (App\Support\SoundHunt) so the
     * website and the phone ask exactly the same things; nothing is sent back except the usual finished game (finish()).
     */
    public function soundHunt(Request $request, PracticeGameService $games): View
    {
        return view('learner.games.sound-hunt', $games->soundHunt($request->user('learner')) + [
            'clips' => SoundHunt::clips(),
            'levelNames' => collect(SoundHunt::levels())->map(fn ($l) => $l['name'])->all(),
        ]);
    }

    /**
     * Something the child read aloud into a game: one word (Balloon Pop), a row of words or letters (Word Train) or a sentence
     * (Sentence Stars). The answer is only ever "heard" or "again", never "wrong", plus which of the words asked were heard, and
     * nothing is kept (see PracticeGameService::checkText for why).
     */
    public function checkText(Request $request, ReadingAiClient $readingAi, PracticeGameService $games): JsonResponse
    {
        $data = $request->validate([
            'text' => ['required', 'string', 'regex:/^[a-z\' ]{1,160}$/'],
            'kind' => ['required', 'in:word,row,letters,sentence'],
            'audio' => ['required', 'file', 'max:4096'],
        ]);

        $words = PracticeGameService::wordsOf($data['text']);
        abort_if($words === [] || count($words) > 14, 422);

        return response()->json($games->checkText($request->user('learner'), $words, $data['kind'], $data['audio'], $readingAi));
    }

    /** One word, the same check Balloon Pop has always used (kept so an older page still works). */
    public function checkWord(Request $request, ReadingAiClient $readingAi, PracticeGameService $games): JsonResponse
    {
        $data = $request->validate([
            'word' => ['required', 'string', 'regex:/^[a-z]{2,12}$/'],
            'audio' => ['required', 'file', 'max:2048'],
        ]);

        return response()->json(['status' => $games->checkWord($request->user('learner'), $data['word'], $data['audio'], $readingAi)]);
    }

    /**
     * A game session ended (the game runs in the browser and calls this once): records a game_plays row and returns any
     * badges it just earned, for the "All done" screen (see PracticeGameService::finish).
     */
    public function finish(Request $request, string $game, PracticeGameService $games): JsonResponse
    {
        abort_unless(in_array($game, GamePlay::GAMES, true), 404);

        $data = $request->validate([
            'level_reached' => ['required', 'integer', 'between:1,3'],
            'top_level_cleared' => ['required', 'boolean'],
            'had_perfect_round' => ['required', 'boolean'],
            'rounds' => ['required', 'integer', 'between:1,3'],
        ]);

        return response()->json(['newBadges' => $games->finish($request->user('learner'), $game, $data)]);
    }
}

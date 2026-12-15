<?php

namespace App\Http\Controllers;

use App\Services\ClassActivityOutcomes;
use App\Services\LearnerDiagnosticService;
use App\Services\TeacherAlerts;
use App\Services\WordBank;
use App\Support\ActivityPictures;
use App\Support\ClassLevel;
use App\Support\ErrorPatterns;
use App\Support\GenerationBasis;
use App\Support\LetterVoice;
use App\Support\ReadingLevel;
use App\Support\SoundHunt;
use App\Support\SyllableMethod;
use Illuminate\View\View;

/**
 * "How TaraBasa decides": the public page that lists every rule the app uses to decide something about a child, a
 * class or an activity, with its numbers and where they come from. For the people who have to judge the app (the
 * adviser and the panel), for teachers who want to know why an alert appeared, and for parents.
 *
 * The numbers are read from the same constants and config files the rules run on (config/progression.php,
 * config/activity_fit.php, config/reading.php, TeacherAlerts, ErrorPatterns, ClassLevel, GenerationBasis,
 * ClassActivityOutcomes, config/practice_games.php, WordBank, config/sound_hunt.php, config/voice.php), so this page cannot say one thing while the app does another. A test pins that.
 *
 * It says plainly that none of this is a trained model: the project has no dataset of children's readings to train
 * one on, so the "expert" is a set of written rules that a teacher can read, argue with and change in one place.
 */
class HowItWorksController extends Controller
{
    public function show(): View
    {
        $progression = config('progression');
        $fit = config('activity_fit');
        $reading = config('reading');

        // The words a child at each step can read in one activity (config/activity_fit.php), with the step's plain name.
        $limits = collect($fit['limits'])->map(fn (array $l, int $rung) => ['step' => ReadingLevel::RUNG_LABELS[$rung] ?? "Step {$rung}", 'comfortable' => $l[0], 'stretch' => $l[1]])->values();

        // The words a reading must have before it counts as evidence about the step the child is on.
        $minWords = collect($progression['min_words'])->map(fn (int $words, int $rung) => ['step' => ReadingLevel::RUNG_LABELS[$rung] ?? "Step {$rung}", 'words' => $words])->values();

        $patterns = collect(ErrorPatterns::CATEGORIES)->map(fn (array $c) => ['label' => $c['label'], 'teacher' => $c['teacher'], 'code' => $c['code']])->values();

        $syllableConfig = config('syllable_method');
        $syllableLevels = collect($syllableConfig['levels'])->map(function (array $def, int $level) {
            $words = SyllableMethod::words($level);

            return [
                'level' => $level,
                'pattern' => $def['pattern'],
                'name' => $def['name'],
                'steps' => collect($def['rungs'])->map(fn (int $r) => ReadingLevel::RUNG_LABELS[$r] ?? "Step {$r}")->implode(' and '),
                'examples' => collect($words)->take(4)->map(fn (array $w) => $w['word'].' ('.SyllableMethod::segmented($w['parts']).')')->implode(', '),
            ];
        })->values();

        // The Practice Games' shared round numbers (config/practice_games.php) and the word bank's own constants.
        $gameConfig = config('practice_games');
        $stepName = fn (int $rung) => strtolower(ReadingLevel::RUNG_LABELS[$rung] ?? "step {$rung}");
        $levelTwo = (int) $gameConfig['level_2_from_step'];
        $levelThree = (int) $gameConfig['level_3_from_step'];
        $stepsText = fn (int $from, int $to) => collect(range($from, $to))->map($stepName)->implode(', ');

        return view('how-it-works', [
            'schoolYear' => config('school_year'),
            'progression' => $progression,
            'minWords' => $minWords,
            'limits' => $limits,
            'blockShare' => (int) round($fit['block_share'] * 100),
            'connectedWeight' => $fit['connected_text_weight'],
            'unsureConfidence' => $reading['unsure_confidence'],
            'unsureShare' => (int) round($reading['unsure_max_share'] * 100),
            'patterns' => $patterns,
            'patternMinReadings' => ErrorPatterns::MIN_READINGS,
            'patternSettled' => ErrorPatterns::SETTLED_READINGS,
            'patternMinMisses' => ErrorPatterns::MIN_MISSES,
            'alerts' => [
                'below' => TeacherAlerts::SUPPORT_BELOW,
                'up' => TeacherAlerts::UP_AT,
                'inARow' => TeacherAlerts::IN_A_ROW,
                'fresh' => TeacherAlerts::FRESH_DAYS,
                'quiet' => TeacherAlerts::QUIET_DAYS,
            ],
            'classLevelMin' => ClassLevel::MIN_LEARNERS,
            'classLevelDefaults' => ClassLevel::GRADE_DEFAULT,
            // Which skill each grade may ask the AI to write (config/activity_competencies.php from_grade).
            'skillFrom' => collect(config('activity_competencies.competencies'))->mapWithKeys(fn ($c, $k) => [$c['label'] => \App\Support\SkillGrades::from($k)])->all(),
            'basisShared' => GenerationBasis::MIN_SHARED,
            'outcomePaired' => ClassActivityOutcomes::MIN_PAIRED,
            'outcomeSame' => ClassActivityOutcomes::SAME_WITHIN,
            'tiers' => ReadingLevel::TIER_RUNGS,
            'check' => $this->firstCheck(),
            'letterNameCount' => count(config('reading_words.letter_names', [])),
            'games' => [
                'rounds' => (int) $gameConfig['rounds'],
                'perRound' => (int) $gameConfig['per_round'],
                'cleanHits' => (int) $gameConfig['clean_hits'],
                'tries' => (int) $gameConfig['tries'],
                'heardPercent' => (int) round($gameConfig['heard_share'] * 100),
                'levelTwoFromStep' => $levelTwo,
                'levelOneSteps' => $stepsText(0, $levelTwo - 1),
                'levelTwoSteps' => $stepName($levelTwo),
                'levelThreeSteps' => $stepName($levelThree),
                'masteredAfter' => WordBank::MASTERED_AFTER,
            ],
            'syllable' => [
                'filipinoName' => $syllableConfig['filipino_name'],
                'steps' => $syllableConfig['steps'],
                'repeat' => $syllableConfig['repeat'],
                'levels' => $syllableLevels,
                'corrections' => $syllableConfig['corrections'],
                'codes' => $syllableConfig['codes'],
                'filipino' => collect($syllableConfig['filipino_reference'])->map(fn (array $w) => SyllableMethod::segmented($w['parts']))->implode(', '),
                'wordCount' => count($syllableConfig['words']),
                'sources' => $syllableConfig['sources'],
                'data' => $syllableConfig['data'],
            ],
            'sound' => $this->soundHunt(),
            'pictureWords' => count(ActivityPictures::options()),
            'weakPictureWords' => count(ActivityPictures::weak()),
        ]);
    }

    /** Sound Hunt, read from config/sound_hunt.php, config/voice.php and the classes the game runs on (App\Support\SoundHunt, LetterVoice). */
    private function soundHunt(): array
    {
        $sound = config('sound_hunt');
        $levelName = fn (int $level) => strtolower((string) $sound['levels'][$level]['name']);
        $clipsWanted = count(SoundHunt::clipKeys()) + count(LetterVoice::clipKeys());

        return [
            'levels' => collect($sound['levels'])->map(fn (array $l, int $n) => ['level' => $n, 'name' => $l['name'], 'ask' => $l['ask'], 'code' => $l['code'], 'codeText' => $l['codeText']])->values(),
            'choices' => (int) $sound['choices'],
            'wordCount' => count(SoundHunt::words()),
            'rhymeFamilies' => count($sound['rhymes']),
            'firstGroups' => count($sound['first']),
            'lastGroups' => count($sound['last']),
            // Where a child starts: the Letters step, the Words step, and every step above (SoundHunt::startLevel).
            'startLetters' => SoundHunt::startLevel(0),
            'startLettersName' => $levelName(SoundHunt::startLevel(0)),
            'startWords' => SoundHunt::startLevel(1),
            'startWordsName' => $levelName(SoundHunt::startLevel(1)),
            'startAbove' => SoundHunt::startLevel(2),
            'startAboveName' => $levelName(SoundHunt::startLevel(2)),
            'voice' => $sound['clips']['voice'],
            'letterCount' => count(config('voice.letters')),
            'clipsWanted' => $clipsWanted,
            'clipsMade' => count(SoundHunt::clips()) + count(LetterVoice::existing()),
            'sources' => $sound['sources'],
        ];
    }

    /** The first reading check (December 2026), read from the config it runs on. */
    private function firstCheck(): array
    {
        $check = config('diagnostic.check');
        $perPart = count($check['letters'][0]['letters'] ?? []);
        $goOn = (float) $check['go_on_at'];

        $stories = [];
        foreach ($check['stories'] as $grade => $rung) {
            $stories[(int) $grade] = collect(config("diagnostic_bank.{$rung}.items"))
                ->map(fn (array $item) => ['title' => $item['title'], 'words' => \App\Models\Activity::countWords($item['text'])])
                ->all();
        }

        return [
            'maxItems' => LearnerDiagnosticService::MAX_PASSAGES,
            'perPart' => $perPart,
            'goOnAt' => (int) $goOn,
            'goOnNeeded' => $perPart > 0 ? (int) ceil($goOn / 100 * $perPart - 1e-9) : 0,
            'questions' => (int) $check['questions_per_story'],
            'word' => $check['word_reading'],
            'comp' => $check['comprehension'],
            'stories' => $stories,
        ];
    }
}

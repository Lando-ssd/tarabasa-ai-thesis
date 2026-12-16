{{--
  Reading a real activity (from the teacher or the repository) aloud. The screen
  itself is the shared reading scene; this view only says what to put in it.

  Lexend is used ONLY for the passage text a child actually reads aloud (studied
  for reading fluency); the scene keeps everything else in the app's game face.

  A reading_comprehension activity that carries real follow_up_questions gets the
  quiz step, asked between "done reading" and the real form submit (Reading-api
  needs comprehension_score in the same /analyze call as the audio). Only the
  choices reach the browser; the answers stay on the server for scoring.
--}}
@php
    $comprehensionQuestions = ($activity->competency === 'reading_comprehension') ? ($activity->follow_up_questions ?: []) : [];
    // The story's picture is for listening and practising. A screen that opens on the counted reading gets none.
    $looking = ! empty($practice) && ($practice['startAt'] ?? 'listen') !== 'real';
    // A teacher's own picture takes the built-in one's place (App\Services\ActivityPhotos).
    $own = $looking ? \App\Support\ActivityPictures::ownPhotoUrl($activity) : null;
    $picture = $looking ? ($own ?? \App\Support\ActivityPictures::url($activity->picture)) : null;
@endphp
@include('learner._reading-scene', [
    'pageTitle' => $activity->title.' | TaraBasa AI',
    'eyebrow' => $activity->title,
    'prompt' => 'Read the words below out loud, then tap the mic!',
    'cueWord' => 'Read',
    'passageText' => $activity->passage_text,
    'picture' => $picture,
    'ownPicture' => $own !== null,
    'recordAction' => route('learner.activity.record', $activity),
    'quizQuestions' => $comprehensionQuestions,
    'practice' => $practice ?? null,
    'backHref' => route('learner.dashboard'),
    'backLabel' => 'Back to My Dashboard',
    'learner' => $learner,
])

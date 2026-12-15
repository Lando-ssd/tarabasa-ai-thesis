{{--
  One item of the first reading check: ten letters to name, ten words to read, or a story to read aloud followed by its
  five questions ($questions, see _check-questions). The screen itself is the shared reading scene.

  $present comes from LearnerDiagnosticService::presentation(): the kind ('letters' or 'passage'), the part ('letters',
  'words', 'story'), the direction, the mic and done wording and, for letters, the letters themselves.

  Simple visual progress: the check stops as soon as it knows the child's level (after the letters, the words, or any
  story), so the dots never promise a total: the first item shows none, and from the second on there is one dot per item
  reached so far.
--}}
@include('learner._reading-scene', [
    'pageTitle' => "Let's Read Together | TaraBasa AI",
    'eyebrow' => $present['label'],
    'dotsTotal' => $passageNumber > 1 ? $passageNumber : null,
    'dotsCurrent' => $passageNumber,
    'prompt' => $present['prompt'],
    'cueWord' => $present['kind'] === 'letters' ? 'Say' : 'Read',
    'micSay' => $present['micLabel'],
    'letters' => $present['kind'] === 'letters' ? $present['letters'] : null,
    'passageText' => $present['kind'] === 'letters' ? null : $activity->passage_text,
    'recordAction' => route('learner.diagnostic.record'),
    'learner' => $learner,
    // The very first item starts with a one word warm-up (a microphone check; nothing is scored).
    'warmup' => $passageNumber === 1,
    'warmupLetters' => $present['kind'] === 'letters',
    'checkQuestions' => $questions ?? [],
])

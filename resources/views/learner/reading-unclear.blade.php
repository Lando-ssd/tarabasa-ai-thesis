{{--
  A recording that genuinely could not be scored (silent, too short, no speech).
  The sad star means "we could not hear you", never "you did badly". After three
  in a row ($final) a grown up is asked to help. Used by both the first-login check
  and ordinary practice readings. The design lives in _feedback-scene.
--}}
@if ($final)
  @include('learner._feedback-scene', [
      'mood' => 'sad',
      'pageTitle' => 'Let us try later | TaraBasa AI',
      'heading' => 'Ask a grown up',
      'say' => "Please ask a grown up for help. Tara couldn't quite hear that a few times in a row. A grown up can help you try again later!",
      // For the first reading check, the check is kept: this link leads back to the same item (the
      // EnsureDiagnosticComplete guard sends an unfinished Learner to it), and nothing read so far is lost.
      'buttonLabel' => 'Home',
      'buttonHref' => route('learner.dashboard'),
  ])
@else
  @include('learner._feedback-scene', [
      'mood' => 'sad',
      'pageTitle' => 'Try again | TaraBasa AI',
      'heading' => 'Try again',
      'say' => "Didn't quite catch that! No worries! Tap the mic and give it another go.",
      'buttonLabel' => 'Try Again',
      'buttonHref' => ($isDiagnostic ?? false) ? route('learner.diagnostic.passage') : route('learner.activity.show', $activity),
  ])
@endif

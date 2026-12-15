{{--
  One short word for what to do, highlighted, with a picture and a speaker that says the whole sentence. A child who cannot
  read a sentence of instructions sees the picture, hears the sentence and starts to know the word.

  Expects: $cueWord, $cueSay (what the speaker says). Optional: $cueIcon (a symbol in public/icons/badges.svg).
  The page must also include partials.speak.
--}}
@once
<style>
  .cue{ display:flex; align-items:center; justify-content:center; gap:12px; margin:0; }
  .cue-ico{ width:36px; height:36px; flex:none; color:#1c7ed6; fill:currentColor; }
  .cue-word{ margin:0; font:700 34px/1.2 'Bahnschrift SemiCondensed','Bahnschrift','Barlow Semi Condensed',sans-serif; color:#131f2b; white-space:nowrap; }
  .cue-mark{ background:linear-gradient(transparent 54%, #ffe08a 54%); padding:0 6px; border-radius:4px; }
</style>
@endonce
<div class="cue">
  @if (! empty($cueIcon))<svg class="cue-ico" viewBox="0 0 256 256" aria-hidden="true" focusable="false"><use href="{{ asset('icons/badges.svg') }}#ph-{{ $cueIcon }}"></use></svg>@endif
  <p class="cue-word"><span class="cue-mark">{{ $cueWord }}</span></p>
  @include('learner._cue-say', ['cueSay' => $cueSay])
</div>

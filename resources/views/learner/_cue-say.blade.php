{{--
  The round speaker button that says a whole sentence aloud, for the child who cannot read the short word beside it.
  Expects: $cueSay. The page must also include partials.speak.
--}}
@once
<style>
  .cue-say{ flex:none; width:48px; height:48px; padding:0; border-radius:50%; border:0; cursor:pointer; background:#1c7ed6; color:#fff; box-shadow:0 4px 0 #0a3d73; display:inline-flex; align-items:center; justify-content:center; vertical-align:middle; }
  .cue-say svg{ width:24px; height:24px; fill:currentColor; }
  .cue-say:active{ transform:translateY(2px); box-shadow:0 2px 0 #0a3d73; }
  .cue-say:focus-visible{ outline:4px solid #1c7ed6; outline-offset:4px; }
  .cue-say[hidden]{ display:none; }
</style>
@endonce
<button type="button" class="cue-say" data-speak="{{ $cueSay }}" aria-label="Hear it"><svg viewBox="0 0 256 256" aria-hidden="true" focusable="false"><use href="{{ asset('icons/badges.svg') }}#ph-speaker-high"></use></svg></button>

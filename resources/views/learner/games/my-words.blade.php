{{--
  "My words": the words a child missed in their readings. To practise (what was heard, the dots, hear it, say it) and Learned
  (with a picture when the app has the right one). No picture on the words still to practise: it appears after a try.
  Expects $tab ('practise'|'learned'), $toPractise, $learned (from App\Services\MyWords) and $dotsToLearn.
--}}
@extends('layouts.learner-shell')

@section('title', 'My words | TaraBasa AI')
@section('page', 'games')

@section('content')
<div class="subpage mw-page">
  <div class="mw-head">
    <a class="mw-back" href="{{ route('learner.games.index') }}" aria-label="Back to Games"></a>
    <div class="mw-owl" id="mwOwl" aria-hidden="true"></div>
    <h1 class="pg-title">My words</h1>
  </div>

  <nav class="mw-tabs" aria-label="My words lists">
    <a href="{{ route('learner.my-words.index') }}" class="mw-tab {{ $tab === 'practise' ? 'on' : '' }}" @if ($tab === 'practise') aria-current="page" @endif>To practise <b>{{ $toPractise->count() }}</b></a>
    <a href="{{ route('learner.my-words.index', ['tab' => 'learned']) }}" class="mw-tab {{ $tab === 'learned' ? 'on' : '' }}" @if ($tab === 'learned') aria-current="page" @endif>Learned <b>{{ $learned->count() }}</b></a>
  </nav>

  @if ($tab === 'practise')
    @if ($toPractise->isEmpty())
      <div class="mw-empty">
        <h2>No words to practise yet</h2>
        <p>Read a story to find new words.</p>
        <a class="clay-btn orange mw-go" href="{{ route('learner.activity.find') }}">Go to Reading</a>
      </div>
    @else
      <a class="clay-btn orange mw-go" href="{{ route('learner.my-words.practise') }}">Practise my words</a>
      <ul class="mw-list">
        @foreach ($toPractise as $w)
          <li class="mw-card">
            <div class="mw-text">
              <span class="mw-word {{ strlen($w['word']) >= 13 ? 'mw-xlong' : (strlen($w['word']) >= 9 ? 'mw-long' : '') }}">{{ $w['word'] }}</span>
              <span class="mw-note">{{ $w['note'] }}</span>
              <span class="mw-dots" role="img" aria-label="{{ $w['dots'] }} of {{ $dotsToLearn }} dots">@for ($i = 0; $i < $dotsToLearn; $i++)<i class="{{ $i < $w['dots'] ? 'on' : '' }}"></i>@endfor</span>
            </div>
            <button type="button" class="mw-speak" data-say="{{ $w['word'] }}" aria-label="Hear {{ $w['word'] }}">@include('learner._badge-icon', ['icon' => 'speaker-high', 'class' => 'badge-svg'])</button>
            <a class="clay-btn orange mw-try" href="{{ route('learner.my-words.practise', ['word' => $w['id']]) }}" aria-label="Say {{ $w['word'] }}">Say it</a>
          </li>
        @endforeach
      </ul>
      <p class="mw-foot">Get {{ $dotsToLearn }} dots to learn a word.</p>
    @endif
  @else
    @if ($learned->isEmpty())
      <div class="mw-empty">
        <h2>No learned words yet</h2>
        <p>Practise a word to earn dots.</p>
      </div>
    @else
      <ul class="mw-grid">
        @foreach ($learned->sortByDesc(fn ($w) => $w['picture'] !== null) as $w)
          <li class="mw-tile">
            {{-- The same space on every tile, so the words line up: the picture, or a gold star for a word without one. --}}
            @if ($w['picture'])
              <span class="mw-tile-pic"><img src="{{ $w['picture'] }}" alt=""></span>
            @else
              <span class="mw-tile-pic" aria-hidden="true"><span class="mw-star">@include('learner._badge-icon', ['icon' => 'star', 'class' => 'badge-svg'])</span></span>
            @endif
            <span class="mw-word {{ strlen($w['word']) >= 13 ? 'mw-xlong' : (strlen($w['word']) >= 9 ? 'mw-long' : '') }}">{{ $w['word'] }}</span>
          </li>
        @endforeach
      </ul>
      @if ($learned->contains(fn ($w) => $w['picture'] !== null))
        <p class="mw-credit">Pictures: Mulberry Symbols (CC BY-SA 4.0)</p>
      @endif
    @endif
  @endif
</div>
@endsection

@push('scripts')
<script>
  (function () {
    var owl = document.getElementById('mwOwl');
    var still = false;
    try { still = window.matchMedia('(prefers-reduced-motion: reduce)').matches; } catch (e) {}
    if (owl && window.lottie) {
      var anim = lottie.loadAnimation({ container: owl, renderer: 'svg', loop: true, autoplay: !still, path: @json(asset('animations/learner/tara-owl-head.json')) });
      if (still) anim.addEventListener('DOMLoaded', function () { anim.goToAndStop(0, true); });
    }
    document.querySelectorAll('[data-say]').forEach(function (b) {
      if (!window.tbCanSpeak) { b.hidden = true; return; }
      b.addEventListener('click', function () { window.tbSpeak(b.getAttribute('data-say'), { rate: 0.7 }); });
    });
  })();
</script>
@endpush

{{--
  Reading: what to read next. Expects $learner and $options, each option being
  ['activity' => Activity, 'source' => 'Picked just for you' | 'Assigned by
  your Teacher' | 'Extra Practice']. The one the adaptive engine picked leads,
  as the peach card; the rest are blue cards.
--}}
@extends('layouts.learner-shell')

@section('title', 'What Should I Read? — TaraBasa AI')
@section('page', 'reading')

@php
    $difficultyWords = config('matatag_subdomains.difficulty_words');
@endphp

@section('content')
<div class="subpage" id="page-reading">
  <div class="gm-titlerow">
    <h1 class="pg-title">Read</h1>
    @include('learner._cue-say', ['cueSay' => $options->isEmpty() ? 'Nothing to read yet. Ask your teacher, or check back soon! When your teacher gives you a story, it will show up here.' : 'What should I read? Pick one and read it out loud!'])
  </div>

  @if ($options->isEmpty())
    <p class="pg-sub">Nothing yet</p>
    <div class="rd-grid">
      <div class="rd-card rd-extra">
        <div class="rd-main">
          <div class="rd-icon">@include('learner._badge-icon', ['icon' => 'books', 'class' => 'badge-svg'])</div>
          <div class="rd-text"><h3>Ask your teacher</h3></div>
        </div>
        <a class="clay-btn blue" style="display:inline-block;text-decoration:none;" href="{{ route('learner.dashboard') }}">Home</a>
      </div>
    </div>
  @else
    <p class="pg-sub">Pick one</p>
    <div class="rd-grid">
      @foreach ($options as $option)
        @php
            $activity = $option['activity'];
            $isPicked = str_contains($option['source'], 'Picked just for you');
            $isExtra = $option['source'] === 'Extra Practice';
            $difficulty = $difficultyWords[strtolower((string) $activity->difficulty_tier)] ?? null;
            $minutes = max(1, (int) round(str_word_count((string) $activity->passage_text) / 40));
        @endphp
        <div class="rd-card {{ $isPicked ? 'rd-featured' : 'rd-extra' }}">
          @if ($isPicked)
            <div class="rd-owl"></div>
            <div class="rd-ribbon">@include('learner._badge-icon', ['icon' => 'target', 'class' => 'badge-svg']) For you</div>
          @endif
          <div class="rd-main">
            <div class="rd-icon">@include('learner._badge-icon', ['icon' => $isExtra ? 'star' : 'book', 'class' => 'badge-svg'])</div>
            <div class="rd-text">
              <h3>{{ $activity->title }}</h3>
              <div class="rd-tags">
                <span class="rd-tag {{ $isExtra ? 'green' : 'blue' }}">{{ $isExtra ? 'Extra' : 'From teacher' }}</span>
                @if (! empty($option['practice']))<span class="rd-tag green">{{ $option['practice'] }}</span>@endif
                @if ($difficulty)<span class="rd-tag">{{ $difficulty }}</span>@endif
                @if (! empty($option['later']))<span class="rd-tag lilac">Later</span>@endif
                <span class="rd-tag lilac">{{ $minutes }} min</span>
              </div>
            </div>
          </div>
          @if (! empty($option['later']))<p class="rd-line">Short ones first</p>@endif
          <a class="clay-btn {{ $isPicked ? 'orange' : 'blue' }}" style="display:inline-block;text-decoration:none;" href="{{ route('learner.activity.show', $activity) }}">Read</a>
        </div>
      @endforeach
    </div>
  @endif
</div>
@endsection

@push('scripts')
<script>
  var reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  document.querySelectorAll('.rd-owl').forEach(function (el) {
    lottie.loadAnimation({ container: el, renderer: 'svg', loop: true, autoplay: !reduceMotion, path: @json(asset('animations/learner/owl-bird.json')) });
  });
</script>
@endpush

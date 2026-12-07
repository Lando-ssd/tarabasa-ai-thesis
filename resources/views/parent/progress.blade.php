{{--
  Parent Progress (Parent Actor Prompt Step 7): for one child at a time, the sessions by who
  started them, what the adaptive engine has them practising now, this week's goal, their badges,
  the accuracy trend and every session. A Diagnostic session is never counted (see AnalyticsController).
--}}
@extends('layouts.parent-shell')

@section('title', __('Progress').' | TaraBasa AI')

@php
    // The accuracy trend, drawn to one scale: 0 to 100 up the side, one point per reading along the bottom.
    $chartAccuracies = $learnerStats ? $learnerStats['chart_points']->pluck('accuracy')->values() : collect();
    $cW = 640; $cH = 220; $cL = 40; $cR = 16; $cT = 14; $cB = 34;
    $iw = $cW - $cL - $cR; $ih = $cH - $cT - $cB; $n = $chartAccuracies->count();
    $cx = fn ($i) => $cL + ($n === 1 ? $iw / 2 : $iw * $i / max(1, $n - 1));
    $cy = fn ($v) => $cT + $ih - $ih * $v / 100;
    $focus = $selectedLearner ? $selectedLearner->subdomainProgressSummary() : [];
    $upNext = collect($focus)->firstWhere('isUpNext', true);
@endphp

@section('content')
<h1>{{ __('Progress') }}</h1>
<p class="sub">{{ $learners->count() === 1 ? __('How your child is reading, and what they are working on next.') : __('How your children are reading, and what they are working on next.') }}</p>

@if ($learners->isEmpty())
  <div class="card empty-hero">
    <div class="empty-ico">@include('learner._badge-icon', ['icon' => 'chart-line-up', 'class' => 'ico'])</div>
    <h2>{{ __('No progress to show yet') }}</h2>
    <p>{{ __('Once you have added a child, their reading sessions and progress will show up here.') }}</p>
    <div class="actions"><a href="{{ route('parent.children.create') }}" class="btn">{{ __('Add your child') }}</a></div>
  </div>
@else
  @include('parent._child-chips', ['route' => 'parent.progress'])

  @include('parent._source-cards', ['sourceSummary' => $learnerStats['source_summary']])

  <div class="card adaptive" style="margin-top:16px">
    <div class="eyebrow">@include('learner._badge-icon', ['icon' => 'target', 'class' => 'ico']) {{ __('Adaptive focus') }}</div>
    @if (empty($focus))
      {{-- Two different reasons for an empty card: the first check is not done, or it is done but the adaptive path has not started. --}}
      @if ($selectedLearner->reading_rung === null)
        <p class="headline" style="font-size:20px">{{ __(':name has not finished the first reading check yet. This fills in once they do.', ['name' => $selectedLearner->first_name]) }}</p>
      @else
        <p class="headline" style="font-size:20px">{{ __(':name finished the first reading check. The learning path has not started yet. It fills in as :name reads.', ['name' => $selectedLearner->first_name]) }}</p>
      @endif
    @else
      <p class="headline">
        @if ($upNext)
          {{ __('Currently practicing') }} <b>{{ __($upNext['label']) }}</b>@if ($upNext['difficultyWord']) ({{ __($upNext['difficultyWord']) }})@endif
        @else
          {{ __('No specific focus is recommended right now.') }}
        @endif
      </p>
      <div class="skill-chips">
        @foreach ($focus as $item)
          <span class="skill {{ $item['isUpNext'] ? 'on' : '' }}">{{ __($item['label']) }}: {{ __($item['difficultyWord'] ?? 'Not assessed') }}</span>
        @endforeach
      </div>
    @endif
  </div>

  <div class="two" style="margin-top:16px">
    <div class="card level-card">
      <div class="eyebrow">@include('learner._badge-icon', ['icon' => 'book', 'class' => 'ico']) {{ __('Reading step') }}</div>
      <p class="headline" style="font-size:22px">{{ $level['label'] }}@if ($level['step']) <span class="hint">({{ $level['step'] }})</span>@endif</p>
      <p class="hint" style="margin-top:6px">{{ $level['plain'] }}</p>
      <p class="hint" style="margin-top:8px">{{ __('These are the same four steps :name sees on their own Home screen: Letter Explorer, Word Builder, Sentence Reader and Story Reader.', ['name' => $selectedLearner->first_name]) }}</p>
    </div>
    <div class="card home-card">
      <div class="eyebrow">@include('learner._badge-icon', ['icon' => 'house', 'class' => 'ico']) {{ __('Practise at home') }}</div>
      @if ($home)
        <p class="headline" style="font-size:20px">{{ __(':name :say.', ['name' => $selectedLearner->first_name, 'say' => $home['say']]) }}@if ($home['early']) <span class="hint">{{ __('This is an early pattern and may change.') }}</span>@endif</p>
        @if (! empty($home['examples']))<p class="hint" style="margin-top:6px">{{ __('For example: :list.', ['list' => implode(', ', array_slice($home['examples'], 0, 3))]) }}</p>@endif
        <p style="margin:10px 0 0"><b>{{ __('Try this:') }}</b> {{ $home['tip'] }}</p>
        @if (! empty($home['words']))<p class="hint" style="margin-top:8px">{{ __('Words to practise together: :list.', ['list' => implode(', ', $home['words'])]) }}</p>@endif
        <p class="hint" style="margin-top:8px">{{ __('Curriculum link:') }} {{ $home['code'] }}, {{ \Illuminate\Support\Str::lower(rtrim($home['codeText'], '.')) }}.</p>
      @else
        <p class="hint">{{ __('Nothing specific to practise yet. Once :name has a few readings, any pattern shows up here with one thing to try.', ['name' => $selectedLearner->first_name]) }}</p>
      @endif
    </div>
  </div>

  <div class="two" style="margin-top:16px">
    <div class="card">@include('parent._goal-card', ['learner' => $selectedLearner])</div>
    <div class="card">@include('parent._badges-card')</div>
  </div>

  <div class="section-head"><h2>{{ __('Accuracy trend') }}</h2></div>
  <div class="card chart-wrap">
    @if ($n === 0)
      <p class="hint" style="margin:0">{{ __('No reading sessions yet. Once :name reads something, the trend will appear here.', ['name' => $selectedLearner->first_name]) }}</p>
    @else
      <svg viewBox="0 0 {{ $cW }} {{ $cH }}" role="img" aria-label="{{ __('Accuracy for each reading') }}">
        @foreach ([0, 25, 50, 75, 100] as $tick)
          <line x1="{{ $cL }}" x2="{{ $cW - $cR }}" y1="{{ $cy($tick) }}" y2="{{ $cy($tick) }}" stroke="#e6eef6" stroke-width="1.5"/>
          <text x="{{ $cL - 8 }}" y="{{ $cy($tick) + 4 }}" text-anchor="end">{{ $tick }}</text>
        @endforeach
        @if ($n > 1)
          <polygon points="{{ $cx(0) }},{{ $cy(0) }} @foreach ($chartAccuracies as $i => $v){{ $cx($i) }},{{ $cy($v) }} @endforeach{{ $cx($n - 1) }},{{ $cy(0) }}" fill="#1f9e83" fill-opacity=".10"/>
          <polyline points="@foreach ($chartAccuracies as $i => $v){{ $cx($i) }},{{ $cy($v) }} @endforeach" fill="none" stroke="#1f9e83" stroke-width="3.5" stroke-linejoin="round" stroke-linecap="round"/>
        @endif
        @foreach ($chartAccuracies as $i => $v)
          <circle cx="{{ $cx($i) }}" cy="{{ $cy($v) }}" r="{{ $i === $n - 1 ? 6 : 4 }}" fill="#fff" stroke="#1f9e83" stroke-width="3"/>
          @if ($i % 2 === 0 || $i === $n - 1)<text x="{{ $cx($i) }}" y="{{ $cH - 12 }}" text-anchor="middle">#{{ $i + 1 }}</text>@endif
        @endforeach
        <text x="{{ $cx($n - 1) }}" y="{{ $cy($chartAccuracies->last()) - 14 }}" text-anchor="middle" style="font-weight:700;fill:#137a63;font-size:13px">{{ $chartAccuracies->last() }}%</text>
      </svg>
    @endif
  </div>

  <div class="section-head"><h2>{{ __('Session history') }}</h2></div>
  @if ($learnerStats['history']->isEmpty())
    <div class="card hint">{{ __('No reading sessions yet for :name.', ['name' => $selectedLearner->first_name]) }}</div>
  @else
    <div class="list">
      @foreach ($learnerStats['history'] as $session)
        <div class="item">
          <div class="item-body">
            <div class="item-title">{{ $session->activity->title ?? __('Reading activity') }} <span class="tag {{ $session->initiated_by === 'Parent' ? 'parent' : '' }}">{{ __($session->initiated_by) }}</span></div>
            <div class="item-sub">{{ \App\Support\LearnerClock::local($session->timestamp)->format('M j, g:i A') }}@if ($moveText = \App\Support\ParentInsights::stepMoveText($session->rung_before, $session->rung_after)) &middot; {{ ucfirst($moveText) }}@endif</div>
          </div>
          <span class="pill {{ $session->accuracy_percent >= 80 ? 'ok' : 'amber' }}" style="font-size:20px;padding:7px 14px 6px">{{ round($session->accuracy_percent) }}%</span>
        </div>
      @endforeach
    </div>
  @endif
@endif
@endsection

{{--
  Practice words: the words and sentences the Practice Games use for this teacher's class (the panel's advice: practice material is not
  fixed in the program). Three tabs. Words and Sentences: the starter set every class begins with (press one to hide it for your class,
  press again to bring it back) and the teacher's own, added in a window. Topics: the topic list the Admin keeps, with who it was chosen with.
  Every rule is App\Services\PracticeMaterial; this page only shows it. A Pending Teacher can look but not change (teacher.active).
--}}
@extends('layouts.teacher-shell')

@section('title', 'Practice words | TaraBasa AI')

@php
    use App\Support\PracticeRules;

    $isActive = $teacher->status === 'Active';
    $limits = $view['limits'];
    $mineWords = collect($view['words'])->flatten(1)->where('mine', true)->values();
    $mineSentences = collect($view['sentences'])->flatten(1)->where('mine', true)->values();
    $hiddenWords = collect($view['words'])->flatten(1)->where('hidden', true)->count();
    $hiddenSentences = collect($view['sentences'])->flatten(1)->where('hidden', true)->count();
    $openDialog = $errors->has('word') ? 'wordDlg' : ($errors->has('sentence') ? 'sentenceDlg' : null);
@endphp

@push('head')
<style>
  .pr-lead{ margin:0 0 16px; color:var(--muted); max-width:70ch; }
  .pr-grid{ display:grid; grid-template-columns:repeat(auto-fit,minmax(min(100%,320px),1fr)); gap:16px; margin-top:16px; }
  .pr-card h2{ font-size:24px; }
  .pr-card .pr-sub{ margin:2px 0 12px; color:var(--muted); font-size:14px; }
  .pr-tags{ display:flex; flex-wrap:wrap; gap:8px; margin:0; padding:0; list-style:none; }
  .pr-tags form{ margin:0; }
  .pr-tag{ display:inline-flex; align-items:center; gap:6px; min-height:40px; padding:6px 14px; border-radius:999px; border:2px solid var(--line); background:#fff; color:var(--ink); font:600 18px/1 var(--font-game); cursor:pointer; }
  .pr-tag:hover{ border-color:var(--blue-line); }
  .pr-tag.is-off{ background:var(--bg); color:var(--muted); text-decoration:line-through; border-style:dashed; }
  .pr-tag[disabled]{ cursor:not-allowed; opacity:.7; }
  .pr-rows{ display:flex; flex-direction:column; gap:10px; margin:0; padding:0; list-style:none; }
  .pr-row{ display:grid; grid-template-columns:minmax(0,1fr) auto auto; gap:8px 12px; align-items:center; padding:10px 14px; border:2px solid var(--line); border-radius:16px; background:#fff; }
  .pr-row b{ font:700 21px/1.2 var(--font-game); overflow-wrap:anywhere; }
  .pr-row .pr-meta{ display:flex; flex-wrap:wrap; gap:6px; align-items:center; margin-top:4px; }
  .pr-row form{ margin:0; }
  .pr-row select{ min-height:44px; padding:6px 34px 6px 12px; font-size:15px; width:auto; max-width:180px; }
  .pr-topicwords{ display:flex; flex-wrap:wrap; gap:6px; margin:10px 0 0; padding:0; list-style:none; }
  .pr-topicwords li{ padding:4px 12px; border-radius:999px; background:var(--blue-bg); color:var(--blue-ink); font:600 16px/1.2 var(--font-game); }
  .pr-note{ margin:14px 0 0; padding:12px 16px; border-radius:16px; background:var(--amber-bg); color:var(--amber); font-size:14.5px; }
  .pr-count{ color:var(--muted); font-size:14px; }
  .pr-form-row{ display:grid; gap:14px; }
  @media (max-width:560px){
    .pr-row{ grid-template-columns:minmax(0,1fr) auto; }
    .pr-row .pr-topic{ grid-column:1 / -1; }
    .pr-row select{ max-width:none; width:100%; }
  }
</style>
@endpush

@section('content')
<div class="head">
  <div>
    <h1>Practice words</h1>
    <p class="sub" style="margin:0">What Balloon Pop, Word Train and Sentence Stars use for your class.</p>
  </div>
  <div class="head-actions">
    <div class="chips" role="group" aria-label="Tab">
      <a class="chip plain" href="{{ route('teacher.practice.index', ['tab' => 'words']) }}" aria-pressed="{{ $tab === 'words' ? 'true' : 'false' }}">Words</a>
      <a class="chip plain" href="{{ route('teacher.practice.index', ['tab' => 'sentences']) }}" aria-pressed="{{ $tab === 'sentences' ? 'true' : 'false' }}">Sentences</a>
      <a class="chip plain" href="{{ route('teacher.practice.index', ['tab' => 'topics']) }}" aria-pressed="{{ $tab === 'topics' ? 'true' : 'false' }}">Topics</a>
    </div>
  </div>
</div>

@if (! $isActive)
  <div class="alert amber">
    <span class="alert-ico">@include('learner._badge-icon', ['icon' => 'lock-simple', 'class' => 'ico'])</span>
    <div><b>Changing the lists is locked</b><span class="d">It needs an Active account. You can look at everything.</span></div>
  </div>
@endif

{{-- ------------------------------------------------------------------ Words --}}
@if ($tab === 'words')
  <p class="pr-lead">A game picks the words a child missed first, then your own words, then words of the topics the child likes, then the starter words. Press a starter word to hide it for your class.</p>

  <div class="card pr-card">
    <div class="head" style="margin-bottom:10px">
      <div>
        <h2>Your own words</h2>
        <p class="pr-sub" style="margin:0">Only your class uses these. <span class="pr-count">{{ $view['counts']['words'] }} of {{ $limits['word'] }} used.</span></p>
      </div>
      <button type="button" class="btn small blue" data-open="wordDlg" @disabled(! $isActive)>
        @include('learner._badge-icon', ['icon' => 'plus', 'class' => 'ico']) Add a word
      </button>
    </div>
    @if ($mineWords->isEmpty())
      <p class="note" style="margin:0">You have not added a word yet. Add the words your class needs, for example the names of things in your school or town.</p>
    @else
      <ul class="pr-rows">
        @foreach ($mineWords as $w)
          <li class="pr-row">
            <div>
              <b>{{ $w['text'] }}</b>
              <div class="pr-meta"><span class="pill">Level {{ $w['level'] }}</span><span class="pr-count">{{ PracticeRules::wordLevelLabel($w['level']) }}</span></div>
            </div>
            <form method="POST" action="{{ route('teacher.practice.items.topic', $w['id']) }}" class="pr-topic">
              @csrf
              <label class="sr" for="topic{{ $w['id'] }}">Topic of {{ $w['text'] }}</label>
              <select id="topic{{ $w['id'] }}" name="topic" onchange="this.form.submit()" @disabled(! $isActive)>
                <option value="">No topic</option>
                @foreach ($topicOptions as $key => $name)
                  <option value="{{ $key }}" @selected($w['topic'] === $key)>{{ $name }}</option>
                @endforeach
              </select>
            </form>
            <form method="POST" action="{{ route('teacher.practice.items.destroy', $w['id']) }}">
              @csrf @method('DELETE')
              <button type="submit" class="btn small ghost danger" @disabled(! $isActive) aria-label="Remove {{ $w['text'] }}">Remove</button>
            </form>
          </li>
        @endforeach
      </ul>
    @endif
  </div>

  <div class="pr-grid">
    @foreach ([1, 2, 3] as $level)
      @php $starter = collect($view['words'][$level])->where('mine', false); @endphp
      <div class="card pr-card">
        <h2>Level {{ $level }}</h2>
        <p class="pr-sub">{{ PracticeRules::wordLevelLabel($level) }}. {{ $starter->where('hidden', false)->count() }} of {{ $starter->count() }} starter words in use.</p>
        <ul class="pr-tags">
          @foreach ($starter as $w)
            <li>
              <form method="POST" action="{{ route($w['hidden'] ? 'teacher.practice.items.unhide' : 'teacher.practice.items.hide', $w['id']) }}">
                @csrf
                <button type="submit" class="pr-tag {{ $w['hidden'] ? 'is-off' : '' }}" @disabled(! $isActive)
                        aria-label="{{ $w['hidden'] ? 'Bring back '.$w['text'] : 'Hide '.$w['text'].' for your class' }}">{{ $w['text'] }}</button>
              </form>
            </li>
          @endforeach
        </ul>
      </div>
    @endforeach
  </div>
  @if ($hiddenWords > 0)
    <p class="pr-note">You hid {{ $hiddenWords }} starter {{ $hiddenWords === 1 ? 'word' : 'words' }} for your class. Press a crossed out word to bring it back.</p>
  @endif
@endif

{{-- ------------------------------------------------------------------ Sentences --}}
@if ($tab === 'sentences')
  <p class="pr-lead">Sentence Stars shows three sentences a round, from the child's own missed words first, then your sentences, then the starter ones. A child reads each sentence out loud.</p>

  <div class="card pr-card">
    <div class="head" style="margin-bottom:10px">
      <div>
        <h2>Your own sentences</h2>
        <p class="pr-sub" style="margin:0">Only your class uses these. <span class="pr-count">{{ $view['counts']['sentences'] }} of {{ $limits['sentence'] }} used.</span></p>
      </div>
      <button type="button" class="btn small blue" data-open="sentenceDlg" @disabled(! $isActive)>
        @include('learner._badge-icon', ['icon' => 'plus', 'class' => 'ico']) Add a sentence
      </button>
    </div>
    @if ($mineSentences->isEmpty())
      <p class="note" style="margin:0">You have not added a sentence yet.</p>
    @else
      <ul class="pr-rows">
        @foreach ($mineSentences as $s)
          <li class="pr-row" style="grid-template-columns:minmax(0,1fr) auto">
            <div>
              <b>{{ $s['text'] }}</b>
              <div class="pr-meta"><span class="pill">Level {{ $s['level'] }}</span><span class="pr-count">{{ PracticeRules::sentenceLevelLabel($s['level']) }}</span></div>
            </div>
            <form method="POST" action="{{ route('teacher.practice.items.destroy', $s['id']) }}">
              @csrf @method('DELETE')
              <button type="submit" class="btn small ghost danger" @disabled(! $isActive) aria-label="Remove this sentence">Remove</button>
            </form>
          </li>
        @endforeach
      </ul>
    @endif
  </div>

  <div class="pr-grid">
    @foreach ([1, 2, 3] as $level)
      @php $starter = collect($view['sentences'][$level])->where('mine', false); @endphp
      <div class="card pr-card">
        <h2>Level {{ $level }}</h2>
        <p class="pr-sub">{{ PracticeRules::sentenceLevelLabel($level) }}. {{ $starter->where('hidden', false)->count() }} of {{ $starter->count() }} starter sentences in use.</p>
        <ul class="pr-rows">
          @foreach ($starter as $s)
            <li class="pr-row" style="grid-template-columns:minmax(0,1fr) auto; padding:8px 12px">
              <span @if ($s['hidden']) style="color:var(--soft);text-decoration:line-through" @endif>{{ $s['text'] }}</span>
              <form method="POST" action="{{ route($s['hidden'] ? 'teacher.practice.items.unhide' : 'teacher.practice.items.hide', $s['id']) }}">
                @csrf
                <button type="submit" class="btn small ghost" @disabled(! $isActive)>{{ $s['hidden'] ? 'Bring back' : 'Hide' }}</button>
              </form>
            </li>
          @endforeach
        </ul>
      </div>
    @endforeach
  </div>
  @if ($hiddenSentences > 0)
    <p class="pr-note">You hid {{ $hiddenSentences }} starter {{ $hiddenSentences === 1 ? 'sentence' : 'sentences' }} for your class.</p>
  @endif
@endif

{{-- ------------------------------------------------------------------ Topics --}}
@if ($tab === 'topics')
  <p class="pr-lead">A parent ticks the topics their child likes, and the games then use the words of those topics. The topic list is kept by the Admin, who writes down which reading expert each topic was chosen with. You can put your own words into any topic on the Words tab.</p>

  <div class="pr-grid">
    @foreach ($view['topics'] as $t)
      <div class="card pr-card">
        <div style="display:flex;gap:10px;align-items:flex-start;justify-content:space-between;flex-wrap:wrap">
          <h2>{{ $t['name'] }}</h2>
          <span class="pill {{ $t['status'] === 'confirmed' ? 'ok' : 'amber' }}">{{ $t['badge'] }}</span>
        </div>
        <p class="pr-sub">{{ $t['explain'] }}</p>
        @if (count($t['words']) === 0)
          <p class="note" style="margin:0">No words in this topic yet.</p>
        @else
          <ul class="pr-topicwords">
            @foreach ($t['words'] as $w)<li>{{ $w['text'] }}</li>@endforeach
          </ul>
        @endif
      </div>
    @endforeach
  </div>
  @if (collect($view['topics'])->contains(fn ($t) => $t['status'] !== 'confirmed'))
    <p class="pr-note">Some topics are still the team's draft. They are not yet chosen with a reading expert or teacher, so please treat them as a starting point.</p>
  @endif
@endif
@endsection

@push('dialogs')
  <dialog id="wordDlg" class="win" aria-label="Add a word" @if ($openDialog === 'wordDlg') data-autoopen @endif>
    <div class="win-in narrow">
      <header class="win-head">
        <div class="win-titles"><h2>Add a word</h2><p class="win-meta">One word at a time. {{ PracticeRules::wordLevelLabel(1) }} is Level 1.</p></div>
        <button type="button" class="x" data-close aria-label="Close">@include('learner._badge-icon', ['icon' => 'x', 'class' => 'ico'])</button>
      </header>
      <form method="POST" action="{{ route('teacher.practice.words.store') }}" style="display:contents" data-busy="Saving">
        @csrf
        <input type="hidden" name="form" value="word">
        <div class="win-body pr-form-row">
          <div class="field" style="margin:0">
            <label for="prWord">Word</label>
            <input type="text" id="prWord" name="word" value="{{ old('word') }}" maxlength="40" autocomplete="off" autocapitalize="none" spellcheck="false" required @class(['error' => $errors->has('word')])>
            @error('word')<span class="field-error">{{ $message }}</span>@enderror
            <span class="fhint">Letters only. Use a capital letter only for a name, and a name is better left out.</span>
          </div>
          <div class="field" style="margin:0">
            <label for="prTopic">Topic <span class="opt">optional</span></label>
            <select id="prTopic" name="topic">
              <option value="">No topic</option>
              @foreach ($topicOptions as $key => $name)
                <option value="{{ $key }}" @selected(old('topic') === $key)>{{ $name }}</option>
              @endforeach
            </select>
            @error('topic')<span class="field-error">{{ $message }}</span>@enderror
          </div>
        </div>
        <footer class="win-foot">
          <button type="submit" class="btn small blue">Add word</button>
          <button type="button" class="btn ghost small" data-close>Cancel</button>
        </footer>
      </form>
    </div>
  </dialog>

  <dialog id="sentenceDlg" class="win" aria-label="Add a sentence" @if ($openDialog === 'sentenceDlg') data-autoopen @endif>
    <div class="win-in narrow">
      <header class="win-head">
        <div class="win-titles"><h2>Add a sentence</h2><p class="win-meta">{{ PracticeRules::sentenceLevelLabel(1) }} is Level 1. {{ PracticeRules::sentenceLevelLabel(3) }} is Level 3.</p></div>
        <button type="button" class="x" data-close aria-label="Close">@include('learner._badge-icon', ['icon' => 'x', 'class' => 'ico'])</button>
      </header>
      <form method="POST" action="{{ route('teacher.practice.sentences.store') }}" style="display:contents" data-busy="Saving">
        @csrf
        <input type="hidden" name="form" value="sentence">
        <div class="win-body">
          <div class="field" style="margin:0">
            <label for="prSentence">Sentence</label>
            <input type="text" id="prSentence" name="sentence" value="{{ old('sentence') }}" maxlength="200" autocomplete="off" required @class(['error' => $errors->has('sentence')])>
            @error('sentence')<span class="field-error">{{ $message }}</span>@enderror
            <span class="fhint">One sentence, in words a child already knows. No numbers. A full stop is added for you.</span>
          </div>
        </div>
        <footer class="win-foot">
          <button type="submit" class="btn small blue">Add sentence</button>
          <button type="button" class="btn ghost small" data-close>Cancel</button>
        </footer>
      </form>
    </div>
  </dialog>
@endpush

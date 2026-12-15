{{--
  Admin: Practice. The panel's advice was that practice material is not fixed in the program and that topics are chosen with an expert.
  Topics: the list a parent ticks and a teacher uses, each with a record of the expert it was chosen with (name, role, date). Words and
  Sentences: the starter set every class begins with. A teacher's own items are not shown here (they belong to that teacher's class);
  only how many there are. Every change is written to the Activity log, because it reaches every child. Website only.
--}}
@extends('layouts.admin-shell')

@section('title', 'Practice | Admin | TaraBasa AI')

@php
    use App\Support\PracticeRules;

    $tab = in_array(request('tab'), ['topics', 'words', 'sentences'], true) ? request('tab') : 'topics';
    $openDialog = match (true) {
        $errors->has('topic') && ! $errors->has('item') && old('form') === 'topic' => 'topicDlg',
        $errors->has('text_word') => 'starterWordDlg',
        $errors->has('text_sentence') => 'starterSentenceDlg',
        $errors->hasAny(['chosen_by', 'chosen_role', 'chosen_on']) => 'expertDlg'.old('_topic'),
        default => null,
    };
    $draftCount = $topics->where('status', '!=', 'confirmed')->count();
@endphp

@push('head')
<style>
  .ap-lead{ margin:0 0 16px; color:var(--muted); max-width:72ch; }
  .ap-grid{ display:grid; grid-template-columns:repeat(auto-fit,minmax(min(100%,300px),1fr)); gap:16px; }
  .ap-card h2{ font-size:24px; }
  .ap-card .ap-sub{ margin:2px 0 12px; color:var(--muted); font-size:14px; }
  .ap-status{ display:flex; gap:10px; align-items:flex-start; justify-content:space-between; flex-wrap:wrap; }
  .ap-rows{ display:flex; flex-direction:column; gap:8px; margin:0; padding:0; list-style:none; }
  .ap-row{ display:grid; grid-template-columns:minmax(0,1fr) auto auto; gap:8px 10px; align-items:center; padding:6px 10px; border:2px solid var(--line); border-radius:14px; background:#fff; }
  .ap-row b{ font:700 19px/1.2 var(--font-game); overflow-wrap:anywhere; }
  .ap-row.is-sentence{ grid-template-columns:minmax(0,1fr) auto; }
  .ap-row form{ margin:0; }
  .ap-row select{ min-height:40px; padding:4px 32px 4px 10px; font-size:14px; width:auto; max-width:150px; }
  .ap-mini{ padding:6px 12px 5px; font-size:15px; }
  .ap-words{ display:flex; flex-wrap:wrap; gap:6px; margin:10px 0 0; padding:0; list-style:none; }
  .ap-words li{ padding:3px 11px; border-radius:999px; background:var(--blue-bg); color:var(--blue-ink); font:600 15px/1.2 var(--font-game); }
  .ap-note{ margin:14px 0 0; padding:12px 16px; border-radius:16px; background:var(--amber-bg); color:var(--amber); font-size:14.5px; }
  .ap-form{ display:grid; gap:14px; }
  .ap-two{ display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:14px; }
  @media (max-width:560px){ .ap-two{ grid-template-columns:minmax(0,1fr); } .ap-row{ grid-template-columns:minmax(0,1fr) auto; } .ap-row select{ grid-column:1 / -1; max-width:none; width:100%; } }
</style>
@endpush

@section('content')
<div class="head">
  <div>
    <h1>Practice</h1>
    <p class="sub" style="margin:0">The topics, words and sentences the Practice Games begin with.</p>
  </div>
  <div class="head-actions">
    <div class="chips" role="group" aria-label="Tab">
      <a class="chip plain" href="{{ route('admin.practice', ['tab' => 'topics']) }}" aria-pressed="{{ $tab === 'topics' ? 'true' : 'false' }}">Topics @if ($draftCount > 0)<span class="n">{{ $draftCount }}</span>@endif</a>
      <a class="chip plain" href="{{ route('admin.practice', ['tab' => 'words']) }}" aria-pressed="{{ $tab === 'words' ? 'true' : 'false' }}">Words</a>
      <a class="chip plain" href="{{ route('admin.practice', ['tab' => 'sentences']) }}" aria-pressed="{{ $tab === 'sentences' ? 'true' : 'false' }}">Sentences</a>
    </div>
  </div>
</div>

{{-- ------------------------------------------------------------------ Topics --}}
@if ($tab === 'topics')
  <p class="ap-lead">The panel asked that topics are chosen with an expert. Each topic below says who it was chosen with. Until you write the expert down, it stays the team's draft or waiting, and teachers can see that.</p>
  <div class="head" style="margin-bottom:12px">
    <span class="note">{{ $topics->count() }} topics. {{ $topics->where('status', 'confirmed')->count() }} confirmed.</span>
    <button type="button" class="btn small blue" data-open="topicDlg">@include('learner._badge-icon', ['icon' => 'plus', 'class' => 'ico']) Add a topic</button>
  </div>

  <div class="ap-grid">
    @foreach ($topics as $t)
      <div class="card ap-card">
        <div class="ap-status">
          <h2>{{ $t->name }}</h2>
          <span class="pill {{ $t->status === 'confirmed' ? 'ok' : 'amber' }}">{{ $t->badge() }}</span>
        </div>
        <p class="ap-sub">{{ $t->explain() }}</p>
        <p class="note" style="margin:0 0 10px">{{ $topicWordCounts[$t->key] ?? 0 }} {{ ($topicWordCounts[$t->key] ?? 0) === 1 ? 'word' : 'words' }} in this topic.</p>
        <button type="button" class="btn small ghost" data-open="expertDlg{{ $t->id }}">{{ $t->status === 'confirmed' ? 'Change the expert' : 'Record the expert' }}</button>
      </div>
    @endforeach
  </div>
  @if ($draftCount > 0)
    <p class="ap-note">{{ $draftCount }} {{ $draftCount === 1 ? 'topic is' : 'topics are' }} not confirmed with an expert yet. Choosing with a reading teacher or specialist is something only a person can do. Write it down here once it is done.</p>
  @endif
@endif

{{-- ------------------------------------------------------------------ Words --}}
@if ($tab === 'words')
  <p class="ap-lead">The starter words every class begins with. A teacher can add their own words and hide a starter word for their own class, but only you change this list for everyone. A word goes to a level by its length. {{ $ownCounts['words'] }} {{ $ownCounts['words'] === 1 ? 'word has' : 'words have' }} been added by teachers.</p>
  <div class="head" style="margin-bottom:12px">
    <span class="note">{{ $words->flatten()->count() }} starter words.</span>
    <button type="button" class="btn small blue" data-open="starterWordDlg">@include('learner._badge-icon', ['icon' => 'plus', 'class' => 'ico']) Add a starter word</button>
  </div>
  <div class="ap-grid">
    @foreach ([1, 2, 3] as $level)
      <div class="card ap-card">
        <h2>Level {{ $level }}</h2>
        <p class="ap-sub">{{ PracticeRules::wordLevelLabel($level) }}. {{ ($words[$level] ?? collect())->count() }} words.</p>
        <ul class="ap-rows">
          @foreach ($words[$level] ?? [] as $w)
            <li class="ap-row">
              <b>{{ $w->text }}</b>
              <form method="POST" action="{{ route('admin.practice.starter.topic', $w->id) }}">
                @csrf
                <label class="sr" for="st{{ $w->id }}">Topic of {{ $w->text }}</label>
                <select id="st{{ $w->id }}" name="topic" onchange="this.form.submit()">
                  <option value="">No topic</option>
                  @foreach ($topicOptions as $key => $name)
                    <option value="{{ $key }}" @selected($w->topic_key === $key)>{{ $name }}</option>
                  @endforeach
                </select>
              </form>
              <form method="POST" action="{{ route('admin.practice.starter.destroy', $w->id) }}">
                @csrf @method('DELETE')
                <button type="submit" class="btn ghost danger ap-mini" aria-label="Remove {{ $w->text }}">Remove</button>
              </form>
            </li>
          @endforeach
        </ul>
      </div>
    @endforeach
  </div>
  <p class="ap-note">The topic of each word below is a sample the team picked. It is not yet checked by a reading expert.</p>
@endif

{{-- ------------------------------------------------------------------ Sentences --}}
@if ($tab === 'sentences')
  <p class="ap-lead">The starter sentences for Sentence Stars. A sentence goes to a level by how many words it has. {{ $ownCounts['sentences'] }} {{ $ownCounts['sentences'] === 1 ? 'sentence has' : 'sentences have' }} been added by teachers.</p>
  <div class="head" style="margin-bottom:12px">
    <span class="note">{{ $sentences->flatten()->count() }} starter sentences.</span>
    <button type="button" class="btn small blue" data-open="starterSentenceDlg">@include('learner._badge-icon', ['icon' => 'plus', 'class' => 'ico']) Add a starter sentence</button>
  </div>
  <div class="ap-grid">
    @foreach ([1, 2, 3] as $level)
      <div class="card ap-card">
        <h2>Level {{ $level }}</h2>
        <p class="ap-sub">{{ PracticeRules::sentenceLevelLabel($level) }}. {{ ($sentences[$level] ?? collect())->count() }} sentences.</p>
        <ul class="ap-rows">
          @foreach ($sentences[$level] ?? [] as $s)
            <li class="ap-row is-sentence">
              <span>{{ $s->text }}</span>
              <form method="POST" action="{{ route('admin.practice.starter.destroy', $s->id) }}">
                @csrf @method('DELETE')
                <button type="submit" class="btn ghost danger ap-mini" aria-label="Remove this sentence">Remove</button>
              </form>
            </li>
          @endforeach
        </ul>
      </div>
    @endforeach
  </div>
@endif
@endsection

@push('dialogs')
  <dialog id="topicDlg" class="win" aria-label="Add a topic" @if ($openDialog === 'topicDlg') data-autoopen @endif>
    <div class="win-in narrow">
      <header class="win-head">
        <div class="win-titles"><h2>Add a topic</h2><p class="win-meta">It starts as waiting for an expert.</p></div>
        <button type="button" class="x" data-close aria-label="Close">@include('learner._badge-icon', ['icon' => 'x', 'class' => 'ico'])</button>
      </header>
      <form method="POST" action="{{ route('admin.practice.topics.store') }}" style="display:contents">
        @csrf
        <input type="hidden" name="form" value="topic">
        <div class="win-body">
          <div class="field" style="margin:0">
            <label for="apTopic">Topic name</label>
            <input type="text" id="apTopic" name="topic" value="{{ old('topic') }}" maxlength="80" autocomplete="off" required>
            @error('topic')<span class="field-error">{{ $message }}</span>@enderror
            <span class="fhint">Letters only, for example Weather. Parents will see this name when they tick what their child likes.</span>
          </div>
        </div>
        <footer class="win-foot">
          <button type="submit" class="btn small blue">Add topic</button>
          <button type="button" class="btn ghost small" data-close>Cancel</button>
        </footer>
      </form>
    </div>
  </dialog>

  @foreach ($topics as $t)
    <dialog id="expertDlg{{ $t->id }}" class="win" aria-label="Record the expert for {{ $t->name }}" @if ($openDialog === 'expertDlg'.$t->id) data-autoopen @endif>
      <div class="win-in narrow">
        <header class="win-head">
          <div class="win-titles"><h2>{{ $t->name }}</h2><p class="win-meta">Who was this topic chosen with?</p></div>
          <button type="button" class="x" data-close aria-label="Close">@include('learner._badge-icon', ['icon' => 'x', 'class' => 'ico'])</button>
        </header>
        <form method="POST" action="{{ route('admin.practice.topics.expert', $t->id) }}" style="display:contents">
          @csrf
          <input type="hidden" name="form" value="expert">
          <input type="hidden" name="_topic" value="{{ $t->id }}">
          <div class="win-body ap-form">
            <div class="field" style="margin:0">
              <label for="exName{{ $t->id }}">Expert's name</label>
              <input type="text" id="exName{{ $t->id }}" name="chosen_by" value="{{ old('_topic') == $t->id ? old('chosen_by') : $t->chosen_by }}" maxlength="80" autocomplete="off" required>
              @if (old('_topic') == $t->id) @error('chosen_by')<span class="field-error">{{ $message }}</span>@enderror @endif
            </div>
            <div class="ap-two">
              <div class="field" style="margin:0">
                <label for="exRole{{ $t->id }}">Role</label>
                <select id="exRole{{ $t->id }}" name="chosen_role" required>
                  <option value="">Pick one</option>
                  @foreach ($roles as $role)
                    <option value="{{ $role }}" @selected((old('_topic') == $t->id ? old('chosen_role') : $t->chosen_role) === $role)>{{ $role }}</option>
                  @endforeach
                </select>
                @if (old('_topic') == $t->id) @error('chosen_role')<span class="field-error">{{ $message }}</span>@enderror @endif
              </div>
              <div class="field" style="margin:0">
                <label for="exDate{{ $t->id }}">Date asked</label>
                <input type="date" id="exDate{{ $t->id }}" name="chosen_on" max="{{ now('Asia/Manila')->toDateString() }}" value="{{ old('_topic') == $t->id ? old('chosen_on') : optional($t->chosen_on)->toDateString() }}" required>
                @if (old('_topic') == $t->id) @error('chosen_on')<span class="field-error">{{ $message }}</span>@enderror @endif
              </div>
            </div>
            <span class="fhint">This is a record that you really asked them. It does not check the expert's name.</span>
          </div>
          <footer class="win-foot">
            <button type="submit" class="btn small green">Save the record</button>
            <button type="button" class="btn ghost small" data-close>Cancel</button>
          </footer>
        </form>
      </div>
    </dialog>
  @endforeach

  <dialog id="starterWordDlg" class="win" aria-label="Add a starter word" @if ($openDialog === 'starterWordDlg') data-autoopen @endif>
    <div class="win-in narrow">
      <header class="win-head">
        <div class="win-titles"><h2>Add a starter word</h2><p class="win-meta">Every class gets it, unless a teacher hides it.</p></div>
        <button type="button" class="x" data-close aria-label="Close">@include('learner._badge-icon', ['icon' => 'x', 'class' => 'ico'])</button>
      </header>
      <form method="POST" action="{{ route('admin.practice.starter.store', 'word') }}" style="display:contents">
        @csrf
        <input type="hidden" name="form" value="word">
        <div class="win-body ap-form">
          <div class="field" style="margin:0">
            <label for="apWord">Word</label>
            <input type="text" id="apWord" name="text" value="{{ old('text') }}" maxlength="40" autocomplete="off" autocapitalize="none" spellcheck="false" required>
            @error('text_word')<span class="field-error">{{ $message }}</span>@enderror
            @error('text')<span class="field-error">{{ $message }}</span>@enderror
            <span class="fhint">One word, letters only. Its level follows its length.</span>
          </div>
          <div class="field" style="margin:0">
            <label for="apWordTopic">Topic <span class="opt">optional</span></label>
            <select id="apWordTopic" name="topic">
              <option value="">No topic</option>
              @foreach ($topicOptions as $key => $name)
                <option value="{{ $key }}" @selected(old('topic') === $key)>{{ $name }}</option>
              @endforeach
            </select>
          </div>
        </div>
        <footer class="win-foot">
          <button type="submit" class="btn small blue">Add word</button>
          <button type="button" class="btn ghost small" data-close>Cancel</button>
        </footer>
      </form>
    </div>
  </dialog>

  <dialog id="starterSentenceDlg" class="win" aria-label="Add a starter sentence" @if ($openDialog === 'starterSentenceDlg') data-autoopen @endif>
    <div class="win-in narrow">
      <header class="win-head">
        <div class="win-titles"><h2>Add a starter sentence</h2><p class="win-meta">{{ PracticeRules::sentenceLevelLabel(1) }} is Level 1.</p></div>
        <button type="button" class="x" data-close aria-label="Close">@include('learner._badge-icon', ['icon' => 'x', 'class' => 'ico'])</button>
      </header>
      <form method="POST" action="{{ route('admin.practice.starter.store', 'sentence') }}" style="display:contents">
        @csrf
        <input type="hidden" name="form" value="sentence">
        <div class="win-body">
          <div class="field" style="margin:0">
            <label for="apSentence">Sentence</label>
            <input type="text" id="apSentence" name="text" value="{{ old('text') }}" maxlength="200" autocomplete="off" required>
            @error('text_sentence')<span class="field-error">{{ $message }}</span>@enderror
            @error('text')<span class="field-error">{{ $message }}</span>@enderror
            <span class="fhint">One sentence in words a child knows. No numbers. A full stop is added for you.</span>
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

{{--
  How a child's first reading check worked out the level: every number, with the formula it came from. The teacher reads it
  like Phil-IRI's rating sheet and summary (Forms 3 and 4, Phil-IRI Manual 2018 p. 7), the parent reads the same numbers in
  plainer words. The child never sees this (the child sees only their step).

  Expects: $check (App\Models\ReadingCheck), $learner, $audience ('teacher' or 'parent').
  The arithmetic is App\Support\PhilIri's; the lines come from config/diagnostic.php (`check`).
--}}
@php
  $teacher = ($audience ?? 'parent') === 'teacher';
  $name = $learner->first_name;
  $grade = max(1, min(3, (int) preg_replace('/\D/', '', (string) $check->grade_level)));
  $goOn = (float) config('diagnostic.check.go_on_at');
  $line = config('diagnostic.check');
  $bandWords = [
      'independent' => 'reads on their own',
      'instructional' => 'reads with some help',
      'frustration' => 'finds this hard for now',
      'non' => 'is still learning letters and words',
  ];
  $kindLabel = ['literal' => 'Literal', 'inferential' => 'Inferential', 'critical' => 'Critical'];
  $stories = $check->stories ?? [];
  $parts = collect($check->parts ?? [])->keyBy('part');
  $own = collect($stories)->firstWhere('grade', $grade);
  $rungLabel = \App\Support\ReadingLevel::RUNG_LABELS[$check->start_rung] ?? '';
  $stepName = \App\Support\ReadingLevel::stepNameForRung((int) $check->start_rung);
  $fmt = fn ($n) => rtrim(rtrim(number_format((float) $n, 1, '.', ''), '0'), '.');
@endphp
@once
<style>
  .cr{ display:grid; gap:14px; font-size:14.5px; line-height:1.5; color:inherit; }
  .cr-sum{ display:grid; gap:6px; padding:14px 16px; border-radius:16px; background:#eef6ff; border:1.5px solid #cfe3f7; }
  .cr-sum b{ font-size:16.5px; }
  .cr-sum .cr-band{ display:inline-block; padding:2px 10px; border-radius:99px; font-weight:700; font-size:13px; letter-spacing:.02em; }
  .cr-band.independent{ background:#e3f6ef; color:#126b56; } .cr-band.instructional{ background:#e6f0ff; color:#1b4f9c; }
  .cr-band.frustration{ background:#fff1dc; color:#8a4b06; } .cr-band.non{ background:#f4e9fb; color:#6a2f8a; }
  .cr h4{ margin:0 0 6px; font-size:12.5px; letter-spacing:.08em; text-transform:uppercase; color:#5b6f83; }
  .cr-parts{ display:grid; grid-template-columns:repeat(auto-fit, minmax(190px, 1fr)); gap:10px; }
  .cr-part{ padding:12px 14px; border-radius:14px; border:1.5px solid #dbe7f3; background:#fff; }
  .cr-part .cr-big{ font-size:20px; font-weight:700; font-variant-numeric:tabular-nums; }
  .cr-part .cr-small{ color:#5b6f83; font-size:13px; }
  .cr-tablewrap{ overflow-x:auto; border:1.5px solid #dbe7f3; border-radius:14px; background:#fff; }
  .cr table{ width:100%; border-collapse:collapse; font-variant-numeric:tabular-nums; min-width:640px; }
  .cr th, .cr td{ padding:9px 10px; text-align:left; border-bottom:1px solid #e8eef5; vertical-align:top; }
  .cr th{ font-size:12px; letter-spacing:.05em; text-transform:uppercase; color:#5b6f83; background:#f6f9fc; }
  .cr tr:last-child td{ border-bottom:0; }
  .cr td.own{ font-weight:700; }
  .cr-fx{ display:block; color:#5b6f83; font-size:12.5px; }
  .cr-story{ padding:12px 14px; border-radius:14px; border:1.5px solid #dbe7f3; background:#fff; display:grid; gap:4px; }
  .cr-story.own{ border-color:#9ccbf5; }
  .cr details{ border-radius:12px; }
  .cr summary{ cursor:pointer; font-weight:600; color:#0f5fae; min-height:32px; display:flex; align-items:center; }
  .cr-q{ margin:6px 0 0; padding:0; list-style:none; display:grid; gap:6px; }
  .cr-q li{ display:grid; grid-template-columns:auto 1fr; gap:4px 10px; padding:8px 10px; border-radius:10px; background:#f6f9fc; }
  .cr-q .cr-k{ font-size:12px; font-weight:700; color:#5b6f83; text-transform:uppercase; letter-spacing:.04em; }
  .cr-q .ok{ color:#126b56; font-weight:700; } .cr-q .no{ color:#a33; font-weight:700; }
  .cr-note{ color:#5b6f83; font-size:13px; }
</style>
@endonce

<div class="cr">
  <div class="cr-sum">
    @if ($check->band === 'non')
      <b>{{ $teacher ? 'Non-reader' : $name.' '.$bandWords['non'] }}.</b>
      <span>{{ $name }} did not reach the stories: {{ ! $parts->has('words') ? 'the letters part ended the check' : 'the words part ended the check' }}. {{ $teacher ? 'Phil-IRI gives a non-reader a listening test and no number (p. 6); this app has no listening test yet.' : '' }}</span>
    @elseif ($own)
      <b><span class="cr-band {{ $check->band }}">{{ \App\Support\PhilIri::label($check->band) }}</span> {{ $teacher ? 'on the Grade '.$grade.' story, '.$name."'s own grade." : $name.' '.$bandWords[$check->band].' at a Grade '.$grade.' level.' }}</b>
      <span>{{ $teacher ? 'Phil-IRI reports the level on the grade level passage (Manual p. 10 to 11).' : 'The level comes from the story of '.$name."'s own grade." }}</span>
    @else
      <b><span class="cr-band frustration">Frustration</span> {{ $teacher ? 'before the Grade '.$grade.' story.' : $name.' '.$bandWords['frustration'].'.' }}</b>
      <span>The check stopped on an easier story, so {{ $name }} did not read the Grade {{ $grade }} story. {{ $teacher ? 'A passage below grade level at Frustration means the grade level passage is at Frustration too.' : '' }}</span>
    @endif
    <span>{{ $teacher ? 'Practice starts on' : $name.' starts on' }} <b>{{ $stepName }}</b> ({{ strtolower($rungLabel) }}){{ $teacher ? ': the hardest story without Frustration, or short sentences when the Grade 1 story was Frustration.' : '.' }}</span>
  </div>

  <div>
    <h4>{{ $teacher ? 'Parts 1 and 2: letters and words (7 of 10 goes on)' : 'Letters and words' }}</h4>
    <div class="cr-parts">
      @foreach (['letters' => 'Letters', 'words' => 'Words'] as $key => $title)
        @php $p = $parts->get($key); @endphp
        <div class="cr-part">
          <div class="cr-small">{{ $title }}</div>
          @if ($p)
            <div class="cr-big">{{ $p['correct'] }} of {{ $p['total'] - ($p['notSure'] ?? 0) }}</div>
            <div class="cr-small">{{ $fmt($p['percent']) }}%{{ ($p['notSure'] ?? 0) > 0 ? ', '.$p['notSure'].' not heard clearly, left out' : '' }}. {{ $p['passed'] ? 'Went on.' : 'Under '.$fmt($goOn).'%, the check ended here.' }}</div>
          @else
            <div class="cr-big">Not reached</div>
          @endif
        </div>
      @endforeach
    </div>
  </div>

  @if ($stories)
    <div>
      <h4>{{ $teacher ? 'Part 3: stories (Phil-IRI Table 7 and Table 8)' : 'The stories' }}</h4>
      @if ($teacher)
        <div class="cr-tablewrap">
          <table>
            <thead><tr><th>Story</th><th>Miscues</th><th>Word reading</th><th>Questions</th><th>Comprehension</th><th>Level</th><th>Speed</th></tr></thead>
            <tbody>
              @foreach ($stories as $s)
                @php $isOwn = (int) $s['grade'] === $grade; @endphp
                <tr>
                  <td class="{{ $isOwn ? 'own' : '' }}">Grade {{ $s['grade'] }}: {{ $s['title'] }}<span class="cr-fx">{{ $s['counted'] }} words{{ ($s['notSure'] ?? 0) > 0 ? ' ('.$s['notSure'].' not heard clearly, left out)' : '' }}</span></td>
                  <td>{{ $s['miscues']['total'] }}<span class="cr-fx">read as another word {{ $s['miscues']['substitution'] }}, left out {{ $s['miscues']['omission'] }}, added {{ $s['miscues']['insertion'] }}</span></td>
                  <td>{{ $fmt($s['wordScore']) }}% {{ \App\Support\PhilIri::label($s['wordBand']) }}<span class="cr-fx">({{ $s['counted'] }} − {{ $s['miscues']['total'] }}) ÷ {{ $s['counted'] }} × 100</span></td>
                  @if ($s['questions'])
                    @php $byKind = collect($s['questions']['items'])->groupBy('kind'); @endphp
                    <td>{{ $s['questions']['correct'] }} of {{ $s['questions']['total'] }}<span class="cr-fx">@foreach (['literal', 'inferential', 'critical'] as $k)@if ($byKind->has($k)){{ $kindLabel[$k] }} {{ $byKind[$k]->where('correct', true)->count() }}/{{ $byKind[$k]->count() }}@if (! $loop->last), @endif @endif @endforeach</span></td>
                    <td>{{ $fmt($s['comprehension']) }}% {{ \App\Support\PhilIri::label($s['comprehensionBand']) }}<span class="cr-fx">{{ $s['questions']['correct'] }} ÷ {{ $s['questions']['total'] }} × 100</span></td>
                  @else
                    <td colspan="2">Not asked<span class="cr-fx">read on a phone app made before the questions; level from word reading only</span></td>
                  @endif
                  <td class="{{ $isOwn ? 'own' : '' }}">{{ \App\Support\PhilIri::label($s['profile']) }}<span class="cr-fx">the lower of the two</span></td>
                  <td>{{ $s['speed'] !== null ? $s['speed'].' words a minute' : 'Unknown' }}<span class="cr-fx">{{ $s['seconds'] !== null ? $s['words'].' × 60 ÷ '.$fmt($s['seconds']).' s' : '' }}</span></td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
        @foreach ($stories as $s)
          @if ($s['questions'])
            <details style="margin-top:8px">
              <summary>Grade {{ $s['grade'] }} story: each question</summary>
              <ul class="cr-q">
                @foreach ($s['questions']['items'] as $n => $q)
                  <li><span class="cr-k">{{ $kindLabel[$q['kind']] ?? $q['kind'] }}</span><span>{{ $n + 1 }}. {{ $q['question'] }}<br>Answered: {{ $q['picked'] ?? 'no answer' }} <span class="{{ $q['correct'] ? 'ok' : 'no' }}">{{ $q['correct'] ? 'right' : 'not right (the answer: '.$q['answer'].')' }}</span>{{ $q['lookedBack'] ? ', LB (looked back at the story)' : '' }}</span></li>
                @endforeach
              </ul>
            </details>
          @endif
        @endforeach
      @else
        <div style="display:grid; gap:8px">
          @foreach ($stories as $s)
            <div class="cr-story {{ (int) $s['grade'] === $grade ? 'own' : '' }}">
              <b>Grade {{ $s['grade'] }} story, {{ $s['title'] }}{{ (int) $s['grade'] === $grade ? ' ('.$name."'s grade)" : '' }}</b>
              <span>Read {{ max(0, $s['counted'] - $s['miscues']['total']) }} of {{ $s['counted'] }} words right: {{ $fmt($s['wordScore']) }}%.</span>
              @if ($s['questions'])
                <span>Answered {{ $s['questions']['correct'] }} of {{ $s['questions']['total'] }} questions: {{ $fmt($s['comprehension']) }}%.</span>
              @endif
              <span>Level for this story: <b>{{ \App\Support\PhilIri::label($s['profile']) }}</b> ({{ $bandWords[$s['profile']] }}).{{ $s['speed'] !== null ? ' Speed: '.$s['speed'].' words a minute.' : '' }}</span>
            </div>
          @endforeach
        </div>
      @endif
    </div>
  @endif

  <p class="cr-note">
    @if ($teacher)
      Word reading = (words − miscues) ÷ words × 100 (Phil-IRI Manual 2018, p. 19). Comprehension = correct ÷ questions × 100 (p. 20). Table 7 (p. 21): Independent {{ $line['word_reading']['independent'] }}% and up and {{ $line['comprehension']['independent'] }}% and up; Instructional {{ $line['word_reading']['instructional'] }}% and up and {{ $line['comprehension']['instructional'] }}% and up; below that, Frustration. Table 8: the lower of the two. A score between two ranges takes the lower one (ours). Self-corrections may be counted as miscues by the speech checker. This is not the Phil-IRI test: the stories and questions are the team's own and Phil-IRI is made for Grades 3 to 6. Checked {{ $check->finished_at?->timezone('Asia/Manila')->format('M j, Y g:i A') }}{{ $check->channel === 'phone' ? ', on the phone app' : '' }}.
    @else
      How the level is decided: each story gets the lower of two scores, the words read right and the questions answered right, using DepEd's Phil-IRI tables. The level shown is from the story of {{ $name }}'s grade. After this check, {{ $name }}'s level moves only through new readings. Checked {{ $check->finished_at?->timezone('Asia/Manila')->format('M j, Y') }}.
    @endif
  </p>
</div>

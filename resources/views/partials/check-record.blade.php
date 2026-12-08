{{--
  The teacher's record of how a child's first reading check worked out the level: every number, with the formula it came from,
  like Phil-IRI's rating sheet and summary (Forms 3 and 4, Phil-IRI Manual 2018 p. 7). A parent has their own window
  (parent/children/_why-step) and the child sees only their step.

  Expects: $check (App\Models\ReadingCheck) and $learner.
  The words and numbers come from App\Support\CheckRecord, which the phone app's teacher screen shows too.
--}}
@php
  $record = \App\Support\CheckRecord::forTeacher($check, $learner);
  $sum = $record['summary'];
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
    <b>@if ($sum['badge'])<span class="cr-band {{ $sum['badgeBand'] }}">{{ $sum['badge'] }}</span> @endif{{ $sum['title'] }}</b>
    <span>{{ $sum['text'] }}</span>
    <span>{{ $record['practice']['before'] }}<b>{{ $record['practice']['step'] }}</b>{{ $record['practice']['after'] }}</span>
  </div>

  <div>
    <h4>{{ $record['partsTitle'] }}</h4>
    <div class="cr-parts">
      @foreach ($record['parts'] as $p)
        <div class="cr-part">
          <div class="cr-small">{{ $p['title'] }}</div>
          <div class="cr-big">{{ $p['score'] }}</div>
          @if ($p['detail'])
            <div class="cr-small">{{ $p['detail'] }}</div>
          @endif
        </div>
      @endforeach
    </div>
  </div>

  @if ($record['stories'])
    <div>
      <h4>{{ $record['storiesTitle'] }}</h4>
        <div class="cr-tablewrap">
          <table>
            <thead><tr><th>Story</th><th>Miscues</th><th>Word reading</th><th>Questions</th><th>Comprehension</th><th>Level</th><th>Speed</th></tr></thead>
            <tbody>
              @foreach ($record['stories'] as $s)
                <tr>
                  <td class="{{ $s['own'] ? 'own' : '' }}">{{ $s['title'] }}<span class="cr-fx">{{ $s['words'] }}</span></td>
                  <td>{{ $s['miscues'] }}<span class="cr-fx">{{ $s['miscuesDetail'] }}</span></td>
                  <td>{{ $s['wordReading'] }}<span class="cr-fx">{{ $s['wordFormula'] }}</span></td>
                  @if ($s['questions'])
                    <td>{{ $s['questions'] }}<span class="cr-fx">{{ $s['kinds'] }}</span></td>
                    <td>{{ $s['comprehension'] }}<span class="cr-fx">{{ $s['comprehensionFormula'] }}</span></td>
                  @else
                    <td colspan="2">Not asked<span class="cr-fx">{{ $s['notAsked'] }}</span></td>
                  @endif
                  <td class="{{ $s['own'] ? 'own' : '' }}">{{ $s['level'] }}<span class="cr-fx">the lower of the two</span></td>
                  <td>{{ $s['speed'] }}<span class="cr-fx">{{ $s['speedFormula'] }}</span></td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
        @foreach ($record['stories'] as $s)
          @if ($s['answers'])
            <details style="margin-top:8px">
              <summary>Grade {{ $s['grade'] }} story: each question</summary>
              <ul class="cr-q">
                @foreach ($s['answers'] as $q)
                  <li><span class="cr-k">{{ $q['kind'] }}</span><span>{{ $q['question'] }}<br>{{ $q['answered'] }} <span class="{{ $q['correct'] ? 'ok' : 'no' }}">{{ $q['verdict'] }}</span>{{ $q['lookedBack'] }}</span></li>
                @endforeach
              </ul>
            </details>
          @endif
        @endforeach
    </div>
  @endif

  <p class="cr-note">
      {{ $record['note'] }}
  </p>
</div>

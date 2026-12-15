{{--
  The Generate window (approved 2026-12-05). The grade comes first and decides the skills: Grade 1 writes Foundational Reading
  only, Grade 2 adds Reading Fluency, Grade 3 adds Reading Comprehension (App\Support\SkillGrades, checked on the server too). A
  teacher of one grade sees it as plain text; a teacher of several picks it, and picking a class sets it. Then the kind of reading
  and how many of EACH level (0 to 5); each level shows its word range and the kind of words for the grade. Topic and notes sit
  behind one line. Kept to few words on purpose (the owner's ask). public/js/teacher-app.js fills it from #genData.
--}}
@php
    // What is left to write with comes from the teacher's plan (TeacherPlanService::allowance); sharing adds nothing.
    $allow = app(\App\Services\TeacherPlanService::class)->allowance($teacher);
    $out = $allow['out'];
    $grades = $teacher->gradesAllowed() ?: ['Grade 1'];
    $gradeNow = in_array(old('grade_level'), $grades, true) ? old('grade_level') : $grades[0];
    $gradeNo = (int) substr($gradeNow, 6);
    $compNow = old('competency', 'foundational_reading');
    if (! isset($competencies[$compNow]) || ! \App\Support\SkillGrades::allows($gradeNo, $compNow)) {
        $compNow = 'foundational_reading';
    }
    $typeNow = in_array(old('activity_type'), $competencies[$compNow]['activity_types'], true) ? old('activity_type') : $competencies[$compNow]['activity_types'][0];
    $classNow = (string) old('class_id', '');
    $moreOpen = filled(old('topic')) || filled(old('teacher_notes'));
@endphp
<dialog id="genDlg" class="win" aria-label="Generate activities" data-warm-url="{{ route('teacher.activities.warm') }}" data-wake-direct="{{ config('services.activity_ai.url') ? rtrim(config('services.activity_ai.url'), '/').'/health' : '' }}" @if ($openGenerate) data-autoopen @endif>
  <div class="win-in wide">
    <header class="win-head">
      <div class="win-titles"><h2>Generate activities</h2><p class="win-meta">Choose a skill, then how many of each level.</p></div>
      <button type="button" class="x" data-close aria-label="Close">@include('learner._badge-icon', ['icon' => 'x', 'class' => 'ico'])</button>
    </header>
    <div class="win-body">
      @if ($errors->any() && old('form') === 'generate')
        <div class="form-error-banner" role="alert">{{ $errors->first() }}</div>
      @endif
      @if ($out)
        <div class="alert amber" style="padding:10px 14px;margin-bottom:12px">
          <span class="alert-ico" style="width:34px;height:34px;font-size:19px;background:#c9820b">@include('learner._badge-icon', ['icon' => 'sparkle', 'class' => 'ico'])</span>
          <div>
            <b style="font-size:19px">{{ $allow['title'] }}</b>
            <span class="d">{{ $allow['message'] }}</span>
          </div>
          @if ($allow['action'])
            <button type="button" class="btn small" onclick="document.getElementById('genDlg').close(); TBUnlock('{{ $allow['action']['view'] }}')">{{ $allow['action']['label'] }}</button>
          @endif
        </div>
      @endif

      <form id="genForm" method="POST" action="{{ route('teacher.activities.generate') }}">
        @csrf
        <input type="hidden" name="form" value="generate">
        <input type="hidden" name="grade_level" id="gGrade" value="{{ $gradeNow }}">
        <input type="hidden" name="competency" id="genComp" value="{{ $compNow }}">
        <input type="hidden" name="activity_type" id="genType" value="{{ $typeNow }}">
        <input type="hidden" name="class_id" id="gClass" value="{{ $classNow }}" data-basis-url="{{ route('teacher.activities.basis') }}">
        <div class="gen-cols">
          <div>
            <div class="field">
              <span class="gs-label" id="gsGradeL">Grade</span>
              @if (count($grades) === 1)
                <span class="gs-fixed">{{ $grades[0] }}</span>
              @else
                <div class="chips" role="group" aria-labelledby="gsGradeL">
                  @foreach ($grades as $g)<button type="button" class="chip plain" data-g-grade="{{ $g }}" aria-pressed="{{ $g === $gradeNow ? 'true' : 'false' }}" @if ($g === $gradeNow) data-af @endif>{{ $g }}</button>@endforeach
                </div>
              @endif
            </div>

            @if (($genClasses ?? collect())->isNotEmpty())
              <div class="field">
                <span class="gs-label" id="gsClassL">For a class <span class="opt">optional</span></span>
                <div class="chips" role="group" aria-labelledby="gsClassL">
                  @foreach ($genClasses as $c)<button type="button" class="chip plain" data-g-class="{{ $c['id'] }}" data-grade="{{ $c['grade'] }}" aria-pressed="{{ $classNow === (string) $c['id'] ? 'true' : 'false' }}">{{ $c['name'] }}@if (count($grades) > 1) <span class="n">{{ $c['grade'] }}</span>@endif</button>@endforeach
                </div>
              </div>
            @endif

            <div class="field">
              <span class="gs-label" id="gsSkillL">Skill to build</span>
              <div class="gs-skills" role="radiogroup" aria-labelledby="gsSkillL">
                @foreach ($competencies as $key => $c)
                  @php $from = \App\Support\SkillGrades::from($key); $open = $gradeNo >= $from; @endphp
                  <button type="button" role="radio" class="gs-skill {{ $key === $compNow ? 'on' : '' }}" data-g-skill="{{ $key }}" aria-checked="{{ $key === $compNow ? 'true' : 'false' }}" @disabled(! $open) @if (count($grades) === 1 && $key === $compNow) data-af @endif>
                    <span class="gs-dot" aria-hidden="true"></span>
                    <span class="gs-name">{{ $c['label'] }}</span>
                    <span class="gs-lock" data-lock @if ($open) hidden @endif>@include('learner._badge-icon', ['icon' => 'lock-simple', 'class' => 'ico']) From Grade {{ $from }}</span>
                  </button>
                @endforeach
              </div>
            </div>

            <div class="field" style="margin-bottom:0">
              <span class="gs-label" id="gsTypeL">Kind of reading</span>
              <div class="chips" role="group" aria-labelledby="gsTypeL" data-g-types>
                @foreach ($competencies[$compNow]['activity_types'] as $t)<button type="button" class="chip plain" data-g-type="{{ $t }}" aria-pressed="{{ $t === $typeNow ? 'true' : 'false' }}">{{ $typeLabels[$t] ?? $t }}</button>@endforeach
              </div>
            </div>
          </div>

          <div>
            <div class="lv-head"><span class="eyebrow">How many of each level?</span></div>
            @foreach (config('activity_levels.tiers') as $t)
              <div class="lvrow" data-level="{{ $t }}">
                <div class="lv-info">
                  <div class="lv-name"><b>{{ $t }}</b><span class="pill t-{{ strtolower($t) }}" data-range></span></div>
                  <small class="lv-shape" data-shape></small>
                  <small class="have" data-have></small>
                </div>
                <div class="stepper" role="group" aria-label="{{ $t }} activities">
                  <button type="button" data-step="{{ $t }}:-1" aria-label="Fewer {{ $t }}">@include('learner._badge-icon', ['icon' => 'minus', 'class' => 'ico'])</button>
                  <output aria-live="polite">{{ old('levels.'.$t, 3) }}</output>
                  <button type="button" data-step="{{ $t }}:1" aria-label="More {{ $t }}">@include('learner._badge-icon', ['icon' => 'plus', 'class' => 'ico'])</button>
                  <input type="hidden" name="levels[{{ $t }}]" value="{{ old('levels.'.$t, 3) }}">
                </div>
              </div>
            @endforeach
            <div class="gen-total"><b data-gen-total>9</b> <span data-gen-total-word>activities</span> will be added to To review. <span class="gen-time" data-gen-time></span></div>
            @if (($genClasses ?? collect())->isNotEmpty())
              {{-- What the picked class's readings show, beside the levels it talks about. --}}
              <div class="basis-box" id="genBasis" hidden aria-live="polite">
                <span class="eyebrow">From this class</span>
                <dl class="basis-facts" id="genBasisList"></dl>
                <p class="note" id="genBasisNote"></p>
              </div>
            @endif

            <button type="button" class="gs-more" data-g-more @if ($moreOpen) hidden @endif>@include('learner._badge-icon', ['icon' => 'plus', 'class' => 'ico']) Add a topic or notes <span class="opt">optional</span></button>
            <div class="gs-extra" id="genMore" @unless ($moreOpen) hidden @endunless>
              <div class="grid2">
                <div class="field"><label for="gTopic">Topic <span class="opt">optional</span></label><input type="text" id="gTopic" name="topic" list="gTopicList" placeholder="e.g. Animals" maxlength="200" value="{{ old('topic') }}"><datalist id="gTopicList">@foreach (\App\Models\PracticeTopic::options() as $topicName)<option value="{{ $topicName }}">@endforeach</datalist></div>
                <div class="field"><label for="gNotes">Notes for the AI <span class="opt">optional</span></label><textarea id="gNotes" name="teacher_notes" maxlength="1000" rows="1" placeholder="e.g. Short a sound">{{ old('teacher_notes') }}</textarea></div>
              </div>
              <p class="note gs-privacy">No child names. This goes to an AI service.</p>
            </div>
          </div>
        </div>
        <div class="busy" id="genBusy" hidden><span class="spin"></span><span><b>Sending your request to the AI.</b> It is written in the background, and its progress shows at the top of Activities.</span></div>
      </form>
    </div>
    <footer class="win-foot">
      <button type="submit" form="genForm" class="btn small" id="genGo" @if ($out) disabled data-locked @endif>@include('learner._badge-icon', ['icon' => 'sparkle', 'class' => 'ico']) <span id="genGoText">Generate</span></button>
      <span class="note">{{ $allow['use'] }}</span>
      <button type="button" class="btn ghost small spacer" data-close data-gen-cancel>Cancel</button>
    </footer>
  </div>
</dialog>
@php $genData = ['competencies' => $competencies, 'typeLabels' => $typeLabels, 'bands' => $bands, 'shapes' => $shapes ?? \App\Support\SkillGrades::shapeMap(), 'levelInfo' => $levelInfo, 'have' => $have, 'max' => $maxPerLevel, 'baseSeconds' => \App\Models\ActivityGeneration::BASE_SECONDS, 'extraSeconds' => \App\Models\ActivityGeneration::EXTRA_SECONDS_PER_TEXT]; @endphp
<script type="application/json" id="genData">@json($genData)</script>

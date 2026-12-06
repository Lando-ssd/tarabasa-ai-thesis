{{-- The New class window. A failed form reopens it with what was typed. A school year is picked from the teacher's own, or made here by typing its two dates. --}}
@php
    $newTeacher = auth()->user()->teacher;
    $newYears = app(\App\Support\SchoolYears::class);
    // Only a year that still takes new classes is offered; a teacher with none types the dates of their first one.
    $openYears = collect($newYears->labelsAllowing($newTeacher->id, 'manage'))->map(fn ($l) => $newYears->summary($newTeacher->id, $l))->values();
    $reopen = old('form') === 'new-class' && $errors->any();
    $wantsNew = $openYears->isEmpty() || ($reopen && old('school_year') === null);
    $pickedYear = $reopen && old('school_year') ? old('school_year') : ($openYears->contains('label', $selectedYear ?? null) ? $selectedYear : ($openYears->firstWhere('state', 'running')['label'] ?? $openYears->first()['label'] ?? ''));
@endphp
<dialog id="newClassDlg" class="win" aria-label="New class" @if ($reopen) data-autoopen @endif>
  <div class="win-in mid">
    <header class="win-head">
      <div class="win-titles"><h2>New class</h2><p class="win-meta">Add learners with their codes.</p></div>
      <button type="button" class="x" data-close aria-label="Close">@include('learner._badge-icon', ['icon' => 'x', 'class' => 'ico'])</button>
    </header>
    <div class="win-body">
      <form id="new-class-form" method="POST" action="{{ route('teacher.classes.store') }}" data-busy="Creating" data-year-check-url="{{ route('teacher.school-years.check') }}">
        @csrf
        <input type="hidden" name="form" value="new-class">
        @if (count($newTeacher->gradesAllowed()) > 1)
          <div class="help">@include('learner._badge-icon', ['icon' => 'warning-circle', 'class' => 'ico'])<div><b>One grade per class.</b> Open a class for each grade you handle.</div></div>
        @endif
        <div class="grid2">
          <div class="field" style="grid-column:1/-1"><label for="nc-section">Section</label><input type="text" id="nc-section" name="section" data-af placeholder="e.g. Sampaguita" value="{{ $reopen ? old('section') : '' }}" required>@if ($reopen) @error('section')<span class="field-error">{{ $message }}</span>@enderror @endif</div>
          <div class="field"><label for="nc-grade">Grade level</label><select id="nc-grade" name="grade_level" required>@foreach ($newTeacher->gradesAllowed() as $g)<option @selected(old('grade_level') === $g)>{{ $g }}</option>@endforeach</select>@if ($reopen) @error('grade_level')<span class="field-error">{{ $message }}</span>@enderror @endif</div>
          <div class="field"><label for="nc-year">School year</label>
            @if ($openYears->isNotEmpty())
              <select id="nc-year" name="school_year" data-year-select>
                @foreach ($openYears as $y)
                  <option value="{{ $y['label'] }}" @selected(! $wantsNew && $pickedYear === $y['label'])>SY {{ $y['label'] }} ({{ $y['name'] }})</option>
                @endforeach
                <option value="" @selected($wantsNew)>New school year</option>
              </select>
              @if ($reopen) @error('school_year')<span class="field-error">{{ $message }}</span>@enderror @endif
            @else
              <span class="fhint" style="margin-top:0">Type the first and last day.</span>
            @endif
          </div>
        </div>

        <div data-year-new @if (! $wantsNew) hidden @endif>
          @include('teacher.classes._year-fields', ['idp' => 'nc', 'start' => $reopen ? old('starts_on') : null, 'end' => $reopen ? old('ends_on') : null, 'off' => ! $wantsNew, 'showErrors' => $reopen])
        </div>

        <div class="field"><label for="nc-tag">Focus group <span class="opt">optional</span></label><input type="text" id="nc-tag" name="group_tag" placeholder="e.g. Basic Phonics" value="{{ $reopen ? old('group_tag') : '' }}"><span class="fhint">Give two classes the same focus to assign one activity to both.</span></div>
      </form>
    </div>
    <footer class="win-foot">
      <button type="submit" form="new-class-form" class="btn small">Create class</button>
      <button type="button" class="btn ghost small" data-close>Cancel</button>
    </footer>
  </div>
</dialog>

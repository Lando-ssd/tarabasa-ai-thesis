{{-- The Edit dates window for the school year on screen. Every class of that year follows the new dates. Needs: $info (SchoolYears::summary). --}}
@php $reopen = old('form') === 'year-dates' && $errors->any(); @endphp
<dialog id="yearDlg" class="win" aria-label="School year dates" @if ($reopen) data-autoopen @endif>
  <div class="win-in mid">
    <header class="win-head">
      <div class="win-titles"><h2>School year dates</h2><p class="win-meta">SY {{ $info['label'] }}</p></div>
      <button type="button" class="x" data-close aria-label="Close">@include('learner._badge-icon', ['icon' => 'x', 'class' => 'ico'])</button>
    </header>
    <div class="win-body">
      <form id="year-dates-form" method="POST" action="{{ route('teacher.school-years.update', $info['label']) }}" data-busy="Saving" data-year-check-url="{{ route('teacher.school-years.check') }}" data-year-keep="{{ $info['label'] }}">
        @csrf
        @method('PUT')
        <input type="hidden" name="form" value="year-dates">
        @include('teacher.classes._year-fields', ['idp' => 'yd', 'start' => $reopen ? old('starts_on') : $info['starts_on'], 'end' => $reopen ? old('ends_on') : $info['ends_on'], 'showErrors' => $reopen])
        <dl class="kd">
          @foreach ($info['key_dates'] as $k => $v)<div><dt>{{ $k }}</dt><dd>{{ $v }}</dd></div>@endforeach
        </dl>
      </form>
    </div>
    <footer class="win-foot">
      <button type="submit" form="year-dates-form" class="btn small">Save dates</button>
      <button type="button" class="btn ghost small" data-close>Cancel</button>
    </footer>
  </div>
</dialog>

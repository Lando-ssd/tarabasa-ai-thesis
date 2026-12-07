{{--
  Class Management. Every class is a card that says how many activities it has been given; a
  search box finds any class or learner by typing. Opening a card shows the class in its own
  window: its learners, its activities (with assigning), adding a learner, editing the class, and
  one learner's history. Creating a class is a window too. Nothing needs scrolling to find.

  A Pending teacher sees this locked and explained (approval gates touching real learners, not
  visibility). What a school year allows comes from the dates the teacher typed for it
  (App\Support\SchoolYears) and is enforced again on the server.
--}}
@extends('layouts.teacher-shell')

@section('title', 'Classes | TaraBasa AI')

@php
    $isActive = $teacher->status === 'Active';
    $canCreate = $isActive;
    $gradeChips = ['All', ...$teacher->gradesAllowed()];
    // One pill per school year state, read from the dates (never worked out here).
    $stateTone = ['upcoming' => 'amber', 'running' => 'ok', 'moveup' => 'blue', 'ended' => 'amber', 'locked' => ''];
    $yearState = fn (array $i) => [$i['name'], $stateTone[$i['state']] ?? ''];
    [$selLabel, $selClass] = $yearState($yearInfo);
    $fmt = fn (string $ymd) => \App\Support\SchoolYears::show(\App\Support\SchoolYears::day($ymd));
    $left = $yearInfo['days_left'];
    $dayWord = fn (?int $n) => $n === null ? '' : $n.' '.($n === 1 ? 'day' : 'days');
    $yearNote = match ($yearInfo['state']) {
        'upcoming' => 'Opens in '.$dayWord($left),
        'running' => $dayWord($left).' left',
        'moveup' => 'Move-up open, '.$dayWord($left).' left',
        'ended' => 'Read-only in '.$dayWord($left),
        default => '',
    };
    $levelNames = ['Non-reader', 'Frustration', 'Instructional', 'Independent'];
@endphp

@section('content')
<div class="head">
  <div>
    <h1>Classes</h1>
    <p class="sub">Open a class to see its learners and activities.</p>
  </div>
  <div class="head-actions">
    @if ($canCreate)
      <button type="button" class="btn" data-open="newClassDlg">@include('learner._badge-icon', ['icon' => 'plus', 'class' => 'ico']) New class</button>
    @elseif (! $isActive)
      <span class="lock">@include('learner._badge-icon', ['icon' => 'lock-simple', 'class' => 'ico']) Locked until your account is Active</span>
    @endif
  </div>
</div>

@if (! $isActive)
  <div class="alert amber">
    <span class="alert-ico">@include('learner._badge-icon', ['icon' => 'lock-simple', 'class' => 'ico'])</span>
    <div>
      <b>Class Management is locked</b>
      <span class="d">
        @if ($teacher->status === 'Pending')
          Once your license is verified and you have a plan, you can create classes and add learners.
        @else
          Your teacher registration wasn't approved, so Class Management isn't available on this account. Contact your school's TaraBasa admin if you believe this is a mistake.
        @endif
      </span>
    </div>
  </div>
  <div class="card empty-hero">
    <div class="empty-ico">@include('learner._badge-icon', ['icon' => 'chalkboard-teacher', 'class' => 'ico'])</div>
    <h2>No classes yet</h2>
    <p>Your classes appear here as soon as your account is approved.</p>
  </div>
@else
  <div class="toolbar">
    <div class="find">
      @include('learner._badge-icon', ['icon' => 'magnifying-glass', 'class' => 'ico'])
      <label class="sr" for="findBox">Find a class or learner</label>
      <input type="search" id="findBox" placeholder="Find a class or learner" autocomplete="off">
      <div class="find-res" id="findRes" hidden></div>
    </div>
    {{-- One school-year selector instead of a row of chips that wrapped on narrow windows. --}}
    <div class="sy" data-sy>
      <button type="button" class="sy-btn" aria-haspopup="listbox" aria-expanded="false" data-sy-btn><small>School year</small> {{ $selectedYear }} <span class="pill {{ $selClass }}">{{ $selLabel }}</span>@include('learner._badge-icon', ['icon' => 'caret-down', 'class' => 'ico'])</button>
      <div class="sy-menu" role="listbox" aria-label="School year" data-sy-menu hidden>
        @foreach ($availableYears as $year)
          @php [$yl, $yc] = $yearState($yearInfos[$year]); @endphp
          <a class="sy-opt" role="option" aria-selected="{{ $year === $selectedYear ? 'true' : 'false' }}" href="{{ route('teacher.classes.index', ['school_year' => $year]) }}">SY {{ $year }} <span class="pill {{ $yc }}">{{ $yl }}</span></a>
        @endforeach
      </div>
    </div>
  </div>

  <div class="chips" style="margin-bottom:16px" role="group" aria-label="Grade">
    @foreach ($gradeChips as $g)
      <button type="button" class="chip plain" data-grade-filter="{{ $g }}" aria-pressed="{{ $g === 'All' ? 'true' : 'false' }}">{{ $g }}</button>
    @endforeach
    @if ($archivedClasses->isNotEmpty())
      <button type="button" class="chip plain" data-archived-chip aria-pressed="false">Archived <span class="n">{{ $archivedClasses->count() }}</span></button>
    @endif
  </div>

  {{-- Where this school year stands today, from the two dates the teacher typed. --}}
  <div class="ystrip">
    <span class="yd">{{ $fmt($yearInfo['starts_on']) }} to {{ $fmt($yearInfo['ends_on']) }}</span>
    @if ($yearInfo['estimated'])<span class="pill amber" title="No dates typed yet">Estimated</span>@endif
    @if ($yearNote !== '')<span class="yl">{{ $yearNote }}</span>@endif
    @if ($isActive && $yearInfo['can']['edit_dates'])<button type="button" class="btn ghost small" data-open="yearDlg">Edit dates</button>@endif
  </div>

  @if ($classes->isEmpty())
    <div class="card empty-hero">
      <div class="empty-ico">@include('learner._badge-icon', ['icon' => 'chalkboard-teacher', 'class' => 'ico'])</div>
      <h2>No classes here</h2>
      <p>No classes in SY {{ $selectedYear }}.</p>
      @if ($canCreate)<div class="actions" style="justify-content:center"><button type="button" class="btn" data-open="newClassDlg">New class</button></div>@endif
    </div>
  @else
    <div class="ctiles">
      @foreach ($classes as $c)
        @php $na = $classActivities[$c->id]->count(); @endphp
        <button type="button" class="ctile" data-open="class-{{ $c->id }}" data-grade="{{ $c->grade_level }}">
          <span class="ctile-top">
            <span class="pill">{{ $c->grade_level }}</span>

            @if ($c->group_tag)<span class="pill blue" title="Focus group">@include('learner._badge-icon', ['icon' => 'users-three', 'class' => 'ico']){{ $c->group_tag }}</span>@endif
            @if ($isPastYear)<span class="pill amber">Read only</span>@endif
          </span>
          <span class="ctile-name">{{ $c->name }}</span>
          <span class="ctile-meta">SY {{ $c->school_year }}</span>
          <span class="ctile-acts {{ $na ? '' : 'none' }}">@include('learner._badge-icon', ['icon' => 'books', 'class' => 'ico']){{ $na ? $na.' '.($na === 1 ? 'activity' : 'activities').' assigned' : 'No activities yet' }}</span>
          @php $mix = $insights[$c->id]['mix']; $mixSum = array_sum($mix); @endphp
          @if ($mixSum)
            <span class="mix" aria-hidden="true">@foreach ($mix as $i => $v)@if ($v)<i class="m{{ $i }}" style="width:{{ round(100 * $v / $mixSum) }}%"></i>@endif @endforeach</span>
            <span class="mixkey">@foreach ($mix as $i => $v)@if ($v)<span class="k{{ $i }}">{{ $v }} {{ $levelNames[$i] }}</span>@endif @endforeach</span>
          @elseif ($c->learners->isNotEmpty())
            <span class="mixkey"><span>Levels appear after the first reading check</span></span>
          @endif
          <span class="ctile-foot">
            <span class="stack">
              @foreach ($c->learners->take(4) as $l)@include('teacher._avatar', ['learner' => $l])@endforeach
              @if ($c->learners->count() > 4)<span class="more">+{{ $c->learners->count() - 4 }}</span>@endif
            </span>
            <span class="count">{{ $c->learners->count() }} {{ $c->learners->count() === 1 ? 'learner' : 'learners' }}</span>
            @include('learner._badge-icon', ['icon' => 'caret-right', 'class' => 'ico go'])
          </span>
        </button>
      @endforeach
    </div>
  @endif

  @if ($archivedClasses->isNotEmpty())
    {{-- The Archived chip swaps the class cards for this list. Restoring a class does not put its learners back: they are added again by code. --}}
    <div class="arch-list" id="archivedList" hidden>
      @foreach ($archivedClasses as $ac)
        <div class="arch-row">
          <span><b class="nm">{{ $ac->name }}</b><span class="sub">{{ $ac->grade_level }} · SY {{ $ac->school_year }} · Archived {{ $ac->archived_at->timezone('Asia/Manila')->format('M j, Y') }}</span></span>
          @if ($isActive)
            <form method="POST" action="{{ route('teacher.classes.restore', $ac->id) }}">@csrf<button type="submit" class="btn ghost small one-line">@include('learner._badge-icon', ['icon' => 'arrow-counter-clockwise', 'class' => 'ico']) Restore</button></form>
          @endif
        </div>
      @endforeach
    </div>
  @endif
@endif
@endsection

@if ($isActive)
  @push('dialogs')
    @include('teacher.classes._new')
    @if ($yearInfo['can']['edit_dates'])
      @include('teacher.classes._year-dates', ['info' => $yearInfo])
    @endif
    @foreach ($classes as $c)
      @include('teacher.classes._window', ['class' => $c])
    @endforeach
    <script type="application/json" id="classData">@json($clientData)</script>
  @endpush
@endif

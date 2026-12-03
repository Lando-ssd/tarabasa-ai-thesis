{{--
  Teacher Home: what needs the teacher today.
  Before the teacher can teach (Teacher::canTeach: a verified license and, with plans on, a plan) it shows the two steps to
  start, and the things that need them carry a lock that opens the Unlock window (teacher/_unlock). With a plan it shows what
  is left of it (classes, seats, generations this week) and the live screen as before.
--}}
@extends('layouts.teacher-shell')

@section('title', 'Home | TaraBasa AI')

@php
  $canTeach = $teacher->canTeach();
  $ls = $teacher->licenseState();
  $ended = $ls === 'verified' && ! $canTeach && $teacher->plan;
  $ico = fn (string $name, string $cls = 'ico') => view('learner._badge-icon', ['icon' => $name, 'class' => $cls])->render();
  $lockIco = $ico('lock-simple', 'ico go');
@endphp

@section('content')
<div class="head">
  <div><h1>{{ $ls === 'none' && ! $teacher->welcomed_at ? 'Welcome' : 'Welcome back' }}, {{ $user->first_name }}</h1><p class="sub">{{ $canTeach ? 'Here is what needs you today.' : 'Look around. Here is how to start teaching.' }}</p></div>
  @include('teacher._plan-chip', ['teacher' => $teacher, 'usage' => $usage])
</div>

@if ($ls === 'review')
  <div class="alert amber"><span class="alert-ico">{!! $ico('hourglass') !!}</span><div><b>We are checking your license</b><span class="d">The Administrator compares your photos with your details and checks PRC. Usually within 2 school days. We email you the result.</span></div></div>
@elseif ($ls === 'resend')
  <div class="alert amber"><span class="alert-ico">{!! $ico('camera') !!}</span><div><b>One photo needs another try</b><span class="d">From the Administrator: {{ app(\App\Services\TeacherLicenseService::class)->note($teacher) }}. Everything else is fine.</span></div><button type="button" class="btn small" onclick="TBUnlock('resend')">Send new photo</button></div>
@elseif ($ls === 'rejected')
  <div class="alert"><span class="alert-ico">{!! $ico('x-circle') !!}</span><div><b>We could not approve your license</b><span class="d">Reason: {{ $teacher->rejection_reason }}. Fix it and send it again.</span></div><button type="button" class="btn small" onclick="TBUnlock('license')">Send again</button></div>
@elseif ($ended)
  <div class="alert"><span class="alert-ico">{!! $ico('clock') !!}</span><div><b>Your plan ended on {{ $teacher->plan_ends_at?->timezone('Asia/Manila')->format('F j') }}</b><span class="d">Your classes and learners are kept, and learners keep reading what you assigned. Renew to teach again.</span></div><button type="button" class="btn small" onclick="TBUnlock('plans')">Renew</button></div>
@elseif ($ls === 'verified' && ! $canTeach)
  <div class="alert green"><span class="alert-ico">{!! $ico('seal-check') !!}</span><div><b>You are verified, Teacher {{ $user->first_name }}</b><span class="d">Choose a plan to open classes, AI activities and analytics.</span></div><button type="button" class="btn small" onclick="TBUnlock('plans')">See plans</button></div>
@elseif ($canTeach && $needsAttentionCount > 0)
  <div class="alert">
    <span class="alert-ico">{!! $ico('warning-circle') !!}</span>
    <div><b>{{ $needsAttentionCount }} {{ $needsAttentionCount === 1 ? 'learner needs' : 'learners need' }} attention</b><span class="d">{{ $needsAttentionText }}</span></div>
    <a class="btn small" href="{{ route('teacher.notifications.index', ['filter' => 'support']) }}">View</a>
  </div>
@endif

@if (! $canTeach && ! $ended)
  @php
    $s2 = match ($ls) {
        'none' => ['now', 'Verify your license', 'The Administrator checks your PRC ID, usually within 2 school days.', 'license', 'Verify now'],
        'review' => ['wait', 'License in review', 'Sent '.$teacher->license_sent_at?->timezone('Asia/Manila')->format('F j').'. We email you the result.', null, null],
        'resend' => ['now', 'Send a clearer photo', 'The Administrator asked for one photo again.', 'resend', 'Send photo'],
        'rejected' => ['now', 'Send your license again', 'The Administrator gave a reason. Fix it and send again.', 'license', 'See reason'],
        default => ['done', 'License verified', 'Approved '.($teacher->license_decided_at?->timezone('Asia/Manila')->format('F j') ?? 'by the Administrator').'.', null, null],
    };
    $s3 = $ls === 'verified'
        ? ['now', 'Choose a plan', 'From &#8369;'.collect(config('plans.plans'))->min('price').' a month. Opens classes, AI activities and analytics.', 'plans', 'See plans', '']
        : ['', 'Choose a plan', 'After your license is verified.', 'plans', 'See prices', 'ghost'];
  @endphp
  <div class="card tb-start">
    <div class="tb-start-h"><b>Two steps to start teaching</b><span>You can look around while you wait.</span></div>
    <div class="tb-step done"><span class="n">{!! $ico('check') !!}</span><div><b>Email confirmed</b><small>Done.</small></div></div>
    <div class="tb-step {{ $s2[0] }}"><span class="n">{!! $s2[0] === 'done' ? $ico('check') : ($s2[0] === 'wait' ? $ico('hourglass') : 2) !!}</span><div><b>{{ $s2[1] }}</b><small>{{ $s2[2] }}</small>@if ($s2[3])<button type="button" class="btn small" onclick="TBUnlock('{{ $s2[3] }}')">{{ $s2[4] }}</button>@endif</div></div>
    <div class="tb-step {{ $s3[0] }}"><span class="n">3</span><div><b>{{ $s3[1] }}</b><small>{!! $s3[2] !!}</small><button type="button" class="btn small {{ $s3[5] }}" onclick="TBUnlock('{{ $ls === 'verified' ? 'plans' : ($ls === 'review' ? 'waiting' : 'plans') }}')">{{ $s3[4] }}</button></div></div>
  </div>
@endif

@if ($canTeach && $usage)
  @php
    $ring = function (float $pct, string $color, string $label) {
        $r = 27.5; $c = 2 * M_PI * $r; $off = $c * (1 - max(0, min(100, $pct)) / 100);
        return '<span class="tb-ring"><svg width="62" height="62"><circle cx="31" cy="31" r="'.$r.'" stroke-width="7"/><circle class="v" style="stroke:'.$color.'" cx="31" cy="31" r="'.$r.'" stroke-width="7" stroke-dasharray="'.$c.'" stroke-dashoffset="'.$off.'"'.($pct > 0 ? '' : ' opacity="0"').'/></svg><b>'.e($label).'</b></span>';
    };
    $pc = fn (array $u) => $u['of'] > 0 ? $u['used'] / $u['of'] * 100 : 0;
    $gLeft = $usage['generations']['left'];
  @endphp
  <div class="tb-meters">
    <div class="card tb-meter">{!! $ring($pc($usage['classes']), '#1c7ed6', round($pc($usage['classes'])).'%') !!}<div><small>Classes</small><b>{{ $usage['classes']['used'] }} of {{ $usage['classes']['of'] }}</b><span class="s">This school year</span></div></div>
    <div class="card tb-meter">{!! $ring($pc($usage['seats']), '#1f9e83', round($pc($usage['seats'])).'%') !!}<div><small>Learner seats</small><b>{{ $usage['seats']['used'] }} of {{ $usage['seats']['of'] }}</b><span class="s">{{ $usage['seats']['of'] - $usage['seats']['used'] }} seats free</span></div></div>
    <div class="card tb-meter">{!! $ring($gLeft / max(1, $usage['generations']['of']) * 100, '#ee8a26', round($gLeft / max(1, $usage['generations']['of']) * 100).'%') !!}<div><small>Generations left</small><b>{{ $gLeft }} of {{ $usage['generations']['of'] }}</b><span class="s">Refills {{ config('plans.refill_day') }}</span></div></div>
  </div>
  <div class="card tb-week">
    <div class="tb-week-h"><b>Generations this week</b><span class="pill amber">{!! $ico('arrows-clockwise') !!} Refills {{ $usage['refill']->format('l, F j') }}</span></div>
    <div class="tb-days">
      @php $today = now('Asia/Manila')->dayOfWeekIso; $monday = now('Asia/Manila')->startOfWeek(); @endphp
      @foreach ($usage['byDay'] as $i => $n)
        @php $d = $monday->copy()->addDays($i); @endphp
        <div class="tb-day {{ $i + 1 === $today ? 'today' : '' }}">{{ $d->format('D') }}<b>{{ $d->format('j') }}</b><i>{!! str_repeat('<span></span>', min(6, $n)) !!}</i></div>
      @endforeach
    </div>
  </div>
@elseif ($canTeach || $ended)
  <div class="tiles">
    <a class="tile" href="{{ route('teacher.classes.index') }}"><b>{{ $classes->count() }}</b><span>Classes</span></a>
    <a class="tile" href="{{ route('teacher.activities.index') }}"><b>{{ $activitiesCount }}</b><span>Activities</span></a>
    <a class="tile" href="{{ route('teacher.activities.index', ['view' => 'list', 'status' => 'Approved']) }}"><b>{{ $approvedCount }}</b><span>Approved</span></a>
    @if (config('plans.required'))
      <a class="tile" href="{{ route('teacher.profile.edit') }}"><b>0</b><span>Generations</span></a>
    @else
      <a class="tile" href="{{ route('teacher.activities.index', ['generate' => 1]) }}"><b>{{ $teacher->free_generation_credits_remaining }}</b><span>Free credits</span></a>
    @endif
  </div>
@endif

<div class="two">
  <div class="card">
    <p class="card-title">Waiting for you</p>
    <p class="card-sub">The next things to do, one tap each.</p>
    <div class="list">
      @if ($canTeach)
        <a class="item" href="{{ route('teacher.activities.index', ['view' => 'board']) }}">
          <span class="item-ico o">{!! $ico('note-pencil') !!}</span>
          <span class="item-body"><span class="item-title">{{ $draftCount }} {{ $draftCount === 1 ? 'draft' : 'drafts' }} to review</span><span class="item-sub">Place each one in the level it belongs to.</span></span>
          {!! $ico('caret-right', 'ico go') !!}
        </a>
        <a class="item" href="{{ route('teacher.promotions.index', ['tab' => 'claim']) }}">
          <span class="item-ico">{!! $ico('graduation-cap') !!}</span>
          <span class="item-body"><span class="item-title">{{ $claimCount }} {{ $claimCount === 1 ? 'learner' : 'learners' }} to claim</span><span class="item-sub">Released by another teacher and waiting for a class.</span></span>
          {!! $ico('caret-right', 'ico go') !!}
        </a>
      @else
        <button type="button" class="item" data-needs-plan>
          <span class="item-ico">{!! $ico('chalkboard-teacher') !!}</span>
          <span class="item-body"><span class="item-title">Create your first class</span><span class="item-sub">Add learners with their Learner Codes.</span></span>
          {!! $lockIco !!}
        </button>
      @endif
      <a class="item" href="{{ route('teacher.notifications.index') }}">
        <span class="item-ico g">{!! $ico('bell') !!}</span>
        <span class="item-body"><span class="item-title">{{ $unreadNotifications }} unread {{ $unreadNotifications === 1 ? 'alert' : 'alerts' }}</span><span class="item-sub">{{ $canTeach ? 'Session results for your learners.' : 'Messages about your account.' }}</span></span>
        {!! $ico('caret-right', 'ico go') !!}
      </a>
      @if ($newsCount > 0)
        <a class="item" href="{{ route('teacher.notifications.index', ['filter' => 'shared']) }}">
          <span class="item-ico o">{!! $ico('share-network') !!}</span>
          <span class="item-body"><span class="item-title">{{ $newsCount }} new {{ $newsCount === 1 ? 'message' : 'messages' }} about shared activities</span><span class="item-sub">Sharing and ratings in the Repository.</span></span>
          {!! $ico('caret-right', 'ico go') !!}
        </a>
      @endif
      <a class="item" href="{{ route('teacher.activities.index', ['generate' => 1]) }}">
        <span class="item-ico">{!! $ico('sparkle') !!}</span>
        <span class="item-body"><span class="item-title">Generate activities</span><span class="item-sub">
          @if (! config('plans.required'))
            {{ $teacher->free_generation_credits_remaining }} free {{ $teacher->free_generation_credits_remaining === 1 ? 'credit' : 'credits' }} left.
          @elseif ($canTeach && $usage)
            {{ $usage['generations']['left'] }} {{ $usage['generations']['left'] === 1 ? 'generation' : 'generations' }} left this week.
          @else
            Write reading activities with AI.
          @endif
        </span></span>
        {!! $canTeach ? $ico('caret-right', 'ico go') : $lockIco !!}
      </a>
    </div>
  </div>

  <div class="card">
    <p class="card-title">Your classes</p>
    <p class="card-sub">{{ $canTeach ? 'Open one to see who is in it and what it has been given.' : ($ended ? 'View only until you renew.' : 'Your classes appear here once you are verified and have a plan.') }}</p>
    <div class="list">
      @forelse ($classes->take(4) as $class)
        <a class="item" href="{{ route('teacher.classes.index', ['school_year' => $class->school_year, 'open' => $class->id]) }}">
          <span class="item-body"><span class="item-title">{{ $class->name }}</span><span class="item-sub">{{ $class->grade_level }}</span></span>
          <span class="pill">{{ $class->learners_count }} {{ $class->learners_count === 1 ? 'learner' : 'learners' }}</span>
        </a>
      @empty
        @if (! $canTeach)
          <p class="note" style="margin:0"><span class="lock">{!! $ico('lock-simple') !!} Class Management opens with a verified license and a plan</span></p>
        @else
          <p class="note" style="margin:0">No classes yet for this school year. <a class="link" style="font-size:16px" href="{{ route('teacher.classes.index') }}">Create your first class</a></p>
        @endif
      @endforelse
      @if ($classes->count() > 4)
        <a class="link" href="{{ route('teacher.classes.index') }}">See all {{ $classes->count() }} classes</a>
      @endif
    </div>
  </div>
</div>
@endsection

{{--
  The Teacher Pass on the Profile: name, school, grades, the last digits of the license number and the plan, with a stamp
  saying where the license check stands. Expects $teacher, $user.
--}}
@php
  $ls = $teacher->licenseState();
  $plan = $teacher->activePlan();
  [$cls, $icon, $word] = match ($ls) {
      'verified' => ['ok', 'seal-check', 'Verified teacher'],
      'review' => ['review', 'hourglass', 'In review'],
      'resend' => ['review', 'camera', 'New photo needed'],
      'rejected' => ['bad', 'x-circle', 'Not approved'],
      default => ['', 'lock-simple', 'Not verified'],
  };
  $initials = mb_strtoupper(mb_substr($user->first_name, 0, 1).mb_substr($user->last_name, 0, 1));
@endphp
<div class="tb-pass {{ $cls }}">
  <div class="ph"><div class="brand">TaraBasa<span>AI</span></div><span class="k">TEACHER PASS</span></div>
  <div class="who">
    <div class="face">{{ $initials }}@if ($user->photo_version)<img src="{{ $user->photoUrl() }}" alt="" onerror="this.remove()">@endif</div>
    <div><b>{{ trim($user->first_name.' '.($user->middle_initial ? rtrim($user->middle_initial, '.').'. ' : '').$user->last_name) }}</b><small>{{ $teacher->school_name }}</small></div>
  </div>
  <div class="cells">
    <div><small>Grades</small><b>{{ \Illuminate\Support\Arr::join($teacher->gradesAllowed(), ', ') }}</b></div>
    <div><small>License</small><b>{!! $teacher->license_no ? '&bull;&bull;&bull; '.e(substr($teacher->license_no, -4)) : e($ls === 'verified' ? 'Approved before' : 'Not sent') !!}</b></div>
    <div><small>Plan</small><b>{{ $plan ? $plan['name'] : ($teacher->plan ? 'Ended' : 'None yet') }}</b></div>
  </div>
  <span class="stamp">@include('learner._badge-icon', ['icon' => $icon, 'class' => 'ico']) {{ $word }}</span>
</div>

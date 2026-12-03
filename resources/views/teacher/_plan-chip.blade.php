{{--
  Where the teacher stands, top right of Home and Profile: the license, then the plan. The button opens the Unlock window
  at the teacher's next step. Expects $teacher; optional $usage (TeacherPlanService::usage).
--}}
@php
  $ls = $teacher->licenseState();
  $plan = $teacher->activePlan();
  $left = $usage['generations']['left'] ?? null;
  $ico = fn (string $name) => view('learner._badge-icon', ['icon' => $name, 'class' => 'ico'])->render();
@endphp
<div class="head-actions">
  @if ($ls === 'none')
    <span class="tb-chip">{!! $ico('lock-simple') !!} Not verified <button type="button" class="btn small" onclick="TBUnlock('license')">Verify now</button></span>
  @elseif ($ls === 'review')
    <span class="tb-chip amber">{!! $ico('hourglass') !!} License in review</span>
  @elseif ($ls === 'resend')
    <span class="tb-chip amber">{!! $ico('camera') !!} New photo needed <button type="button" class="btn small" onclick="TBUnlock('resend')">Send photo</button></span>
  @elseif ($ls === 'rejected')
    <span class="tb-chip red">{!! $ico('x-circle') !!} Not approved <button type="button" class="btn small" onclick="TBUnlock('license')">Send again</button></span>
  @elseif (! $plan && config('plans.required'))
    <span class="tb-chip {{ $teacher->plan ? 'red' : 'green' }}">{!! $ico($teacher->plan ? 'clock' : 'seal-check') !!} {{ $teacher->plan ? 'Plan ended' : 'Verified, no plan' }} <button type="button" class="btn small" onclick="TBUnlock('plans')">{{ $teacher->plan ? 'Renew' : 'Choose plan' }}</button></span>
  @elseif ($plan && $left !== null)
    <span class="tb-chip {{ $left === 0 ? 'amber' : '' }}">{!! $ico($left === 0 ? 'sparkle' : 'seal-check') !!} {{ $plan['name'] }} &middot; {{ $left === 0 ? '0 left until Monday' : $left.' of '.$plan['generations'].' left' }} <button type="button" class="btn small {{ $left === 0 ? '' : 'ghost' }}" onclick="TBUnlock('plans')">{{ $left === 0 ? 'Upgrade' : 'Change' }}</button></span>
  @endif
</div>

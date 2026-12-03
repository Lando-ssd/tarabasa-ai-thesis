{{--
  Approvals: the license check (TeacherLicenseService). A teacher appears in Waiting after confirming the email and sending
  a license. The Administrator looks at the two photos beside the typed details (admin/_license-review), confirms five
  things (name, number, expiry, face, PRC verification by hand), then approves, asks for one photo again, or rejects with a
  reason the teacher sees. Other tabs: teachers asked for a new photo, rejected teachers (they can send again themselves, or
  be reopened), and approved teachers who asked to handle another grade. The server re-checks every rule (LicenseController,
  GradeChangeService), so a disabled button is only a convenience.
--}}
@extends('layouts.admin-shell')

@section('title', 'Approvals | Admin | TaraBasa AI')

@section('content')
<h1>Approvals</h1>
<p class="sub">Check each teacher's license. Only teachers who sent one appear here.</p>

<div class="chips" role="group" aria-label="Show" style="margin-bottom:16px">
  <a class="chip plain" href="{{ route('admin.approvals') }}" aria-pressed="{{ $tab === 'waiting' ? 'true' : 'false' }}">Waiting <span class="n">{{ $waitingCount }}</span></a>
  <a class="chip plain" href="{{ route('admin.approvals', ['tab' => 'photo']) }}" aria-pressed="{{ $tab === 'photo' ? 'true' : 'false' }}">New photo asked <span class="n">{{ $photoCount }}</span></a>
  <a class="chip plain" href="{{ route('admin.approvals', ['tab' => 'grades']) }}" aria-pressed="{{ $tab === 'grades' ? 'true' : 'false' }}">Grade requests <span class="n">{{ $gradeCount }}</span></a>
  <a class="chip plain" href="{{ route('admin.approvals', ['tab' => 'rejected']) }}" aria-pressed="{{ $tab === 'rejected' ? 'true' : 'false' }}">Rejected <span class="n">{{ $rejectedCount }}</span></a>
</div>

@if ($tab === 'grades')
  <details class="card" style="margin-bottom:16px">
    <summary style="cursor:pointer;font-weight:700">How to check a grade request</summary>
    <div style="display:grid;gap:8px;margin-top:10px;font-size:14px;line-height:1.5">
      <p style="margin:0">In a DepEd school the <b>school head</b> assigns who teaches which grade (the class program and teaching load). TaraBasa keeps every class to <b>one grade</b>, so a grade here means "this teacher may open a class for it and take in its learners". Please confirm it with the school, using the name the teacher gave, before approving.</p>
      <p style="margin:0">The curriculum is also written grade by grade (MATATAG, DepEd Order 10, s. 2024), which is why an activity or a class is only for its own grade.</p>
      <p style="margin:0">Approving changes nothing for existing classes. Declining leaves the teacher's grades as they were, and the teacher is told the reason you pick.</p>
    </div>
  </details>
@endif

@if ($teachers->isEmpty())
  <div class="card empty-hero">
    <div class="empty-ico">@include('learner._badge-icon', ['icon' => $tab === 'rejected' ? 'list-checks' : 'check-circle', 'class' => 'ico'])</div>
    <h2>{{ ['waiting' => 'No license is waiting', 'photo' => 'No new photo is awaited', 'grades' => 'No grade requests', 'rejected' => 'No rejected teachers'][$tab] }}</h2>
    <p>{{ ['waiting' => 'A teacher appears here after confirming the email and sending a license. Teachers who only look around do not appear.', 'photo' => 'When you ask a teacher for a new photo, they wait here until it arrives.', 'grades' => 'When an approved teacher asks to handle another grade, the request shows up here and the number appears on the menu.', 'rejected' => 'A rejected teacher sees the reason and can send the license again.'][$tab] }}</p>
  </div>
@elseif ($tab === 'waiting')
  @include('admin._license-review')
@else
  <div class="people">
    @foreach ($teachers as $t)
      @php
          $u = $t->user;
          $verified = $u->email_verified_at !== null;
          $g = $t->grades_handled;
          $grades = $g ? \Illuminate\Support\Arr::join($g, ', ', ' and ').(count($g) === 1 ? ' only' : '') : 'Any grade';
          $name = trim($u->first_name.' '.$u->last_name);
      @endphp
      <article class="card person">
        <div class="person-main">
          <h3>{{ $name }}</h3>
          <dl class="facts">
            <dt>School</dt><dd>{{ $t->school_name }}</dd>
            <dt>Employee ID</dt><dd>{{ $t->employee_id }}</dd>
            <dt>Email</dt><dd>{{ $u->email }}</dd>
            @if ($u->contact_number)<dt>Contact</dt><dd>{{ $u->contact_number }}</dd>@endif
            @if ($tab === 'grades')
              <dt>Handles now</dt><dd>{{ \Illuminate\Support\Arr::join($t->gradesAllowed(), ', ', ' and ') }}</dd>
              <dt>Asks to add</dt><dd><b>{{ \Illuminate\Support\Arr::join(array_values(array_diff($t->gradesPending(), $t->gradesAllowed())), ', ', ' and ') ?: 'A change of grades' }}</b></dd>
              <dt>Asked on</dt><dd>{{ $t->grades_requested_at?->timezone('Asia/Manila')->format('M j, Y') }}</dd>
              <dt>Who can confirm it</dt><dd>{{ $t->grades_request_note ?: 'No note was given.' }}</dd>
            @else
              <dt>Grades they say they handle</dt><dd>{{ $grades }}</dd>
              <dt>Registration No.</dt><dd>{{ $t->license_no ?: 'Not sent' }}</dd>
              @if ($tab === 'photo')
                <dt>Photo asked for</dt><dd>{{ \App\Models\LicenseDocument::KINDS[app(\App\Services\TeacherLicenseService::class)->askedKind($t)] }}: {{ app(\App\Services\TeacherLicenseService::class)->note($t) }}</dd>
              @endif
            @endif
            @if ($tab === 'rejected')<dt>Reason</dt><dd>{{ $t->rejection_reason ?: 'No reason was recorded.' }}</dd>@endif
          </dl>
        </div>

        <div class="person-side">
          @if ($tab === 'grades')
            <span class="pill ok">Approved teacher</span>
            <p class="gate">Check with the school head that this grade was given to them. The class program says who teaches what.</p>
          @elseif ($tab === 'photo')
            <span class="pill amber">Waiting for the teacher</span>
            <p class="gate">The license comes back to Waiting when the new photo arrives.</p>
          @else
            <span class="pill warn">Rejected</span>
          @endif
        </div>

        <div class="person-acts">
          @if ($tab === 'grades')
            <button type="button" class="btn small green" data-open="ga-{{ $t->id }}">Approve</button>
            <button type="button" class="btn small ghost danger" data-open="gd-{{ $t->id }}">Decline</button>
          @elseif ($tab === 'rejected')
            <form method="POST" action="{{ route('admin.teachers.reopen', $t) }}">
              @csrf
              <button type="submit" class="btn small ghost">Reopen</button>
            </form>
          @endif
        </div>
      </article>

      @if ($tab === 'grades')
        @php $asked = \Illuminate\Support\Arr::join(array_values(array_diff($t->gradesPending(), $t->gradesAllowed())), ' and ') ?: 'the change'; @endphp
        @push('dialogs')
          <dialog id="ga-{{ $t->id }}" class="win" aria-label="Approve {{ $asked }} for {{ $name }}">
            <div class="win-in narrow">
              <header class="win-head"><div class="win-titles"><h2>Approve {{ $asked }} for {{ $name }}?</h2></div><button type="button" class="x" data-close aria-label="Close">@include('learner._badge-icon', ['icon' => 'x', 'class' => 'ico'])</button></header>
              <form method="POST" action="{{ route('admin.teachers.grades.approve', $t) }}">
                @csrf
                <div class="win-body">
                  <p class="help">@include('learner._badge-icon', ['icon' => 'shield-check', 'class' => 'ico'])<span>They will handle <b>{{ \Illuminate\Support\Arr::join($t->gradesPending(), ', ', ' and ') }}</b> and can open a class for each, one class per grade. Their existing classes do not change. Approve only after the school has confirmed it.</span></p>
                </div>
                <div class="win-foot">
                  <button type="submit" class="btn small green">Yes, approve</button>
                  <button type="button" class="btn small ghost" data-close>Cancel</button>
                </div>
              </form>
            </div>
          </dialog>

          <dialog id="gd-{{ $t->id }}" class="win" aria-label="Decline {{ $asked }} for {{ $name }}">
            <div class="win-in narrow">
              <header class="win-head"><div class="win-titles"><h2>Decline {{ $asked }} for {{ $name }}?</h2></div><button type="button" class="x" data-close aria-label="Close">@include('learner._badge-icon', ['icon' => 'x', 'class' => 'ico'])</button></header>
              <form method="POST" action="{{ route('admin.teachers.grades.decline', $t) }}">
                @csrf
                <div class="win-body">
                  <div class="field">
                    <label for="gwhy-{{ $t->id }}">Reason</label>
                    <select id="gwhy-{{ $t->id }}" name="reason" required>
                      @foreach ($gradeReasons as $r)<option value="{{ $r }}">{{ $r === 'Other' ? 'Other (add a short note)' : $r }}</option>@endforeach
                    </select>
                    <span class="fhint">The teacher is told this, and keeps the grades they had.</span>
                  </div>
                  <div class="field">
                    <label for="gnote-{{ $t->id }}">Note <span class="opt">(required for Other, otherwise optional)</span></label>
                    <input type="text" id="gnote-{{ $t->id }}" name="note" maxlength="140" placeholder="A short note, kept in the activity log">
                  </div>
                </div>
                <div class="win-foot">
                  <button type="submit" class="btn small ghost danger">Decline</button>
                  <button type="button" class="btn small ghost" data-close>Cancel</button>
                </div>
              </form>
            </div>
          </dialog>
        @endpush
      @endif

    @endforeach
  </div>
@endif
@endsection

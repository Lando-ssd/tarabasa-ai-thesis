{{--
  The license review panel (Approvals, Waiting tab): the list of licenses waiting on the left, the selected one on the right
  with both photos side by side, the typed details, and five things to confirm. Approve opens only when all five are
  confirmed. The photos come from a route only the Administrator can open, and are deleted 30 days after the decision.
  Expects $teachers, $selected, $sameNumber, $dupNumbers, $reasons, $photoReasons.
--}}
@php
  $ico = fn (string $name) => view('learner._badge-icon', ['icon' => $name, 'class' => 'ico'])->render();
  $t = $selected;
  $u = $t->user;
  $name = trim($u->first_name.' '.($u->middle_initial ? rtrim($u->middle_initial, '.').'. ' : '').$u->last_name);
  $daysLeft = $t->license_valid_until ? (int) now()->startOfDay()->diffInDays($t->license_valid_until, false) : null;
  $kinds = $t->licenseDocuments->keyBy('kind');
  $initials = fn ($user) => mb_strtoupper(mb_substr($user->first_name, 0, 1).mb_substr($user->last_name, 0, 1));
@endphp
<div class="tb-review">
  <div class="tb-queue" aria-label="Licenses waiting">
    @foreach ($teachers as $q)
      @php $soon = $q->license_valid_until && now()->diffInDays($q->license_valid_until, false) < 90; $dup = in_array($q->license_no, $dupNumbers, true); @endphp
      <a class="tb-qi" href="{{ route('admin.approvals', ['t' => $q->id]) }}" @if ($q->id === $t->id) aria-current="true" @endif>
        <span class="av">{{ $initials($q->user) }}</span>
        <span style="min-width:0"><b>{{ trim($q->user->first_name.' '.$q->user->last_name) }}</b><small>{{ $q->school_name }}</small><small>{{ \Illuminate\Support\Arr::join($q->gradesAllowed(), ', ') }} &middot; sent {{ $q->license_sent_at?->timezone('Asia/Manila')->format('M j') }}</small>
          @if ($dup)<span class="pill warn">Same number as another account</span>@elseif ($soon)<span class="pill amber">Expires soon</span>@endif
        </span>
      </a>
    @endforeach
    <p class="note" style="margin:2px 4px">Teachers who only look around do not appear here.</p>
  </div>

  <div class="card tb-panel" data-review>
    <div class="tb-panel-h">
      <div><h2>{{ $name }}</h2><p>{{ $t->school_name }} &middot; {{ \Illuminate\Support\Arr::join($t->gradesAllowed(), ', ') }} &middot; sent {{ $t->license_sent_at?->timezone('Asia/Manila')->format('F j') }}</p></div>
      <span class="pill amber">{!! $ico('hourglass') !!} Waiting</span>
    </div>
    <div class="tb-docs">
      @foreach (['id' => 'PRC ID, front', 'selfie' => 'Holding the ID'] as $kind => $label)
        <div class="tb-dpane">
          <div class="dh"><span>{{ $label }}</span><span><button type="button" data-zoom aria-label="Zoom in or out">{!! $ico('magnifying-glass') !!}</button><button type="button" data-rotate aria-label="Turn the photo">{!! $ico('arrow-counter-clockwise') !!}</button></span></div>
          <div class="dv">
            @if ($kinds->has($kind))
              <img src="{{ route('admin.teachers.license.document', [$t, $kind]) }}" alt="{{ $label }} of {{ $name }}">
            @else
              <p class="note" style="padding:20px">Not sent.</p>
            @endif
          </div>
        </div>
      @endforeach
    </div>
    <p class="note" style="margin:8px 18px 0">Grades they say they handle: {{ \Illuminate\Support\Arr::join($t->gradesAllowed(), ', ', ' and ') }}, so confirm them with the school too.@if ($kinds->has('school')) School file: <a href="{{ route('admin.teachers.license.document', [$t, 'school']) }}" target="_blank" rel="noopener">open it</a>.@endif</p>
    <div class="tb-match">
      @foreach ([
          ['Name on the card', e($name)],
          ['Registration No.', e($t->license_no).($sameNumber ? ' <span class="pill warn">Also sent by '.$sameNumber.' other '.($sameNumber === 1 ? 'account' : 'accounts').'</span>' : '')],
          ['Valid until', e($t->license_valid_until?->format('F j, Y')).($daysLeft !== null && $daysLeft < 90 ? ' <span class="pill amber">'.$daysLeft.' days left</span>' : '')],
          ['Face in both photos', 'Compare the two pictures above'],
          ['PRC verification', 'Found on PRC. <a href="https://online.prc.gov.ph/Verification" target="_blank" rel="noopener">Open PRC page</a>'],
      ] as $i => [$k, $v])
        <div class="tb-mr" data-row><span class="k">{{ $k }}</span><span>{!! $v !!}</span><button type="button" class="tb-sw" aria-pressed="false" data-confirm><i>{!! $ico('check') !!}</i><span>Confirm</span></button></div>
      @endforeach
    </div>
    <div class="tb-actbar">
      <span class="tb-ring" data-ring><svg width="48" height="48"><circle cx="24" cy="24" r="21" stroke-width="6"/><circle class="v" cx="24" cy="24" r="21" stroke-width="6" stroke-dasharray="131.95" stroke-dashoffset="131.95" style="stroke:#1f9e83"/></svg><b data-count>0/5</b></span>
      <p class="note"><b data-count-text>0 of 5 confirmed</b><br>Photos are deleted 30 days after.</p>
      <span class="tb-acts">
        <button type="button" class="btn small ghost danger" data-open="lrj">Reject</button>
        <button type="button" class="btn small ghost" data-open="lph">New photo</button>
        <form method="POST" action="{{ route('admin.teachers.activate', $t) }}" style="margin:0">@csrf<button type="submit" class="btn small green" data-approve disabled>{!! $ico('check') !!} Approve</button></form>
      </span>
    </div>
  </div>
</div>

@push('dialogs')
  <dialog id="lrj" class="win" aria-label="Reject {{ $name }}">
    <div class="win-in narrow">
      <header class="win-head"><div class="win-titles"><h2>Reject this license?</h2><p class="win-meta">{{ $name }}. The teacher sees the reason and can send the license again.</p></div><button type="button" class="x" data-close aria-label="Close">{!! $ico('x') !!}</button></header>
      <form method="POST" action="{{ route('admin.teachers.reject', $t) }}">
        @csrf
        <div class="win-body">
          @foreach ($reasons as $i => $r)
            <label class="tb-reason"><input type="radio" name="reason" value="{{ $r }}" @checked($i === 0) required>{{ $r === 'Other' ? 'Other, with a short note' : $r }}</label>
          @endforeach
          <div class="field" style="margin:10px 0 0"><label for="lrj-note">Note <span class="opt">(required for Other)</span></label><input type="text" id="lrj-note" name="note" maxlength="140" placeholder="A short note, kept in the activity log"></div>
        </div>
        <div class="win-foot"><button type="submit" class="btn small ghost danger">Reject</button><button type="button" class="btn small ghost spacer" data-close>Cancel</button></div>
      </form>
    </div>
  </dialog>
  <dialog id="lph" class="win" aria-label="Ask {{ $name }} for a new photo">
    <div class="win-in narrow">
      <header class="win-head"><div class="win-titles"><h2>Ask for a new photo</h2><p class="win-meta">Only that photo is sent again. The rest is kept.</p></div><button type="button" class="x" data-close aria-label="Close">{!! $ico('x') !!}</button></header>
      <form method="POST" action="{{ route('admin.teachers.license.photo', $t) }}">
        @csrf
        <div class="win-body">
          <div class="chips" style="margin-bottom:12px" role="radiogroup" aria-label="Which photo">
            <label class="chip plain"><input type="radio" class="sr" name="kind" value="id"> PRC ID</label>
            <label class="chip plain"><input type="radio" class="sr" name="kind" value="selfie" checked> Holding the ID</label>
          </div>
          @foreach ($photoReasons as $i => $r)
            <label class="tb-reason"><input type="radio" name="reason" value="{{ $r }}" @checked($i === 0) required>{{ $r }}</label>
          @endforeach
        </div>
        <div class="win-foot"><button type="submit" class="btn small">Send request</button><button type="button" class="btn small ghost spacer" data-close>Cancel</button></div>
      </form>
    </div>
  </dialog>
@endpush

@push('scripts')
<script>
(function () {
  var panel = document.querySelector('[data-review]');
  if (!panel) { return; }
  var C = 131.95;
  function update() {
    var n = panel.querySelectorAll('[data-confirm][aria-pressed="true"]').length;
    panel.querySelector('[data-count]').textContent = n + '/5';
    panel.querySelector('[data-count-text]').textContent = n === 5 ? 'All five confirmed' : n + ' of 5 confirmed';
    panel.querySelector('[data-ring] .v').setAttribute('stroke-dashoffset', String(C * (1 - n / 5)));
    panel.querySelector('[data-approve]').disabled = n !== 5;
  }
  panel.addEventListener('click', function (e) {
    var c = e.target.closest('[data-confirm]');
    if (c) {
      var on = c.getAttribute('aria-pressed') !== 'true';
      c.setAttribute('aria-pressed', on ? 'true' : 'false');
      c.querySelector('span').textContent = on ? 'Matches' : 'Confirm';
      c.closest('[data-row]').classList.toggle('on', on);
      update();
      return;
    }
    var pane = e.target.closest('.tb-dpane');
    if (!pane) { return; }
    var img = pane.querySelector('img'); if (!img) { return; }
    var z = +(img.getAttribute('data-z') || 1), r = +(img.getAttribute('data-r') || 0);
    if (e.target.closest('[data-zoom]')) { z = z === 1 ? 1.8 : 1; }
    if (e.target.closest('[data-rotate]')) { r = (r + 90) % 360; }
    img.setAttribute('data-z', z); img.setAttribute('data-r', r);
    img.style.transform = 'scale(' + z + ') rotate(' + (-r) + 'deg)';
  });
  document.querySelectorAll('#lph .chip input').forEach(function (i) {
    function mark() { document.querySelectorAll('#lph .chip').forEach(function (c) { c.setAttribute('aria-pressed', c.querySelector('input').checked ? 'true' : 'false'); }); }
    i.addEventListener('change', mark); mark();
  });
  update();
})();
</script>
@endpush

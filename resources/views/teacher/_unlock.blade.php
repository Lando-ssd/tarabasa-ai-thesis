{{--
  The Unlock window (the panel's revision, December 2026). A teacher looks around freely; anything that touches learners or
  the AI writer opens this window at the teacher's next step instead:
    welcome (once, on the first log in) -> license (send the PRC license) -> waiting (the Administrator checks it) -> plans
    -> pay (the demo checkout, pretend money) -> paid.
  A new photo asked for opens "resend"; a rejection opens "license" with the reason on top.
  The rules are on the server (TeacherLicenseService, TeacherPlanService, EnsureTeacherIsActive); this window only shows them.
  Expects $tch (the Teacher).
--}}
@php
  $ls = $tch->licenseState();
  $licenses = app(\App\Services\TeacherLicenseService::class);
  $plans = config('plans.plans');
  $current = $tch->activePlan();
  $note = $licenses->note($tch);
  $askedKind = $ls === 'resend' ? $licenses->askedKind($tch) : null;
  $formErr = $errors->any() ? old('form') : null;
  $start = match (true) {
      session('unlock') === 'sent' => 'sent',
      session('unlock') === 'paid' => 'paid',
      $formErr === 'license' => $ls === 'resend' ? 'resend' : 'license',
      $formErr === 'plan' => 'pay',
      $ls === 'none' => $tch->welcomed_at ? 'license' : 'welcome',
      $ls === 'rejected' => 'license',
      $ls === 'resend' => 'resend',
      $ls === 'review' => 'waiting',
      default => 'plans',
  };
  $auto = session('unlock') || $formErr === 'license' || $formErr === 'plan' || ($ls === 'none' && ! $tch->welcomed_at);
  $stepAt = in_array($ls, ['none', 'rejected', 'resend'], true) ? 0 : ($ls === 'review' ? 1 : 2);
  $steps = function () use ($stepAt) {
      $out = '<div class="tb-steps" aria-label="Steps">';
      foreach (['License', 'Admin check', 'Plan'] as $i => $n) {
          $cls = $i < $stepAt ? 'done' : ($i === $stepAt ? 'now' : '');
          $mark = $i < $stepAt ? view('learner._badge-icon', ['icon' => 'check', 'class' => 'ico'])->render() : ($i + 1);
          $out .= '<span class="'.$cls.'"><i>'.$mark.'</i>'.$n.'</span>';
      }

      return $out.'</div>';
  };
  $planCards = function (bool $canChoose) use ($plans, $current) {
      $out = '';
      foreach ($plans as $key => $p) {
          $btn = $canChoose
              ? '<button type="button" class="btn small ghost" data-choose="'.$key.'">Choose '.e($p['name']).'</button>'
              : '<button type="button" class="btn small ghost" disabled>After approval</button>';
          $out .= '<div class="tb-plan" data-plan="'.$key.'" data-seats="'.$p['seats'].'" data-classes="'.$p['classes'].'">'
              .($current && $current['key'] === $key ? '<span class="tag">Your plan</span>' : '<span class="tag fit-tag">Fits you</span>')
              .'<h3>'.e($p['name']).'</h3><div class="tb-price">&#8369;'.$p['price'].' <small>a month</small></div>'
              .'<div class="tb-facts"><div><b>'.$p['classes'].'</b><small>'.($p['classes'] === 1 ? 'class' : 'classes').'</small></div><div><b>'.$p['seats'].'</b><small>learner seats</small></div></div>'
              .'<div><span class="note" style="white-space:nowrap"><b>'.$p['generations'].'</b> generations a week</span><div class="tb-gens">'.str_repeat('<i></i>', $p['generations']).'</div></div>'
              .$btn.'</div>';
      }

      return $out;
  };
  $x = '<button type="button" class="x" data-close aria-label="Close">'.view('learner._badge-icon', ['icon' => 'x', 'class' => 'ico'])->render().'</button>';
  $ico = fn (string $name) => view('learner._badge-icon', ['icon' => $name, 'class' => 'ico'])->render();
@endphp
<dialog id="unlockDlg" class="win" aria-label="Start teaching" data-start="{{ $start }}" @if ($auto) data-auto="1" @endif data-welcomed-url="{{ route('teacher.welcomed') }}">
  <div class="win-in mid">

    {{-- welcome: once, on the first log in --}}
    <section class="win-view" data-view="welcome" data-size="narrow" hidden>
      <header class="win-head"><div class="win-titles"><h2>Welcome to TaraBasa, {{ $tch->user->first_name }}!</h2><p class="win-meta">Your email is confirmed. Look around as long as you like.</p></div>{!! $x !!}</header>
      <div class="win-body">
        <div class="list">
          <div class="item static"><span class="item-ico g">{!! $ico('check') !!}</span><span class="item-body"><span class="item-title">Email confirmed</span><span class="item-sub">Done</span></span></div>
          <div class="item static"><span class="item-ico">{!! $ico('shield-check') !!}</span><span class="item-body"><span class="item-title">Verify your license</span><span class="item-sub">The Administrator checks your PRC ID</span></span></div>
          <div class="item static"><span class="item-ico o">{!! $ico('money') !!}</span><span class="item-body"><span class="item-title">Choose a plan</span><span class="item-sub">After approval, from &#8369;{{ collect($plans)->min('price') }} a month</span></span></div>
        </div>
      </div>
      {{-- Stacked: the main step first and full width, the way out under it, so neither button wraps or sits off to one side. --}}
      <footer class="win-foot stack"><button type="button" class="btn" data-goto="license">{!! $ico('shield-check') !!} Verify my license</button><button type="button" class="btn ghost" data-close>Look around first</button></footer>
    </section>

    {{-- license: send it (also after a rejection, with the reason on top) --}}
    <section class="win-view" data-view="license" data-size="mid" hidden>
      <header class="win-head"><div class="win-titles"><h2>{{ $ls === 'rejected' ? 'Send your license again' : 'Verify your license' }}</h2><p class="win-meta">Only the Administrator sees these. The photos are deleted {{ config('plans.license_photo_days') }} days after the decision.</p></div>{!! $x !!}</header>
      {!! $steps() !!}
      <form method="POST" action="{{ route('teacher.license.submit') }}" enctype="multipart/form-data" class="win-body tb-licform" data-busy="Sending" data-license-form>
        @csrf
        @if ($ls === 'rejected')
          <div class="alert" style="margin-bottom:12px"><span class="alert-ico">{!! $ico('x-circle') !!}</span><div><b>Reason from the Administrator</b><span class="d">{{ $note }}</span></div></div>
        @endif
        @if ($formErr === 'license' && $errors->any())
          <div class="form-error-banner" role="alert">{{ $errors->first() }}</div>
        @endif
        <div class="grid2">
          <div class="field"><label for="lic-no">Registration No.</label><input type="text" id="lic-no" name="license_no" inputmode="numeric" autocomplete="off" value="{{ old('license_no', $ls === 'rejected' ? $tch->license_no : '') }}" required data-lic-need><span class="fhint">As printed on your PRC ID.</span></div>
          <div class="field"><label for="lic-until">Valid until</label><input type="date" id="lic-until" name="license_valid_until" min="{{ now()->addDay()->toDateString() }}" value="{{ old('license_valid_until') }}" required data-lic-need><span class="fhint">An expired card is not accepted.</span></div>
        </div>
        <div class="tb-shots">
          @foreach (['id' => ['id_photo', 'PRC ID, front', 'All four corners, no glare.'], 'selfie' => ['selfie_photo', 'You holding the ID', 'Your face and the card, both clear.']] as $kind => [$field, $title, $tip])
            <div class="tb-shot" data-shot>
              <div class="t"><span>{{ $title }}</span><span class="pill amber" data-shot-state>Needed</span></div>
              <label class="tb-frame" for="lic-{{ $kind }}"><img alt="" hidden data-shot-img><span class="tb-cam" data-shot-cam>{!! $ico('camera') !!}</span><span class="tb-corn"><i></i><i></i><i></i><i></i></span></label>
              <input type="file" class="sr" id="lic-{{ $kind }}" name="{{ $field }}" accept="image/jpeg,image/png,image/webp" capture="environment" data-photo>
              <span class="note tb-tip" data-shot-tip>{{ $tip }}</span>
              <label class="btn small ghost" for="lic-{{ $kind }}" data-shot-btn>{!! $ico('camera') !!} Take or choose</label>
            </div>
          @endforeach
        </div>
        <div class="tb-opt"><span><b>School ID or certificate</b> <span class="opt">optional</span><br><span class="note" data-school-name>Helps the Administrator check your school.</span></span><label class="btn small ghost" for="lic-school">Add file</label><input type="file" class="sr" id="lic-school" name="school_file" accept="image/jpeg,image/png,image/webp,application/pdf" data-school></div>
        <label class="tb-check"><input type="checkbox" name="license_consent" value="1" @checked(old('license_consent')) data-lic-need><span>I am a licensed teacher, this ID is mine, and I agree that the Administrator may look at these photos only to check this, and that they are deleted {{ config('plans.license_photo_days') }} days after the decision. <a href="{{ route('privacy') }}" target="_blank" rel="noopener">Privacy Policy</a></span></label>
      </form>
      <footer class="win-foot"><button type="submit" class="btn" form="" data-lic-send disabled>{!! $ico('paper-plane-tilt') !!} Send for checking</button><button type="button" class="btn ghost spacer" data-close>Later</button></footer>
    </section>

    {{-- resend: the one photo the Administrator asked for --}}
    <section class="win-view" data-view="resend" data-size="narrow" hidden>
      <header class="win-head"><div class="win-titles"><h2>Send a clearer photo</h2><p class="win-meta">Only this photo is sent again. The rest is kept.</p></div>{!! $x !!}</header>
      {!! $steps() !!}
      <form method="POST" action="{{ route('teacher.license.resend') }}" enctype="multipart/form-data" class="win-body" data-busy="Sending" data-resend-form>
        @csrf
        <div class="alert amber" style="margin-bottom:12px"><span class="alert-ico">{!! $ico('camera') !!}</span><div><b>From the Administrator</b><span class="d">{{ $note }}</span></div></div>
        @if ($formErr === 'license' && $errors->any())
          <div class="form-error-banner" role="alert">{{ $errors->first() }}</div>
        @endif
        <div class="tb-shots one">
          <div class="tb-shot" data-shot>
            <div class="t"><span>{{ $askedKind === 'id' ? 'PRC ID, front' : 'You holding the ID' }}</span><span class="pill amber" data-shot-state>Send again</span></div>
            <label class="tb-frame" for="lic-redo"><img alt="" hidden data-shot-img><span class="tb-cam" data-shot-cam>{!! $ico('camera') !!}</span><span class="tb-corn"><i></i><i></i><i></i><i></i></span></label>
            <input type="file" class="sr" id="lic-redo" name="photo" accept="image/jpeg,image/png,image/webp" capture="environment" data-photo>
            <label class="btn small ghost" for="lic-redo" data-shot-btn>{!! $ico('camera') !!} Take or choose</label>
          </div>
        </div>
      </form>
      <footer class="win-foot"><button type="button" class="btn" data-resend-send disabled>Send new photo</button><button type="button" class="btn ghost spacer" data-close>Later</button></footer>
    </section>

    {{-- sent: right after sending --}}
    <section class="win-view" data-view="sent" data-size="narrow" hidden>
      <header class="win-head"><div class="win-titles"><h2>Sent for checking</h2><p class="win-meta">We email you when the Administrator decides.</p></div>{!! $x !!}</header>
      {!! $steps() !!}
      <div class="win-body"><div class="alert green" style="margin:0"><span class="alert-ico">{!! $ico('check') !!}</span><div><b>Your license is with the Administrator</b><span class="d">Usually within 2 school days. Keep looking around: locked buttons show where you are.</span></div></div></div>
      <footer class="win-foot"><button type="button" class="btn" data-close>OK</button></footer>
    </section>

    {{-- waiting: in review, the prices can already be seen --}}
    <section class="win-view" data-view="waiting" data-size="wide" hidden>
      <header class="win-head"><div class="win-titles"><h2>Your license is being checked</h2><p class="win-meta">Sent {{ $tch->license_sent_at?->timezone('Asia/Manila')->format('F j') }}. We email you the result, usually within 2 school days.</p></div>{!! $x !!}</header>
      {!! $steps() !!}
      <div class="win-body"><p class="note" style="margin:0 0 12px">The Administrator compares your photos with your details and checks PRC. You can already look at the plans; choosing opens after approval.</p><div class="tb-plans">{!! $planCards(false) !!}</div></div>
      <footer class="win-foot"><button type="button" class="btn" data-close>OK</button></footer>
    </section>

    {{-- plans: after approval (also to change or renew a plan) --}}
    <section class="win-view" data-view="plans" data-size="wide" hidden>
      <header class="win-head"><div class="win-titles"><h2>{{ $current ? 'Change your plan' : ($tch->plan ? 'Renew your plan' : 'Choose your plan') }}</h2><p class="win-meta">Paid for {{ config('plans.days') }} days. Generations refill every {{ config('plans.refill_day') }}. No automatic charge.</p></div>{!! $x !!}</header>
      @if (! $current){!! $steps() !!}@endif
      <div class="win-body">
        <div class="tb-finder"><label>Learners you teach <b data-out="learn">60</b><input type="range" min="10" max="210" step="5" value="60" data-range="learn"></label><label>Classes you handle <b data-out="cls">2</b><input type="range" min="1" max="6" value="2" data-range="cls"></label></div>
        <div class="tb-plans" data-finder>{!! $planCards($ls === 'verified') !!}</div>
      </div>
      <footer class="win-foot"><span class="note">Every plan includes the reading check, speech scoring, alerts, analytics, reports and repository sharing. Sample prices.</span></footer>
    </section>

    {{-- pay: the demo checkout --}}
    <section class="win-view" data-view="pay" data-size="mid" hidden>
      <header class="win-head"><div class="win-titles"><h2>Demo checkout</h2><p class="win-meta" data-pay-meta>{{ config('plans.days') }} days</p></div>{!! $x !!}</header>
      <form method="POST" action="{{ route('teacher.plan.pay') }}" class="win-body" id="planPayForm" data-busy="Confirming">
        @csrf
        <input type="hidden" name="form" value="plan">
        <input type="hidden" name="plan" value="{{ old('plan', 'plus') }}" data-pay-plan>
        <input type="hidden" name="method" value="{{ old('method', config('plans.methods')[0]) }}" data-pay-method>
        @if ($formErr === 'plan' && $errors->any())
          <div class="form-error-banner" role="alert">{{ $errors->first() }}</div>
        @endif
        <div class="tb-pay">
          <div>
            @foreach (config('plans.methods') as $m)
              <button type="button" class="tb-method" data-method="{{ $m }}" aria-pressed="false"><span class="item-ico">{!! $ico($m === 'Card' ? 'money' : 'phone') !!}</span>{{ $m }} (demo)</button>
            @endforeach
            <div class="alert amber" style="margin:4px 0 0"><span class="alert-ico">{!! $ico('info') !!}</span><div><b>Pretend money</b><span class="d">Nothing is paid and there is nowhere to type a card or account number.</span></div></div>
          </div>
          <div class="tb-receipt">
            @foreach ($plans as $key => $p)
              <div data-receipt="{{ $key }}" hidden>
                <b class="tb-rname">{{ $p['name'] }} plan</b>
                <div class="l"><span>Classes</span><b>{{ $p['classes'] }}</b></div>
                <div class="l"><span>Learner seats</span><b>{{ $p['seats'] }}</b></div>
                <div class="l"><span>Generations a week</span><b>{{ $p['generations'] }}</b></div>
                <div class="l"><span>Runs</span><b>{{ now()->timezone('Asia/Manila')->format('M j') }} to {{ now()->addDays(config('plans.days'))->timezone('Asia/Manila')->format('M j') }}</b></div>
                <div class="l tot"><span>Total</span><span>&#8369;{{ $p['price'] }}</span></div>
              </div>
            @endforeach
          </div>
        </div>
      </form>
      <footer class="win-foot"><button type="submit" form="planPayForm" class="btn" data-pay-btn>Pay with demo money</button><button type="button" class="btn ghost spacer" data-goto="plans">Back to plans</button></footer>
    </section>

    {{-- paid --}}
    <section class="win-view" data-view="paid" data-size="narrow" hidden>
      <header class="win-head"><div class="win-titles"><h2>{{ $current ? $current['name'].' is yours' : 'Your plan' }}</h2><p class="win-meta">These just opened.</p></div>{!! $x !!}</header>
      <div class="win-body">
        @if ($current)
          <div class="tb-unl"><div>{!! $ico('chalkboard-teacher') !!} {{ $current['classes'] }} {{ $current['classes'] === 1 ? 'class' : 'classes' }} and {{ $current['seats'] }} learner seats</div><div>{!! $ico('sparkle') !!} {{ $current['generations'] }} AI generations every week</div><div>{!! $ico('chart-line-up') !!} Analytics and class reports</div></div>
        @endif
      </div>
      <footer class="win-foot"><button type="button" class="btn" data-close>Start teaching</button></footer>
    </section>
  </div>
</dialog>

@push('scripts')
<script>
(function () {
  var dlg = document.getElementById('unlockDlg');
  if (!dlg) { return; }
  var win = dlg.querySelector('.win-in');
  var locked = document.body.getAttribute('data-locked') === '1';
  var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content;

  function size(view) {
    var s = (dlg.querySelector('.win-view[data-view="' + view + '"]') || {}).getAttribute ? dlg.querySelector('.win-view[data-view="' + view + '"]').getAttribute('data-size') : 'mid';
    win.classList.remove('narrow', 'mid', 'wide');
    win.classList.add(s || 'mid');
  }
  // A window opened by itself (the welcome one, on the first log in) puts the keyboard on the window, not on its close button, so
  // no orange ring sits on the X before anyone has touched anything. Tab still reaches every button.
  function park() { win.setAttribute('tabindex', '-1'); win.focus({ preventScroll: true }); }
  function show(view) {
    TB.goto(win, view);
    size(view);
    if (view === 'welcome') {
      fetch(dlg.getAttribute('data-welcomed-url'), { method: 'POST', credentials: 'same-origin', headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' } });
    }
  }
  function start() {
    var s = dlg.getAttribute('data-start');
    return s === 'welcome' || s === 'sent' || s === 'paid' ? (s === 'welcome' ? 'welcome' : s) : s;
  }
  window.TBUnlock = function (view) { show(view || (dlg.getAttribute('data-start') === 'sent' || dlg.getAttribute('data-start') === 'paid' ? 'plans' : start())); TB.open('unlockDlg'); park(); };
  dlg.addEventListener('click', function (e) { var g = e.target.closest('[data-goto]'); if (g) { setTimeout(function () { size(g.getAttribute('data-goto')); }, 0); } });

  // A locked teacher: the buttons that would open a teaching window open this window instead.
  if (locked) {
    var LOCKED = ['newClassDlg', 'genDlg', 'claimDlg', 'releaseDlg'];
    document.addEventListener('click', function (e) {
      var t = e.target.closest('[data-open], a[href*="generate=1"], [data-needs-plan]');
      if (!t) { return; }
      var id = t.getAttribute('data-open');
      if (id && LOCKED.indexOf(id) < 0) { return; }
      e.preventDefault(); e.stopPropagation();
      var s = dlg.getAttribute('data-start');
      show(s === 'welcome' || s === 'sent' ? (s === 'welcome' ? 'license' : 'waiting') : s);
      TB.open('unlockDlg'); park();
    }, true);
  }

  // Photos: made smaller in the browser (at most 1600 pixels, a JPEG), shown, and checked for type and size.
  function prepare(input) {
    var shot = input.closest('[data-shot]') || input.parentNode;
    var file = input.files && input.files[0];
    if (!file) { return; }
    var state = shot.querySelector('[data-shot-state]'), img = shot.querySelector('[data-shot-img]'), cam = shot.querySelector('[data-shot-cam]'), frame = shot.querySelector('.tb-frame');
    if (!/^image\/(jpeg|png|webp)$/.test(file.type)) { state.textContent = 'Use a photo'; state.className = 'pill warn'; input.value = ''; check(); return; }
    state.textContent = 'Checking'; state.className = 'pill amber';
    var scan = document.createElement('span'); scan.className = 'tb-scan'; frame.appendChild(scan);
    var url = URL.createObjectURL(file), pic = new Image();
    pic.onload = function () {
      var max = 1600, w = pic.naturalWidth, h = pic.naturalHeight, k = Math.min(1, max / Math.max(w, h));
      var c = document.createElement('canvas'); c.width = Math.round(w * k); c.height = Math.round(h * k);
      c.getContext('2d').drawImage(pic, 0, 0, c.width, c.height);
      URL.revokeObjectURL(url);
      c.toBlob(function (blob) {
        setTimeout(function () {
          scan.remove();
          if (!blob) { state.textContent = 'Try again'; state.className = 'pill warn'; input.value = ''; check(); return; }
          try { var dt = new DataTransfer(); dt.items.add(new File([blob], 'photo.jpg', { type: 'image/jpeg' })); input.files = dt.files; } catch (x) { /* an older browser sends the original file */ }
          img.src = URL.createObjectURL(blob); img.hidden = false; cam.hidden = true;
          shot.classList.add('ok'); state.textContent = 'Ready'; state.className = 'pill ok';
          var b = shot.querySelector('[data-shot-btn]'); if (b) { b.lastChild.textContent = ' Take again'; }
          check();
        }, 700);
      }, 'image/jpeg', 0.85);
    };
    pic.onerror = function () { scan.remove(); state.textContent = 'Try another'; state.className = 'pill warn'; input.value = ''; check(); };
    pic.src = url;
  }
  function filled(form) {
    var ok = true;
    form.querySelectorAll('[data-lic-need]').forEach(function (f) { if (f.type === 'checkbox' ? !f.checked : !f.value.trim()) { ok = false; } });
    form.querySelectorAll('[data-photo]').forEach(function (f) { if (!(f.files && f.files.length) || !f.closest('[data-shot]').classList.contains('ok')) { ok = false; } });
    return ok;
  }
  function check() {
    var lf = dlg.querySelector('[data-license-form]'), rf = dlg.querySelector('[data-resend-form]');
    var a = dlg.querySelector('[data-lic-send]'), b = dlg.querySelector('[data-resend-send]');
    if (a && lf) { a.disabled = !filled(lf); }
    if (b && rf) { b.disabled = !filled(rf); }
  }
  dlg.addEventListener('change', function (e) {
    if (e.target.matches('[data-photo]')) { prepare(e.target); }
    if (e.target.matches('[data-school]')) { var f = e.target.files[0]; dlg.querySelector('[data-school-name]').textContent = f ? f.name : 'Helps the Administrator check your school.'; }
    check();
  });
  dlg.addEventListener('input', check);
  dlg.addEventListener('click', function (e) {
    if (e.target.closest('[data-lic-send]')) { dlg.querySelector('[data-license-form]').requestSubmit(); }
    if (e.target.closest('[data-resend-send]')) { dlg.querySelector('[data-resend-form]').requestSubmit(); }
  });

  // Plans: the sliders light up the smallest plan that fits; Choose opens the demo checkout.
  var learn = 60, cls = 2;
  function fit() {
    var box = dlg.querySelector('[data-finder]'); if (!box) { return; }
    var best = null;
    box.querySelectorAll('.tb-plan').forEach(function (p) {
      var small = +p.getAttribute('data-seats') < learn || +p.getAttribute('data-classes') < cls;
      p.classList.toggle('tb-small', small);
      p.classList.remove('tb-fit');
      var b = p.querySelector('[data-choose]'); if (b) { b.disabled = small; b.textContent = small ? 'Too small' : 'Choose ' + p.querySelector('h3').textContent; b.classList.toggle('blue', false); b.classList.toggle('ghost', true); }
      if (!small && !best) { best = p; }
    });
    if (best) { best.classList.add('tb-fit'); var bb = best.querySelector('[data-choose]'); if (bb) { bb.classList.add('blue'); bb.classList.remove('ghost'); } }
  }
  dlg.addEventListener('input', function (e) {
    var r = e.target.getAttribute && e.target.getAttribute('data-range'); if (!r) { return; }
    if (r === 'learn') { learn = +e.target.value; } else { cls = +e.target.value; }
    dlg.querySelector('[data-out="' + r + '"]').textContent = e.target.value;
    fit();
  });
  function pick(planKey, method) {
    if (planKey) { dlg.querySelector('[data-pay-plan]').value = planKey; }
    if (method) { dlg.querySelector('[data-pay-method]').value = method; }
    var p = dlg.querySelector('[data-pay-plan]').value, m = dlg.querySelector('[data-pay-method]').value;
    dlg.querySelectorAll('[data-receipt]').forEach(function (r) { r.hidden = r.getAttribute('data-receipt') !== p; });
    dlg.querySelectorAll('[data-method]').forEach(function (b) { b.setAttribute('aria-pressed', b.getAttribute('data-method') === m ? 'true' : 'false'); });
    var name = dlg.querySelector('[data-receipt="' + p + '"] .tb-rname');
    dlg.querySelector('[data-pay-meta]').textContent = (name ? name.textContent : '') + ' · {{ config('plans.days') }} days';
    var total = dlg.querySelector('[data-receipt="' + p + '"] .tot span:last-child');
    dlg.querySelector('[data-pay-btn]').textContent = 'Pay ' + (total ? total.textContent : '') + ' with ' + m;
  }
  dlg.addEventListener('click', function (e) {
    var c = e.target.closest('[data-choose]'); if (c && !c.disabled) { pick(c.getAttribute('data-choose')); show('pay'); return; }
    var m = e.target.closest('[data-method]'); if (m) { pick(null, m.getAttribute('data-method')); }
  });
  fit(); pick();

  if (dlg.getAttribute('data-auto') === '1') { show(dlg.getAttribute('data-start')); TB.open('unlockDlg'); park(); }
  if (locked) {
    // The Activities page opens Generate by itself when asked to (?generate=1): a locked teacher gets this window instead.
    setTimeout(function () { var g = document.getElementById('genDlg'); if (g && g.open) { g.close(); window.TBUnlock(); } }, 0);
  }
})();
</script>
@endpush

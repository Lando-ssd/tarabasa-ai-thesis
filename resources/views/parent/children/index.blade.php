{{--
  My Children: one card per child with their level, points and real day streak, the Learner Code
  (with a copy button), and a shortcut to their progress. Adding or linking a child opens the
  add-a-child steps, which are still their own focused screens.
--}}
@extends('layouts.parent-shell')

@section('title', __('Children').' | TaraBasa AI')

@section('content')
<h1>{{ __('My children') }}</h1>
<p class="sub">{{ __("Keep track of each child's reading in one place. Give a child their Learner Code so they can log in.") }}</p>

@if (session('status'))
  <div class="flash">{{ session('status') }}</div>
@endif

@if ($learners->isEmpty())
  <div class="card empty-hero">
    <div class="empty-ico">@include('learner._badge-icon', ['icon' => 'users-three', 'class' => 'ico'])</div>
    <h2>{{ __('Add your first child') }}</h2>
    <p>{{ __('Create a profile for your child to get their own Learner Code and PIN. No class or teacher is needed to get started.') }}</p>
    <div class="actions">
      <a href="{{ route('parent.children.create') }}" class="btn">{{ __('Add your child') }}</a>
      <a href="{{ route('parent.children.link') }}" class="btn ghost">{{ __("Link an existing child's account") }}</a>
    </div>
  </div>
@else
  <div class="grid3">
    @foreach ($learners as $learner)
      <div class="card child-card">
        <div class="child-top">
          @include('parent._avatar', ['learner' => $learner, 'class' => 'focus-av'])
          <div>
            <h3>{{ $learner->first_name }}</h3>
            <div class="g">{{ __($learner->grade_level) }} &middot; {{ $learner->schoolClass->name ?? __('Not in a class yet') }}</div>
          </div>
        </div>
        <div class="pills">
          @php $step = \App\Support\ParentInsights::step($learner); @endphp
          <span class="pill {{ $step['class'] }}">{{ __($step['pill']) }}</span>
          <span class="pill">@include('learner._badge-icon', ['icon' => 'star', 'class' => 'ico']) {{ __(':count points', ['count' => $learner->points]) }}</span>
          <span class="pill">@include('learner._badge-icon', ['icon' => 'fire', 'class' => 'ico']) {{ $learner->readingDayStreak() === 1 ? __('1 day in a row') : __(':count days in a row', ['count' => $learner->readingDayStreak()]) }}</span>
          @if ($learner->learning_style)<span class="pill">{{ $learner->learning_style }}</span>@endif
        </div>
        <div class="code-row">
          <div><small>{{ __('Learner code') }}</small><code>{{ $learner->learner_code }}</code></div>
          <button class="btn ghost small copy" type="button" data-copy="{{ $learner->learner_code }}">@include('learner._badge-icon', ['icon' => 'copy', 'class' => 'ico']) {{ __('Copy') }}</button>
          <button class="btn ghost small" type="button" data-qr-open="qr-{{ $learner->id }}">@include('learner._badge-icon', ['icon' => 'qr-code', 'class' => 'ico']) QR</button>
        </div>
        <dialog id="qr-{{ $learner->id }}" class="qr-dlg" aria-label="{{ __('QR code for :name', ['name' => $learner->first_name]) }}">
          <div class="qr-in">
            <button type="button" class="qr-x" data-qr-close aria-label="{{ __('Close') }}">@include('learner._badge-icon', ['icon' => 'x', 'class' => 'ico'])</button>
            <h3>{{ __(":name's QR code", ['name' => $learner->first_name]) }}</h3>
            <div class="qr-img">{!! \App\Support\LearnerQr::svg($learner->learner_code, 320) !!}</div>
            <code class="qr-code">{{ $learner->learner_code }}</code>
            <p>{{ __("Show this to :name's teacher. They scan it with TaraBasa (Add learner) to put :name in the class, instead of typing the code. It holds the code only, never the PIN.", ['name' => $learner->first_name]) }}</p>
            <div class="qr-actions">
              <a class="btn small" href="{{ route('parent.children.card', $learner) }}" target="_blank" rel="noopener">@include('learner._badge-icon', ['icon' => 'printer', 'class' => 'ico']) {{ __('Print card') }}</a>
              <button type="button" class="btn ghost small" data-qr-close>{{ __('Close') }}</button>
            </div>
          </div>
        </dialog>
        @php $chk = $learner->readingChecks->whereNotNull('finished_at')->sortByDesc('finished_at')->first(); @endphp
        @if ($chk)
          @php $why = \App\Support\CheckExplanation::build($chk, $learner); @endphp
          <button type="button" class="btn small check-btn" data-qr-open="chk-{{ $learner->id }}">@include('learner._badge-icon', ['icon' => 'list-checks', 'class' => 'ico']) {{ __('Why this step') }}</button>
          <dialog id="chk-{{ $learner->id }}" class="qr-dlg chk-dlg" aria-labelledby="chk-title-{{ $learner->id }}" @if (request('check') == $learner->id) data-open @endif>
            <div class="qr-in chk-in">
              <button type="button" class="qr-x" data-qr-close aria-label="{{ __('Close') }}">@include('learner._badge-icon', ['icon' => 'x', 'class' => 'ico'])</button>
              <span class="wy-eyebrow">{{ $why['eyebrow'] }}</span>
              <h3 id="chk-title-{{ $learner->id }}">{{ $why['title'] }}</h3>
              @include('parent.children._why-step', ['why' => $why])
              <div class="qr-actions"><button type="button" class="btn ghost small" data-qr-close>{{ $why['headings']['close'] }}</button></div>
            </div>
          </dialog>
        @elseif ($learner->mastery_level === null)
          <p class="check-wait">{{ __(':name has not done the first reading check yet. :name does it the first time they sign in, and you will see the result here.', ['name' => $learner->first_name]) }}</p>
        @endif
        {{-- The words this child missed. A guardian may remove one only while the child has no teacher. --}}
        @php
          $bank = $wordBanks[$learner->id] ?? collect();
          $canRemove = $myWords->guardianMayRemove($learner);
        @endphp
        @if ($bank->isNotEmpty() && ($canRemove || $bank->whereNull('removed_at')->isNotEmpty()))
          <button type="button" class="btn ghost small check-btn" data-qr-open="mw-{{ $learner->id }}">@include('learner._badge-icon', ['icon' => 'book-open', 'class' => 'ico']) {{ __('Words to practise') }} ({{ $bank->whereNull('removed_at')->count() }})</button>
          <dialog id="mw-{{ $learner->id }}" class="qr-dlg mw-dlg" aria-labelledby="mw-title-{{ $learner->id }}" @if (request('words') == $learner->id) data-open @endif>
            <div class="qr-in mw-in">
              <button type="button" class="qr-x" data-qr-close aria-label="{{ __('Close') }}">@include('learner._badge-icon', ['icon' => 'x', 'class' => 'ico'])</button>
              <h3 id="mw-title-{{ $learner->id }}">{{ __(":name's words", ['name' => $learner->first_name]) }}</h3>
              <p>{{ $canRemove ? __('Remove a word that was heard wrong.') : __('Only the teacher can remove a word.') }}</p>
              <ul class="mw-plist">
                @foreach ($bank->sortBy(fn ($e) => $e->removed_at === null ? 0 : 1) as $entry)
                  @php $how = $myWords->howItWasMissed($entry); @endphp
                  @continue($entry->removed_at !== null && ! $canRemove)
                  <li class="{{ $entry->removed_at ? 'off' : '' }}">
                    <div>
                      <b>{{ $entry->word }}</b>
                      <span>@if ($entry->removed_at){{ __('Removed') }}@elseif ($how['kind'] === 'heard'){{ __('Heard “:word”', ['word' => $how['heard']]) }}@elseif ($how['kind'] === 'skipped'){{ __('Skipped') }}@elseif ($how['kind'] === 'pieces'){{ __('Read in two parts') }}@else{{ __('Missed') }}@endif</span>
                    </div>
                    @if ($canRemove)
                      <form method="POST" action="{{ route($entry->removed_at ? 'parent.children.words.restore' : 'parent.children.words.remove', [$learner, $entry]) }}">
                        @csrf
                        <button type="submit" class="btn ghost small" aria-label="{{ $entry->removed_at ? __('Undo removing :word', ['word' => $entry->word]) : __('Remove :word', ['word' => $entry->word]) }}">{{ $entry->removed_at ? __('Undo') : __('Remove') }}</button>
                      </form>
                    @endif
                  </li>
                @endforeach
              </ul>
              @if ($canRemove)<p>{{ __('Scores stay the same.') }}</p>@endif
            </div>
          </dialog>
        @endif
        <div class="foot">
          <a href="{{ route('parent.progress', ['learner_id' => $learner->id]) }}" class="btn ghost small">{{ __('See progress') }}</a>
          <button type="button" class="btn ghost small" data-qr-open="pin-{{ $learner->id }}">@include('learner._badge-icon', ['icon' => 'key', 'class' => 'ico']) {{ __('New PIN') }}</button>
        </div>
        <div class="rm-row"><button type="button" class="rm-link" data-qr-open="rm-{{ $learner->id }}">{{ __("Archive :name's profile", ['name' => $learner->first_name]) }}</button></div>

        {{-- Forgot the PIN? A guardian makes a new one. The rules (password again, 3 a day, no easy PINs) are enforced by LearnerPinService; this only asks nicely. --}}
        @php
          $madePin = session('new_pin');
          $madeForThis = is_array($madePin) && ($madePin['learner_id'] ?? null) === $learner->id ? $madePin['pin'] : null;
          $formFailed = (string) old('pin_form') === (string) $learner->id && $errors->any();
        @endphp
        <dialog id="pin-{{ $learner->id }}" class="qr-dlg pin-dlg" aria-labelledby="pin-title-{{ $learner->id }}" @if ($madeForThis || $formFailed) data-open @endif>
          <div class="qr-in pin-in">
            <button type="button" class="qr-x" data-qr-close aria-label="{{ __('Close') }}">@include('learner._badge-icon', ['icon' => 'x', 'class' => 'ico'])</button>

            @if ($madeForThis)
              <h3 id="pin-title-{{ $learner->id }}">{{ __(":name's new PIN", ['name' => $learner->first_name]) }}</h3>
              <div class="pin-digits" role="img" aria-label="{{ __('New PIN') }}: {{ implode(' ', str_split($madeForThis)) }}">
                @foreach (str_split($madeForThis) as $digit)<span>{{ $digit }}</span>@endforeach
              </div>
              <p class="pin-warn"><b>{{ __('Tell :name now, or write it down.', ['name' => $learner->first_name]) }}</b> {{ __('For safety, TaraBasa cannot show this PIN again.') }}</p>
              <ul class="pin-notes">
                <li>{{ __('The old PIN does not work any more.') }}</li>
                <li>{{ __(':name is signed out on any other device.', ['name' => $learner->first_name]) }}</li>
                <li>{{ __(':name can type the new PIN right away.', ['name' => $learner->first_name]) }}</li>
              </ul>
              <div class="qr-actions"><button type="button" class="btn small" data-qr-close>{{ __('Done') }}</button></div>
            @else
              <h3 id="pin-title-{{ $learner->id }}">{{ __('New PIN for :name', ['name' => $learner->first_name]) }}</h3>
              <p class="pin-lead">{{ __('Forgot the PIN? Make a new one. The old PIN stops working right away.') }}</p>

              <form method="POST" action="{{ route('parent.children.pin', $learner) }}" class="pin-form" autocomplete="off" novalidate>
                @csrf
                <input type="hidden" name="pin_form" value="{{ $learner->id }}">
                @php $mode = $formFailed ? old('mode', 'generate') : 'generate'; @endphp

                <div class="pin-modes" role="radiogroup" aria-label="{{ __('How to make the new PIN') }}">
                  <label class="pin-mode"><input type="radio" name="mode" value="generate" @checked($mode === 'generate')><span><b>{{ __('Make one for me') }}</b><small>{{ __('We pick a random PIN and show it once.') }}</small></span></label>
                  <label class="pin-mode"><input type="radio" name="mode" value="choose" @checked($mode === 'choose')><span><b>{{ __("I'll choose one") }}</b><small>{{ __('Four numbers :name can remember.', ['name' => $learner->first_name]) }}</small></span></label>
                </div>

                <div class="pin-choose" @if ($mode !== 'choose') hidden @endif>
                  <div class="pin-pair">
                    <label>{{ __('New PIN') }}<input type="text" name="pin" inputmode="numeric" pattern="[0-9]*" maxlength="4" autocomplete="off" placeholder="{{ __('4 numbers') }}" class="@if ($formFailed && $errors->has('pin')) error @endif"></label>
                    <label>{{ __('Again') }}<input type="text" name="pin_confirmation" inputmode="numeric" pattern="[0-9]*" maxlength="4" autocomplete="off" placeholder="{{ __('Type it again') }}" class="@if ($formFailed && $errors->has('pin_confirmation')) error @endif"></label>
                  </div>
                  <p class="pin-hint">{{ __('Not allowed: four of the same number (1111) or a run (1234, 4321), or the PIN :name has now.', ['name' => $learner->first_name]) }}</p>
                </div>

                <label class="pin-pw">{{ __('Your TaraBasa password') }} <small>{{ __('so we know it is you') }}</small>
                  <input type="password" name="password" autocomplete="current-password" required class="@if ($formFailed && $errors->has('password')) error @endif">
                </label>

                @if ($formFailed)
                  @foreach (['password', 'pin', 'pin_confirmation', 'mode'] as $field)
                    @if ($errors->has($field))<div class="flash error pin-err" role="alert">{{ $errors->first($field) }}</div>@endif
                  @endforeach
                @endif

                <p class="pin-hint">{{ __('You can make up to 3 new PINs a day for each child. The other guardians are told when a PIN changes.') }}</p>
                <div class="qr-actions">
                  <button type="submit" class="btn small" data-pin-submit>{{ __('Make a new PIN') }}</button>
                  <button type="button" class="btn ghost small" data-qr-close>{{ __('Cancel') }}</button>
                </div>
              </form>
            @endif
          </div>
        </dialog>

        {{-- Archive the child: hidden, signed out and kept; any linked guardian can restore. Erasing for good is the Admin's, on a written request. ArchiveService holds the rules. --}}
        <dialog id="rm-{{ $learner->id }}" class="qr-dlg pin-dlg" aria-labelledby="rm-title-{{ $learner->id }}">
          <div class="qr-in pin-in">
            <button type="button" class="qr-x" data-qr-close aria-label="{{ __('Close') }}">@include('learner._badge-icon', ['icon' => 'x', 'class' => 'ico'])</button>
            <h3 id="rm-title-{{ $learner->id }}">{{ __('Archive :name?', ['name' => $learner->first_name]) }}</h3>
            <ul class="arch-points">
              <li>@include('learner._badge-icon', ['icon' => 'lock-simple', 'class' => 'ico']) {{ __(':name cannot sign in while archived, and leaves the class.', ['name' => $learner->first_name]) }}</li>
              <li>@include('learner._badge-icon', ['icon' => 'books', 'class' => 'ico']) {{ __('Readings, badges and words are kept.') }}</li>
              <li>@include('learner._badge-icon', ['icon' => 'arrow-counter-clockwise', 'class' => 'ico']) {{ __('Restore any time from Archived children.') }}</li>
              <li>@include('learner._badge-icon', ['icon' => 'shield-check', 'class' => 'ico']) {{ __('To erase for good, ask the administrator in writing.') }}</li>
            </ul>
            <form method="POST" action="{{ route('parent.children.archive', $learner) }}" class="erase-form" autocomplete="off">
              @csrf
              <div class="qr-actions">
                <button type="submit" class="btn small" data-erase-submit>{{ __('Archive :name', ['name' => $learner->first_name]) }}</button>
                <button type="button" class="btn ghost small" data-qr-close>{{ __('Cancel') }}</button>
              </div>
            </form>
          </div>
        </dialog>
      </div>
    @endforeach
  </div>

  <div class="actions" style="margin-top:22px">
    <a href="{{ route('parent.children.create') }}" class="btn">@include('learner._badge-icon', ['icon' => 'plus-circle', 'class' => 'ico']) {{ __('Add another child') }}</a>
    <a href="{{ route('parent.children.link') }}" class="btn ghost">@include('learner._badge-icon', ['icon' => 'link-simple', 'class' => 'ico']) {{ __('Link an existing child') }}</a>
  </div>
@endif

@include('parent.children._archived')
@endsection

@push('scripts')
<script>
  // The QR window of each child: opens from the QR button, closes with Close, Escape or a tap outside.
  document.querySelectorAll('[data-qr-open]').forEach(function (button) {
    button.addEventListener('click', function () { var d = document.getElementById(button.dataset.qrOpen); if (d && d.showModal) { d.showModal(); } });
  });
  document.querySelectorAll('dialog.qr-dlg').forEach(function (d) {
    d.addEventListener('click', function (e) { if (e.target === d || e.target.closest('[data-qr-close]')) { d.close(); } });
  });

  // A "New PIN" window that has a result or an error to show opens by itself when the page loads.
  document.querySelectorAll('dialog[data-open]').forEach(function (d) { if (d.showModal) { d.showModal(); } });

  // The New PIN form: the PIN boxes only show for "I'll choose one", only numbers can be typed, and one press sends it once.
  document.querySelectorAll('.pin-form').forEach(function (form) {
    var choose = form.querySelector('.pin-choose');
    var submit = form.querySelector('[data-pin-submit]');
    function sync() {
      var mode = form.querySelector('input[name="mode"]:checked').value;
      choose.hidden = mode !== 'choose';
      submit.textContent = mode === 'choose' ? {{ \Illuminate\Support\Js::from(__('Save new PIN')) }} : {{ \Illuminate\Support\Js::from(__('Make a new PIN')) }};
    }
    form.querySelectorAll('input[name="mode"]').forEach(function (r) { r.addEventListener('change', sync); });
    form.querySelectorAll('input[name="pin"], input[name="pin_confirmation"]').forEach(function (i) {
      i.addEventListener('input', function () { i.value = i.value.replace(/\D/g, '').slice(0, 4); });
    });
    form.addEventListener('submit', function () { submit.disabled = true; submit.textContent = {{ \Illuminate\Support\Js::from(__('Working...')) }}; });
    sync();
  });

  // The Remove window: one press sends it once.
  document.querySelectorAll('.erase-form').forEach(function (form) {
    var submit = form.querySelector('[data-erase-submit]');
    form.addEventListener('submit', function () { submit.disabled = true; submit.textContent = {{ \Illuminate\Support\Js::from(__('Working...')) }}; });
  });

  // The copy buttons: copy the Learner Code, and say so on the button for a moment.
  document.querySelectorAll('[data-copy]').forEach(function (button) {
    button.addEventListener('click', function () {
      var label = button.lastChild;
      var done = function () { var old = label.textContent; label.textContent = ' ' + {{ \Illuminate\Support\Js::from(__('Copied')) }}; setTimeout(function () { label.textContent = old; }, 1600); };
      try { navigator.clipboard.writeText(button.dataset.copy).then(done, done); } catch (e) { done(); }
    });
  });
</script>
@endpush

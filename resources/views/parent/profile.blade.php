{{--
  My Profile (Parent): name and contact number, and a password change that needs the current
  password. Email is the login and is not editable here. On a phone, the log out button lives at
  the bottom of this page (the desktop menu bar has its own).
--}}
@extends('layouts.parent-shell')

@section('title', __('Profile').' | TaraBasa AI')

@section('content')
<div class="head-row">
  <div class="head-av">{{ mb_strtoupper(mb_substr($user->first_name, 0, 1)) }}{{ mb_strtoupper(mb_substr($user->last_name, 0, 1)) }}@if ($user->photo_version)<img src="{{ $user->photoUrl() }}" alt="" onerror="this.style.display='none'">@endif</div>
  <div>
    <h1 style="margin:0">{{ __('My profile') }}</h1>
    <div class="note">{{ $user->email }}</div>
  </div>
</div>

@if (session('status'))
  <div class="flash">{{ session('status') }}</div>
@endif

@include('partials.profile-photo-card', ['user' => $user])

<div class="profile-grid">
  <div class="card">
    <p class="card-title">{{ __('Personal information') }}</p>
    <p class="card-sub">{{ __("Your name and contact number. Your email is your login and can't be changed here.") }}</p>

    @if ($errors->any() && $errors->hasAny(['first_name', 'last_name', 'suffix', 'middle_initial', 'contact_number']))
      <div class="form-error-banner">{{ __('Please fix the highlighted fields below.') }}</div>
    @endif

    <form method="POST" action="{{ route('profile.update') }}">
      @csrf
      @method('PUT')

      <div class="name-row four">
        <div class="field">
          <label for="first_name">{{ __('First name') }}</label>
          <input type="text" name="first_name" id="first_name" value="{{ old('first_name', $user->first_name) }}" class="@error('first_name') error @enderror" required>
          @error('first_name') <span class="field-error">{{ $message }}</span> @enderror
        </div>
        <div class="field">
          <label for="middle_initial">{{ __('M.I.') }} <span class="opt">{{ __('optional') }}</span></label>
          <input type="text" name="middle_initial" id="middle_initial" maxlength="5" value="{{ old('middle_initial', $user->middle_initial) }}" class="@error('middle_initial') error @enderror">
          @error('middle_initial') <span class="field-error">{{ $message }}</span> @enderror
        </div>
        <div class="field">
          <label for="last_name">{{ __('Last name') }}</label>
          <input type="text" name="last_name" id="last_name" value="{{ old('last_name', \App\Support\NameSuffix::split($user->last_name)[0]) }}" class="@error('last_name') error @enderror" required>
          @error('last_name') <span class="field-error">{{ $message }}</span> @enderror
        </div>
        <div class="field">
          <label for="suffix">{{ __('Suffix') }}</label>
          <select name="suffix" id="suffix">
            <option value="">{{ __('None') }}</option>
            @foreach (\App\Support\NameSuffix::CHOICES as $choice)
              <option value="{{ $choice }}" @selected(old('suffix', \App\Support\NameSuffix::split($user->last_name)[1]) === $choice)>{{ $choice }}</option>
            @endforeach
          </select>
        </div>
      </div>

      <div class="field">
        <label for="contact_number">{{ __('Contact number') }} <span class="opt">{{ __('optional') }}</span></label>
        <input type="text" name="contact_number" id="contact_number" placeholder="e.g. 0917 123 4567" value="{{ old('contact_number', $user->contact_number) }}" class="@error('contact_number') error @enderror">
        @error('contact_number') <span class="field-error">{{ $message }}</span> @enderror
      </div>

      <div class="field">
        <label for="email">{{ __('Email') }}</label>
        <input type="email" id="email" value="{{ $user->email }}" readonly>
      </div>

      <button type="submit" class="btn">{{ __('Save changes') }}</button>
    </form>
  </div>

  <div class="card">
    <p class="card-title">{{ __('Change password') }}</p>
    <p class="card-sub">{{ __('Enter your current password to set a new one.') }}</p>

    @if ($errors->any() && $errors->hasAny(['current_password', 'password']))
      <div class="form-error-banner">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ route('profile.password.update') }}">
      @csrf
      @method('PUT')

      <div class="field">
        <label for="current_password">{{ __('Current password') }}</label>
        <input type="password" name="current_password" id="current_password" placeholder="{{ __('Your current password') }}" class="@error('current_password') error @enderror" required>
        @error('current_password') <span class="field-error">{{ $message }}</span> @enderror
      </div>
      <div class="field">
        <label for="password">{{ __('New password') }}</label>
        <input type="password" name="password" id="password" placeholder="{{ __('At least 8 characters') }}" class="@error('password') error @enderror" required>
        @error('password') <span class="field-error">{{ $message }}</span> @enderror
      </div>
      <div class="field">
        <label for="password_confirmation">{{ __('Confirm new password') }}</label>
        <input type="password" name="password_confirmation" id="password_confirmation" placeholder="{{ __('Type your new password again') }}" required>
      </div>

      <button type="submit" class="btn">{{ __('Change password') }}</button>
    </form>
  </div>
</div>

{{-- Where to read what this account agreed to. The wording lives on the legal pages; this only links to them. --}}
<div class="card" style="margin-top:16px">
  <p class="card-title">{{ __('Privacy and terms') }}</p>
  <p class="card-sub">{{ __('What TaraBasa AI keeps, what you agreed to, and how to ask for something to be removed.') }}</p>
  <p style="margin:0">
    <a href="{{ route('privacy') }}">Privacy Policy</a> &nbsp;&middot;&nbsp;
    <a href="{{ route('terms') }}">Terms of Use</a> &nbsp;&middot;&nbsp;
    <a href="{{ route('cookies') }}">Cookie Policy</a> &nbsp;&middot;&nbsp;
    <a href="{{ route('refunds') }}">Refund Policy</a>@if (auth()->user()?->user_type === 'Parent') &nbsp;&middot;&nbsp;
    <a href="{{ route('consent') }}">Parent and Guardian Consent</a>@endif
  </p>
</div>

{{-- Archive my account. Hidden and signed out everywhere; signing in again brings it back. ArchiveService holds the rules; erasing for good is the Admin's, on a written request. --}}
<div class="card erase-card" id="archive" style="margin-top:16px">
  <p class="card-title">{{ __('Archive my account') }}</p>
  <ul class="erase-list">
    @foreach ($archive['lines'] as $line)<li>{{ $line }}</li>@endforeach
  </ul>
  <button type="button" class="btn ghost" id="openErase">{{ __('Archive my account') }}</button>
</div>

<dialog id="eraseDlg" class="qr-dlg pin-dlg" aria-labelledby="erase-title">
  <div class="qr-in pin-in">
    <button type="button" class="qr-x" data-qr-close aria-label="{{ __('Close') }}">@include('learner._badge-icon', ['icon' => 'x', 'class' => 'ico'])</button>
    <h3 id="erase-title">{{ __('Archive your account?') }}</h3>
    <p class="pin-lead">{{ __('You will be signed out everywhere. Sign in again to bring it back.') }}</p>
    <form method="POST" action="{{ route('profile.archive') }}" class="erase-form" autocomplete="off">
      @csrf
      <div class="qr-actions">
        <button type="submit" class="btn small" data-erase-submit>{{ __('Archive my account') }}</button>
        <button type="button" class="btn ghost small" data-qr-close>{{ __('Cancel') }}</button>
      </div>
    </form>
  </div>
</dialog>

<form method="POST" action="{{ route('logout') }}" class="phone-only" style="margin-top:22px">
  @csrf
  <button type="submit" class="btn ghost">@include('learner._badge-icon', ['icon' => 'sign-out', 'class' => 'ico']) {{ __('Log out') }}</button>
</form>
@endsection

@push('scripts')
<script>
  // The archive window: opens from its button, closes with Close, Escape or a tap outside; one press sends it once.
  (function () {
    var dlg = document.getElementById('eraseDlg');
    if (!dlg || !dlg.showModal) { return; }
    document.getElementById('openErase').addEventListener('click', function () { dlg.showModal(); });
    dlg.addEventListener('click', function (e) { if (e.target === dlg || e.target.closest('[data-qr-close]')) { dlg.close(); } });
    if (dlg.hasAttribute('data-open')) { dlg.showModal(); }
    var form = dlg.querySelector('.erase-form');
    var submit = form.querySelector('[data-erase-submit]');
    form.addEventListener('submit', function () { submit.disabled = true; submit.textContent = {{ \Illuminate\Support\Js::from(__('Working...')) }}; });
  })();

  // A real saving state on each form, so a second tap cannot double submit.
  document.querySelectorAll('.profile-grid form').forEach(function (form) {
    form.addEventListener('submit', function () {
      var button = form.querySelector('button[type="submit"]');
      if (!button) { return; }
      button.disabled = true;
      button.textContent = {{ \Illuminate\Support\Js::from(__('Saving')) }};
    });
  });
</script>
@endpush

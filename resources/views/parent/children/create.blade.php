@php
  $screen = \App\Services\ParentScreenSettings::of(auth()->user());
  // The child's name replaces these words as it is typed (class child-name-ref), in whichever language the screen is.
  $child = '<span class="child-name-ref">'.e(__('your child')).'</span>';
  $childStart = '<span class="child-name-ref">'.e(__('Your child')).'</span>';
@endphp
<!DOCTYPE html>
<html lang="{{ $screen['language'] }}" data-text="{{ $screen['textSize'] }}">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>{{ __('Add your child') }} | TaraBasa AI</title>
<link rel="stylesheet" href="{{ asset('css/fonts.css') }}?v={{ substr(md5_file(public_path('css/fonts.css')), 0, 10) }}">
<link href="{{ asset('vendor/cropper-1.6.2.min.css') }}" rel="stylesheet">
<link rel="stylesheet" href="{{ asset('css/parent-focus.css') }}?v={{ substr(md5_file(public_path('css/parent-focus.css')), 0, 12) }}">
</head>
<body>
<div class="shell">
  <a href="{{ route('parent.children.index') }}" class="back-link" id="backLink">
    <svg width="16" height="16" viewBox="0 0 24 24" fill="none"><path d="M15 6l-6 6 6 6" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>
    {{ __('Back') }}
  </a>

  <div class="progress-wrap" id="progressWrap">
    <div class="progress-track"><div class="progress-fill" id="progressFill" style="width:25%"></div></div>
    <div class="progress-label" id="progressLabel">{{ __('Step :n of :total', ['n' => 1, 'total' => 4]) }}</div>
  </div>

  <div class="card">
    <form method="POST" action="{{ route('parent.children.store') }}" id="wizardForm" enctype="multipart/form-data">
      @csrf

      @if ($errors->any())
        {{-- Only first_name/last_name have dedicated inline slots below —
             this catches everything else (avatar_photo, PIN)
             so a server-side rejection is never silent, even though the
             wizard always reopens on step 1. --}}
        <div class="inline-error">{{ $errors->first() }}</div>
      @endif

      <div class="step" id="step1">
        <div class="step-eyebrow">{{ __("Let's get started") }}</div>
        <h1>{{ __("What's your child's name?") }}</h1>
        <p class="sub">{{ __("This is how they'll appear on your dashboard and to their teacher.") }}</p>
        <div class="name-row">
          <div class="field full">
            <label for="first_name">{{ __('First name') }}</label>
            <input type="text" name="first_name" id="first_name" placeholder="e.g. Miguel" value="{{ old('first_name') }}">
            @error('first_name') <div class="field-error">{{ $message }}</div> @enderror
          </div>
          <div class="field">
            <label for="middle_name">{{ __('Middle name') }} <span class="optional-tag">{{ __('optional') }}</span></label>
            <input type="text" name="middle_name" id="middle_name" placeholder="e.g. Santos" value="{{ old('middle_name') }}">
          </div>
          <div class="field">
            <label for="last_name">{{ __('Last name') }}</label>
            <input type="text" name="last_name" id="last_name" placeholder="e.g. Cruz" value="{{ old('last_name') }}">
            @error('last_name') <div class="field-error">{{ $message }}</div> @enderror
          </div>
          <div class="field">
            <label for="suffix">{{ __('Suffix') }} <span class="optional-tag">{{ __('optional') }}</span></label>
            <select name="suffix" id="suffix">
              <option value="">{{ __('None') }}</option>
              @foreach (\App\Support\NameSuffix::CHOICES as $choice)
                <option value="{{ $choice }}" @selected(old('suffix') === $choice)>{{ $choice }}</option>
              @endforeach
            </select>
          </div>
        </div>
        <div class="field">
          <label for="grade_level">{{ __('Grade level') }}</label>
          <select name="grade_level" id="grade_level">
            <option value="Grade 1">{{ __('Grade 1') }}</option>
            <option value="Grade 2">{{ __('Grade 2') }}</option>
            <option value="Grade 3">{{ __('Grade 3') }}</option>
          </select>
        </div>
      </div>

      <div class="step step-hidden" id="step2">
        <div class="step-eyebrow">{{ __('Give them an identity') }}</div>
        <h1>{{ __('Choose an avatar') }}</h1>
        <p class="sub">{!! __('Pick a character for :child, or use a real photo instead.', ['child' => $child]) !!}</p>

        <div class="avatar-mode-toggle">
          <button type="button" class="mode-tab selected" id="modePresetTab">{{ __('Choose a character') }}</button>
          <button type="button" class="mode-tab" id="modePhotoTab">{{ __('Upload a photo') }}</button>
        </div>

        <div id="presetPanel">
          <div class="avatar-grid" id="avatarGrid">
            @foreach ($avatars as $i => $avatar)
              <div class="avatar-opt @if($i === 0) selected @endif" data-avatar="{{ $avatar }}">{{ $avatar }}</div>
            @endforeach
          </div>
        </div>

        <div id="photoPanel" class="step-hidden">
          <div id="photoPickPrompt">
            <button type="button" class="photo-toggle" id="photoPickBtn">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none"><rect x="3" y="5" width="18" height="14" rx="2" stroke="currentColor" stroke-width="1.8"/><circle cx="12" cy="12" r="3.2" stroke="currentColor" stroke-width="1.8"/><path d="M8 5l1.3-2h5.4L16 5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
              {{ __('Choose a photo from your device') }}
            </button>
            <input type="file" id="photoPicker" accept="image/jpeg,image/png,image/webp" style="display:none;">
          </div>

          <div id="cropPanel" class="step-hidden">
            <div class="cropper-frame"><img id="cropperImage" src="" alt="{{ __('Photo to crop') }}"></div>
            <div class="photo-actions">
              <button type="button" class="btn-primary-sm" id="useCropBtn">{{ __('Use this photo') }}</button>
              <button type="button" class="btn-ghost-sm" id="retakeBtn">{{ __('Choose a different photo') }}</button>
            </div>
          </div>

          <div id="photoPreviewPanel" class="step-hidden" style="text-align:center;">
            <img id="photoPreviewImg" src="" alt="{{ __('Cropped preview') }}" class="photo-preview-circle">
            <button type="button" class="btn-ghost-sm" id="changePhotoBtn" style="flex:none; padding-left:18px; padding-right:18px;">{{ __('Choose a different photo') }}</button>
          </div>

          <div class="field-error" id="photoError" style="display:none;"></div>
        </div>

        <input type="hidden" name="avatar_id" id="avatar_id" value="{{ $avatars[0] }}">
        <input type="file" name="avatar_photo" id="avatarPhotoRealInput" style="display:none;">
      </div>

      <div class="step step-hidden" id="step3">
        <div class="step-eyebrow">{{ __('Getting to know them') }}</div>
        <h1>{!! __('What helps :child learn?', ['child' => $child]) !!}</h1>
        <p class="sub">{!! __('Both are optional. They help the teacher get to know :child.', ['child' => $child]) !!}</p>
        <div class="field">
          <label>{!! __('What helps :child most?', ['child' => $child]) !!} <span class="optional-tag">{{ __('choose any') }}</span></label>
          <div class="chiprow" id="supportChips">
            @foreach (\App\Http\Controllers\LearnerController::SUPPORTS as $key => $label)
              <label class="chip"><input type="checkbox" name="supports[]" value="{{ $key }}"><span>{{ __($label) }}</span></label>
            @endforeach
          </div>
          <p class="field-hint">{{ __('These switch on supports such as voice help and hints.') }}</p>
        </div>
        <div class="field">
          <label>{!! __('Topics :child likes', ['child' => $child]) !!} <span class="optional-tag">{{ __('choose any') }}</span></label>
          <div class="chiprow" id="interestChips">
            @foreach (\App\Models\PracticeTopic::options() as $key => $label)
              <label class="chip"><input type="checkbox" name="interests[]" value="{{ $key }}"><span>{{ __($label) }}</span></label>
            @endforeach
          </div>
        </div>
      </div>

      <div class="step step-hidden" id="step4">
        <div class="step-eyebrow">{{ __('Last step') }}</div>
        <h1>{{ __('Set a 4 digit PIN') }}</h1>
        <p class="sub">{!! __(':start will use this PIN, along with their avatar, to open their own dashboard, with no typing needed. Not four of the same number (1111) and not a run (1234 or 4321).', ['start' => $childStart]) !!}</p>
        <div class="pin-boxes" id="pinBoxes">
          <div class="pin-box" data-i="0"></div>
          <div class="pin-box" data-i="1"></div>
          <div class="pin-box" data-i="2"></div>
          <div class="pin-box" data-i="3"></div>
        </div>
        <input type="tel" inputmode="numeric" maxlength="4" class="pin-hidden-input" id="pinInput">
        <input type="hidden" name="pin" id="pin">
        <p class="sub" style="text-align:center; margin:6px 0 0;">{{ __('Tap the boxes above to enter a PIN') }}</p>

        <div class="pin-label">{{ __('Confirm PIN') }}</div>
        <div class="pin-boxes" id="pinBoxesConfirm">
          <div class="pin-box" data-i="0"></div>
          <div class="pin-box" data-i="1"></div>
          <div class="pin-box" data-i="2"></div>
          <div class="pin-box" data-i="3"></div>
        </div>
        <input type="tel" inputmode="numeric" maxlength="4" class="pin-hidden-input" id="pinConfirmInput">
        <input type="hidden" name="pin_confirmation" id="pin_confirmation">
        <div class="field-error" id="pinMismatchError" style="text-align:center; display:none;">{{ __("PINs don't match. Try again.") }}</div>

        {{-- The parent's consent for the child's information (what exactly is in resources/views/legal/consent.blade.php). Required: nothing is
             kept without it. The photo has its own box, shown only when a photo was chosen. --}}
        <div class="consent-block">
          <p class="consent-title">Before we save</p>
          <p>You are giving us information about <span class="child-name-ref">your child</span>: their name, grade, what helps them, and the results of their reading check and readings. Their voice is sent to be scored and <b>is deleted as soon as it has been scored</b>. You and any other guardian, and the teacher of a class they join, can see their progress.</p>
          <x-consent-check name="parent_consent" id="parent_consent">I am this child's parent or legal guardian, and I agree to TaraBasa AI keeping and using my child's information as described in the <a href="{{ route('consent') }}" target="_blank" rel="noopener">Parent and Guardian Consent</a> notice and the <a href="{{ route('privacy') }}" target="_blank" rel="noopener">Privacy Policy</a>.</x-consent-check>
          <div id="photoConsentRow" hidden>
            <x-consent-check name="photo_consent" id="photo_consent" :required="false">I also agree to TaraBasa AI keeping my child's photo. I have the right to share it.</x-consent-check>
          </div>
        </div>
      </div>

      <div class="nav-row" id="navRow">
        <button type="button" class="btn btn-ghost" id="prevBtn">{{ __('Back') }}</button>
        <button type="button" class="btn btn-primary" id="nextBtn">{{ __('Next') }}</button>
        <button type="submit" class="btn btn-primary step-hidden" id="submitBtn">{{ __('Complete setup') }}</button>
      </div>
    </form>
  </div>
</div>

<script src="{{ asset('vendor/cropper-1.6.2.min.js') }}"></script>
<script>
  let step = 1;
  const totalSteps = 4;
  // The words this page writes itself, in the chosen language.
  const WORDS = {{ \Illuminate\Support\Js::from([
    'child' => __('your child'),
    'step' => __('Step :n of :total'),
    'photoType' => __('Please choose a JPG, PNG, or WEBP image.'),
    'photoSize' => __('That photo is larger than 2MB. Please choose a smaller one.'),
    'names' => __('Please enter at least a first and last name.'),
    'firstLetters' => __('First name may only contain letters, spaces, hyphens, and apostrophes, and no numbers.'),
    'lastLetters' => __('Last name may only contain letters, spaces, hyphens, and apostrophes, and no numbers.'),
    'crop' => __('Please finish cropping your photo, or switch back to "Choose a character".'),
    'pinShort' => __('Please enter a 4 digit PIN.'),
    'pinSame' => __('Choose a PIN that is not four of the same number, like 1111.'),
    'pinRun' => __('Choose a PIN that is not a run of numbers, like 1234 or 4321.'),
    'pinMatch' => __("PINs don't match. Try again."),
    'consent' => __("Please tick the box to confirm you are this child's parent or guardian and you agree."),
    'photoConsent' => __('Please tick the photo box, or go back and choose a character instead.'),
    'creating' => __('Creating profile…'),
  ]) }};
  const stepsEls = { 1: step1, 2: step2, 3: step3, 4: step4 };

  // Interest and support chips.
  document.querySelectorAll('.chip input').forEach(box => {
    box.addEventListener('change', () => box.parentNode.classList.toggle('selected', box.checked));
  });

  document.querySelectorAll('.avatar-opt').forEach(el => {
    el.addEventListener('click', () => {
      document.querySelectorAll('.avatar-opt').forEach(x => x.classList.remove('selected'));
      el.classList.add('selected');
      document.getElementById('avatar_id').value = el.dataset.avatar;
    });
  });

  // Avatar mode: preset character (default) vs. a real uploaded-and-cropped
  // photo. avatar_id always keeps a valid preset value either way — the
  // learners table still requires it — the uploaded photo is a separate,
  // optional column the server prefers over avatar_id when both exist.
  let avatarMode = 'preset';
  let cropper = null;
  let photoReady = false;
  const MAX_PHOTO_BYTES = 2 * 1024 * 1024;
  const ALLOWED_PHOTO_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

  function setAvatarMode(mode) {
    avatarMode = mode;
    document.getElementById('modePresetTab').classList.toggle('selected', mode === 'preset');
    document.getElementById('modePhotoTab').classList.toggle('selected', mode === 'photo');
    document.getElementById('presetPanel').classList.toggle('step-hidden', mode !== 'preset');
    document.getElementById('photoPanel').classList.toggle('step-hidden', mode !== 'photo');
  }
  document.getElementById('modePresetTab').addEventListener('click', () => setAvatarMode('preset'));
  document.getElementById('modePhotoTab').addEventListener('click', () => setAvatarMode('photo'));

  function showPhotoError(msg) {
    const el = document.getElementById('photoError');
    el.textContent = msg;
    el.style.display = 'block';
  }
  function clearPhotoError() {
    document.getElementById('photoError').style.display = 'none';
  }

  function resetPhotoPicker() {
    if (cropper) { cropper.destroy(); cropper = null; }
    document.getElementById('photoPicker').value = '';
    document.getElementById('avatarPhotoRealInput').value = '';
    photoReady = false;
    document.getElementById('cropPanel').classList.add('step-hidden');
    document.getElementById('photoPreviewPanel').classList.add('step-hidden');
    document.getElementById('photoPickPrompt').classList.remove('step-hidden');
  }

  document.getElementById('photoPickBtn').addEventListener('click', () => document.getElementById('photoPicker').click());

  document.getElementById('photoPicker').addEventListener('change', (e) => {
    const file = e.target.files[0];
    if (!file) return;
    clearPhotoError();

    // Client-side checks are just fast feedback — the server re-validates
    // the actual uploaded file's real content and size regardless.
    if (!ALLOWED_PHOTO_TYPES.includes(file.type)) {
      showPhotoError(WORDS.photoType);
      return;
    }
    if (file.size > MAX_PHOTO_BYTES) {
      showPhotoError(WORDS.photoSize);
      return;
    }

    const reader = new FileReader();
    reader.onload = (ev) => {
      document.getElementById('photoPickPrompt').classList.add('step-hidden');
      document.getElementById('cropPanel').classList.remove('step-hidden');
      const img = document.getElementById('cropperImage');
      img.src = ev.target.result;
      if (cropper) cropper.destroy();
      cropper = new Cropper(img, {
        aspectRatio: 1,
        viewMode: 1,
        background: false,
        autoCropArea: 1,
      });
    };
    reader.readAsDataURL(file);
  });

  document.getElementById('useCropBtn').addEventListener('click', () => {
    if (!cropper) return;
    const canvas = cropper.getCroppedCanvas({ width: 480, height: 480 });
    canvas.toBlob((blob) => {
      // Writes the cropped result into the REAL file input via DataTransfer
      // so it submits as a normal multipart file with the rest of the
      // wizard's single POST — no separate AJAX upload endpoint needed.
      const croppedFile = new File([blob], 'avatar.jpg', { type: 'image/jpeg' });
      const dt = new DataTransfer();
      dt.items.add(croppedFile);
      document.getElementById('avatarPhotoRealInput').files = dt.files;

      document.getElementById('photoPreviewImg').src = canvas.toDataURL('image/jpeg', 0.9);
      document.getElementById('cropPanel').classList.add('step-hidden');
      document.getElementById('photoPreviewPanel').classList.remove('step-hidden');
      photoReady = true;

      cropper.destroy();
      cropper = null;
    }, 'image/jpeg', 0.9);
  });

  document.getElementById('retakeBtn').addEventListener('click', resetPhotoPicker);
  document.getElementById('changePhotoBtn').addEventListener('click', resetPhotoPicker);

  function wirePinBoxes(boxesId, inputId, hiddenId, onComplete){
    const boxes = document.querySelectorAll('#' + boxesId + ' .pin-box');
    const input = document.getElementById(inputId);
    boxes.forEach(box => box.addEventListener('click', () => input.focus()));
    input.addEventListener('input', (e) => {
      const val = e.target.value.replace(/\D/g, '').slice(0, 4);
      e.target.value = val;
      document.getElementById(hiddenId).value = val;
      boxes.forEach((box, i) => {
        box.textContent = val[i] ? '•' : '';
        box.classList.toggle('filled', !!val[i]);
      });
      if (onComplete) onComplete(val);
    });
  }
  wirePinBoxes('pinBoxes', 'pinInput', 'pin');
  wirePinBoxes('pinBoxesConfirm', 'pinConfirmInput', 'pin_confirmation');

  function updateChildNameRefs(){
    const fn = document.getElementById('first_name').value.trim();
    const displayName = fn || WORDS.child;
    document.querySelectorAll('.child-name-ref').forEach(el => el.textContent = displayName);
    // "Miguel's" vs "James'" — the possessive form needs its own logic,
    // not just a straight name substitution, or the sentence breaks
    // grammatically once a real name replaces the placeholder "their".
    const possessive = fn
      ? (fn.toLowerCase().endsWith('s') ? fn + "'" : fn + "'s")
      : 'their';
    document.querySelectorAll('.child-name-possessive-ref').forEach(el => el.textContent = possessive);
  }
  document.getElementById('first_name').addEventListener('input', updateChildNameRefs);

  const progressFill = document.getElementById('progressFill');
  const progressLabel = document.getElementById('progressLabel');
  const prevBtn = document.getElementById('prevBtn');
  const nextBtn = document.getElementById('nextBtn');
  const submitBtn = document.getElementById('submitBtn');

  function clearInlineErrors(){
    document.querySelectorAll('.inline-error').forEach(el => el.remove());
  }
  function showInlineError(message){
    clearInlineErrors();
    const div = document.createElement('div');
    div.className = 'inline-error';
    div.textContent = message;
    stepsEls[step].prepend(div);
  }

  function showStep(n){
    clearInlineErrors();
    Object.values(stepsEls).forEach(el => { el.classList.add('step-hidden'); el.classList.remove('step-enter'); });
    const target = stepsEls[n];
    target.classList.remove('step-hidden');
    // Force a reflow before adding the animation class so it retriggers
    // every time (a class re-add with no reflow between is a no-op).
    void target.offsetWidth;
    target.classList.add('step-enter');

    progressFill.style.width = (n / totalSteps * 100) + '%';
    progressLabel.textContent = WORDS.step.replace(':n', n).replace(':total', totalSteps);
    prevBtn.style.visibility = n === 1 ? 'hidden' : 'visible';
    // On a phone the first step has no Back button at all, so Next can use the whole row (the stylesheet decides; elsewhere Back only hides).
    document.getElementById('navRow').classList.toggle('is-first', n === 1);
    // The photo consent box only matters when a photo was chosen (the parent consent box is always there).
    document.getElementById('photoConsentRow').hidden = !(n === 4 && avatarMode === 'photo' && photoReady);

    nextBtn.classList.toggle('step-hidden', n === totalSteps);
    submitBtn.classList.toggle('step-hidden', n !== totalSteps);
  }

  // Letters (any language/script), spaces, hyphens, and apostrophes only —
  // must match LearnerController::NAME_REGEX exactly, since this is only
  // fast client-side feedback; the server enforces the real rule.
  const NAME_REGEX = /^[\p{L}\s'-]+$/u;
  const LAST_NAME_REGEX = /^[\p{L}\s'-]+(,?\s+(jr|sr)\.)?$/iu;

  function validateStep(n){
    if (n === 1){
      const fn = document.getElementById('first_name').value.trim();
      const ln = document.getElementById('last_name').value.trim();
      if (!fn || !ln){ showInlineError(WORDS.names); return false; }
      if (!NAME_REGEX.test(fn)){ showInlineError(WORDS.firstLetters); return false; }
      if (!LAST_NAME_REGEX.test(ln)){ showInlineError(WORDS.lastLetters); return false; }
    }
    if (n === 2){
      if (avatarMode === 'photo' && !photoReady){
        showInlineError(WORDS.crop);
        return false;
      }
    }
    if (n === 4){
      const pin = document.getElementById('pin').value;
      const confirm = document.getElementById('pin_confirmation').value;
      if (pin.length < 4){ showInlineError(WORDS.pinShort); return false; }
      // The same two rules the server has for a PIN (App\Support\PinRules): not four of the same number, not a straight run.
      const digits = pin.split('').map(Number);
      if (new Set(digits).size === 1){ showInlineError(WORDS.pinSame); return false; }
      if (digits.every((v, i) => i === 0 || v === digits[i - 1] + 1) || digits.every((v, i) => i === 0 || v === digits[i - 1] - 1)){ showInlineError(WORDS.pinRun); return false; }
      if (confirm.length < 4 || confirm !== pin){ showInlineError(WORDS.pinMatch); return false; }
      if (!document.getElementById('parent_consent').checked){ showInlineError(WORDS.consent); return false; }
      if (avatarMode === 'photo' && photoReady && !document.getElementById('photo_consent').checked){ showInlineError(WORDS.photoConsent); return false; }
    }
    return true;
  }

  nextBtn.addEventListener('click', () => {
    if (!validateStep(step)) return;
    updateChildNameRefs();
    step++;
    showStep(step);
  });
  prevBtn.addEventListener('click', () => {
    if (step === 1) return;
    step--;
    showStep(step);
  });

  document.getElementById('wizardForm').addEventListener('submit', function (e) {
    if (!validateStep(4)) { e.preventDefault(); return; }
    submitBtn.disabled = true;
    submitBtn.textContent = WORDS.creating;
  });

  showStep(1);
</script>
</body>
</html>

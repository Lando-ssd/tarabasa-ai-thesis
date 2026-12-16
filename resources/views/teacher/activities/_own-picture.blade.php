{{--
  "My own picture", inside the picture chooser of one activity: choose a file, move and zoom it inside a square, tick the box,
  and the page sends a small JPEG copy (public/js/teacher-app.js draws it). The server checks it again (App\Services\ActivityPhotos).
  Needs: $a (the activity), $ownUrl (its own picture now, or null).
--}}
@php
    $maxMb = (int) config('activity_photos.max_choose_mb');
    $minSide = (int) config('activity_photos.min_side');
    $max = (int) config('activity_photos.per_teacher');
@endphp
@if ($a->shared_to_repository)
  <p class="own-callout">Shared activities keep built-in pictures only, so a picture of your own cannot be added.</p>
@else
  <form class="own-form" method="POST" action="{{ route('teacher.activities.photo', $a) }}" enctype="multipart/form-data" data-own data-max-mb="{{ $maxMb }}" data-min="{{ $minSide }}" data-side="{{ (int) config('activity_photos.save_side') }}">
    @csrf
    <input type="file" name="photo" data-own-send hidden>

    <div class="own-drop" data-own-step="choose">
      <b>{{ $ownUrl ? 'Change your picture' : 'Use a photo or drawing of your own' }}</b>
      <p class="note">JPG, PNG or WebP. At least {{ $minSide }} pixels on the short side.</p>
      <label class="btn small">Choose a picture<input type="file" class="sr" accept="image/jpeg,image/png,image/webp" data-own-pick></label>
      <p class="note">{{ app(\App\Services\ActivityPhotos::class)->used($a->teacher) }} of {{ $max }} pictures of your own in use.</p>
    </div>

    <p class="flash error" role="alert" data-own-error hidden></p>

    <div data-own-step="frame" hidden>
      <div class="own-frame">
        <div class="own-left">
          <div class="own-crop" data-own-crop tabindex="0" aria-label="Drag to move the picture. The arrow keys also work."><img alt="Your picture" data-own-img></div>
          <label class="own-zoom">Zoom<input type="range" min="1" max="3" step="0.05" value="1" data-own-zoom></label>
        </div>
        <div class="own-right">
          <span class="eyebrow">The child sees</span>
          <div class="own-prevs">
            <figure><div class="own-tile t176"><img alt="" data-own-prev></div><figcaption>Wide screen</figcaption></figure>
            <figure><div class="own-tile t112"><img alt="" data-own-prev></div><figcaption>Phone</figcaption></figure>
            <figure><div class="own-tile t72"><img alt="" data-own-prev></div><figcaption>Beside the words</figcaption></figure>
          </div>
        </div>
      </div>
      <p class="note">The whole picture is shown unless you zoom in. Drag it to move it.</p>
      <label class="own-agree"><input type="checkbox" name="confirm" value="1" data-own-agree><span>This picture is mine, or I may use it in class. It shows no child's face and no name.</span></label>
    </div>
  </form>
@endif

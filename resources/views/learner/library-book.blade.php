{{--
  One story of "Books for you" (config/library.php). Free reading: the child reads it, may have the device read it aloud line by line,
  and nothing is recorded or saved.
--}}
@extends('layouts.learner-shell')

@section('title', $book['title'].' | TaraBasa AI')
@section('page', 'bookshelf')

@section('content')
<style>
  .lb-wrap{ max-width:760px; margin:0 auto; text-align:center; }
  .lb-wrap h1{ margin:0 0 4px; font-size:clamp(26px,4.6vh,40px); }
  .lb-note{ margin:0 0 clamp(8px,1.6vh,16px); }
  /* The cover picture, only on a screen tall enough to keep the whole story and its buttons in view. */
  .lb-art{ display:block; height:clamp(90px,18vh,170px); aspect-ratio:3/2; object-fit:cover; margin:0 auto 8px; border-radius:18px; box-shadow:0 5px 0 #c9d3e6; }
  @media (max-height:760px){ .lb-art{ display:none; } }
  .lb-page{ background:#fff; border:2px solid #d6def0; border-radius:24px; box-shadow:0 6px 0 #c9d3e6; padding:clamp(10px,2.2vh,26px) 18px; margin-bottom:clamp(10px,2vh,18px); }
  .lb-page p{ margin:0; padding:2px 10px; border-radius:12px; font-family:'Lexend',sans-serif; font-size:clamp(23px,3.8vh,32px); line-height:1.7; color:#17324d; }
  .lb-page p.on{ background:#ffe3b8; color:#8a4300; }
  .lb-actions{ display:flex; flex-wrap:wrap; gap:12px; justify-content:center; }
  .lb-actions .clay-btn{ min-width:200px; }
  /* a phone: the whole story and both buttons on one screen */
  @media (max-width:560px){
    .lb-wrap h1{ font-size:24px; }
    .lb-note{ font-size:14px; margin-bottom:6px; }
    .lb-page{ padding:8px 6px; margin-bottom:10px; border-radius:18px; }
    .lb-page p{ font-size:clamp(19px,2.8vh,23px); line-height:1.5; padding:1px 6px; }
    .lb-actions{ flex-wrap:nowrap; gap:8px; }
    .lb-actions .clay-btn{ min-width:0; flex:1 1 0; padding-left:8px; padding-right:8px; font-size:15px; }
  }
</style>
<div class="subpage lb-wrap">
  @if ($cover = \App\Support\Library::cover($book['slug']))
    <img class="lb-art" src="{{ $cover }}" alt="">
  @endif
  <h1 class="pg-title">{{ $book['title'] }}</h1>
  <p class="pg-sub lb-note">{{ $book['grade'] }} @include('learner._cue-say', ['cueSay' => 'Read it for fun. Nothing is saved.'])</p>
  <div class="lb-page" id="lbPage">
    @foreach ($book['lines'] as $line)
      <p>{{ $line }}</p>
    @endforeach
  </div>
  <div class="lb-actions">
    <button type="button" class="clay-btn orange" id="lbRead">Read to me</button>
    <a class="clay-btn blue" href="{{ route('learner.bookshelf.index') }}">Back to my Bookshelf</a>
  </div>
</div>
<script>
  (function () {
    var button = document.getElementById('lbRead'), lines = [].slice.call(document.querySelectorAll('#lbPage p')), run = 0;
    function stop() { run++; lines.forEach(function (p) { p.classList.remove('on'); }); if (window.tbStopSpeaking) window.tbStopSpeaking(); button.textContent = 'Read to me'; }
    button.addEventListener('click', function () {
      if (button.textContent === 'Stop') { stop(); return; }
      stop(); var mine = run; button.textContent = 'Stop';
      (function next(i) {
        if (mine !== run) return;
        lines.forEach(function (p, n) { p.classList.toggle('on', n === i); });
        if (i >= lines.length) { stop(); return; }
        window.tbSpeak(lines[i].textContent, { rate: 0.8, onend: function () { setTimeout(function () { next(i + 1); }, 250); } });
      })(0);
    });
    // The voice script loads after this page's content, so the check waits for the whole page.
    document.addEventListener('DOMContentLoaded', function () { if (!window.tbCanSpeak) button.hidden = true; });
    window.addEventListener('pagehide', stop);
  })();
</script>
@endsection

{{--
  "My words", one word at a time: Tara, the word, hear it, say it. The picture (when there is one) takes Tara's place only
  after the child has tried. A right answer earns the day's dot (App\Services\MyWords decides, never this page). Practice
  like the other games: same microphone (games/_game-voice), animations and sounds. Expects $words
  ([['word','dots','hasPicture','url']]) and $dotsToLearn.
--}}
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>My words | TaraBasa AI</title>
<link rel="stylesheet" href="{{ asset('css/fonts.css') }}?v={{ substr(md5_file(public_path('css/fonts.css')), 0, 10) }}">
@include('learner.games._game-look')
<style>
  .level-badge{ --lv-bg:#fff0d9; --lv-ink:#9a4c06; --lv-lip:#f2cf9b; }
  .card.sky{ background:linear-gradient(180deg,#e2f0ff 0%,#f7fbff 100%); }
  #playArea{ display:flex !important; flex-direction:column; align-items:center; text-align:center; }
  /* Tara and the picture share one fixed box, so nothing jumps when the picture arrives. */
  .mw-stage{ width:100%; height:clamp(110px,24vh,220px); display:flex; align-items:center; justify-content:center; }
  .mw-stage .owl-lottie, .mw-stage .star-lottie{ height:100%; width:auto; margin:0; }
  .mw-stage .owl-lottie{ aspect-ratio:700 / 458; }
  .mw-stage .star-lottie{ aspect-ratio:1; }
  .mw-pic{ height:100%; aspect-ratio:1; background:#fff; border:2px solid var(--panel-line); border-radius:28px; padding:10px; display:flex; align-items:center; justify-content:center; animation:pop .5s cubic-bezier(.34,1.56,.64,1); }
  .mw-pic img{ width:100%; height:100%; object-fit:contain; display:block; }
  .mw-lead{ margin:6px 0 0; font:600 20px/1.2 var(--font-game); color:var(--slate-600); white-space:nowrap; }
  .mw-lead.good{ color:var(--success); font-size:30px; }
  .mw-lead.try{ color:#2f455b; font-size:30px; }
  .mw-big{ margin:0; max-width:100%; font:700 clamp(40px,8.4vh,68px)/1.15 'Lexend',var(--font-game); color:#1b3a5c; white-space:nowrap; }
  .mw-big.mw-long{ font-size:clamp(30px,5.6vh,48px); }
  .mw-big.mw-xlong{ font-size:clamp(22px,4vh,34px); }
  .mw-dots{ display:flex; gap:10px; margin:6px 0 4px; }
  .mw-dots i{ width:18px; height:18px; border-radius:50%; border:2px solid var(--success); background:#fff; }
  .mw-dots i.on{ background:var(--success); }
  .mw-sub{ margin:0 0 4px; min-height:1.3em; font:500 19px/1.3 var(--font-game); color:var(--slate-600); }
  .mw-hear{ display:inline-flex; align-items:center; gap:8px; width:auto; min-height:44px; padding:8px 20px; margin:0 0 6px; border-radius:999px; border:2px solid #9ccbf5; background:#fff; color:#0f5fae; font:700 18px/1 var(--font-game); white-space:nowrap; cursor:pointer; }
  .mw-hear .badge-svg{ width:22px; height:22px; }
  .mw-hint{ margin:2px 0 0; font:500 16px/1.3 'Inter',sans-serif; color:var(--slate-600); }
  .mw-next{ margin-top:8px; white-space:nowrap; }
  .skip-btn{ white-space:nowrap; min-height:44px; }
  #playArea [hidden]{ display:none !important; }
  @media (max-width:380px){ .mw-hint{ font-size:14px; } .mw-lead.good,.mw-lead.try{ font-size:26px; } }
</style>
@include('learner.games._game-fit')
<style>
  /* _game-fit lays #playArea out sideways on a wide screen; here everything stays in one column. */
  @media (min-width:700px){ #playArea{ flex-wrap:nowrap; } #playArea > *{ flex:0 0 auto; } #playArea > .mw-stage{ flex:0 0 auto; width:100%; } #playArea > .big-btn{ width:100%; } }
</style>
</head>
<body>
<div class="wrap">
  <div class="top-bar">
    <span class="level-badge">My words</span>
    <span class="attempt-label" id="count">1 of {{ count($words) }}</span>
  </div>

  <div class="card sky">
    <div id="playArea">
      <div class="mw-stage">
        <div class="owl-lottie" id="mwOwl" role="img" aria-label="Tara the owl, listening"></div>
        <div class="star-lottie" id="mwStar" role="img" aria-label="A happy star" hidden></div>
        <div class="mw-pic" id="mwPic" hidden><img id="mwImg" alt=""></div>
      </div>
      <p class="mw-lead" id="mwLead">Read this word</p>
      <p class="mw-big" id="mwWord"></p>
      <div class="mw-dots" id="mwDots" role="img"></div>
      <p class="mw-sub" id="mwSub" aria-live="polite"></p>
      <button type="button" class="mw-hear" id="listenBtn">@include('learner._badge-icon', ['icon' => 'speaker-high', 'class' => 'badge-svg']) Hear it</button>
      <div class="mic-zone" id="micZone">
        <button type="button" class="mic-btn" id="micBtn" aria-label="Tap, then say the word">@include('learner._badge-icon', ['icon' => 'microphone', 'class' => 'badge-svg'])</button>
        <p class="say-note" id="sayNote" aria-live="polite">Tap and say it</p>
      </div>
      <p class="mw-hint" id="mwHint">A picture shows after you try.</p>
      <button type="button" class="big-btn mw-next" id="nextBtn" hidden>Next word</button>
      <button type="button" class="skip-btn" id="skipBtn">Skip for now</button>
    </div>

    <div class="celebrate" id="done">
      <div class="star-lottie" id="mwDoneStar" role="img" aria-label="A happy star"></div>
      <h1>All done!</h1>
      <p class="round-summary" id="doneSummary">Nice practice!</p>
      <a href="{{ route('learner.my-words.index') }}" class="big-btn">Back to My words</a>
    </div>

    <a href="{{ route('learner.my-words.index') }}" class="back-link">Back to My words</a>
  </div>
</div>

@include('learner.games._game-animations')
@include('learner.games._game-sounds')
@include('learner.games._game-voice')
<script>
(function () {
  var words = @json($words);
  var TOTAL_DOTS = {{ (int) $dotsToLearn }};
  var i = 0, earned = 0, turn = 0, listening = null;

  function $(id) { return document.getElementById(id); }
  var owl = $('mwOwl'), star = $('mwStar'), pic = $('mwPic'), img = $('mwImg'), lead = $('mwLead'), word = $('mwWord'),
      dots = $('mwDots'), sub = $('mwSub'), mic = $('micBtn'), micZone = $('micZone'), note = $('sayNote'),
      hint = $('mwHint'), next = $('nextBtn'), skip = $('skipBtn'), listen = $('listenBtn');

  function show(el, on) { el.hidden = !on; }
  function stage(which) { show(owl, which === owl); show(star, which === star); show(pic, which === pic); }
  function headline(text, look) { lead.textContent = text; lead.className = 'mw-lead' + (look ? ' ' + look : ''); }
  function drawDots(n) {
    dots.innerHTML = '';
    for (var d = 0; d < TOTAL_DOTS; d++) { var el = document.createElement('i'); if (d < n) el.className = 'on'; dots.appendChild(el); }
    dots.setAttribute('aria-label', n + ' of ' + TOTAL_DOTS + ' dots');
  }

  function render() {
    turn++;
    var w = words[i];
    $('count').textContent = (i + 1) + ' of ' + words.length;
    word.textContent = w.word;
    word.className = 'mw-big' + (w.word.length >= 13 ? ' mw-xlong' : (w.word.length >= 9 ? ' mw-long' : ''));
    drawDots(w.dots);
    headline('Read this word');
    sub.textContent = '';
    note.textContent = 'Tap and say it';
    mic.disabled = false;
    mic.classList.remove('listening');
    owl.classList.remove('is-encouraging');
    stage(owl);
    show(micZone, true); show(hint, w.hasPicture); show(next, false); show(skip, true);
    skip.textContent = 'Skip for now';
    show(listen, !!window.tbCanSpeak);
    next.textContent = i + 1 < words.length ? 'Next word' : 'Finish';
  }

  function picture(url) {
    if (!url) return false;
    img.src = url;
    img.alt = 'Picture of ' + words[i].word;
    stage(pic);
    return true;
  }

  function finishedWord() {
    show(micZone, false); show(hint, false); show(next, true); show(skip, false);
  }

  function onDone(status, data, at) {
    if (at !== turn) return;            // the child already moved on
    mic.disabled = false;
    mic.classList.remove('listening');
    var w = words[i];

    if (status === 'heard') {
      var before = w.dots;
      w.dots = data ? data.dots : before;
      if (w.dots > before) earned++;
      drawDots(w.dots);
      if (!picture(data && data.picture)) { stage(star); window.tarabasaAnimate(star, 'star-happy'); }
      headline('You read it!', 'good');
      sub.textContent = data && data.learned ? 'You learned this word!' : (w.dots > before ? 'You got a dot!' : 'More dots tomorrow.');
      window.tarabasaPlaySfx('correct', 0.55);
      finishedWord();
    } else if (status === 'again' && data && data.judged) {
      if (picture(data.picture)) show(hint, false);
      headline('Good try!', 'try');
      sub.textContent = data.heard ? 'Tara heard “' + data.heard + '”.' : 'Listen, then try again.';
      note.textContent = 'Tap to try again';
    } else if (status === 'again') {
      // Silence, or a recording that could not be made out: nothing was judged.
      stage(owl);
      owl.classList.add('is-encouraging');
      headline('Read this word');
      sub.textContent = 'Tara did not hear you.';
      note.textContent = 'Tap to try again';
    } else {
      note.textContent = 'Tara can’t listen now.';
      finishedWord();
      show(micZone, true); mic.disabled = true;
    }
  }

  mic.addEventListener('click', function () {
    if (listening) { listening.stop(); return; }
    var at = turn;
    mic.disabled = true;
    window.tarabasaListenForText(words[i].word, 'word', {
      url: words[i].url,
      onListening: function (control) { if (at !== turn) return; listening = control; mic.disabled = false; mic.classList.add('listening'); note.textContent = 'Listening...'; },
      onChecking: function () { listening = null; if (at !== turn) return; mic.classList.remove('listening'); mic.disabled = true; note.textContent = 'Tara is checking...'; },
      onDone: function (status, matched, data) { listening = null; onDone(status, data, at); }
    });
  });

  function advance() {
    if (listening) { listening.stop(); listening = null; }
    window.tbStopSpeaking && window.tbStopSpeaking();
    if (i + 1 < words.length) { i++; render(); return; }
    turn++;
    $('playArea').style.setProperty('display', 'none', 'important');
    $('doneSummary').textContent = earned > 0 ? 'You got ' + earned + (earned === 1 ? ' dot!' : ' dots!') : 'Nice practice!';
    $('done').classList.add('show');
    window.tarabasaPlaySfx('levelComplete', 0.6);
    window.tarabasaAnimate($('mwDoneStar'), 'star-happy');
  }
  next.addEventListener('click', advance);
  skip.addEventListener('click', advance);
  listen.addEventListener('click', function () { window.tarabasaSayWord(words[i].word); });

  window.tarabasaAnimate(owl, 'tara-owl-head');
  render();
})();
</script>
</body>
</html>

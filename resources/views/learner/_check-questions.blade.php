{{--
  A story's five questions in the first reading check, one at a time, right after the child reads the story aloud
  (Phil-IRI asks its questions after the oral reading). Tara reads each question and its choices out loud (Phil-IRI Manual
  2018, p. 16: the teacher may read the questions and the options), the child taps an answer, and may look back at the
  story (p. 16: an answer found by looking back counts, and is marked "LB"). No answer is shown as right or wrong, and no
  score: the answers go to the server with the recording (answers[i], looked_back[i] in #recordForm), and the server checks
  them. The right answer never reaches this page.

  Expects: $questions (list of question, kind, choices), $storyText.
  Plugs into the recording widget: window.tarabasaBeforeSubmit() shows the questions when the recording is ready, and the
  last answer calls window.tarabasaSubmitRecording().
--}}
<style>
  .cq{ display:none; margin-top:6px; }
  .cq.on{ display:block; }
  .cq-head{ display:flex; align-items:center; justify-content:space-between; gap:12px; margin:0 0 14px; }
  .cq-count{ font:600 18px/1 var(--font-game); letter-spacing:.1em; text-transform:uppercase; color:var(--slate-600); }
  .cq-dots{ display:flex; gap:8px; }
  .cq-dots i{ width:12px; height:12px; border-radius:50%; background:#d9e6f3; }
  .cq-dots i.done{ background:var(--teal); }
  .cq-dots i.now{ background:var(--owl-orange-500); transform:scale(1.2); }
  .cq-card{ background:var(--panel); border:2px solid var(--panel-line); border-radius:28px; box-shadow:0 6px 0 var(--lip); padding:22px 18px 20px; }
  .cq-q{ display:flex; align-items:flex-start; gap:14px; margin:0 0 18px; }
  .cq-q p{ margin:0; flex:1; font:600 25px/1.3 var(--font-game); color:var(--navy-900); }
  .cq-choices{ display:grid; gap:12px; }
  .cq-choice{
    display:flex; align-items:center; gap:14px; width:100%; min-height:64px; padding:12px 18px; border-radius:20px; cursor:pointer; text-align:left;
    background:#fff; border:2px solid var(--panel-line); box-shadow:0 4px 0 var(--lip); font:500 23px/1.3 var(--font-game); color:var(--navy-900);
    transition:border-color .15s ease, background .15s ease, transform .1s ease;
  }
  .cq-choice:hover{ border-color:var(--owl-orange-500); }
  .cq-choice:active{ transform:translateY(2px); }
  .cq-choice .cq-mark{ flex:none; width:30px; height:30px; border-radius:50%; border:3px solid #b9cde2; background:#fff; }
  .cq-choice[aria-pressed="true"]{ border-color:var(--owl-orange-500); background:#fff3e2; box-shadow:0 4px 0 #f3d3a4; }
  .cq-choice[aria-pressed="true"] .cq-mark{ border-color:var(--owl-orange-600); background:radial-gradient(circle, var(--owl-orange-600) 0 45%, #fff 50%); }
  .cq-look{
    display:inline-flex; align-items:center; gap:8px; min-height:48px; margin:16px 0 0; padding:8px 16px; border-radius:99px; cursor:pointer;
    background:#fff; border:2px solid var(--panel-line); font:600 19px/1 var(--font-game); color:var(--blue-700);
  }
  .cq-look svg{ width:22px; height:22px; fill:currentColor; }
  .cq-story{ margin:14px 0 0; padding:16px 18px; border-radius:20px; background:#fff; border:2px dashed var(--panel-line);
    font-family:'Lexend',sans-serif; font-size:21px; line-height:1.7; color:var(--navy-900); }
  .cq-actions{ margin-top:22px; }
  .cq-actions .big-btn[disabled]{ opacity:.45; cursor:not-allowed; }
  @media (min-width:700px){
    .cq-card{ padding:30px 30px 26px; border-radius:34px; }
    .cq-q p{ font-size:28px; }
    .cq-choice{ font-size:25px; min-height:70px; }
    .cq-story{ font-size:23px; }
  }
  @media (prefers-reduced-motion: reduce){ .cq-choice{ transition:none; } }
</style>

<div class="cq" id="checkQuestions" aria-live="polite">
  <div class="cq-head">
    <span class="cq-count" id="cqCount">Question 1 of {{ count($questions) }}</span>
    <span class="cq-dots" aria-hidden="true">@foreach ($questions as $i => $q)<i data-i="{{ $i }}"></i>@endforeach</span>
  </div>
  <div class="cq-card">
    @foreach ($questions as $i => $q)
      <div class="cq-one" data-i="{{ $i }}" hidden>
        <div class="cq-q">
          <p id="cqText{{ $i }}">{{ $q['question'] }}</p>
          <button type="button" class="speak-btn" data-cq-say="{{ $i }}" aria-label="Hear the question again"><svg viewBox="0 0 256 256" aria-hidden="true" focusable="false"><use href="{{ asset('icons/badges.svg') }}#ph-speaker-high"></use></svg></button>
        </div>
        <div class="cq-choices" role="group" aria-labelledby="cqText{{ $i }}">
          @foreach ($q['choices'] as $choice)
            <button type="button" class="cq-choice" data-i="{{ $i }}" data-value="{{ $choice }}" aria-pressed="false"><span class="cq-mark" aria-hidden="true"></span><span>{{ $choice }}</span></button>
          @endforeach
        </div>
        <input type="hidden" name="answers[{{ $i }}]" value="" form="recordForm" id="cqAnswer{{ $i }}">
        <input type="hidden" name="looked_back[{{ $i }}]" value="0" form="recordForm" id="cqLook{{ $i }}">
      </div>
    @endforeach
    <button type="button" class="cq-look" id="cqLookBtn" aria-expanded="false"><svg viewBox="0 0 256 256" aria-hidden="true" focusable="false"><use href="{{ asset('icons/badges.svg') }}#ph-book-open"></use></svg><span>Look at the story again</span></button>
    <div class="cq-story" id="cqStory" hidden>{{ $storyText }}</div>
  </div>
  <div class="cq-actions">
    <button type="button" class="big-btn" id="cqNext" disabled>Next</button>
  </div>
</div>

<script>
(function () {
  var box = document.getElementById('checkQuestions');
  var items = [].slice.call(box.querySelectorAll('.cq-one'));
  var total = items.length;
  var now = 0;
  var next = document.getElementById('cqNext');
  var lookBtn = document.getElementById('cqLookBtn');
  var story = document.getElementById('cqStory');

  function sayQuestion(i) {
    if (!window.tbSpeak) return;
    var one = items[i];
    var text = 'Question ' + (i + 1) + '. ' + one.querySelector('.cq-q p').textContent + ' ';
    var choices = [].map.call(one.querySelectorAll('.cq-choice'), function (b) { return b.dataset.value; });
    text += choices.slice(0, -1).join('? ') + '? Or ' + choices[choices.length - 1] + '?';
    window.tbSpeak(text, { rate: 0.85 });
  }

  function show(i) {
    now = i;
    items.forEach(function (el, n) { el.hidden = n !== i; });
    box.querySelectorAll('.cq-dots i').forEach(function (d, n) { d.className = n < i ? 'done' : (n === i ? 'now' : ''); });
    document.getElementById('cqCount').textContent = 'Question ' + (i + 1) + ' of ' + total;
    next.disabled = !document.getElementById('cqAnswer' + i).value;
    next.textContent = i === total - 1 ? "I'm done!" : 'Next';
    story.hidden = true;
    lookBtn.setAttribute('aria-expanded', 'false');
    sayQuestion(i);
  }

  box.querySelectorAll('.cq-choice').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var i = +btn.dataset.i;
      items[i].querySelectorAll('.cq-choice').forEach(function (b) { b.setAttribute('aria-pressed', b === btn ? 'true' : 'false'); });
      document.getElementById('cqAnswer' + i).value = btn.dataset.value;
      next.disabled = false;
    });
  });

  box.querySelectorAll('[data-cq-say]').forEach(function (btn) {
    btn.addEventListener('click', function () { sayQuestion(+btn.dataset.cqSay); });
  });

  // Looking back is allowed and noted for the teacher's record (Phil-IRI marks such an answer "LB"); it never lowers the score.
  lookBtn.addEventListener('click', function () {
    story.hidden = !story.hidden;
    lookBtn.setAttribute('aria-expanded', story.hidden ? 'false' : 'true');
    if (!story.hidden) document.getElementById('cqLook' + now).value = '1';
  });

  next.addEventListener('click', function () {
    if (!document.getElementById('cqAnswer' + now).value) return;
    if (window.tbStopSpeaking) window.tbStopSpeaking();
    if (now < total - 1) { show(now + 1); return; }
    box.classList.remove('on');
    var panel = document.getElementById('mainPanel');
    if (panel) panel.hidden = false;
    window.tarabasaSubmitRecording();
  });

  // The recording is ready: hide the story and the recording controls, then ask the questions.
  window.tarabasaBeforeSubmit = function () {
    document.querySelectorAll('.step').forEach(function (el) { el.classList.remove('active'); el.style.display = 'none'; });
    var panel = document.getElementById('mainPanel');
    if (panel) panel.hidden = true;
    box.classList.add('on');
    show(0);
    box.scrollIntoView({ behavior: 'smooth', block: 'start' });
  };
})();
</script>

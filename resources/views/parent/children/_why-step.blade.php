{{--
  "Why this step": the first reading check explained to a parent (App\Support\CheckExplanation holds every word and number, and
  the phone app draws the same array). Expects $why.
--}}
<div class="wy">
  <section class="wy-result">
    <div class="wy-ladder" aria-hidden="true">@for ($i = 1; $i <= 4; $i++)<i class="{{ $i < $why['stepNo'] ? 'on' : ($i === $why['stepNo'] ? 'now' : '') }}"></i>@endfor</div>
    <span class="wy-small">{{ $why['stepOf'] }}</span>
    <b class="wy-step">{{ $why['step'] }}</b>
    <span>{{ $why['line'] }} {{ $why['starts'] }}</span>
    <span class="wy-compare">{{ $why['compare'] }}</span>
  </section>

  <section>
    <h4>{{ $why['headings']['steps'] }}</h4>
    <div class="wy-rubric">
      <div class="wy-row wy-head" aria-hidden="true"><span>{{ $why['headings']['step'] }}</span><span>{{ $why['headings']['can'] }}</span><span>{{ $why['headings']['saw'] }}</span></div>
      @foreach ($why['rubric'] as $row)
        <div class="wy-row{{ $row['here'] ? ' here' : '' }}" @if ($row['here']) aria-current="true" @endif>
          <b><i>{{ $row['no'] }}</i>{{ $row['name'] }}</b>
          <span><small>{{ $why['headings']['can'] }}</small>{{ $row['can'] }}</span>
          <span><small>{{ $why['headings']['saw'] }}</small>{{ $row['saw'] }}</span>
        </div>
      @endforeach
    </div>
  </section>

  <section>
    <h4>{{ $why['headings']['how'] }}</h4>
    <div class="wy-how">
      @foreach ($why['parts'] as $part)
        <div class="wy-card{{ $part['passed'] ? '' : ' stop' }}">
          <div class="wy-top">
            <div><b>{{ $part['title'] }}</b><small>{{ $part['sub'] }}</small></div>
            <span class="wy-chip {{ $part['passed'] ? 'easy' : 'hard' }}">{{ $part['status'] }}</span>
          </div>
          @if ($part['items'])
            <div class="wy-tiles">
              @foreach ($part['items'] as $item)
                <span class="{{ $item['missed'] ? 'miss' : ($item['note'] ? 'unsure' : '') }}"><b>{{ $item['text'] }}</b>@if ($item['note'])<small>{{ $item['note'] }}</small>@endif</span>
              @endforeach
            </div>
          @endif
          <div class="wy-math"><b>{{ $part['score'] }}</b><span>{{ $part['math'] }}</span></div>
          <small>{{ $part['need'] }}{{ $part['leftOut'] ? ' '.$part['leftOut'].'.' : '' }}</small>
        </div>
      @endforeach

      @if ($why['stories'])
        <p class="wy-legend">{{ $why['headings']['legend'] }}
          @foreach ($why['bands'] as $key => $label)<span class="wy-chip {{ $key }}">{{ $label }}</span>@endforeach
        </p>
      @endif

      @foreach ($why['stories'] as $story)
        <div class="wy-card{{ $story['stopped'] ? ' stop' : '' }}">
          <div class="wy-top">
            <div><b>{{ $story['title'] }}</b><small>{{ $story['sub'] }}</small></div>
            <span class="wy-chip {{ $story['band'] }}">{{ $story['bandLabel'] }}</span>
          </div>
          <div class="wy-two">
            @foreach (['words' => $why['headings']['wordsRight'], 'questions' => $why['headings']['questionsRight']] as $key => $heading)
              @if ($story[$key])
                <div class="wy-meas">
                  <small>{{ $heading }}</small>
                  <div class="wy-math"><b>{{ $story[$key]['score'] }}</b><span>{{ $story[$key]['math'] }}</span></div>
                  <div class="wy-scale">
                    @foreach ($story[$key]['scale'] as $range)
                      <span class="{{ $range['band'] }}{{ $range['here'] ? ' at' : '' }}" @if ($range['here']) aria-current="true" @endif><b>{{ $range['label'] }}</b>{{ $range['range'] }}</span>
                    @endforeach
                  </div>
                </div>
              @endif
            @endforeach
          </div>
          @if ($story['questions'])
            <div class="wy-lower"><span>{{ $why['headings']['lower'] }}</span><span class="wy-chip {{ $story['band'] }}">{{ $story['bandLabel'] }}</span></div>
          @endif
          @if ($story['missed'])
            <div class="wy-missed">
              <small>{{ $story['missedTitle'] }}</small>
              <div class="wy-tiles">@foreach ($story['missed'] as $m)<span class="miss"><b>{{ $m['word'] }}</b><small>{{ $m['note'] }}</small></span>@endforeach</div>
            </div>
          @endif
          @if ($story['questions'])
            <details>
              <summary>{{ $why['headings']['seeQuestions'] }}</summary>
              <ol class="wy-q">
                @foreach ($story['questions']['items'] as $q)
                  <li>
                    <small>{{ $q['kind'] }}</small>
                    <span>{{ $q['question'] }}</span>
                    <span>{{ $q['chose'] }} <b class="{{ $q['correct'] ? 'ok' : 'no' }}">{{ $q['verdict'] }}</b>{{ $q['lookedBack'] ? ' '.$q['lookedBack'] : '' }}</span>
                  </li>
                @endforeach
              </ol>
            </details>
          @endif
        </div>
      @endforeach

      @if ($why['notReached'])
        <div class="wy-card skip">{{ $why['notReached'] }}</div>
      @endif
    </div>
  </section>

  <section class="wy-two">
    <div class="wy-card">
      <h4>{{ $why['headings']['next'] }}</h4>
      <ul>@foreach ($why['next'] as $line)<li>{{ $line }}</li>@endforeach</ul>
    </div>
    @if ($why['home'])
      <div class="wy-card home">
        <h4>{{ $why['headings']['home'] }}</h4>
        <small>{{ $why['headings']['homeNote'] }}</small>
        <div class="wy-tiles">@foreach ($why['home'] as $word)<span><b>{{ $word }}</b></span>@endforeach</div>
      </div>
    @endif
  </section>

  <p class="wy-basis">{{ $why['basis'] }}</p>
</div>

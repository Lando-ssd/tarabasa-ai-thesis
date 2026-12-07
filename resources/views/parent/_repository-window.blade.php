{{--
  One shared activity, opened from its card (parent/repository.blade.php): what it is, the words once it is unlocked for this child,
  the receipt of this parent's payment, or the step that unlocks it. The same forms and rules as the card; nothing here unlocks on its own.
  Uses the loop's $row, $listing, $activity and the page's $selectedLearner, $paymentsOn, $paymentsReady, $paymentsDemo, $paymentWord.
--}}
<dialog class="ra-win" id="ra-{{ $listing->id }}" aria-labelledby="ra-name-{{ $listing->id }}">
  <div class="ra-box">
    <div class="ra-head">
      <div>
        <div class="tags">
          <span class="tag">{{ __($activity->competency_label) }}</span>
          <span class="tag diff">{{ __($activity->difficulty_tier) }}</span>
          @if ($row['is_unlocked'])
            <span class="tag owned">{{ __('Unlocked') }}</span>
          @elseif ($listing->price_type === 'Free')
            <span class="tag free">{{ __('Free') }}</span>
          @else
            <span class="tag paid">&#8369;{{ number_format($listing->price) }}</span>
          @endif
        </div>
        <h2 id="ra-name-{{ $listing->id }}">{{ $activity->title }}</h2>
        <p class="note">{{ __($activity->grade_level) }} &middot; {{ __($activity->typeLabel()) }}@if ($activity->word_count) &middot; {{ __(':count words', ['count' => $activity->word_count]) }} @endif
          @if ($listing->teacher?->user)<br>{{ __('Shared by :teacher', ['teacher' => $listing->teacher->user->first_name.' '.$listing->teacher->user->last_name]) }}@endif</p>
      </div>
      <button type="button" class="ra-close" data-ra-close aria-label="{{ __('Close') }}">&times;</button>
    </div>

    @if ($row['level_match'] || $row['pattern_match'])
      <p class="ra-why">@if ($row['level_match']){{ __("Matches :name's reading level.", ['name' => $selectedLearner->first_name]) }} @endif @if ($row['pattern_match']){{ __('Practises :skill', ['skill' => mb_strtolower(__(ucfirst($row['pattern_match'])))]) }}. @endif</p>
    @endif

    @if ($row['is_unlocked'])
      <div class="eyebrow">{{ __('What :name will read', ['name' => $selectedLearner->first_name]) }}</div>
      <p class="ra-passage">{{ $activity->passage_text }}</p>
      <p class="note">{{ __(':name opens it from their own login, in Reading, under Extra Practice.', ['name' => $selectedLearner->first_name]) }}</p>
      @if ($row['receipt'])
        <div class="eyebrow">{{ __('Receipt') }}</div>
        <dl class="pay-record ra-receipt">
          <dt>{{ __('Status') }}</dt><dd><span class="tag {{ $row['receipt']->statusClass() }}">{{ __($row['receipt']->statusLabel()) }}</span></dd>
          <dt>{{ __('Paid with') }}</dt><dd>{{ __($row['receipt']->methodLabel()) }}</dd>
          <dt>{{ __('Amount') }}</dt><dd>&#8369;{{ number_format($row['receipt']->pesos(), 2) }} ({{ __($row['receipt']->modeWord()) }})</dd>
          <dt>{{ __('Reference') }}</dt><dd>{{ $row['receipt']->reference }}</dd>
          <dt>{{ __('Date') }}</dt><dd>{{ ($row['receipt']->paid_at ?? $row['receipt']->created_at)->timezone('Asia/Manila')->format('j M Y, g:i A') }}</dd>
        </dl>
        <a class="btn ghost" href="{{ route('parent.payments.index') }}">{{ __('Payment history') }}</a>
      @endif
    @else
      <p class="note">{{ __('The words to read show here once it is unlocked for :name.', ['name' => $selectedLearner->first_name]) }}</p>
      <div class="ra-price">{{ $listing->price_type === 'Free' ? __('Free') : '₱'.number_format($listing->price, 2) }}</div>
      @if ($listing->price_type === 'Free')
        <form method="POST" action="{{ route('parent.repository.unlock', $listing) }}">
          @csrf
          <input type="hidden" name="learner_id" value="{{ $selectedLearner->id }}">
          <button type="submit" class="btn">{{ __('Get for free') }}</button>
        </form>
      @elseif ($paymentsOn)
        <p class="ra-explain">
          @if ($paymentsDemo)
            {{ __("You will go to TaraBasa's demo checkout. It runs inside TaraBasa. We never ask for a card or wallet number, and nothing is sent to any other company. No real money is charged.") }}
          @else
            {{ __("You will leave TaraBasa to pay on the payment provider's test page. We send them only the price, the activity title and a reference number.") }}
          @endif
        </p>
        <form method="POST" action="{{ route('parent.payments.start', $listing) }}">
          @csrf
          <input type="hidden" name="learner_id" value="{{ $selectedLearner->id }}">
          <button type="submit" class="btn blue" @disabled(! $paymentsReady)>{{ $paymentsDemo ? __('Go to demo checkout') : __('Go to test payment') }}</button>
        </form>
      @else
        <p class="ra-explain">{{ __('This is a simulated payment, so nothing is charged.') }}</p>
        <form method="POST" action="{{ route('parent.repository.unlock', $listing) }}">
          @csrf
          <input type="hidden" name="learner_id" value="{{ $selectedLearner->id }}">
          <button type="submit" class="btn blue">{{ __('Confirm unlock') }}</button>
        </form>
      @endif
    @endif
  </div>
</dialog>

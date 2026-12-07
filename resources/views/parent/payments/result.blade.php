{{--
  The page a Parent lands on after the provider's test page (config/payments.php), as drawn in the approved preview. It only SHOWS the result:
  the controller has just asked the provider (PaymentService::refresh), and nothing here unlocks anything. While the answer is still pending the
  page checks quietly every few seconds, and after about two minutes it says to leave the page: the activity unlocks by itself once the provider's
  signed message arrives. Expects $payment (with listing.activity and learner).
--}}
@extends('layouts.parent-shell')

@section('title', __('Payment').' | TaraBasa AI')

@section('content')
@php
  $title = $payment->listing?->activity?->title ?? __('this activity');
  $first = $payment->learner?->first_name ?? __('your child');
  $status = $payment->status;
  $word = $payment->modeWord();
  $demo = $payment->isDemo();
  $tagClass = $payment->statusClass();
  $tagText = __($payment->statusLabel());
@endphp
<div class="pay-result">
  <div class="pay-banner">{{ $demo ? __('Demo mode. Pretend money only. Nothing real was charged.') : __('Test mode. Pretend money only. Nothing real was charged.') }}</div>

  @if ($status === 'paid')
    <div class="pay-hero">
      <div class="pay-mark" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5l4.5 4.5L19 7"/></svg></div>
      <h1>{{ __('Unlocked for :name', ['name' => $first]) }}</h1>
      <p>{{ $demo ? __(':title is ready to read. This was a demo payment, so no real money was charged.', ['title' => $title]) : __(':title is ready to read. This was a test payment, so no real money was charged.', ['title' => $title]) }}</p>
    </div>
  @elseif ($status === 'pending' && $demo)
    <div class="pay-hero">
      <div class="pay-mark neutral" aria-hidden="true">&hellip;</div>
      <h1>{{ __('Your demo payment is not finished') }}</h1>
      <p>{{ __('Nothing was unlocked and nothing was charged. You can carry on at the demo checkout.') }}</p>
    </div>
  @elseif ($status === 'pending')
    <div class="pay-hero" id="payWaiting">
      <div class="pay-spin" aria-hidden="true"></div>
      <h1>{{ __('Checking your payment') }}</h1>
      <p>{{ __('This takes a few seconds. Please do not press back.') }}</p>
    </div>
    <div class="pay-note" id="payWaitNote" aria-live="polite">{{ __('Nothing is unlocked yet. The activity unlocks when the payment provider confirms the payment.') }}</div>
  @elseif ($status === 'cancelled')
    <div class="pay-hero">
      <div class="pay-mark neutral" aria-hidden="true">&times;</div>
      <h1>{{ __('You cancelled') }}</h1>
      <p>{{ __('Nothing was unlocked and nothing was charged.') }}</p>
    </div>
  @elseif ($status === 'expired')
    <div class="pay-hero">
      <div class="pay-mark neutral" aria-hidden="true">!</div>
      <h1>{{ __('The payment request ran out of time') }}</h1>
      <p>{{ __('Nothing was unlocked and nothing was charged. You can start again.') }}</p>
    </div>
  @elseif ($payment->isDeclined())
    <div class="pay-hero">
      <div class="pay-mark bad" aria-hidden="true">!</div>
      <h1>{{ __('The payment was declined') }}</h1>
      <p>{{ __('Nothing was unlocked and nothing was charged. You can try again.') }}</p>
    </div>
  @else
    <div class="pay-hero">
      <div class="pay-mark bad" aria-hidden="true">!</div>
      <h1>{{ __('The payment could not be started') }}</h1>
      <p>{{ __('Nothing was unlocked and nothing was charged. Please try again in a moment.') }}</p>
    </div>
  @endif

  <div class="card">
    <dl class="pay-record">
      <dt>{{ __('Status') }}</dt><dd><span class="tag {{ $tagClass }}">{{ $tagText }}</span></dd>
      <dt>{{ __('Activity') }}</dt><dd>{{ $title }}</dd>
      <dt>{{ __('For') }}</dt><dd>{{ $first }}</dd>
      <dt>{{ __('Paid with') }}</dt><dd>{{ __($payment->methodLabel()) }}</dd>
      <dt>{{ __('Amount') }}</dt><dd>&#8369;{{ number_format($payment->pesos(), 2) }} ({{ __($word) }})</dd>
      <dt>{{ __('Reference') }}</dt><dd>{{ $payment->reference }}</dd>
    </dl>
  </div>

  <div class="pay-actions">
    @if ($status === 'pending' && $demo)
      <a class="btn" href="{{ route('parent.payments.demo', $payment->reference) }}">{{ __('Continue to demo checkout') }}</a>
    @elseif ($status === 'pending')
      <a class="btn ghost" href="{{ url()->current() }}" id="payCheckAgain" hidden>{{ __('Check again') }}</a>
    @elseif ($payment->isDeclined() && $demo)
      <form method="POST" action="{{ route('parent.payments.start', $payment->listing_id) }}">
        @csrf
        <input type="hidden" name="learner_id" value="{{ $payment->learner_id }}">
        <button type="submit" class="btn" style="width:100%">{{ __('Try again') }}</button>
      </form>
    @endif
    <a class="btn {{ $status === 'paid' ? '' : 'blue' }}" href="{{ route('parent.repository.index', ['learner_id' => $payment->learner_id]) }}">{{ $status === 'pending' ? __('Leave this page and go to activities') : __('Back to activities') }}</a>
    <a class="btn ghost" href="{{ route('parent.payments.index') }}">{{ __('See payment history') }}</a>
  </div>
</div>
@endsection

@if ($payment->status === 'pending' && ! $payment->isDemo())
@push('scripts')
<script>
  // While the answer is pending, ask quietly every few seconds. When it changes, show the new page. After about two minutes, say what is going on.
  (function () {
    var url = @json(route('parent.payments.status', $payment->reference));
    var tries = 0;
    var maxTries = @json((int) config('payments.poll_tries', 40));
    var gap = @json((int) config('payments.poll_seconds', 3) * 1000);
    function giveUp() {
      var note = document.getElementById('payWaitNote');
      if (note) { note.textContent = {{ \Illuminate\Support\Js::from(__('Still checking. You can leave this page. If you paid, the activity unlocks as soon as the payment provider confirms it.')) }}; }
      var again = document.getElementById('payCheckAgain');
      if (again) { again.hidden = false; }
    }
    function ask() {
      tries += 1;
      fetch(url, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
        .then(function (r) { return r.ok ? r.json() : null; })
        .then(function (d) {
          if (d && d.status && d.status !== 'pending') { window.location.reload(); return; }
          if (tries >= maxTries) { giveUp(); return; }
          setTimeout(ask, gap);
        })
        .catch(function () { if (tries >= maxTries) { giveUp(); } else { setTimeout(ask, gap); } });
    }
    setTimeout(ask, 2500);
  })();
</script>
@endpush
@endif

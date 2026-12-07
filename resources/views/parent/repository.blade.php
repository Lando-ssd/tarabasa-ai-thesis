{{--
  The open repository, called Activities in the menu (Parent Actor Prompt Step 6): extra reading
  activities teachers have shared, for one child at a time. Unlocking is always per activity and per
  child. Free ones unlock at once; paid ones ask first (a simulated payment, no gateway, while test payments are switched off; with them on
  (config/payments.php) the parent goes to the payment provider's test page and only a confirmed payment unlocks); an unlocked
  one can be rated, one rating per parent per activity. The child then reads what was unlocked through
  their own login. A parent never reads for the child directly.
--}}
@extends('layouts.parent-shell')

@section('title', __('Activities').' | TaraBasa AI')

@section('content')
<h1>{{ __('Open repository') }}</h1>

@if ($learners->isEmpty())
  <p class="sub">{{ __('Extra reading activities shared by teachers across TaraBasa AI.') }}</p>
  <div class="card empty-hero">
    <div class="empty-ico">@include('learner._badge-icon', ['icon' => 'storefront', 'class' => 'ico'])</div>
    <h2>{{ __('Add a child first') }}</h2>
    <p>{{ __('Once you have added a child, you can unlock extra reading activities for them here.') }}</p>
    <div class="actions"><a href="{{ route('parent.children.create') }}" class="btn">{{ __('Add your child') }}</a></div>
  </div>
@else
  <p class="sub">{{ __('Extra reading activities shared by teachers across TaraBasa AI, for :name.', ['name' => $selectedLearner->first_name]) }}</p>

  @if (session('status'))
    <div class="flash">{{ session('status') }}</div>
  @endif
  @if ($errors->any())
    <div class="flash error">{{ $errors->first() }}</div>
  @endif
  {{-- The demo checkout says "pretend money" on its own pages, so this list carries no banner for it. Test mode leaves for
       another company's page, so it still says so here. --}}
  @if ($paymentsOn && $paymentsReady && ! $paymentsDemo)
    <div class="pay-banner">{{ __('Test mode. Payments here use pretend money. Nothing real is charged.') }} <a href="{{ route('parent.payments.index') }}">{{ __('Payment history') }}</a></div>
  @elseif ($paymentsOn && ! $paymentsReady)
    <div class="flash error">{{ __('Test payments are switched on but not set up yet, so paid activities cannot be unlocked right now. Nothing is charged.') }}</div>
  @endif

  @include('parent._child-chips', ['route' => 'parent.repository.index', 'extra' => array_filter(['filter' => $filter, 'best' => $onlyBest ? '1' : null])])

  <div class="filters" style="margin-top:18px">
    @foreach (['all' => 'All', 'free' => 'Free', 'paid' => 'Paid', 'unlocked' => 'Unlocked'] as $key => $label)
      <a href="{{ route('parent.repository.index', array_filter(['learner_id' => $selectedLearner->id, 'filter' => $key, 'best' => $onlyBest ? '1' : null])) }}" class="chip plain {{ $filter === $key ? 'on' : '' }}" @if ($filter === $key) aria-current="true" @endif>{{ __($label) }}</a>
    @endforeach
    @if ($hasMatching && ($rows->isNotEmpty() || $onlyBest))
      <a href="{{ route('parent.repository.index', array_filter(['learner_id' => $selectedLearner->id, 'filter' => $filter, 'best' => $onlyBest ? null : '1'])) }}" class="chip plain {{ $onlyBest ? 'on' : '' }}" @if ($onlyBest) aria-current="true" @endif>{{ $onlyBest ? __('Showing only matches for :name', ['name' => $selectedLearner->first_name]) : __('Only matches for :name', ['name' => $selectedLearner->first_name]) }}</a>
    @endif
    @if ($paymentsDemo)
      <a href="{{ route('parent.payments.index') }}" class="chip plain ra-history">{{ __('Payment history') }}</a>
    @endif
  </div>
  @if ($hasMatching && ! $onlyBest && $rows->isNotEmpty())
    <p class="note" style="margin:10px 0 0">{{ __('Activities that suit :name are shown first.', ['name' => $selectedLearner->first_name]) }}</p>
  @endif

  @if ($rows->isEmpty())
    <div class="card empty-hero">
      <div class="empty-ico">@include('learner._badge-icon', ['icon' => 'storefront', 'class' => 'ico'])</div>
      <h2>{{ $filter === 'all' && ! $onlyBest ? __('No activities shared yet') : __('No activities match this filter') }}</h2>
      <p>{{ $filter === 'all' && ! $onlyBest ? __('Check back soon. Teachers share activities here as they create them.') : __('Try a different tab above, or show all activities.') }}</p>
    </div>
  @else
    <div class="grid3">
      @foreach ($rows as $row)
        @php $listing = $row['listing']; $activity = $listing->activity; @endphp
        <div class="card item-card ra-card" data-ra-card="ra-{{ $listing->id }}">
          <div class="tags">
            @if ($row['level_match'])<span class="tag match">{{ __("Matches :name's level", ['name' => $selectedLearner->first_name]) }}</span>@endif
            @if ($row['pattern_match'])<span class="tag match">{{ __('Practises :skill', ['skill' => mb_strtolower(__(ucfirst($row['pattern_match'])))]) }}</span>@endif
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
          <p class="item-name"><button type="button" class="ra-title" data-ra-open="ra-{{ $listing->id }}" aria-haspopup="dialog">{{ $activity->title }}</button></p>
          <p class="note" style="margin:0">{{ __($activity->grade_level) }} &middot; {{ __($activity->competency_label) }}</p>
          <p class="rating {{ $row['avg_rating'] === null ? 'none' : '' }}">
            {{ $row['avg_rating'] !== null ? '★ '.$row['avg_rating'].' ('.($row['rating_count'] === 1 ? __('1 rating') : __(':count ratings', ['count' => $row['rating_count']])).')' : __('No ratings yet') }}
          </p>

          @if ($row['is_unlocked'])
            <button type="button" class="btn ghost" data-ra-open="ra-{{ $listing->id }}" aria-haspopup="dialog">{{ __('Ready to read') }} &middot; {{ __('Open') }}</button>

            <form method="POST" action="{{ route('parent.repository.rate', $listing) }}" class="rate-form">
              @csrf
              <input type="hidden" name="learner_id" value="{{ $selectedLearner->id }}">
              <input type="hidden" name="rating" class="rating-input" value="{{ $row['my_rating']->rating ?? '' }}">
              <div class="eyebrow" style="margin:6px 0">{{ __('Rate this activity') }}</div>
              <div class="stars star-picker">
                @for ($i = 1; $i <= 5; $i++)
                  <button type="button" class="star {{ ($row['my_rating']->rating ?? 0) >= $i ? 'on' : '' }}" data-value="{{ $i }}" aria-label="{{ $i === 1 ? __('1 star') : __(':count stars', ['count' => $i]) }}">@include('learner._badge-icon', ['icon' => 'star', 'class' => 'ico'])</button>
                @endfor
              </div>
              <textarea name="comment" placeholder="{{ __('Optional comment (for :name)', ['name' => $selectedLearner->first_name]) }}">{{ $row['my_rating']->comment ?? '' }}</textarea>
              <button type="submit" class="btn small" style="margin-top:10px">{{ $row['my_rating'] ? __('Update rating') : __('Rate this') }}</button>
            </form>
          @elseif ($listing->price_type === 'Free')
            <form method="POST" action="{{ route('parent.repository.unlock', $listing) }}">
              @csrf
              <input type="hidden" name="learner_id" value="{{ $selectedLearner->id }}">
              <button type="submit" class="btn" style="width:100%">{{ __('Get for free') }}</button>
            </form>
          @elseif ($paymentsOn)
            {{-- Test mode payments (config/payments.php): the parent leaves for the provider's own test page. Nothing is unlocked here. --}}
            @php $confirmId = 'confirm-'.$listing->id; $waiting = in_array($listing->id, $pendingListingIds, true); @endphp
            @if ($waiting)<p class="note" style="margin:0">{{ $paymentsDemo ? __('A demo payment for :name is still open.', ['name' => $selectedLearner->first_name]) : __('A test payment for :name is still open.', ['name' => $selectedLearner->first_name]) }}</p>@endif
            <button type="button" class="btn blue" data-toggle-confirm="{{ $confirmId }}" @disabled(! $paymentsReady)>@include('learner._badge-icon', ['icon' => 'lock-simple', 'class' => 'ico']) @if ($waiting){{ __('Continue to payment') }} @else {{ __('Unlock for :price', ['price' => '₱'.number_format($listing->price)]) }} ({{ __($paymentWord) }}) @endif</button>
            <div class="confirm" id="{{ $confirmId }}" hidden>
              @if ($paymentsDemo)
                {{ __("You will go to TaraBasa's demo checkout. It runs inside TaraBasa. We never ask for a card or wallet number, and nothing is sent to any other company. No real money is charged.") }}
              @else
                {{ __("You will leave TaraBasa to pay on the payment provider's test page. We send them only the price, the activity title and a reference number. We do not send :name's name, your name or your email.", ['name' => $selectedLearner->first_name]) }}
              @endif
              <form method="POST" action="{{ route('parent.payments.start', $listing) }}">
                @csrf
                <input type="hidden" name="learner_id" value="{{ $selectedLearner->id }}">
                <button type="submit" class="btn small" style="margin-top:10px">{{ $paymentsDemo ? __('Go to demo checkout') : __('Go to test payment') }}</button>
              </form>
              <button type="button" class="btn ghost small" data-toggle-confirm="{{ $confirmId }}">{{ __('Cancel') }}</button>
            </div>
          @else
            @php $confirmId = 'confirm-'.$listing->id; @endphp
            <button type="button" class="btn blue" data-toggle-confirm="{{ $confirmId }}">@include('learner._badge-icon', ['icon' => 'lock-simple', 'class' => 'ico']) {{ __('Unlock for :price', ['price' => '₱'.number_format($listing->price)]) }}</button>
            <div class="confirm" id="{{ $confirmId }}" hidden>
              {{ __('Unlock this for :price for :name? This is a simulated payment, so nothing is charged.', ['price' => '₱'.number_format($listing->price), 'name' => $selectedLearner->first_name]) }}
              <form method="POST" action="{{ route('parent.repository.unlock', $listing) }}">
                @csrf
                <input type="hidden" name="learner_id" value="{{ $selectedLearner->id }}">
                <button type="submit" class="btn small" style="margin-top:10px">{{ __('Confirm unlock') }}</button>
              </form>
              <button type="button" class="btn ghost small" data-toggle-confirm="{{ $confirmId }}">{{ __('Cancel') }}</button>
            </div>
          @endif
          @unless ($row['is_unlocked'])
            <button type="button" class="ra-more" data-ra-open="ra-{{ $listing->id }}" aria-haspopup="dialog">{{ __('View details') }}</button>
          @endunless
        </div>
        @include('parent._repository-window')
      @endforeach
    </div>
  @endif
@endif
@endsection

@push('scripts')
<script>
  // Paid activities: show or hide the "are you sure" panel.
  document.querySelectorAll('[data-toggle-confirm]').forEach(function (button) {
    button.addEventListener('click', function () {
      var panel = document.getElementById(button.dataset.toggleConfirm);
      if (panel) { panel.hidden = !panel.hidden; }
    });
  });

  // The five stars: tapping one fills up to it and sets the hidden rating that is submitted.
  document.querySelectorAll('.star-picker').forEach(function (picker) {
    var input = picker.closest('.rate-form').querySelector('.rating-input');
    var stars = picker.querySelectorAll('.star');
    stars.forEach(function (star) {
      star.addEventListener('click', function () {
        var value = parseInt(star.dataset.value, 10);
        input.value = value;
        stars.forEach(function (s) { s.classList.toggle('on', parseInt(s.dataset.value, 10) <= value); });
      });
    });
  });

  // An activity opens in a window: from its title, its "Open" or "View details" button, or a click on the card itself
  // (never on a button, a field or a form inside it).
  function raOpen(id) {
    var win = document.getElementById(id);
    if (!win) { return; }
    if (typeof win.showModal === 'function') { win.showModal(); } else { win.setAttribute('open', ''); }
  }
  document.querySelectorAll('[data-ra-open]').forEach(function (button) {
    button.addEventListener('click', function (e) { e.stopPropagation(); raOpen(button.dataset.raOpen); });
  });
  document.querySelectorAll('[data-ra-card]').forEach(function (card) {
    card.addEventListener('click', function (e) {
      if (e.target.closest('button, a, input, textarea, select, label, form, .confirm')) { return; }
      raOpen(card.dataset.raCard);
    });
  });
  document.querySelectorAll('.ra-win').forEach(function (win) {
    win.addEventListener('click', function (e) {
      // The close button, or a click on the shade around the window.
      if (e.target === win || e.target.closest('[data-ra-close]')) {
        if (typeof win.close === 'function') { win.close(); } else { win.removeAttribute('open'); }
      }
    });
  });

  // A real loading state on every unlock and rate submission, so a second tap cannot double submit.
  document.querySelectorAll('.item-card form, .ra-win form').forEach(function (form) {
    form.addEventListener('submit', function (e) {
      var button = e.submitter || form.querySelector('button[type="submit"]');
      if (!button) { return; }
      if (button.dataset.label === undefined) { button.dataset.label = button.textContent; }
      button.disabled = true;
      button.textContent = {{ \Illuminate\Support\Js::from(__('One moment')) }};
    });
  });
  // Paying leaves for another site. If the parent comes Back, the browser may bring this page back as it was left
  // (a saved copy), with the buttons still on "One moment" and disabled: put them back.
  window.addEventListener('pageshow', function (e) {
    if (!e.persisted) { return; }
    document.querySelectorAll('.item-card form button[type="submit"], .ra-win form button[type="submit"]').forEach(function (button) {
      if (button.dataset.label !== undefined) { button.textContent = button.dataset.label; button.disabled = false; }
    });
  });
</script>
@endpush

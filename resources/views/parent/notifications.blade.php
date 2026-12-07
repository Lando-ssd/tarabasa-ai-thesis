{{--
  Alerts (Parent Actor Prompt Step 8): updates about the parent's children, in a clearly separate
  section per child, newest first, grouped by day. An unread one is a form: tapping it marks it read.
  Needs Attention is the urgent kind; everything else is a routine update.
--}}
@extends('layouts.parent-shell')

@section('title', __('Alerts').' | TaraBasa AI')

@section('content')
<div class="top-actions">
  <div>
    <h1>{{ __('Alerts') }}</h1>
    <p class="sub" style="margin-bottom:0">{{ __("Updates about your children's reading, grouped by child.") }}</p>
  </div>
  @if ($unreadCount > 0)
    <form method="POST" action="{{ route('notifications.mark-all-read') }}" class="mark-all-form">
      @csrf
      <button type="submit" class="btn ghost small">{{ __('Mark all as read') }}</button>
    </form>
  @endif
</div>

<div class="filters" style="margin-top:18px">
  @foreach (['all' => 'All', 'attention' => 'Needs attention', 'routine' => 'Updates'] as $key => $label)
    <a href="{{ route('parent.notifications.index', ['filter' => $key]) }}" class="chip plain {{ $filter === $key ? 'on' : '' }}" @if ($filter === $key) aria-current="true" @endif>{{ __($label) }}</a>
  @endforeach
</div>

@if ($byLearner->isEmpty())
  <div class="card hint">{{ __("No alerts here yet. Updates about your children's reading will show up when they read.") }}</div>
@else
  @foreach ($byLearner as $learnerName => $dayGroups)
    @php $anyNotification = $dayGroups->flatten()->first(); @endphp
    <div class="learner-block">
      <div class="learner-head">
        @if ($anyNotification?->learner)
          @include('parent._avatar', ['learner' => $anyNotification->learner])
        @endif
        <b>{{ $learnerName }}</b>
      </div>

      @foreach ($dayGroups as $label => $notifications)
        <div class="day">{{ __($label) }}</div>
        <div class="list">
          @foreach ($notifications as $notification)
            @php
              $isPin = in_array($notification->type, [\App\Models\Notification::TYPE_PIN_LOCKED, \App\Models\Notification::TYPE_PIN_CHANGED], true);
              $isAttention = in_array($notification->type, [\App\Models\Notification::TYPE_NEEDS_ATTENTION, \App\Models\Notification::TYPE_PIN_LOCKED], true);
              $kind = $isAttention ? 'attention' : ($notification->type === \App\Models\Notification::TYPE_LEVEL_CONFIRMED ? 'level' : 'summary');
              $isShared = $notification->type === \App\Models\Notification::TYPE_NEW_SHARED_ACTIVITY;
              $icon = $isPin ? 'key' : ($isAttention ? 'warning-circle' : ($kind === 'level' ? 'trend-up' : ($isShared ? 'book-open-text' : 'check-circle')));
              $title = $notification->type === \App\Models\Notification::TYPE_NEEDS_ATTENTION ? 'Needs a look' : ($isShared ? 'New shared activity' : $notification->type);
            @endphp
            @if (! $notification->is_read)
              <form method="POST" action="{{ route('notifications.read', $notification) }}" class="notif-form">
                @csrf
                <button type="submit" class="notif unread {{ $isAttention ? 'flagged' : '' }}">
                  <span class="notif-ico {{ $kind }}">@include('learner._badge-icon', ['icon' => $icon, 'class' => 'ico'])</span>
                  <span><b>{{ __($title) }}</b><span class="d">{{ $notification->message }}</span></span>
                  <span class="notif-meta"><span class="new">{{ __('New') }}</span><span>{{ \App\Support\LearnerClock::local($notification->timestamp)->format('g:i A') }}</span></span>
                </button>
              </form>
            @else
              <div class="notif">
                <span class="notif-ico {{ $kind }}">@include('learner._badge-icon', ['icon' => $icon, 'class' => 'ico'])</span>
                <span><b>{{ __($title) }}</b><span class="d">{{ $notification->message }}</span></span>
                <span class="notif-meta"><span>{{ \App\Support\LearnerClock::local($notification->timestamp)->format('g:i A') }}</span></span>
              </div>
            @endif
          @endforeach
        </div>
      @endforeach
    </div>
  @endforeach
@endif
@endsection

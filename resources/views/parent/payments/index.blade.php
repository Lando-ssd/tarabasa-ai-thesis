{{--
  A Parent's test payments, newest first (config/payments.php). Every attempt is listed with its way of paying, the amount and what happened, so
  the parent can see why something is or is not unlocked. Expects $payments (with listing.activity and learner) and $paymentsOn.
--}}
@extends('layouts.parent-shell')

@section('title', __('Payment history').' | TaraBasa AI')

@section('content')
<h1>{{ __('Payment history') }}</h1>
@php $demo = \App\Services\PaymentService::word() === 'demo'; @endphp
<p class="sub">{{ $demo ? __('Demo payments for shared activities. They use pretend money, so nothing real was ever charged.') : __('Test payments for shared activities. They use pretend money, so nothing real was ever charged.') }}</p>

@if (! $paymentsOn)
  <div class="pay-banner">{{ $demo ? __('Demo payments are switched off at the moment. Paid activities use the simulated step instead.') : __('Test payments are switched off at the moment. Paid activities use the simulated step instead.') }}</div>
@endif

@if ($payments->isEmpty())
  <div class="card empty-hero">
    <div class="empty-ico">@include('learner._badge-icon', ['icon' => 'storefront', 'class' => 'ico'])</div>
    <h2>{{ __('No payments yet') }}</h2>
    <p>{{ $demo ? __('When you pay for a paid activity in demo mode, each attempt is listed here.') : __('When you pay for a paid activity in test mode, each attempt is listed here.') }}</p>
    <div class="actions"><a href="{{ route('parent.repository.index') }}" class="btn">{{ __('Go to activities') }}</a></div>
  </div>
@else
  <div class="pay-list">
    @foreach ($payments as $payment)
      <div class="card pay-row">
        <div>
          <b>{{ $payment->listing?->activity?->title ?? __('An activity') }}</b>
          <small>{{ __('for :name', ['name' => $payment->learner?->first_name ?? __('your child')]) }} &middot; {{ __($payment->methodLabel()) }} &middot; &#8369;{{ number_format($payment->pesos(), 2) }} ({{ __($payment->modeWord()) }})</small>
          <small>{{ $payment->reference }} &middot; {{ $payment->created_at->timezone('Asia/Manila')->format('j M Y, g:i A') }}</small>
        </div>
        <span class="tag {{ $payment->statusClass() }}">{{ __($payment->statusLabel()) }}</span>
      </div>
    @endforeach
  </div>
  <p class="note" style="margin-top:14px">{{ __('Only the most recent 50 attempts are shown.') }}</p>
@endif
@endsection

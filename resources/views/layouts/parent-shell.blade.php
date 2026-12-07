{{--
  The Parent app shell: a left menu bar (a bottom bar on a phone) plus the page. Used by
  Home, Children, Progress, Activities (the open repository), Alerts and Profile. The
  add-a-child steps, the "all set" page and the link-a-child page are focused screens without the menu bar, in the same look
  (public/css/parent-focus.css).

  The look is the Learner Home's family, calmer for adults: white cards with a lip, the
  orange clay buttons, the game face for headings, no emoji. Styles are in
  public/css/parent-app.css. $navUnread (the Alerts count) comes from a view composer
  (AppServiceProvider), so no controller has to pass it.
--}}
@php $me = auth()->user(); $screen = \App\Services\ParentScreenSettings::of($me); @endphp
<!DOCTYPE html>
<html lang="{{ $screen['language'] }}" data-text="{{ $screen['textSize'] }}">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>@yield('title', 'TaraBasa AI')</title>
<link rel="stylesheet" href="{{ asset('css/fonts.css') }}?v={{ substr(md5_file(public_path('css/fonts.css')), 0, 10) }}">
<link rel="stylesheet" href="{{ asset('css/parent-app.css') }}?v={{ substr(md5_file(public_path('css/parent-app.css')), 0, 12) }}">
@stack('head')
</head>
<body>
<div class="shell">
  @include('parent._sidebar')

  <div class="main-col">
    <div class="phone-top">
      <div class="brand">TaraBasa<span>AI</span></div>
      @include('parent._screen-settings', ['class' => 'ps-phone'])
      <a class="me-av" href="{{ route('parent.profile.edit') }}" aria-label="{{ __('My profile') }}">{{ mb_strtoupper(mb_substr($me->first_name, 0, 1)) }}@if ($me->photo_version)<img src="{{ $me->photoUrl() }}" alt="" onerror="this.style.display='none'">@endif</a>
    </div>
    <main class="main">
      <div class="ps-row">@include('parent._screen-settings', ['class' => 'ps-desk'])</div>
      <div class="wrap">
      @yield('content')
    </div></main>
  </div>
</div>

@include('parent._tabbar')
@stack('scripts')
</body>
</html>

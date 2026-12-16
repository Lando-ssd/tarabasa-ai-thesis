{{--
  My Bookshelf: one book per activity the child has really finished (times
  read, best score, last read). "Read Again" is free practice: it is never
  scored, so it can't change points, streak or level.
--}}
@extends('layouts.learner-shell')

@section('title', 'My Bookshelf — TaraBasa AI')
@section('page', 'bookshelf')

@php
    $covers = [['bs-blue', 'book'], ['bs-green', 'book-open']];
    // Always show a couple of empty slots so the shelf looks like it has room to grow.
    $emptySlots = $books->isEmpty() ? 4 : 2;
@endphp

@section('content')
<div class="subpage" id="page-bookshelf">
  @if ($library !== [])
    {{-- Stories to read for fun (config/library.php). The child's own finished books follow. --}}
    <div class="pg-head">
      <h1 class="pg-title">Books for you</h1>
      @include('learner._cue-say', ['cueSay' => 'Open one and read it for fun. Tara can read it to you.'])
      <span class="pg-count">{{ count($library) }} {{ count($library) === 1 ? 'story' : 'stories' }}</span>
    </div>
    <div class="bs-shelf">
      <div class="bs-books">
        @foreach ($library as $i => $story)
          <div class="bs-book {{ ['bs-green', 'bs-blue'][$i % 2] }}">
            @if ($cover = \App\Support\Library::cover($story['slug']))
              <div class="bs-cover bs-art"><img src="{{ $cover }}" alt=""></div>
            @else
              <div class="bs-cover"><span class="bs-emoji">@include('learner._badge-icon', ['icon' => 'book-open', 'class' => 'badge-svg'])</span><span class="bs-times">{{ $story['grade'] }}</span></div>
            @endif
            <h3>{{ $story['title'] }}</h3>
            @if ($cover)<div class="bs-last">{{ $story['grade'] }}</div>@endif
            <a class="clay-btn orange bs-btn" href="{{ route('learner.library.show', $story['slug']) }}">Open</a>
          </div>
        @endforeach
      </div>
      <div class="bs-plank"></div>
    </div>
  @endif

  <div class="pg-head">
    <h1 class="pg-title">My Bookshelf</h1>
    @include('learner._cue-say', ['cueSay' => 'Read a book again to beat your best score. It is free practice! No points and no streak changes.'])
    <span class="pg-count">{{ $books->count() }} {{ $books->count() === 1 ? 'book' : 'books' }}</span>
  </div>

  <div class="bs-shelf">
    <div class="bs-books">
      @foreach ($books as $i => $book)
        @php [$tone, $coverIcon] = $covers[$i % 2]; @endphp
        <div class="bs-book {{ $tone }}">
          {{-- A finished book wears its story's picture, when it has one. --}}
          @php
            $own = \App\Support\ActivityPictures::ownPhotoUrl($book['activity']);
            $picture = $own ?? \App\Support\ActivityPictures::url($book['activity']->picture);
          @endphp
          <div class="bs-cover">@if ($picture)<span class="bs-sticker {{ $own ? 'own' : '' }}"><img src="{{ $picture }}" alt="" onerror="this.parentNode.hidden = true"></span>@else<span class="bs-emoji">@include('learner._badge-icon', ['icon' => $coverIcon, 'class' => 'badge-svg'])</span>@endif<span class="bs-times">Read {{ $book['timesRead'] }} {{ $book['timesRead'] === 1 ? 'time' : 'times' }}</span></div>
          <h3>{{ $book['activity']->title }}</h3>
          <div class="bs-best"><span>Best</span><div class="bs-tube"><i style="width:{{ min(100, (int) round($book['bestAccuracy'])) }}%"></i></div><b>{{ (int) round($book['bestAccuracy']) }}%</b></div>
          <div class="bs-last">Last read {{ \App\Support\LearnerClock::local($book['mostRecentDate'])->format('M j') }}</div>
          <a class="clay-btn orange bs-btn" href="{{ route('learner.bookshelf.reread', $book['activity']) }}">Read Again</a>
        </div>
      @endforeach

      @for ($i = 0; $i < $emptySlots; $i++)
        <div class="bs-book bs-empty">
          <div class="bs-cover"><span class="bs-plus">+</span></div>
          <h3>Your next book</h3>
          <div class="bs-last">Read to add</div>
        </div>
      @endfor
    </div>
    <div class="bs-plank"></div>
  </div>
</div>
@endsection

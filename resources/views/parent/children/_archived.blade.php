{{--
  Archived children: hidden everywhere else, kept with their readings and badges, and brought back by any linked guardian
  (ArchiveService::restoreChild). Needs: $archived (the children this parent archived or that archiving an account took).
--}}
@if ($archived->isNotEmpty())
  <div class="card arch-card">
    <div class="eyebrow">{{ __('Archived children') }}</div>
    <div class="list">
      @foreach ($archived as $a)
        <div class="item">
          <span class="item-body"><span class="item-title">{{ $a->first_name }}</span><span class="item-sub">{{ __('Archived :date. Readings and badges are kept.', ['date' => $a->archived_at->timezone('Asia/Manila')->format('M j, Y')]) }}</span></span>
          <form method="POST" action="{{ route('parent.children.restore', $a) }}">@csrf<button type="submit" class="btn ghost small">@include('learner._badge-icon', ['icon' => 'arrow-counter-clockwise', 'class' => 'ico']) {{ __('Restore') }}</button></form>
        </div>
      @endforeach
    </div>
  </div>
@endif

{{-- This week's reading goal for one child. Expects: $learner, $summary (App\Support\ChildSummary). --}}
<div class="eyebrow">{{ __("This week's goal") }}</div>
<div class="goal-top"><b>{{ $summary['weeklyCount'] }} <small>{{ __('of :target readings', ['target' => $summary['weeklyTarget']]) }}</small></b></div>
<div class="segs">
  @for ($i = 1; $i <= $summary['weeklyTarget']; $i++)
    <span class="seg {{ $i <= $summary['weeklyCount'] ? 'on' : '' }}"></span>
  @endfor
</div>
<p class="goal-note">
  @if ($summary['weeklyMet'])
    {{ __(':name reached the goal this week. Well done.', ['name' => $learner->first_name]) }}
  @else
    {{ $summary['weeklyLeft'] === 1 ? __(':name is 1 reading away from the weekly goal.', ['name' => $learner->first_name]) : __(':name is :left readings away from the weekly goal.', ['name' => $learner->first_name, 'left' => $summary['weeklyLeft']]) }}
  @endif
</p>

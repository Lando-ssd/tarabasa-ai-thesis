{{--
  The parent's own choice of language and text size (config/parent_ui.php, App\Services\ParentScreenSettings). Every button saves
  and comes back to the same page. Opens and closes without any script.
--}}
@php $screen = \App\Services\ParentScreenSettings::of(auth()->user()); @endphp
<details class="ps {{ $class ?? '' }}">
  <summary aria-label="{{ __('Language and text size') }}">
    @include('learner._badge-icon', ['icon' => 'globe-hemisphere-west', 'class' => 'ico'])
    <span>{{ config("parent_ui.languages.{$screen['language']}.short") }} &middot; Aa</span>
  </summary>
  <form method="POST" action="{{ route('parent.preferences') }}" class="ps-menu">
    @csrf
    <b>{{ __('Language') }}</b>
    <div class="ps-seg">
      @foreach (config('parent_ui.languages') as $key => $language)
        <button type="submit" name="language" value="{{ $key }}" aria-pressed="{{ $screen['language'] === $key ? 'true' : 'false' }}">{{ $language['name'] }}</button>
      @endforeach
    </div>
    <b>{{ __('Text size') }}</b>
    <div class="ps-seg">
      @foreach (config('parent_ui.text_sizes') as $key => $textSize)
        <button type="submit" name="text_size" value="{{ $key }}" aria-pressed="{{ $screen['textSize'] === $key ? 'true' : 'false' }}">{{ __($textSize['name']) }}</button>
      @endforeach
    </div>
    <p>{{ __('Only your own screens change.') }}</p>
  </form>
</details>

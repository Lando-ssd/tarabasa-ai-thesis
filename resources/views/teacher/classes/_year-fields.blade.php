{{--
  The two dates of a school year, typed by the teacher: the first day and the last day. Used by the New class window (for a new
  school year) and by the Edit dates window. The page checks them as they are typed (data-year-check-url); the server checks again.
  Needs: $start, $end (Y-m-d or null), $idp (a prefix for the ids). Optional: $off (true while the fields are hidden, so they are not sent), $showErrors (this form failed, so say why).
--}}
<div class="grid2" data-year-dates>
  <div class="field"><label for="{{ $idp }}-start">First day</label><input type="date" id="{{ $idp }}-start" name="starts_on" value="{{ $start }}" required @disabled(! empty($off))></div>
  <div class="field"><label for="{{ $idp }}-end">Last day</label><input type="date" id="{{ $idp }}-end" name="ends_on" value="{{ $end }}" required @disabled(! empty($off))></div>
  <div style="grid-column:1/-1">
    <div class="codecheck" data-year-note role="status" aria-live="polite" hidden><span data-year-text></span></div>
    @if (! empty($showErrors))
      @error('ends_on')<span class="field-error" data-year-server>{{ $message }}</span>@enderror
      @error('starts_on')<span class="field-error" data-year-server>{{ $message }}</span>@enderror
    @endif
  </div>
</div>

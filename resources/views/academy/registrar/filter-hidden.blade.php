@foreach ($filters as $key => $value)
    @if ($value !== null && $value !== '')<input type="hidden" name="filters[{{ $key }}]" value="{{ $value }}">@endif
@endforeach

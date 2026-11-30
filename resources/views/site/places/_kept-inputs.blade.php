{{-- Inside a board's filter form: the map view and the "Near me" position stay through a new filter. --}}
@foreach(request()->only(['view', 'sort', 'lat', 'lng']) as $key => $value)
    @if(is_string($value) && $value !== '')
        <input type="hidden" name="{{ $key }}" value="{{ $value }}">
    @endif
@endforeach

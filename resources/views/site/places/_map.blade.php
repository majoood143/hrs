{{--
    A directory board's map: every place matching the board's filters that has a pin (at most 500),
    and how many are left off (no pin yet, or past the 500 drawn). $query = the board's query before paging, $route = the place page's
    route name, $viewLabel = the popup button. $fullscreen: the app's WebView (no page around it).
--}}
@php
    $near = \App\Support\Maps\Distance::fromRequest(request());
    $limit = 500;
    $withPin = fn () => (clone $query)->whereNotNull('latitude')->whereNotNull('longitude');
    $located = $withPin()->limit($limit)->get();
    $overflow = max(0, $withPin()->reorder()->count() - $limit);
    $unlocated = (clone $query)->reorder()
        ->where(fn ($q) => $q->whereNull('latitude')->orWhereNull('longitude'))
        // an online-only shop has no place to pin: it is not missing from the map
        ->when($query->getModel() instanceof \App\Models\Shop, fn ($q) => $q->where('is_online', false))
        ->count();
    $points = $located->map(fn ($place) => [
        'lat' => (float) $place->latitude,
        'lng' => (float) $place->longitude,
        'name' => $place->name,
        'city' => $place->city?->name,
        'logo' => $place->getAttribute('profile_photo_url') ?? $place->getAttribute('cover_photo_url'),
        'services' => $place->services->pluck('name')->all(),
        'distance' => \App\Support\Maps\Distance::fields($near, $place->latitude, $place->longitude)['distance'],
        'url' => route($route, $place->slug),
    ])->values();
@endphp

<div @class(['relative', 'mt-6' => ! $fullscreen])>
    <div data-places-map
         role="region"
         aria-label="{{ __('places.map_label') }}"
         data-places='@json($points)'
         @if($near) data-near='@json($near)' @endif
         data-tiles="{{ config('maps.tiles') }}"
         data-attribution="{{ config('maps.attribution') }}"
         data-view-label="{{ $viewLabel }}"
         data-here-label="{{ __('places.you_are_here') }}"
         @if($fullscreen) data-fullscreen @endif
         @class([
             'z-0 w-full',
             'h-[100dvh]' => $fullscreen,
             'h-[32rem] overflow-hidden rounded-3xl border border-warm-200/70 shadow-sm shadow-warm-900/5' => ! $fullscreen,
         ])></div>

    @if($overflow > 0)
        <p @class([
            'text-center text-sm font-semibold text-warm-800',
            'mt-3' => ! $fullscreen,
            'absolute inset-x-4 top-24 z-[500] mx-auto w-fit rounded-full bg-white/95 px-4 py-1.5 shadow' => $fullscreen,
        ])>{{ trans_choice('places.over_limit', $overflow, ['count' => $overflow, 'shown' => $limit]) }}</p>
    @endif

    @if($unlocated > 0)
        <p @class([
            'text-center text-sm text-warm-900/60',
            'mt-3' => ! $fullscreen,
            'absolute inset-x-4 top-12 z-[500] mx-auto w-fit rounded-full bg-white/95 px-4 py-1.5 shadow' => $fullscreen,
        ])>{{ trans_choice('places.no_location', $unlocated, ['count' => $unlocated]) }}</p>
    @endif
</div>

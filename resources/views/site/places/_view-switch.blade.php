{{-- A directory board's List / Map switch and "Near me" button; every filter stays in the links. --}}
@php($view = request('view') === 'map' ? 'map' : 'list')
<div class="mt-6 flex flex-wrap items-center justify-center gap-3">
    <div class="inline-flex rounded-full border border-warm-200 bg-white p-1 text-sm font-semibold" role="tablist">
        @foreach(['list' => '☰', 'map' => '🗺'] as $key => $icon)
            <a href="{{ request()->fullUrlWithQuery(['view' => $key === 'map' ? 'map' : null, 'page' => null]) }}"
               role="tab" aria-selected="{{ $view === $key ? 'true' : 'false' }}"
               @class([
                   'inline-flex items-center gap-1.5 rounded-full px-4 py-1.5',
                   'bg-warm-600 text-white' => $view === $key,
                   'text-warm-800 hover:bg-warm-100' => $view !== $key,
               ])><span aria-hidden="true">{{ $icon }}</span>{{ __("places.view_{$key}") }}</a>
        @endforeach
    </div>

    <button type="button" data-near-me data-failed="{{ __('places.near_me_failed') }}"
            class="btn-warm-outline inline-flex items-center gap-1.5 !px-4 !py-1.5 text-sm">
        <span aria-hidden="true">📍</span>{{ __('places.near_me') }}
    </button>
</div>

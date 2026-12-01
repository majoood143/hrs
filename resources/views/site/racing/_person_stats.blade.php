{{-- A jockey's or trainer's all-season racing numbers ($stats from HasRacingStats; $lang = their lang file). --}}
@if($stats)
    <p class="mt-4 text-xs font-bold uppercase tracking-wide text-warm-600">{{ __($lang.'.insights_title') }}</p>
    <dl class="mt-2 grid grid-cols-2 gap-3 sm:grid-cols-4">
        @foreach(['rank' => '#'.$stats['rank'], 'runs' => $stats['runs'], 'wins' => $stats['wins'], 'win_rate' => $stats['win_rate'].'%'] as $key => $value)
            <div class="rounded-2xl bg-warm-50 p-3 text-center">
                <dt class="text-xs text-warm-900/60">{{ __($lang.'.insights_'.$key) }}</dt>
                <dd class="mt-1 font-display text-2xl font-semibold text-warm-900" dir="ltr">{{ $value }}</dd>
            </div>
        @endforeach
    </dl>
    <p class="mt-2 text-xs text-warm-900/50">{{ __($lang.'.insights_body') }}</p>
@endif

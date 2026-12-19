@php
    $params = fn (array $extra = []) => array_filter(array_merge(['entity' => $entity, 'season' => $season, 'breed' => $breed, 'sort' => $sort, 'q' => $q], $extra), fn ($v) => $v !== '');
    $url = fn (array $extra) => route('racing.statistics', $params($extra));
    $field = 'w-full rounded-xl border border-warm-200 bg-warm-50 px-4 py-3 text-sm text-warm-900 focus:border-warm-500 focus:outline-none focus:ring-2 focus:ring-warm-300';
    $label = 'mb-1 block text-xs font-semibold uppercase tracking-wide text-warm-700';
@endphp

<x-layouts.site
    :seo-title="$seoTitle"
    :seo-description="$seoDescription"
    :seo-image="$seoImage"
    :og-type="$ogType"
    :canonical-url="$canonicalUrl"
    :noindex="$noindex"
    :nofollow="$nofollow"
>
    <div class="mx-auto max-w-6xl px-6 py-14">
        <x-racing.nav active="statistics" />

        <div class="mx-auto mt-10 max-w-2xl text-center" data-reveal>
            <p class="section-eyebrow">{{ __('racing.eyebrow') }}</p>
            <h1 class="mt-2 font-display text-3xl font-semibold text-warm-900 sm:text-4xl">{{ __('racing.pages.statistics.title') }}</h1>
            <p class="mt-3 text-warm-900/70">{{ __('racing.pages.statistics.subtitle') }}</p>
        </div>

        @if($unavailable)
            <div class="mt-10 rounded-3xl border border-dashed border-warm-300 bg-white/60 px-6 py-14 text-center">
                <p class="font-display text-xl font-semibold text-warm-900">{{ __('racing.unavailable_title') }}</p>
                <p class="mt-2 text-warm-900/60">{{ __('racing.unavailable_body') }}</p>
            </div>
        @else
            <nav aria-label="{{ __('racing.pages.statistics.title') }}" class="mt-10">
                <ul class="flex flex-wrap justify-center gap-2">
                    @foreach(\App\Services\Racing\RacingStatistics::ENTITIES as $option)
                        <li>
                            <a href="{{ $url(['entity' => $option, 'q' => '']) }}" @if($entity === $option) aria-current="page" @endif
                               class="inline-flex items-center rounded-full border px-4 py-2 text-sm font-semibold transition
                                      {{ $entity === $option ? 'border-warm-600 bg-warm-600 text-white' : 'border-warm-200 bg-white text-warm-800 hover:border-warm-400 hover:text-warm-900' }}">
                                {{ __('racing.types.'.$option) }}
                            </a>
                        </li>
                    @endforeach
                </ul>
            </nav>

            <form action="{{ route('racing.statistics') }}" method="GET" class="card-warm mt-6 grid gap-4 p-6 sm:grid-cols-2 lg:grid-cols-[1fr_12rem_12rem_auto] lg:p-8">
                <div>
                    <label for="stats-q" class="{{ $label }}">{{ __('racing.statistics.name') }}</label>
                    <input id="stats-q" type="search" name="q" value="{{ $q }}" maxlength="{{ config('racing.max_query_length') }}" placeholder="{{ __('racing.statistics.name_placeholder') }}" autocomplete="off" class="{{ $field }}">
                </div>
                <div>
                    <label for="stats-season" class="{{ $label }}">{{ __('racing.calendar.season') }}</label>
                    <select id="stats-season" name="season" class="{{ $field }}">
                        @foreach($seasons as $option)
                            <option value="{{ $option }}" @selected($season === $option)>{{ $option }}</option>
                        @endforeach
                        <option value="all" @selected($season === 'all')>{{ __('racing.statistics.all_seasons') }}</option>
                    </select>
                </div>
                <div>
                    <label for="stats-breed" class="{{ $label }}">{{ __('racing.handicap.breed') }}</label>
                    <select id="stats-breed" name="breed" class="{{ $field }}">
                        @foreach(array_keys(\App\Services\Racing\RacingStatistics::BREEDS) as $option)
                            <option value="{{ $option }}" @selected($breed === $option)>{{ __('racing.handicap.breeds.'.$option) }}</option>
                        @endforeach
                    </select>
                </div>
                <input type="hidden" name="entity" value="{{ $entity }}">
                <input type="hidden" name="sort" value="{{ $sort }}">
                <div class="flex items-end">
                    <button type="submit" class="btn-warm w-full justify-center">{{ __('racing.search') }}</button>
                </div>
            </form>

            <dl class="mt-6 grid gap-3 sm:grid-cols-3">
                @foreach(['wins' => number_format($totals['wins']), 'runs' => number_format($totals['runs']), 'prize' => \App\Models\SiteSetting::formatCurrencyHtml($totals['prize_money'])] as $key => $value)
                    <div class="rounded-2xl bg-warm-50 p-3 text-center">
                        <dt class="text-xs text-warm-900/60">{{ __('racing.statistics.totals.'.$key) }}</dt>
                        <dd class="mt-1 font-display text-2xl font-semibold text-warm-900" dir="ltr">{{ $value }}</dd>
                    </div>
                @endforeach
            </dl>

            @if($highlights !== [] && $q === '' && $rows->currentPage() === 1)
                <h2 class="mt-10 font-display text-xl font-semibold text-warm-900">{{ __('racing.statistics.highlights_title') }}</h2>
                <ul class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    @foreach($highlights as $item)
                        <li class="rounded-2xl border border-warm-200 bg-white p-4">
                            <p class="text-xs font-semibold uppercase tracking-wide text-warm-700">{{ $item['title'] }}</p>
                            <p class="mt-2"><x-racing.entity :type="$entity" :entity="$item" /></p>
                            <p class="mt-1 text-sm text-warm-900/70">{{ $item['text'] }}</p>
                        </li>
                    @endforeach
                </ul>
            @endif

            @if($rows->isEmpty())
                <div class="mt-10 rounded-3xl border border-dashed border-warm-300 bg-white/60 px-6 py-14 text-center">
                    <p class="font-display text-xl font-semibold text-warm-900">{{ __('racing.no_results_title') }}</p>
                    <p class="mt-2 text-warm-900/60">{{ __('racing.statistics.empty') }}</p>
                </div>
            @else
                @if(in_array($sort, ['win_rate', 'prize_per_run'], true))
                    <p class="mt-6 text-center text-sm text-warm-900/60">{{ __('racing.statistics.min_runs', ['count' => $minRuns]) }}</p>
                @endif
                <div class="mt-8 overflow-x-auto rounded-2xl border border-warm-200/70 bg-white shadow-sm shadow-warm-900/5">
                    <table class="min-w-full text-sm">
                        <thead class="bg-warm-50 text-xs font-semibold uppercase tracking-wide text-warm-700">
                            <tr>
                                <th scope="col" class="px-4 py-3 text-start">{{ __('racing.statistics.columns.rank') }}</th>
                                <th scope="col" class="px-4 py-3 text-start">{{ __('racing.profile_types.'.$entity) }}</th>
                                @foreach(['prize', 'prize_per_run', 'wins', 'win_rate'] as $col)
                                    <th scope="col" class="px-4 py-3 text-start" @if($sort === $col) aria-sort="descending" @endif>
                                        <a href="{{ $url(['sort' => $col]) }}" class="inline-flex items-center gap-1 hover:text-warm-900">
                                            {{ __('racing.statistics.sorts.'.$col) }}
                                            @if($sort === $col)<span aria-hidden="true">▼</span>@endif
                                        </a>
                                    </th>
                                @endforeach
                                <th scope="col" class="px-4 py-3 text-start">{{ __('racing.statistics.columns.runs') }}</th>
                                @foreach([2, 3, 4, 5] as $place)
                                    <th scope="col" class="px-4 py-3 text-start">{{ __('racing.statistics.places.'.$place) }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-warm-100 text-warm-900">
                            @foreach($rows as $row)
                                <tr class="hover:bg-warm-50/60">
                                    <td class="px-4 py-3 font-semibold">{{ $row['rank'] ?? '—' }}</td>
                                    <td class="px-4 py-3"><x-racing.entity :type="$entity" :entity="$row" /></td>
                                    <td class="whitespace-nowrap px-4 py-3">{{ \App\Models\SiteSetting::formatCurrencyHtml($row['prize_money']) }}</td>
                                    <td class="whitespace-nowrap px-4 py-3">{{ \App\Models\SiteSetting::formatCurrencyHtml($row['prize_per_run']) }}</td>
                                    <td class="px-4 py-3 font-semibold">{{ $row['wins'] }}</td>
                                    <td class="px-4 py-3"><span dir="ltr">{{ $row['win_rate'] }}%</span></td>
                                    <td class="px-4 py-3">{{ $row['runs'] }}</td>
                                    @foreach(array_slice($row['places'], 1) as $count)
                                        <td class="px-4 py-3">{{ $count }}</td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="mt-4 flex flex-col items-center gap-3 sm:flex-row sm:justify-between">
                    <p class="text-sm text-warm-900/60">
                        {{ __('racing.showing', ['from' => $rows->firstItem(), 'to' => $rows->lastItem(), 'total' => number_format($rows->total())]) }}
                    </p>
                    {{ $rows->links() }}
                </div>
            @endif
        @endif

        <x-racing.source-note class="mt-12 border-t border-warm-200 pt-6" />
    </div>
</x-layouts.site>

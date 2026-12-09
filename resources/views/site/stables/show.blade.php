@php
    $today = strtolower(now()->format('D'));
    $days = \App\Models\Stable::DAYS;
@endphp

<x-layouts.site :seo-title="$seoTitle" :seo-description="$seoDescription ?? null" :seo-image="$seoImage ?? null">
    <div class="mx-auto max-w-5xl px-6 py-14">
        <a href="{{ route('stables.index') }}" class="text-sm font-semibold text-warm-600 hover:text-warm-800">
            &larr; {{ __('stables.back_to_stables') }}
        </a>

        {{-- profile header: the cover, the profile picture overlapping its bottom edge (the app logo when there is none) --}}
        <div class="relative mt-6">
            @if($stable->cover_photo_url)
                <x-zoomable-image :src="$stable->cover_photo_url" alt="{{ $stable->name }}" class="h-56 w-full rounded-3xl sm:h-96" />
            @else
                <div class="h-32 w-full rounded-3xl bg-gradient-to-br from-warm-200 via-warm-100 to-warm-50 sm:h-44" aria-hidden="true"></div>
            @endif

            <div class="absolute -bottom-12 start-5 h-24 w-24 overflow-hidden rounded-full bg-white shadow-md ring-4 ring-warm-50 sm:-bottom-16 sm:start-8 sm:h-32 sm:w-32">
                @if($stable->logo)
                    <x-zoomable-image :src="$stable->profile_photo_url" :alt="$stable->name" fit="cover" class="h-full w-full rounded-full" />
                @else
                    <img src="{{ $stable->profile_photo_url }}" alt="" width="128" height="128" class="h-full w-full object-cover">
                @endif
            </div>
        </div>

        <div class="mt-16 grid gap-10 sm:mt-20 lg:grid-cols-3">
            <div class="lg:col-span-2">
                <h1 class="font-display text-3xl font-semibold text-warm-900 sm:text-4xl">{{ $stable->name }}</h1>
                <p class="mt-2 text-sm text-warm-900/60">📍 {{ $stable->city?->name }}, {{ $stable->country?->name }}</p>
                <x-listing-meta class="mt-2" :views="$stable->views_count" />
                @php $rating = $stable->rating(); @endphp
                @if($rating['count'] > 0)
                    <a href="#reviews" class="mt-2 inline-block"><x-stars :rating="$rating['average']" :count="$rating['count']" /></a>
                @endif

                @if($stable->services->isNotEmpty())
                    <div class="mt-4 flex flex-wrap gap-1.5">
                        @foreach($stable->services as $service)
                            <span class="rounded-full bg-warm-100 px-3 py-1 text-xs font-bold uppercase tracking-wide text-warm-700">{{ $service->name }}</span>
                        @endforeach
                    </div>
                @endif

                @php $bookable = $stable->acceptsBookings() ? $stable->offerings()->active()->orderBy('en_name')->get() : collect(); @endphp
                @if($bookable->isNotEmpty())
                    <section class="mt-8" aria-labelledby="book-heading">
                        <h2 id="book-heading" class="flex items-center gap-2 font-display text-xl font-semibold text-warm-900">
                            <x-heroicon-o-calendar-days class="h-6 w-6 text-warm-600" aria-hidden="true" />
                            {{ __('stable_bookings.stable_page.heading') }}
                        </h2>
                        <ul class="mt-3 grid gap-3 sm:grid-cols-2">
                            @foreach($bookable as $offering)
                                <li class="card-warm flex flex-col gap-3 p-5">
                                    <div class="flex items-start gap-3">
                                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-warm-50 text-warm-600 ring-4 ring-warm-100">
                                            <x-heroicon-o-academic-cap class="h-5 w-5" aria-hidden="true" />
                                        </span>
                                        <div>
                                            <p class="font-semibold text-warm-900">{{ $offering->name }}</p>
                                            <p class="text-sm text-warm-700">
                                                {!! \App\Models\SiteSetting::formatCurrencyHtml($offering->price) !!} {{ __('stable_bookings.per_rider') }}
                                                · {{ trans_choice('stable_panel.units.minutes', $offering->duration_minutes, ['count' => $offering->duration_minutes]) }}
                                            </p>
                                        </div>
                                    </div>
                                    <a href="{{ route('bookings.offering', ['stable' => $stable->slug, 'offering' => $offering->id]) }}" class="btn-warm mt-auto justify-center !py-2 text-sm">
                                        <x-heroicon-o-calendar class="h-5 w-5" aria-hidden="true" />
                                        {{ __('stable_bookings.stable_page.pick_time') }}
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endif

                @if($descriptionHtml = $stable->descriptionHtml())
                    <div class="mt-8">
                        <h2 class="font-display text-xl font-semibold text-warm-900">{{ __('stables.description') }}</h2>
                        <div class="mt-2 space-y-3 text-sm leading-relaxed text-warm-900/80 [&_a]:text-warm-700 [&_a]:underline [&_a:hover]:text-warm-900 [&_blockquote]:border-s-4 [&_blockquote]:border-warm-200 [&_blockquote]:ps-4 [&_h2]:font-display [&_h2]:text-xl [&_h2]:font-semibold [&_h2]:text-warm-900 [&_h3]:font-display [&_h3]:text-lg [&_h3]:font-semibold [&_h3]:text-warm-900 [&_li]:ms-5 [&_ol]:list-decimal [&_ul]:list-disc">
                            {!! $descriptionHtml !!}
                        </div>
                    </div>
                @endif

                @php $reviews = $stable->reviews()->visible()->with('offering')->latest('id')->take(10)->get(); @endphp
                @if($reviews->isNotEmpty())
                    <section id="reviews" class="mt-8" aria-labelledby="reviews-heading">
                        <h2 id="reviews-heading" class="flex items-center gap-2 font-display text-xl font-semibold text-warm-900">
                            <x-heroicon-o-chat-bubble-left-right class="h-6 w-6 text-warm-600" aria-hidden="true" />
                            {{ __('stable_reviews.heading') }}
                        </h2>
                        <ul class="mt-3 space-y-3">
                            @foreach($reviews as $review)
                                <li class="card-warm p-5">
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <p class="font-semibold text-warm-900">{{ $review->displayName() }}</p>
                                        <x-stars :rating="$review->rating" />
                                    </div>
                                    <p class="mt-0.5 text-xs text-warm-600">{{ $review->offering?->name }} · <span dir="ltr">{{ $review->created_at->format('Y-m-d') }}</span></p>
                                    @if($review->comment)
                                        <p class="mt-2 whitespace-pre-line text-sm text-warm-900/80">{{ $review->comment }}</p>
                                    @endif
                                    @if($review->reply)
                                        <div class="mt-3 flex gap-2 rounded-xl bg-warm-50 p-3 text-sm text-warm-800">
                                            <x-heroicon-o-arrow-uturn-left class="h-4 w-4 shrink-0 rtl:rotate-180" aria-hidden="true" />
                                            <p><span class="font-semibold">{{ __('stable_reviews.reply_from', ['stable' => $stable->name]) }}</span> {{ $review->reply }}</p>
                                        </div>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endif

                @if(!empty($stable->gallery_urls))
                    <div class="mt-8">
                        <h2 class="font-display text-xl font-semibold text-warm-900">{{ __('stables.gallery') }}</h2>
                        <div class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-3">
                            @foreach($stable->gallery_urls as $image)
                                <x-zoomable-image :src="$image" :alt="$stable->name" fit="cover" group="gallery" class="h-32 w-full rounded-xl" />
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>

            <div class="space-y-6">
                <div class="card-warm p-5">
                    <h2 class="font-display text-base font-semibold text-warm-900">{{ __('stables.address') }}</h2>
                    @if($stable->address)
                        <p class="mt-2 text-sm text-warm-900/80">{{ $stable->address }}</p>
                    @endif
                    @if($stable->map_link)
                        <a href="{{ $stable->map_link }}" target="_blank" rel="noopener" class="btn-warm-outline mt-3 inline-flex w-full justify-center !py-2 text-sm">
                            {{ __('stables.open_in_maps') }}
                        </a>
                    @endif
                </div>

                @if($socials = $stable->socialLinks())
                    <div class="card-warm p-5">
                        <h2 class="font-display text-base font-semibold text-warm-900">{{ __('stables.online') }}</h2>
                        <x-social-links :links="$socials" class="mt-3" />
                    </div>
                @endif

                {{-- no day with hours = not known, not "closed all week" (the app hides it too) --}}
                @if(collect($stable->opening_hours)->contains(fn ($day) => ! data_get($day, 'closed', true) && data_get($day, 'opens_at') && data_get($day, 'closes_at')))
                <div class="card-warm p-5">
                    <h2 class="font-display text-base font-semibold text-warm-900">{{ __('stables.opening_hours') }}</h2>
                    <dl class="mt-3 divide-y divide-warm-200 text-sm">
                        @foreach($days as $day)
                            @php
                                $closed = data_get($stable->opening_hours, "{$day}.closed", true);
                                $opensAt = data_get($stable->opening_hours, "{$day}.opens_at");
                                $closesAt = data_get($stable->opening_hours, "{$day}.closes_at");
                                $isToday = $day === $today;
                            @endphp
                            <div class="flex items-center justify-between py-2 {{ $isToday ? 'font-semibold text-warm-900' : 'text-warm-900/70' }}">
                                <dt>{{ __('stables.days.' . $day) }}</dt>
                                <dd>
                                    @if($closed || !$opensAt || !$closesAt)
                                        {{ __('stables.closed') }}
                                    @else
                                        {{ $opensAt }} – {{ $closesAt }}
                                    @endif
                                </dd>
                            </div>
                        @endforeach
                    </dl>
                </div>
                @endif

                <x-share-buttons :url="url()->current()" :title="$stable->name" />

                @include('site.stables._report')
            </div>
        </div>
    </div>
</x-layouts.site>

<x-layouts.site :seo-title="$seoTitle" :seo-description="$seoDescription ?? null" :seo-image="$seoImage ?? null">
    <div class="mx-auto max-w-5xl px-6 py-14">
        <a href="{{ route('trainers.index') }}" class="text-sm font-semibold text-warm-600 hover:text-warm-800">
            &larr; {{ __('trainers.back_to_listing') }}
        </a>

        @include('site.trainers._photo', ['trainer' => $trainer, 'class' => 'mt-6 h-72 w-full rounded-3xl sm:h-96'])

        <div class="mt-8 grid gap-10 lg:grid-cols-3">
            <div class="lg:col-span-2">
                @include('site.trainers._badges', ['trainer' => $trainer, 'size' => 'px-3 py-1 text-xs'])

                <h1 class="mt-4 font-display text-3xl font-semibold text-warm-900 sm:text-4xl">{{ $trainer->name }}</h1>
                <p class="mt-2 text-sm text-warm-900/60">📍 {{ $trainer->city?->name }}, {{ $trainer->country?->name }}</p>
                <x-listing-meta class="mt-3" :posted-at="$trainer->created_at" :views="$trainer->views_count" />

                @if($trainer->description)
                    <div class="mt-8">
                        <h2 class="font-display text-xl font-semibold text-warm-900">{{ __('trainers.description') }}</h2>
                        <p class="mt-2 whitespace-pre-line text-sm leading-relaxed text-warm-900/80">{{ $trainer->description }}</p>
                    </div>
                @endif

                @if($trainer->verified_racing_id)
                    <div class="mt-8 card-warm p-5">
                        <h2 class="font-display text-xl font-semibold text-warm-900">{{ __('trainers.tabs.racing') }}</h2>
                        <p class="mt-2 text-sm text-warm-900/70">{{ __('trainers.racing_record_body') }}</p>
                        @if($stats = $trainer->racingStats())
                            <p class="mt-4 text-xs font-bold uppercase tracking-wide text-warm-600">{{ __('trainers.insights_title') }}</p>
                            <dl class="mt-2 grid grid-cols-2 gap-3 sm:grid-cols-4">
                                @foreach(['rank' => '#'.$stats['rank'], 'runs' => $stats['runs'], 'wins' => $stats['wins'], 'win_rate' => $stats['win_rate'].'%'] as $key => $value)
                                    <div class="rounded-2xl bg-warm-50 p-3 text-center">
                                        <dt class="text-xs text-warm-900/60">{{ __('trainers.insights_'.$key) }}</dt>
                                        <dd class="mt-1 font-display text-2xl font-semibold text-warm-900" dir="ltr">{{ $value }}</dd>
                                    </div>
                                @endforeach
                            </dl>
                            <p class="mt-2 text-xs text-warm-900/50">{{ __('trainers.insights_body') }}</p>
                        @endif
                        <a href="{{ route('racing.profile', ['entity' => 'trainer', 'id' => $trainer->verified_racing_id]) }}" class="btn-warm mt-4 inline-flex">
                            {{ __('trainers.racing_record_link') }}
                        </a>
                    </div>
                @endif
            </div>

            <div class="space-y-6">
                <div class="card-warm p-5">
                    <button type="button" data-reveal-contact="{{ $trainer->contact_number }}" class="js-reveal flex w-full items-center justify-center rounded-full bg-warm-900 px-4 py-2.5 text-sm font-bold text-white">
                        {{ __('trainers.contact_reveal') }}
                    </button>
                </div>

                <x-share-buttons :url="url()->current()" :title="$trainer->name" />
            </div>
        </div>
    </div>
</x-layouts.site>

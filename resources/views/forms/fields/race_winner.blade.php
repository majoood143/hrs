{{-- A race prediction field (App\Services\Forms\RaceWinnerField) in the form builder's Blade renderer:
     the race card's header, then the runners as cards to tap. Plain radio buttons inside a <details>,
     so it works without JavaScript. The script (_race_winner_script) loads a runner's history when it is
     opened, and shows a form with several races one race at a time. --}}
@use('App\Services\Forms\RaceWinnerField')
@php
    $race = RaceWinnerField::raceDetails($field);
    $choices = $field->choices();
    $picked = array_key_exists((string) $value, $choices) ? (string) $value : null;
    $pickedRunner = $picked === null ? null : RaceWinnerField::runner($field, $picked);
    $raceId = (int) $field->option('race_id', 0);
    $known = (array) $field->option('runners', []);
    $pickedText = fn (string $no, string $name): string => __('race_predictions.your_pick', ['name' => trim($no.' '.$name)]);
@endphp

@once('race-winner-styles')
    <style @if (isset($nonce) && $nonce()) nonce="{{ $nonce() }}" @endif>
        .rw-race{display:flex;flex-direction:column;gap:.375rem;padding:.75rem .875rem;border:1px solid var(--_border);border-radius:calc(var(--_radius) * .6);background:color-mix(in srgb,var(--_primary) 4%,var(--_surface));font-size:.875rem;line-height:1.45}
        .rw-race p{margin:0}
        .rw-race__main{display:flex;flex-wrap:wrap;gap:.25rem .75rem;font-weight:600}
        .rw-race__time{color:var(--_primary)}
        .rw-race__facts{display:flex;flex-wrap:wrap;gap:.25rem .875rem}
        .rw-muted{color:var(--_muted)}
        .rw-prizes summary{cursor:pointer;color:var(--_muted);width:max-content}
        .rw-prizes ol{list-style:none;margin:.375rem 0 0;padding:0;display:flex;flex-wrap:wrap;gap:.25rem 1rem}
        .rw-prizes li{display:inline-flex;gap:.375rem;align-items:center}
        .rw-pick{border:1px solid var(--_border);border-radius:calc(var(--_radius) * .6);background:var(--_surface)}
        .rw-pick__summary{display:flex;align-items:center;justify-content:space-between;gap:.75rem;padding:.6875rem .875rem;cursor:pointer;list-style:none;font-weight:600}
        .rw-pick__summary::-webkit-details-marker{display:none}
        .rw-pick__summary:focus-visible{outline:2px solid var(--_primary);outline-offset:2px;border-radius:calc(var(--_radius) * .6)}
        .rw-pick--done .rw-pick__status{color:var(--_success)}
        .rw-pick__toggle{flex:none;font-size:.8125rem;font-weight:500;color:var(--_primary)}
        .rw-pick[open] .rw-pick__toggle--show,.rw-pick:not([open]) .rw-pick__toggle--hide{display:none}
        .rw-runners{display:flex;flex-direction:column;gap:.375rem;padding:0 .5rem .5rem}
        .rw-runner{border:1px solid var(--_border);border-radius:calc(var(--_radius) * .5);transition:border-color .15s,background-color .15s}
        .rw-runner__pick{position:relative;display:flex;align-items:center;gap:.625rem;padding:.5rem .625rem;cursor:pointer}
        .rw-runner:hover{border-color:color-mix(in srgb,var(--_primary) 50%,var(--_border))}
        .rw-runner:has(:checked){border-color:var(--_primary);background:color-mix(in srgb,var(--_primary) 8%,var(--_surface))}
        .rw-runner__pick:has(:focus-visible){border-radius:calc(var(--_radius) * .5);outline:2px solid var(--_primary);outline-offset:2px}
        .rw-runner__input{position:absolute;opacity:0;pointer-events:none;width:1px;height:1px}
        .rw-runner__silks{flex:none;width:2.5rem;height:2.5rem;border-radius:.5rem;overflow:hidden;background:color-mix(in srgb,var(--_border) 60%,transparent)}
        .rw-runner__silks img{width:100%;height:100%;object-fit:contain;display:block}
        .rw-runner__no{flex:none;min-width:1.75rem;height:1.75rem;padding:0 .375rem;border-radius:999px;display:inline-flex;align-items:center;justify-content:center;font-size:.8125rem;font-weight:700;background:color-mix(in srgb,var(--_text) 8%,transparent)}
        .rw-runner__text{display:flex;flex-direction:column;min-width:0;flex:1}
        .rw-runner__name{font-weight:600;line-height:1.3}
        .rw-runner__meta{font-size:.8125rem;color:var(--_muted);line-height:1.35}
        .rw-runner__check{flex:none;width:1.375rem;height:1.375rem;border-radius:999px;border:2px solid var(--_border);display:inline-flex;align-items:center;justify-content:center;color:var(--_on-primary)}
        .rw-runner__check svg{width:.875rem;height:.875rem;opacity:0}
        .rw-runner:has(:checked) .rw-runner__check{background:var(--_primary);border-color:var(--_primary)}
        .rw-runner:has(:checked) .rw-runner__check svg{opacity:1}
        .rw-history{font-size:.8125rem;line-height:1.45}
        .rw-history summary{display:flex;align-items:center;justify-content:space-between;min-height:2.75rem;padding:0 .75rem;cursor:pointer;list-style:none;font-weight:600;color:var(--_primary-hover);border-top:1px solid color-mix(in srgb,var(--_border) 60%,transparent)}
        .rw-history summary::-webkit-details-marker{display:none}
        .rw-history summary::after{content:"";width:.4375rem;height:.4375rem;margin-inline-end:.375rem;border-inline-end:2px solid;border-block-end:2px solid;transform:translateY(-25%) rotate(45deg)}
        [dir=rtl] .rw-history summary::after{transform:translateY(-25%) rotate(-45deg)}
        .rw-history[open] summary::after{transform:translateY(25%) rotate(225deg)}
        [dir=rtl] .rw-history[open] summary::after{transform:translateY(25%) rotate(-225deg)}
        .rw-history summary:focus-visible{outline:2px solid var(--_primary);outline-offset:-2px}
        .rw-history__body{display:flex;flex-direction:column;gap:.75rem;padding:.25rem .75rem .75rem}
        .rw-history__body p{margin:0}
        .rw-history__body a,.rw-link{display:inline-flex;align-items:center;min-height:2.75rem;font:inherit;font-weight:600;color:var(--_primary-hover);background:none;border:0;padding:0;cursor:pointer;text-decoration:underline;text-underline-offset:3px}
        .rw-history__links{display:flex;flex-wrap:wrap;gap:0 1.25rem}
        .rw-runs{list-style:none;margin:.375rem 0 0;padding:0;display:flex;flex-direction:column;gap:.5rem}
        .rw-runs li{display:flex;align-items:flex-start;gap:.625rem}
        .rw-runs__place{flex:none;min-width:3.25rem;padding:.125rem .375rem;border-radius:.5rem;text-align:center;font-weight:700;font-variant-numeric:tabular-nums;background:color-mix(in srgb,var(--_text) 8%,transparent)}
        .rw-runs__place--won{background:var(--_primary);color:var(--_on-primary)}
        .rw-wizard{scroll-margin-top:6rem}
        .rw-wizard [hidden],.rw-wizard .rw-off,.rw-wizard .rw-pick__summary{display:none!important}
        .rw-wizard .rw-pick{border:0;background:none}
        .rw-wizard .rw-runners{padding:0}
        .rw-wizard .rw-runner__pick{scroll-margin:6rem 0 9rem}
        .rw-steps{margin-bottom:1.25rem}
        .rw-steps__title{margin:0;font-size:1.125rem;font-weight:700;outline:none}
        .rw-steps__list{list-style:none;display:flex;gap:.25rem;margin:.25rem 0 0;padding:0}
        .rw-steps__list li{flex:1;min-width:0}
        .rw-steps__list button{width:100%;min-height:2.75rem;display:flex;flex-direction:column;justify-content:center;gap:.25rem;align-items:center;font:inherit;font-size:.8125rem;font-weight:600;color:var(--_muted);background:none;border:0;padding:0;cursor:pointer}
        .rw-steps__list button::after{content:"";width:100%;height:.375rem;border-radius:999px;background:var(--_border)}
        .rw-steps__list button[data-done]::after{background:color-mix(in srgb,var(--_primary) 45%,var(--_surface))}
        .rw-steps__list button[aria-current]{color:var(--_primary-hover)}
        .rw-steps__list button[aria-current]::after{background:var(--_primary)}
        .rw-steps__list button:disabled{cursor:default}
        .rw-steps__list button:focus-visible,.rw-back:focus-visible,.rw-link:focus-visible,.rw-history__body a:focus-visible{outline:2px solid var(--_primary);outline-offset:2px;border-radius:.375rem}
        .rw-review{margin-bottom:1.25rem;border:1px solid var(--_border);border-radius:calc(var(--_radius) * .6);background:var(--_surface);padding:.75rem .875rem}
        .rw-review p{margin:0}
        .rw-review__title{font-weight:700}
        .rw-review ul{list-style:none;margin:0;padding:0}
        .rw-review li{display:flex;align-items:center;justify-content:space-between;gap:.75rem;padding:.375rem 0}
        .rw-review li+li{border-top:1px solid color-mix(in srgb,var(--_border) 60%,transparent)}
        .rw-review__race{font-size:.8125rem;color:var(--_muted)}
        .rw-review__pick{font-weight:600}
        .rw-wizard .fb-actions{display:flex;flex-wrap:wrap;align-items:center;gap:.5rem .75rem}
        .rw-wizard--race .fb-actions{position:sticky;bottom:0;z-index:20;padding:.625rem .75rem calc(.625rem + env(safe-area-inset-bottom));background:var(--_surface);border:1px solid var(--_border);border-radius:calc(var(--_radius) * .6) calc(var(--_radius) * .6) 0 0;box-shadow:0 -10px 24px -16px rgba(0,0,0,.35)}
        .rw-picked{flex-basis:100%;margin:0;font-size:.875rem;font-weight:600}
        .rw-back{display:inline-flex;align-items:center;gap:.375rem;min-height:2.75rem;padding:.5rem 1.125rem;font:inherit;font-weight:600;color:inherit;background:none;border:1px solid var(--_border);border-radius:999px;cursor:pointer}
        .rw-wizard .fb-submit{margin-inline-start:auto;min-height:2.75rem}
        .rw-chevron{width:1rem;height:1rem}
        [dir=rtl] .rw-chevron{transform:scaleX(-1)}
    </style>
@endonce

<fieldset class="fb-fieldset" aria-describedby="{{ $field->hint ? $inputId.'-hint ' : '' }}{{ $inputId }}-error" @if ($error) aria-invalid="true" @endif>
    <legend class="fb-label">
        {{ $field->label }}
        @if ($field->required)
            <span class="fb-required" aria-hidden="true">*</span>
        @endif
    </legend>

    @if ($race)
        <div class="rw-race">
            @if ($race['time'] || $race['info'])
                <p class="rw-race__main">
                    @if ($race['time'])
                        <span class="rw-race__time" dir="ltr">{{ $race['time'] }}</span>
                    @endif
                    @foreach ($race['info'] as $item)
                        <bdi>{{ $item }}</bdi>
                    @endforeach
                </p>
            @endif
            @if ($race['facts'])
                <p class="rw-race__facts">
                    @foreach ($race['facts'] as $fact)
                        <span><span class="rw-muted">{{ rtrim($fact['label'], ': ') }}:</span> <bdi>{{ $fact['value'] }}</bdi></span>
                    @endforeach
                </p>
            @endif
            @if ($race['conditions'])
                <p><span class="rw-muted">{{ rtrim($race['conditions']['label'], ': ') }}:</span> <bdi>{!! nl2br(e($race['conditions']['value'])) !!}</bdi></p>
            @endif
            @if ($race['prizes'])
                <details class="rw-prizes">
                    <summary>{{ __('race_predictions.prize_money') }}</summary>
                    <ol>
                        @foreach ($race['prizes'] as $prize)
                            <li><span class="rw-muted">{{ $prize['place'] }}</span> <x-currency-price :amount="$prize['amount']" /></li>
                        @endforeach
                    </ol>
                </details>
            @endif
        </div>
    @endif

    <details @class(['rw-pick', 'rw-pick--done' => $picked !== null]) data-rw-pick data-rw-picked="{{ __('race_predictions.your_pick', ['name' => ':name']) }}" @if ($picked === null || $error !== null) open @endif>
        <summary class="rw-pick__summary">
            <span class="rw-pick__status" data-rw-status>{{ $picked === null ? __('race_predictions.choose') : $pickedText((string) $pickedRunner['no'], $choices[$picked]) }}</span>
            <span class="rw-pick__toggle rw-pick__toggle--show">{{ trans_choice('race_predictions.show_runners', count($choices), ['count' => count($choices)]) }}</span>
            <span class="rw-pick__toggle rw-pick__toggle--hide">{{ __('race_predictions.hide_runners') }}</span>
        </summary>
        <div class="rw-runners">
            @foreach ($choices as $choiceValue => $choiceLabel)
                @php
                    $runner = RaceWinnerField::runner($field, (string) $choiceValue);
                    $line = RaceWinnerField::runnerLine($runner);
                @endphp
                <div class="rw-runner">
                <label class="rw-runner__pick" for="{{ $inputId }}-{{ $loop->index }}">
                    <input type="radio" class="rw-runner__input" id="{{ $inputId }}-{{ $loop->index }}" name="{{ $field->key }}" value="{{ $choiceValue }}"
                        data-rw-label="{{ trim(($runner['no'] ?? '').' '.$choiceLabel) }}"
                        @checked($picked === (string) $choiceValue) @if ($field->required) required @endif>
                    <span class="rw-runner__silks">
                        @if ($runner['image'])
                            <img src="{{ route('racing.image', ['p' => $runner['image']]) }}" alt="" width="40" height="40" loading="lazy">
                        @endif
                    </span>
                    @if ($runner['no'])
                        <span class="rw-runner__no">{{ $runner['no'] }}</span>
                    @endif
                    <span class="rw-runner__text">
                        <span class="rw-runner__name"><bdi>{{ $choiceLabel }}</bdi></span>
                        @if ($line !== '')
                            <span class="rw-runner__meta">{{ $line }}</span>
                        @endif
                    </span>
                    <span class="rw-runner__check" aria-hidden="true">
                        <svg viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M16.7 5.3a1 1 0 0 1 0 1.4l-8 8a1 1 0 0 1-1.4 0l-4-4a1 1 0 1 1 1.4-1.4L8 12.6l7.3-7.3a1 1 0 0 1 1.4 0Z" clip-rule="evenodd"/></svg>
                    </span>
                </label>
                {{-- only for horses from the race card: a choice typed by hand has no id at the source --}}
                @if ($raceId > 0 && isset($known[$choiceValue]) && ctype_digit((string) $choiceValue))
                    <details class="rw-history" data-rw-history="{{ route('racing.history', [$raceId, $choiceValue, 'lang' => app()->getLocale()]) }}">
                        <summary>{{ __('race_predictions.history') }}</summary>
                        <div class="rw-history__body">
                            <p class="rw-muted" role="status" data-rw-history-status hidden></p>
                            <button type="button" class="rw-link" data-rw-history-retry hidden>{{ __('race_predictions.retry') }}</button>
                            <div data-rw-history-content>
                                <a href="{{ route('racing.profile', ['horse', $choiceValue]) }}" target="_blank" rel="noopener">{{ __('race_predictions.horse_page') }}</a>
                            </div>
                        </div>
                    </details>
                @endif
                </div>
            @endforeach
        </div>
    </details>
    @include('packstub-form-builder::fields._hint')
</fieldset>

@once('race-winner-script')
    @include('forms.fields._race_winner_script')
@endonce

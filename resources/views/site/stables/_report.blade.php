{{-- "Report or correct this information": goes to admin → Mobile app → Reports, changes nothing by itself --}}
@php
    $field = 'w-full rounded-xl border border-warm-200 bg-warm-50 px-4 py-3 text-sm text-warm-900 focus:border-warm-500 focus:outline-none focus:ring-2 focus:ring-warm-300';
    $label = 'mb-1 block text-sm font-semibold text-warm-800';
@endphp
<div id="report" class="card-warm p-5">
    @if(session('report_sent'))
        <p role="status" class="flex gap-2 text-sm font-semibold text-warm-800">
            <x-heroicon-o-check-circle class="h-5 w-5 shrink-0" aria-hidden="true" />
            {{ session('report_sent') }}
        </p>
    @else
        <details @if($errors->any()) open @endif>
            <summary class="flex cursor-pointer items-center gap-2 text-sm font-semibold text-warm-700 hover:text-warm-900">
                <x-heroicon-o-pencil-square class="h-5 w-5 shrink-0" aria-hidden="true" />
                {{ __('stables.report.button') }}
            </summary>

            <form method="POST" action="{{ route('stables.report', $stable->slug) }}" class="mt-4 space-y-4">
                @csrf
                <p class="text-sm text-warm-900/70">{{ __('stables.report.intro') }}</p>

                @if($errors->any())
                    <ul role="alert" class="rounded-2xl border border-red-200 bg-red-50 px-5 py-4 text-sm text-red-700">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                @endif

                <div>
                    <label for="report-reason" class="{{ $label }}">{{ __('stables.report.reason') }}</label>
                    <select id="report-reason" name="reason" required class="{{ $field }}">
                        @foreach(\App\Models\ContentReport::STABLE_REASONS as $reason)
                            <option value="{{ $reason }}" @selected(old('reason') === $reason)>{{ __('stables.report.reasons.'.$reason) }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="report-details" class="{{ $label }}">{{ __('stables.report.details') }}</label>
                    <textarea id="report-details" name="details" rows="4" maxlength="1000" required placeholder="{{ __('stables.report.details_placeholder') }}" class="{{ $field }}">{{ old('details') }}</textarea>
                </div>
                <div>
                    <label for="report-phone" class="{{ $label }}">{{ __('stables.report.phone') }}</label>
                    <input id="report-phone" type="tel" name="phone" maxlength="30" autocomplete="tel" value="{{ old('phone') }}" placeholder="{{ __('stables.report.phone_placeholder') }}" aria-describedby="report-phone-hint" class="{{ $field }}">
                    <p id="report-phone-hint" class="mt-1 text-xs text-warm-900/70">{{ __('stables.report.phone_hint') }}</p>
                </div>
                <div>
                    <label for="report-captcha" class="{{ $label }}">{{ __('farriers.captcha_label') }}</label>
                    {{-- lazy: a new code is made only once the form is opened, so it cannot replace another open form's --}}
                    <img id="report-captcha-image" loading="lazy" src="{{ route('farriers.captcha') }}" alt="{{ __('farriers.captcha_label') }}" width="180" height="50" class="h-[50px] w-[180px] rounded-lg border border-warm-200 bg-white">
                    <button type="button" onclick="document.getElementById('report-captcha-image').src = '{{ route('farriers.captcha') }}?t=' + Date.now()" class="mt-1 text-xs font-semibold text-warm-600 underline underline-offset-2">
                        {{ __('farriers.captcha_refresh') }}
                    </button>
                    <input id="report-captcha" type="text" name="captcha" required autocomplete="off" placeholder="{{ __('farriers.captcha_placeholder') }}" class="mt-3 {{ $field }}">
                </div>
                <button type="submit" class="btn-warm w-full justify-center">
                    <x-heroicon-o-paper-airplane class="h-5 w-5 rtl:-scale-x-100" aria-hidden="true" />
                    {{ __('stables.report.send') }}
                </button>
            </form>
        </details>
    @endif
</div>

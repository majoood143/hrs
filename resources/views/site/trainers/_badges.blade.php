@php($typeOptions = \App\Models\Trainer::typeOptions())
<div class="flex flex-wrap gap-1.5">
    @foreach($trainer->types ?? [] as $type)
        @continue(! isset($typeOptions[$type]))
        <span class="rounded-full bg-warm-100 {{ $size }} font-bold uppercase tracking-wide text-warm-700">{{ $typeOptions[$type] }}</span>
    @endforeach
    @if($trainer->years_experience !== null)
        <span class="rounded-full bg-warm-100 {{ $size }} font-bold uppercase tracking-wide text-warm-700">{{ trans_choice('farriers.years_experience_badge', $trainer->years_experience, ['count' => $trainer->years_experience]) }}</span>
    @endif
</div>

{{-- One runner's history on a race prediction form (RacingRaceController::history): its record and recent
     runs from the form guide, then its trainer's all-season numbers. The source's table is always
     Date, Crs, Surf, Dist, TC, Type, Jockey, DR, Wgt, FP/Rn, Beaten By, HR, oldest run first. --}}
@php
    $runs = array_reverse($runner['runs']['rows'] ?? []);
    $cell = fn (array $row, int $index): string => trim((string) ($row[$index]['text'] ?? ''));
@endphp
@if ($runner && ($runner['record'] || $runner['meta']))
    <p>
        @if ($runner['record'])
            <span class="rw-muted">{{ __('race_predictions.record') }}:</span> <bdi dir="ltr">{{ $runner['record'] }}</bdi>@if ($runner['meta']) · @endif
        @endif
        {{ implode(' · ', $runner['meta']) }}
    </p>
@endif

@if ($runs)
    <div>
        <p class="rw-muted">{{ __('race_predictions.last_runs') }}</p>
        <ul class="rw-runs">
            @foreach ($runs as $row)
                @php
                    $place = $cell($row, 9);
                    $won = str_starts_with($place, '1/');
                    $rival = $cell($row, 10);
                    $length = $row[10]['margin']['length'] ?? null;
                @endphp
                <li>
                    <span @class(['rw-runs__place', 'rw-runs__place--won' => $won]) dir="ltr">{{ $place !== '' ? $place : '–' }}</span>
                    <span>
                        <bdi dir="ltr">{{ $cell($row, 0) }}</bdi>
                        @if ($cell($row, 3) !== '') · {{ __('race_predictions.distance', ['n' => $cell($row, 3)]) }} @endif
                        @if ($cell($row, 8) !== '') · {{ __('race_predictions.weight', ['weight' => $cell($row, 8)]) }} @endif
                        @if ($rival !== '')
                            <br><span class="rw-muted">{{ __($won ? 'race_predictions.beat' : 'race_predictions.beaten_by', ['name' => "\u{2068}{$rival}\u{2069}"]) }}@if (is_numeric($length)) · {{ __('racing.margin.lengths', ['n' => $length]) }}@endif</span>
                        @endif
                    </span>
                </li>
            @endforeach
        </ul>
    </div>
@else
    <p class="rw-muted">{{ __('race_predictions.no_history') }}</p>
@endif

@if ($trainer)
    <div>
        <p><span class="rw-muted">{{ __('race_predictions.trainer_heading') }}:</span> <strong><bdi>{{ $trainer['name'] }}</bdi></strong></p>
        @if ($stats)
            <p>{{ __('race_predictions.trainer_stats', ['wins' => $stats['wins'], 'runs' => $stats['runs'], 'rate' => $stats['win_rate'], 'rank' => $stats['rank']]) }} <span class="rw-muted">({{ __('race_predictions.trainer_stats_note') }})</span></p>
        @endif
    </div>
@endif

<p class="rw-history__links">
    <a href="{{ route('racing.profile', ['horse', $horse]) }}" target="_blank" rel="noopener">{{ __('race_predictions.horse_page') }}</a>
    @if ($trainer)
        <a href="{{ route('racing.profile', ['trainer', $trainer['id']]) }}" target="_blank" rel="noopener">{{ __('race_predictions.trainer_page') }}</a>
    @endif
</p>

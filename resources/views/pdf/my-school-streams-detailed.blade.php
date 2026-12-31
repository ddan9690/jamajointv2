@extends('pdf.layouts.report')

@section('content')
    <div class="section-heading" style="margin-top: 0;">
        {{ $school->name }} — Stream Analysis (Detailed View)
    </div>

    @php
        $grades = $streamAnalysis['grades'] ?? [];
        $streams = $streamAnalysis['streams'] ?? [];
        $overall = $streamAnalysis['overall'] ?? ['entry' => 0, 'grades' => [], 'mean_score' => '0.0000', 'mean_grade' => null];
    @endphp

    <table class="data-table compact">
        <thead>
            <tr>
                <th>Stream</th>
                @foreach($grades as $grade)
                    <th class="text-right" style="width: 24px;">{{ $grade }}</th>
                @endforeach
                <th class="text-right" style="width: 36px;">Entry</th>
                <th class="text-right" style="width: 48px;">Mean Score</th>
                <th class="text-center" style="width: 40px;">Mean Grade</th>
            </tr>
        </thead>
        <tbody>
            @forelse($streams as $stream)
                <tr class="{{ !empty($stream['has_entries']) && ($stream['position'] ?? null) === 1 ? 'top-row' : '' }}">
                    <td class="font-bold">{{ $stream['name'] }}</td>
                    @foreach($grades as $grade)
                        <td class="text-right">{{ number_format((int) ($stream['grades'][$grade] ?? 0)) }}</td>
                    @endforeach
                    <td class="text-right font-bold">{{ number_format((int) ($stream['entry'] ?? 0)) }}</td>
                    <td class="text-right font-bold">{{ $stream['mean_score'] ?? '0.0000' }}</td>
                    <td class="text-center grade-pill">{{ !empty($stream['has_entries']) ? ($stream['mean_grade'] ?? '—') : '—' }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="{{ 4 + count($grades) }}" class="empty-state">No streams found for this school.</td>
                </tr>
            @endforelse
        </tbody>
        @if(!empty($streams))
            <tfoot>
                <tr class="overall-row">
                    <td>OVERALL</td>
                    @foreach($grades as $grade)
                        <td class="text-right">{{ number_format((int) ($overall['grades'][$grade] ?? 0)) }}</td>
                    @endforeach
                    <td class="text-right">{{ number_format((int) ($overall['entry'] ?? 0)) }}</td>
                    <td class="text-right">{{ $overall['mean_score'] ?? '0.0000' }}</td>
                    <td class="text-center">{{ $overall['mean_grade'] ?? '—' }}</td>
                </tr>
            </tfoot>
        @endif
    </table>
@endsection

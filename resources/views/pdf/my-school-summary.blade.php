@extends('pdf.layouts.report')

@section('content')
    @include('pdf.partials.header', ['header' => $header])

    @php
        $compactStreams = $streamAnalysis['streams'] ?? [];
        $overallStream = $streamAnalysis['overall'] ?? ['entry' => 0, 'mean_score' => '0.0000', 'mean_grade' => null];
    @endphp

    <div class="section-heading">School Performance Summary</div>
    <table class="summary-grid">
        <tr>
            <td class="summary-card" style="width: 33.33%;">
                <div class="summary-label">Students Who Sat</div>
                <div class="summary-value">{{ number_format((int) ($overview['entry'] ?? 0)) }}</div>
            </td>
            <td class="summary-card" style="width: 33.33%;">
                <div class="summary-label">Mean Score</div>
                <div class="summary-value">{{ $overview['mean_score'] ?? '0.0000' }}</div>
            </td>
            <td class="summary-card" style="width: 33.33%;">
                <div class="summary-label">Mean Grade</div>
                <div class="summary-value" style="color: #1d4ed8;">{{ $overview['mean_grade'] ?? '—' }}</div>
            </td>
        </tr>
    </table>

    <div class="section-heading">Performance by Paper</div>
    <table class="data-table">
        <thead>
            <tr>
                <th>Paper</th>
                <th class="text-right" style="width: 65px;">Entry</th>
                <th class="text-right" style="width: 80px;">Mean Score</th>
                <th class="text-center" style="width: 65px;">Mean Grade</th>
            </tr>
        </thead>
        <tbody>
            @forelse($papers as $paper)
                <tr>
                    <td class="font-bold">{{ $paper['name'] }}</td>
                    <td class="text-right">{{ number_format((int) ($paper['entry'] ?? 0)) }}</td>
                    <td class="text-right font-bold">{{ $paper['mean_score'] ?? '0.0000' }}</td>
                    <td class="text-center grade-pill">{{ $paper['mean_grade'] ?? '—' }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="4" class="empty-state">No papers configured for this examination.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <div class="section-heading">Stream Analysis (Compact View)</div>
    <table class="data-table">
        <thead>
            <tr>
                <th>Stream</th>
                <th class="text-right" style="width: 65px;">Entry</th>
                <th class="text-center" style="width: 65px;">Mean Grade</th>
                <th class="text-right" style="width: 80px;">Mean Score</th>
            </tr>
        </thead>
        <tbody>
            @forelse($compactStreams as $stream)
                <tr class="{{ !empty($stream['has_entries']) && ($stream['position'] ?? null) === 1 ? 'top-row' : '' }}">
                    <td class="font-bold">{{ $stream['name'] }}</td>
                    <td class="text-right">{{ number_format((int) ($stream['entry'] ?? 0)) }}</td>
                    <td class="text-center grade-pill">{{ !empty($stream['has_entries']) ? ($stream['mean_grade'] ?? '—') : '—' }}</td>
                    <td class="text-right font-bold">{{ $stream['mean_score'] ?? '0.0000' }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="4" class="empty-state">No streams found for this school.</td>
                </tr>
            @endforelse
        </tbody>
        @if(!empty($compactStreams))
            <tfoot>
                <tr class="overall-row">
                    <td>OVERALL</td>
                    <td class="text-right">{{ number_format((int) ($overallStream['entry'] ?? 0)) }}</td>
                    <td class="text-center">{{ $overallStream['mean_grade'] ?? '—' }}</td>
                    <td class="text-right">{{ $overallStream['mean_score'] ?? '0.0000' }}</td>
                </tr>
            </tfoot>
        @endif
    </table>
@endsection

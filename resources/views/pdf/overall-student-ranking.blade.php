@extends('pdf.layouts.report')

@section('content')
    @if(!empty($showHeader))
        @include('pdf.partials.header', ['header' => $header])
    @endif

    @php
        $paperCount = count($papers ?? []);
        $fixedPct = 4 + 8 + 9 + 4 + 6 + 6; // #, Adm, Stream, G, Avg, Pos = 37%
        $paperWidth = $paperCount > 0 ? min(7.5, 25.0 / $paperCount) : 0;
        $remaining = 100.0 - $fixedPct - ($paperWidth * $paperCount);
        $nameWidth = $remaining * 0.50;
        $schoolWidth = $remaining * 0.50;
        $tableClass = $paperCount >= 7 ? 'dense' : 'compact';
    @endphp

    <table class="data-table {{ $tableClass }}">
        <thead>
            <tr>
                <th class="text-center" style="width: 4%;">#</th>
                <th class="text-left" style="width: 8%;">Adm</th>
                <th class="text-left" style="width: {{ number_format($nameWidth, 2, '.', '') }}%;">Name</th>
                <th class="text-left" style="width: {{ number_format($schoolWidth, 2, '.', '') }}%;">School</th>
                <th class="text-left" style="width: 9%;">Stream</th>
                <th class="text-center" style="width: 4%;">G</th>
                @foreach($papers as $paper)
                    <th class="text-right" style="width: {{ number_format($paperWidth, 2, '.', '') }}%;">{{ $paper['code'] ?: $paper['name'] }}</th>
                @endforeach
                <th class="text-right" style="width: 6%;">Avg</th>
                <th class="text-center" style="width: 6%;">Pos</th>
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $student)
                <tr>
                    <td class="text-center">{{ number_format((int) $student['row_num']) }}</td>
                    <td class="text-left nowrap">{{ $student['adm'] }}</td>
                    <td class="text-left">{{ $student['name'] }}</td>
                    <td class="text-left">{{ $student['school'] }}</td>
                    <td class="text-left">{{ $student['stream'] ?: '—' }}</td>
                    <td class="text-center">{{ $student['gender'] ?: '—' }}</td>
                    @foreach($papers as $paper)
                        @php
                            $raw = $student['paper_scores'][$paper['id']] ?? $student['paper_scores'][(string) $paper['id']] ?? null;
                        @endphp
                        <td class="text-right">{{ $raw !== null ? $raw : '—' }}</td>
                    @endforeach
                    <td class="text-right font-bold">{{ $student['avg'] }}</td>
                    <td class="text-center font-bold">{{ number_format((int) $student['position']) }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="{{ 8 + $paperCount }}" class="empty-state">
                        No eligible students with complete marks were found for this examination.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>

    @if(!empty($showGeneratedDate))
        @include('pdf.partials.generated-date', ['generatedDate' => $header['generated_date']])
    @endif
@endsection

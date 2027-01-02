@extends('pdf.layouts.report')

@section('content')
    @if(!empty($showSectionHeader))
        <div class="section-heading" style="margin-top: 0;">
            {{ $school->name }} — Student Merit List
        </div>
    @endif

    @php
        $paperCount = count($papers ?? []);
        $fixedPct = 4 + 9 + 13 + 5 + 7 + 8; // #, Adm, Stream, Gnd, Avg, Ov Pos = 46%
        $paperWidth = $paperCount > 0 ? min(9.0, 28.0 / $paperCount) : 0;
        $papersTotal = $paperWidth * $paperCount;
        $nameWidth = max(20.0, 100.0 - $fixedPct - $papersTotal);
        $tableClass = $paperCount >= 7 ? 'dense' : 'compact';
    @endphp

    <table class="data-table {{ $tableClass }}">
        <thead>
            <tr>
                <th class="text-center" style="width: 4%;">#</th>
                <th class="text-left" style="width: 9%;">Adm</th>
                <th class="text-left" style="width: {{ number_format($nameWidth, 2, '.', '') }}%;">Name</th>
                <th class="text-left" style="width: 13%;">Stream</th>
                <th class="text-center" style="width: 5%;">Gnd</th>
                @foreach($papers as $paper)
                    <th class="text-right" style="width: {{ number_format($paperWidth, 2, '.', '') }}%;">{{ $paper['code'] ?: $paper['name'] }}</th>
                @endforeach
                <th class="text-right" style="width: 7%;">Avg</th>
                <th class="text-center" style="width: 8%;">Ov Pos</th>
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $student)
                <tr>
                    <td class="text-center">{{ number_format((int) $student['row_num']) }}</td>
                    <td class="text-left nowrap">{{ $student['adm'] }}</td>
                    <td class="text-left">{{ $student['name'] }}</td>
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
                    <td colspan="{{ 7 + $paperCount }}" class="empty-state">
                        No eligible students with complete marks were found for this school.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>

    @if(!empty($showGeneratedDate))
        @include('pdf.partials.generated-date', ['generatedDate' => $header['generated_date']])
    @endif
@endsection

@extends('pdf.layouts.report')

@section('content')
    @include('pdf.partials.header', ['header' => $header])

    @php
        $papers = $topStudents['papers'] ?? [];
        $paperCount = count($papers);
        $fixedPct = 4 + 8 + 10 + 7; // #, Adm, Stream, Avg = 29%
        $paperWidth = $paperCount > 0 ? min(8.0, 27.0 / $paperCount) : 0;
        $remaining = 100.0 - $fixedPct - ($paperWidth * $paperCount);
        $nameWidth = $remaining * 0.50;
        $schoolWidth = $remaining * 0.50;
        $tableClass = $paperCount >= 7 ? 'dense' : 'compact';

        $sections = [
            ['title' => 'Top 50 Overall Students', 'rows' => $topStudents['overall'] ?? [], 'limit' => (int) ($topStudents['limits']['overall'] ?? 50), 'empty' => 'No eligible students found.'],
            ['title' => 'Top 20 Male Students', 'rows' => $topStudents['male'] ?? [], 'limit' => (int) ($topStudents['limits']['male'] ?? 20), 'empty' => 'No eligible male students found.'],
            ['title' => 'Top 20 Female Students', 'rows' => $topStudents['female'] ?? [], 'limit' => (int) ($topStudents['limits']['female'] ?? 20), 'empty' => 'No eligible female students found.'],
        ];
    @endphp

    @foreach($sections as $sectionIndex => $section)
        @if($sectionIndex > 0)
            <div style="page-break-before: always;"></div>
        @endif

        <div class="section-heading" style="{{ $sectionIndex > 0 ? 'margin-top: 0;' : '' }}">
            {{ $section['title'] }}
            @if(count($section['rows']) > $section['limit'])
                <span style="font-weight: normal; text-transform: none;">
                    ({{ count($section['rows']) }} students, incl. ties at position {{ $section['limit'] }})
                </span>
            @endif
        </div>

        <table class="data-table {{ $tableClass }}">
            <thead>
                <tr>
                    <th class="text-center" style="width: 4%;">#</th>
                    <th class="text-left" style="width: 8%;">Adm</th>
                    <th class="text-left" style="width: {{ number_format($nameWidth, 2, '.', '') }}%;">Name</th>
                    <th class="text-left" style="width: {{ number_format($schoolWidth, 2, '.', '') }}%;">School</th>
                    <th class="text-left" style="width: 10%;">Stream</th>
                    @foreach($papers as $paper)
                        <th class="text-right" style="width: {{ number_format($paperWidth, 2, '.', '') }}%;">{{ $paper['code'] ?: $paper['name'] }}</th>
                    @endforeach
                    <th class="text-right" style="width: 7%;">Avg</th>
                </tr>
            </thead>
            <tbody>
                @forelse($section['rows'] as $idx => $student)
                    <tr>
                        <td class="text-center">{{ number_format((int) ($student['row_num'] ?? $idx + 1)) }}</td>
                        <td class="text-left nowrap">{{ $student['adm'] }}</td>
                        <td class="text-left">{{ $student['name'] }}</td>
                        <td class="text-left">{{ $student['school'] }}</td>
                        <td class="text-left">{{ $student['stream'] ?: '—' }}</td>
                        @foreach($papers as $paper)
                            @php
                                $raw = $student['paper_scores'][$paper['id']] ?? $student['paper_scores'][(string) $paper['id']] ?? null;
                            @endphp
                            <td class="text-right">{{ $raw !== null ? $raw : '—' }}</td>
                        @endforeach
                        <td class="text-right font-bold">{{ $student['avg'] }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ 6 + $paperCount }}" class="empty-state">{{ $section['empty'] }}</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    @endforeach

    @if(!empty($showGeneratedDate))
        @include('pdf.partials.generated-date', ['generatedDate' => $header['generated_date']])
    @endif
@endsection

@extends('pdf.layouts.report')

@section('content')
    @include('pdf.partials.header', ['header' => $header])

    @php
        $papers = $topStudents['papers'] ?? [];
        $paperCount = count($papers);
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
                <span style="font-weight: 400; color: #475569; text-transform: none;">
                    ({{ count($section['rows']) }} students, incl. ties at position {{ $section['limit'] }})
                </span>
            @endif
        </div>

        <table class="data-table {{ $tableClass }}">
            <thead>
                <tr>
                    <th class="text-center" style="width: 24px;">#</th>
                    <th style="width: 48px;">Adm</th>
                    <th>Name</th>
                    <th>School</th>
                    <th style="width: 52px;">Stream</th>
                    @foreach($papers as $paper)
                        <th class="text-right" style="width: 32px;">{{ $paper['code'] ?: $paper['name'] }}</th>
                    @endforeach
                    <th class="text-right" style="width: 30px;">Avg</th>
                    <th class="text-center" style="width: 28px;">Grd</th>
                </tr>
            </thead>
            <tbody>
                @forelse($section['rows'] as $idx => $student)
                    <tr class="{{ ($student['position'] ?? null) === 1 ? 'top-row' : '' }}">
                        <td class="text-center muted">{{ number_format((int) ($student['row_num'] ?? $idx + 1)) }}</td>
                        <td class="nowrap">{{ $student['adm'] }}</td>
                        <td class="font-bold">{{ $student['name'] }}</td>
                        <td>{{ $student['school'] }}</td>
                        <td>{{ $student['stream'] ?: '—' }}</td>
                        @foreach($papers as $paper)
                            @php
                                $raw = $student['paper_scores'][$paper['id']] ?? $student['paper_scores'][(string) $paper['id']] ?? null;
                            @endphp
                            <td class="text-right">{{ $raw !== null ? $raw : '—' }}</td>
                        @endforeach
                        <td class="text-right font-bold">{{ $student['avg'] }}</td>
                        <td class="text-center grade-pill">{{ $student['grade'] ?? '—' }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ 7 + $paperCount }}" class="empty-state">{{ $section['empty'] }}</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    @endforeach
@endsection

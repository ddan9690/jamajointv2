@extends('pdf.layouts.report')

@section('content')
    @if(!empty($showHeader))
        @include('pdf.partials.header', ['header' => $header])
    @endif

    @php
        $paperCount = count($papers ?? []);
        $tableClass = $paperCount >= 7 ? 'dense' : 'compact';
    @endphp

    <table class="data-table {{ $tableClass }}">
        <thead>
            <tr>
                <th class="text-center" style="width: 24px;">#</th>
                <th style="width: 46px;">Adm</th>
                <th>Name</th>
                <th>School</th>
                <th style="width: 46px;">Stream</th>
                <th class="text-center" style="width: 20px;">G</th>
                @foreach($papers as $paper)
                    <th class="text-right" style="width: 30px;">{{ $paper['code'] ?: $paper['name'] }}</th>
                @endforeach
                <th class="text-right" style="width: 28px;">Avg</th>
                <th class="text-center" style="width: 26px;">Grd</th>
                <th class="text-center" style="width: 28px;">Pos</th>
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $student)
                <tr class="{{ ($student['position'] ?? null) === 1 ? 'top-row' : '' }}">
                    <td class="text-center muted">{{ number_format((int) $student['row_num']) }}</td>
                    <td class="nowrap">{{ $student['adm'] }}</td>
                    <td class="font-bold">{{ $student['name'] }}</td>
                    <td>{{ $student['school'] }}</td>
                    <td>{{ $student['stream'] ?: '—' }}</td>
                    <td class="text-center">{{ $student['gender'] ?: '—' }}</td>
                    @foreach($papers as $paper)
                        @php
                            $raw = $student['paper_scores'][$paper['id']] ?? $student['paper_scores'][(string) $paper['id']] ?? null;
                        @endphp
                        <td class="text-right">{{ $raw !== null ? $raw : '—' }}</td>
                    @endforeach
                    <td class="text-right font-bold">{{ $student['avg'] }}</td>
                    <td class="text-center grade-pill">{{ $student['grade'] ?? '—' }}</td>
                    <td class="pos-col">{{ number_format((int) $student['position']) }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="{{ 9 + $paperCount }}" class="empty-state">
                        No eligible students with complete marks were found for this examination.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>
@endsection

@extends('pdf.layouts.report')

@section('content')
    @include('pdf.partials.header', ['header' => $header])

    @php
        $grades = $ranking['grades'] ?? [];
        $schools = $ranking['schools'] ?? [];
        $overall = $ranking['overall'] ?? ['entry' => 0, 'grades' => [], 'mean_score' => '0.0000', 'mean_grade' => null, 'pass_percentage' => '0.00'];
        $tableClass = count($grades) > 10 ? 'compact' : '';
    @endphp

    <table class="data-table {{ $tableClass }}">
        <thead>
            <tr>
                <th class="text-center" style="width: 28px;">Pos</th>
                <th>School</th>
                @foreach($grades as $grade)
                    <th class="text-right" style="width: 22px;">{{ $grade }}</th>
                @endforeach
                <th class="text-right" style="width: 34px;">Entry</th>
                <th class="text-right" style="width: 44px;">Mean</th>
                <th class="text-center" style="width: 32px;">Grade</th>
                <th class="text-right" style="width: 38px;">% Pass</th>
            </tr>
        </thead>
        <tbody>
            @forelse($schools as $school)
                <tr class="{{ !empty($school['has_entries']) && ($school['position'] ?? null) === 1 ? 'top-row' : '' }}">
                    <td class="pos-col">
                        {{ !empty($school['has_entries']) ? $school['position'] : '—' }}
                    </td>
                    <td class="font-bold">{{ $school['name'] }}</td>
                    @foreach($grades as $grade)
                        <td class="text-right">{{ number_format((int) ($school['grades'][$grade] ?? 0)) }}</td>
                    @endforeach
                    <td class="text-right font-bold">{{ number_format((int) ($school['entry'] ?? 0)) }}</td>
                    <td class="text-right font-bold">{{ $school['mean_score'] ?? '0.0000' }}</td>
                    <td class="text-center grade-pill">{{ !empty($school['has_entries']) ? ($school['mean_grade'] ?? '—') : '—' }}</td>
                    <td class="text-right">{{ !empty($school['has_entries']) ? ($school['pass_percentage'] . '%') : '0.00%' }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="{{ 6 + count($grades) }}" class="empty-state">
                        No participating schools found for this examination.
                    </td>
                </tr>
            @endforelse
        </tbody>
        @if(!empty($schools))
            <tfoot>
                <tr class="overall-row">
                    <td class="text-center">—</td>
                    <td>OVERALL</td>
                    @foreach($grades as $grade)
                        <td class="text-right">{{ number_format((int) ($overall['grades'][$grade] ?? 0)) }}</td>
                    @endforeach
                    <td class="text-right">{{ number_format((int) ($overall['entry'] ?? 0)) }}</td>
                    <td class="text-right">{{ $overall['mean_score'] ?? '0.0000' }}</td>
                    <td class="text-center">{{ $overall['mean_grade'] ?? '—' }}</td>
                    <td class="text-right">{{ ($overall['pass_percentage'] ?? '0.00') . '%' }}</td>
                </tr>
            </tfoot>
        @endif
    </table>
@endsection

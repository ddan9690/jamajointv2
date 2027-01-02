@extends('pdf.layouts.report')

@section('content')
    @include('pdf.partials.header', ['header' => $header])

    <table class="data-table">
        <thead>
            <tr>
                <th class="text-center" style="width: 10%;">Pos</th>
                <th class="text-left" style="width: 56%;">School</th>
                <th class="text-right" style="width: 14%;">Entry</th>
                <th class="text-right" style="width: 20%;">Mean Score</th>
            </tr>
        </thead>
        <tbody>
            @forelse($schools as $school)
                <tr>
                    <td class="text-center font-bold">
                        {{ !empty($school['has_entries']) ? $school['position'] : '—' }}
                    </td>
                    <td class="text-left">{{ $school['name'] }}</td>
                    <td class="text-right">{{ number_format((int) ($school['entry'] ?? 0)) }}</td>
                    <td class="text-right font-bold">{{ $school['mean_score'] ?? '0.0000' }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="4" class="empty-state">
                        No participating schools found for this examination.
                    </td>
                </tr>
            @endforelse
        </tbody>
        @if(!empty($schools))
            <tfoot>
                <tr class="overall-row">
                    <td class="text-center">—</td>
                    <td class="text-left">OVERALL</td>
                    <td class="text-right">{{ number_format((int) ($overall['entry'] ?? 0)) }}</td>
                    <td class="text-right">{{ $overall['mean_score'] ?? '0.0000' }}</td>
                </tr>
            </tfoot>
        @endif
    </table>

    @if(!empty($showGeneratedDate))
        @include('pdf.partials.generated-date', ['generatedDate' => $header['generated_date']])
    @endif
@endsection

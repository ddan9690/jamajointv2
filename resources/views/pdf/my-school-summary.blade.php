@extends('pdf.layouts.report')

@section('content')
    @include('pdf.partials.header', ['header' => $header])

    <div class="section-heading">School Performance Summary</div>
    <table class="summary-grid">
        <tr>
            <td class="summary-card" style="width: 50%;">
                <div class="summary-label">Students Who Sat</div>
                <div class="summary-value">{{ number_format((int) ($overview['entry'] ?? 0)) }}</div>
            </td>
            <td class="summary-card" style="width: 50%;">
                <div class="summary-label">Mean Score</div>
                <div class="summary-value">{{ $overview['mean_score'] ?? '0.0000' }}</div>
            </td>
        </tr>
    </table>

    <div class="section-heading">Performance by Paper</div>
    <table class="data-table">
        <thead>
            <tr>
                <th class="text-left" style="width: 58%;">Paper</th>
                <th class="text-right" style="width: 18%;">Entry</th>
                <th class="text-right" style="width: 24%;">Mean Score</th>
            </tr>
        </thead>
        <tbody>
            @forelse($papers as $paper)
                <tr>
                    <td class="text-left">{{ $paper['name'] }}</td>
                    <td class="text-right">{{ number_format((int) ($paper['entry'] ?? 0)) }}</td>
                    <td class="text-right font-bold">{{ $paper['mean_score'] ?? '0.0000' }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="3" class="empty-state">No papers configured for this examination.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <div class="section-heading">Stream Analysis</div>
    <table class="data-table">
        <thead>
            <tr>
                <th class="text-center" style="width: 10%;">Pos</th>
                <th class="text-left" style="width: 48%;">Stream</th>
                <th class="text-right" style="width: 18%;">Entry</th>
                <th class="text-right" style="width: 24%;">Mean Score</th>
            </tr>
        </thead>
        <tbody>
            @forelse($streams as $stream)
                <tr>
                    <td class="text-center font-bold">{{ !empty($stream['has_entries']) ? $stream['position'] : '—' }}</td>
                    <td class="text-left">{{ $stream['name'] }}</td>
                    <td class="text-right">{{ number_format((int) ($stream['entry'] ?? 0)) }}</td>
                    <td class="text-right font-bold">{{ $stream['mean_score'] ?? '0.0000' }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="4" class="empty-state">No streams found for this school.</td>
                </tr>
            @endforelse
        </tbody>
        @if(!empty($streams))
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

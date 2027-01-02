@extends('pdf.layouts.report')

@section('title', ($header['exam_name'] ?? 'Exam') . ' - ' . $schoolName . ' Marksheet')

@section('styles')
    @page {
        margin: 11mm 12mm 13mm 12mm;
    }

    body {
        font-family: Arial, Helvetica, sans-serif;
        color: #000000;
        font-size: 9px;
        line-height: 1.15;
    }

    .running-school-header {
        position: fixed;
        top: -7mm;
        left: 0;
        right: 0;
        font-size: 8px;
        font-weight: bold;
        text-transform: uppercase;
        color: #333333;
        text-align: left;
    }

    .stream-section {
        margin-top: 0;
    }

    .stream-page-break {
        page-break-before: always;
    }

    .marksheet-exam-header {
        text-align: center;
        margin-bottom: 6px;
        text-transform: uppercase;
    }

    .marksheet-exam-header .logo {
        max-height: 40px;
        margin: 0 auto 4px auto;
    }

    .marksheet-exam-title {
        font-size: 12.5px;
        font-weight: bold;
        color: #000000;
        margin: 0;
    }

    .marksheet-line {
        font-size: 9.5px;
        font-weight: bold;
        color: #111111;
        margin-top: 2px;
    }

    .marksheet-school-line {
        font-size: 10px;
        font-weight: bold;
        color: #000000;
        margin-top: 2px;
    }

    .marksheet-subtitle {
        font-size: 10.5px;
        font-weight: bold;
        color: #000000;
        margin-top: 2px;
        letter-spacing: 0.5px;
    }

    table.marksheet-table {
        width: 100%;
        border-collapse: collapse;
        margin: 0 auto;
        table-layout: auto;
        font-family: Arial, Helvetica, sans-serif;
    }

    table.marksheet-table thead {
        display: table-header-group;
    }

    table.marksheet-table tr {
        page-break-inside: avoid;
    }

    table.marksheet-table th,
    table.marksheet-table td {
        border: 1px solid #000000;
        font-size: 9px;
        color: #000000;
        text-transform: uppercase;
        white-space: nowrap;
    }

    table.marksheet-table tr.stream-repeat-row th {
        background-color: #ffffff;
        border: none;
        text-align: left;
        font-size: 10px;
        font-weight: bold;
        text-decoration: underline;
        padding: 0 0 4px 0;
        color: #000000;
    }

    table.marksheet-table tr.col-header-row th {
        background-color: #f2f2f2;
        color: #000000;
        font-size: 9px;
        font-weight: bold;
        padding: 4px 5px;
        text-align: center;
    }

    table.marksheet-table tr.col-header-row th.text-left {
        text-align: left;
        padding-left: 6px;
    }

    table.marksheet-table tr.col-header-row th.col-blank-head {
        width: 58px;
        min-width: 58px;
    }

    table.marksheet-table tbody tr:nth-child(even) {
        background-color: #f7f7f7;
    }

    table.marksheet-table tbody td {
        padding: 3px 5px;
        vertical-align: middle;
        line-height: 1.15;
    }

    table.marksheet-table tbody td.col-num {
        text-align: center;
        width: 24px;
    }

    table.marksheet-table tbody td.col-adm {
        text-align: center;
    }

    table.marksheet-table tbody td.col-name {
        text-align: left;
        padding-left: 6px;
    }

    table.marksheet-table tbody td.col-paper {
        text-align: center;
        width: 58px;
        min-width: 58px;
    }

    .empty-note {
        text-align: center;
        padding: 16px 8px;
        font-style: italic;
        color: #444444;
        text-transform: none;
    }
@endsection

@section('content')
    @php
        $examFormYear = trim(implode(' ', array_filter([
            $header['exam_name'] ?? '',
            $header['form'] ?? '',
        ])));
        if (!empty($header['year'])) {
            $examFormYear .= ($examFormYear !== '' ? ' - ' : '') . $header['year'];
        }
    @endphp

    <div class="running-school-header">{{ $schoolName }}</div>

    @forelse($streams as $stream)
        <div class="stream-section @if(!$loop->first) stream-page-break @endif">
            <div class="marksheet-exam-header">
                @if(!empty($header['logo_data_uri']))
                    <img src="{{ $header['logo_data_uri'] }}" alt="Exam Logo" class="logo">
                @endif
                <div class="marksheet-exam-title">{{ strtoupper($examFormYear) }}</div>
                @if(!empty($header['subject']))
                    <div class="marksheet-line">{{ strtoupper($header['subject']) }}</div>
                @endif
                <div class="marksheet-school-line">{{ strtoupper($schoolName) }}</div>
                <div class="marksheet-subtitle">MARKSHEET</div>
            </div>

            <table class="marksheet-table">
                <thead>
                    <tr class="stream-repeat-row">
                        <th colspan="6">STREAM: {{ strtoupper($stream['name']) }}</th>
                    </tr>
                    <tr class="col-header-row">
                        <th>#</th>
                        <th>Adm No</th>
                        <th class="text-left">Name</th>
                        <th class="col-blank-head">&nbsp;</th>
                        <th class="col-blank-head">&nbsp;</th>
                        <th class="col-blank-head">&nbsp;</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($stream['students'] as $idx => $student)
                        <tr>
                            <td class="col-num">{{ $idx + 1 }}</td>
                            <td class="col-adm">{{ $student['adm'] }}</td>
                            <td class="col-name">{{ $student['name'] }}</td>
                            <td class="col-paper"></td>
                            <td class="col-paper"></td>
                            <td class="col-paper"></td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="empty-note">No students registered in this stream.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @empty
        <div class="marksheet-exam-header">
            @if(!empty($header['logo_data_uri']))
                <img src="{{ $header['logo_data_uri'] }}" alt="Exam Logo" class="logo">
            @endif
            <div class="marksheet-exam-title">{{ strtoupper($examFormYear) }}</div>
            @if(!empty($header['subject']))
                <div class="marksheet-line">{{ strtoupper($header['subject']) }}</div>
            @endif
            <div class="marksheet-school-line">{{ strtoupper($schoolName) }}</div>
            <div class="marksheet-subtitle">MARKSHEET</div>
        </div>
        <p class="empty-note">No streams found for this school in {{ $header['form'] ?? 'this form' }}.</p>
    @endforelse
@endsection

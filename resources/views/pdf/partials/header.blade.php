<div class="report-header">
    @if(!empty($header['logo_data_uri']))
        <img src="{{ $header['logo_data_uri'] }}" alt="" class="report-logo">
    @endif
    <div class="report-exam-name">{{ $header['exam_name'] }}</div>
    @if(!empty($header['subtitle']))
        <div class="report-subtitle">{{ $header['subtitle'] }}</div>
    @endif
    <div class="report-title">{{ $header['report_title'] }}</div>
    @if(!empty($header['school_name']))
        <div class="report-subtitle" style="margin-top: 2px;">{{ mb_strtoupper($header['school_name']) }}</div>
    @endif
    @if(!empty($header['subject']))
        <div class="report-meta">Subject: {{ $header['subject'] }}</div>
    @endif
</div>

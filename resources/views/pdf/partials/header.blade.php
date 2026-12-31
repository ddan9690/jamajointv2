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
        <div class="report-subtitle" style="margin-top: 2px; color: #0f172a;">{{ mb_strtoupper($header['school_name']) }}</div>
    @endif
    <div class="report-meta">
        @if(!empty($header['subject']))Subject: {{ $header['subject'] }} &nbsp;|&nbsp;@endif
        @if(!empty($header['grading_system']))Grading: {{ $header['grading_system'] }} &nbsp;|&nbsp;@endif
        @if(!empty($header['snapshot_version']))Snapshot v{{ $header['snapshot_version'] }} &nbsp;|&nbsp;@endif
        Generated: {{ $header['generated_at'] }}
    </div>
</div>

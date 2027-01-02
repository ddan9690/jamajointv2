<div class="exam-header">
    @if(!empty($header['logo_data_uri']))
        <img src="{{ $header['logo_data_uri'] }}" alt="Logo" class="logo">
    @endif

    <div class="exam-title">
        {{ $header['exam_name'] }}
        @if(!empty($header['subtitle']))
            &mdash; {{ $header['subtitle'] }}
        @endif
    </div>

    <div class="report-subtitle">
        {{ $header['report_title'] }}
        @if(!empty($header['school_name']))
            &mdash; {{ mb_strtoupper($header['school_name']) }}
        @endif
    </div>

    @if(!empty($header['subject']))
        <div class="report-meta">Subject: {{ $header['subject'] }}</div>
    @endif
</div>

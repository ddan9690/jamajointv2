<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <style>
        @page {
            margin: 10mm 8mm 13mm 8mm;
        }

        * {
            box-sizing: border-box;
        }

        body {
            font-family: "DejaVu Sans", sans-serif;
            font-size: 8px;
            line-height: 1.28;
            color: #111827;
            margin: 0;
            padding: 0;
        }

        .report-header {
            text-align: center;
            border-bottom: 1.5px solid #1e293b;
            padding-bottom: 6px;
            margin-bottom: 9px;
        }

        .report-logo {
            max-height: 52px;
            max-width: 110px;
            width: auto;
            height: auto;
            margin: 0 auto 4px auto;
            display: block;
        }

        .report-exam-name {
            font-size: 13px;
            font-weight: 700;
            letter-spacing: 0.4px;
            color: #0f172a;
            margin: 0 0 2px 0;
        }

        .report-subtitle {
            font-size: 9px;
            font-weight: 600;
            color: #334155;
            margin: 0 0 2px 0;
        }

        .report-title {
            font-size: 10px;
            font-weight: 700;
            color: #1d4ed8;
            letter-spacing: 0.5px;
            margin: 0;
        }

        .report-meta {
            font-size: 7px;
            color: #64748b;
            margin-top: 3px;
        }

        .section-heading {
            font-size: 8.5px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            color: #0f172a;
            background-color: #f1f5f9;
            border-left: 3px solid #1d4ed8;
            padding: 3px 6px;
            margin: 9px 0 4px 0;
        }

        .summary-grid {
            width: 100%;
            border-collapse: separate;
            border-spacing: 6px 0;
            margin: 6px -6px 8px -6px;
        }

        .summary-card {
            border: 1px solid #cbd5e1;
            background-color: #f8fafc;
            padding: 6px 8px;
            text-align: center;
            vertical-align: top;
        }

        .summary-label {
            font-size: 7px;
            font-weight: 700;
            text-transform: uppercase;
            color: #64748b;
            margin-bottom: 2px;
        }

        .summary-value {
            font-size: 13px;
            font-weight: 700;
            color: #0f172a;
        }

        table.data-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 6px;
            font-size: 7.5px;
        }

        table.data-table.compact {
            font-size: 6.8px;
        }

        table.data-table.dense {
            font-size: 6.4px;
        }

        table.data-table thead {
            display: table-header-group;
        }

        table.data-table tfoot {
            display: table-row-group;
        }

        table.data-table tr {
            page-break-inside: avoid;
        }

        table.data-table th {
            background-color: #1e293b;
            color: #ffffff;
            font-weight: 700;
            padding: 3.5px 3px;
            border: 0.5px solid #334155;
            text-align: left;
            vertical-align: middle;
        }

        table.data-table td {
            padding: 2.5px 3px;
            border: 0.5px solid #cbd5e1;
            vertical-align: middle;
        }

        table.data-table tbody tr:nth-child(even) {
            background-color: #f8fafc;
        }

        table.data-table tbody tr.top-row {
            background-color: #ecfdf5;
        }

        table.data-table tr.overall-row td {
            background-color: #e2e8f0;
            font-weight: 700;
            border-top: 1.5px solid #334155;
            color: #0f172a;
        }

        .text-left { text-align: left !important; }
        .text-center { text-align: center !important; }
        .text-right { text-align: right !important; }
        .font-bold { font-weight: 700; }
        .nowrap { white-space: nowrap; }
        .muted { color: #64748b; }

        .grade-pill {
            font-weight: 700;
            color: #1d4ed8;
        }

        .pos-col {
            background-color: #eff6ff;
            font-weight: 700;
            color: #1e3a8a;
            text-align: center;
        }

        .empty-state {
            text-align: center;
            color: #64748b;
            padding: 16px 8px;
            font-style: italic;
        }
    </style>
</head>
<body>
    @yield('content')
</body>
</html>

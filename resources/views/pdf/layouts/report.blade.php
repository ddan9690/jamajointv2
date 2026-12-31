<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <style>
        @page {
            margin: 10mm 9mm 14mm 9mm;
        }

        * {
            box-sizing: border-box;
        }

        body {
            font-family: Helvetica, Arial, sans-serif;
            font-size: 9px;
            line-height: 1.3;
            color: #111111;
            background-color: #ffffff;
            margin: 0;
            padding: 0;
        }

        .report-header {
            text-align: center;
            border-bottom: 1.5px solid #111111;
            padding-bottom: 6px;
            margin-bottom: 10px;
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
            font-weight: bold;
            letter-spacing: 0.3px;
            color: #000000;
            margin: 0 0 2px 0;
        }

        .report-subtitle {
            font-size: 9.5px;
            font-weight: bold;
            color: #222222;
            margin: 0 0 2px 0;
        }

        .report-title {
            font-size: 10px;
            font-weight: bold;
            color: #000000;
            letter-spacing: 0.4px;
            margin: 2px 0 0 0;
        }

        .report-meta {
            font-size: 8px;
            color: #444444;
            margin-top: 3px;
        }

        .section-heading {
            font-size: 9px;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.3px;
            color: #000000;
            background-color: #f3f4f6;
            border-left: 3px solid #111111;
            padding: 4px 7px;
            margin: 12px 0 5px 0;
        }

        .summary-grid {
            width: 100%;
            border-collapse: separate;
            border-spacing: 6px 0;
            margin: 6px -6px 10px -6px;
        }

        .summary-card {
            border: 0.75px solid #9ca3af;
            background-color: #ffffff;
            padding: 7px 10px;
            text-align: center;
            vertical-align: middle;
        }

        .summary-label {
            font-size: 7.5px;
            font-weight: bold;
            text-transform: uppercase;
            color: #444444;
            margin-bottom: 3px;
        }

        .summary-value {
            font-size: 13px;
            font-weight: bold;
            color: #000000;
        }

        table.data-table {
            width: 100%;
            table-layout: fixed;
            border-collapse: collapse;
            margin-bottom: 8px;
            font-size: 8.5px;
            background-color: #ffffff;
        }

        table.data-table.compact {
            font-size: 8px;
        }

        table.data-table.dense {
            font-size: 7.3px;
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
            background-color: #1f2937;
            color: #ffffff;
            font-weight: bold;
            padding: 4px 4px;
            border: 0.5px solid #1f2937;
            text-align: left;
            vertical-align: middle;
            word-wrap: break-word;
            overflow-wrap: break-word;
        }

        table.data-table td {
            padding: 3.5px 4px;
            border-top: 0.5px solid #d1d5db;
            border-bottom: 0.5px solid #d1d5db;
            border-left: 0.5px solid #e5e7eb;
            border-right: 0.5px solid #e5e7eb;
            background-color: #ffffff;
            color: #111111;
            vertical-align: middle;
            word-wrap: break-word;
            overflow-wrap: break-word;
        }

        table.data-table tr.overall-row td {
            background-color: #f3f4f6;
            font-weight: bold;
            border-top: 1.25px solid #111111;
            border-bottom: 1.25px solid #111111;
            color: #000000;
        }

        .text-left { text-align: left !important; }
        .text-center { text-align: center !important; }
        .text-right { text-align: right !important; }
        .font-bold { font-weight: bold; }
        .nowrap { white-space: nowrap; }

        .generated-date {
            margin-top: 10px;
            text-align: right;
            font-size: 8px;
            font-style: italic;
            color: #4b5563;
            page-break-inside: avoid;
        }

        .empty-state {
            text-align: center;
            color: #4b5563;
            padding: 14px 8px;
            font-style: italic;
        }
    </style>
</head>
<body>
    @yield('content')
</body>
</html>

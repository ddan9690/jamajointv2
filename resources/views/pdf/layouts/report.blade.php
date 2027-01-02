<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <style>
        @page {
            margin: 14mm 14mm 16mm 14mm;
        }

        * {
            box-sizing: border-box;
        }

        body {
            font-family: Helvetica, Arial, sans-serif;
            font-size: 10px;
            line-height: 1.35;
            color: #111111;
            background-color: #ffffff;
            margin: 0;
            padding: 0;
        }

        .container {
            width: 100%;
        }

        .exam-header {
            text-align: center;
            margin-bottom: 18px;
        }

        .logo {
            max-width: 100px;
            max-height: 60px;
            width: auto;
            height: auto;
            margin: 0 auto 10px auto;
            display: block;
        }

        .exam-title {
            font-size: 16px;
            font-weight: bold;
            text-transform: uppercase;
            color: #111111;
            margin: 0;
        }

        .report-subtitle {
            font-size: 12px;
            font-weight: bold;
            text-transform: uppercase;
            color: #555555;
            margin-top: 5px;
        }

        .report-meta {
            font-size: 9.5px;
            color: #666666;
            margin-top: 3px;
        }

        .section-heading {
            font-size: 10.5px;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.3px;
            color: #222222;
            margin: 14px 0 6px 0;
            padding-bottom: 3px;
            border-bottom: 1px solid #cccccc;
        }

        .summary-grid {
            width: 100%;
            border-collapse: separate;
            border-spacing: 8px 0;
            margin: 4px -8px 12px -8px;
        }

        .summary-card {
            border: 1px solid #444444;
            background-color: #f8f9fa;
            padding: 8px 10px;
            text-align: center;
            vertical-align: middle;
        }

        .summary-label {
            font-size: 8.5px;
            font-weight: bold;
            text-transform: uppercase;
            color: #555555;
            margin-bottom: 3px;
        }

        .summary-value {
            font-size: 14px;
            font-weight: bold;
            color: #111111;
        }

        table.data-table {
            width: 100%;
            table-layout: fixed;
            border-collapse: collapse;
            margin: 0 auto 10px auto;
            background-color: #ffffff;
        }

        table.data-table,
        table.data-table th,
        table.data-table td {
            border: 1px solid #444444;
            font-size: 10px;
        }

        table.data-table.compact,
        table.data-table.compact th,
        table.data-table.compact td {
            font-size: 8.5px;
        }

        table.data-table.dense,
        table.data-table.dense th,
        table.data-table.dense td {
            font-size: 7.8px;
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
            background-color: #f8f9fa;
            color: #333333;
            font-weight: bold;
            text-transform: uppercase;
            padding: 7px 5px;
            text-align: center;
            vertical-align: middle;
            word-wrap: break-word;
            overflow-wrap: break-word;
        }

        table.data-table td {
            padding: 5.5px 5px;
            text-align: center;
            background-color: #ffffff;
            color: #111111;
            vertical-align: middle;
            word-wrap: break-word;
            overflow-wrap: break-word;
        }

        table.data-table tr.overall-row td {
            background-color: #eeeeee;
            font-weight: bold;
            color: #000000;
        }

        .text-left { text-align: left !important; padding-left: 8px !important; }
        .text-center { text-align: center !important; }
        .text-right { text-align: right !important; padding-right: 7px !important; }
        .font-bold { font-weight: bold; }
        .nowrap { white-space: nowrap; }

        .generated-date {
            margin-top: 16px;
            border-top: 1px solid #eeeeee;
            padding-top: 8px;
            text-align: right;
            font-size: 9px;
            font-style: italic;
            color: #555555;
            page-break-inside: avoid;
        }

        .empty-state {
            text-align: center;
            color: #666666;
            padding: 16px 8px;
            font-style: italic;
        }
        @yield('styles')
    </style>
</head>
<body>
    <div class="container">
        @yield('content')
    </div>
</body>
</html>

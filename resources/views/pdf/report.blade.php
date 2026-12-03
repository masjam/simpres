<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>{{ $title }}</title>
    <style>
        @page {
            margin: 12mm 12mm 14mm 12mm;
        }
        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 9px;
            color: #0f172a;
            margin: 0;
        }
        .kop {
            border-bottom: 2px solid #0f172a;
            padding-bottom: 6px;
            margin-bottom: 10px;
            text-align: center;
        }
        .kop h1 {
            margin: 0;
            font-size: 14px;
            text-transform: uppercase;
            letter-spacing: 0.4px;
        }
        .kop p {
            margin: 2px 0 0;
            font-size: 9px;
            color: #334155;
        }
        .meta {
            margin-bottom: 8px;
        }
        .meta h2 {
            margin: 0;
            font-size: 11px;
        }
        .meta p {
            margin: 2px 0 0;
            font-size: 8.5px;
            color: #475569;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            table-layout: auto;
        }
        thead {
            display: table-header-group;
        }
        tr {
            page-break-inside: avoid;
            break-inside: avoid;
        }
        th, td {
            border: 1px solid #cbd5e1;
            padding: 3px 4px;
            text-align: left;
            vertical-align: middle;
        }
        th {
            background-color: #f1f5f9;
            font-weight: bold;
            font-size: 8px;
        }
        .text-center {
            text-align: center;
        }
        .holiday {
            background-color: #fee2e2;
        }
        .signature-block {
            margin-top: 18px;
            page-break-inside: avoid;
            break-inside: avoid;
            width: 100%;
        }
        .signature-table {
            width: 100%;
            border: none;
        }
        .signature-table td {
            border: none;
            width: 50%;
            text-align: center;
            vertical-align: top;
            padding: 4px 12px;
        }
        .signature-space {
            height: 48px;
        }
    </style>
</head>
<body>
    <div class="kop">
        <h1>{{ $setting->school_name }}</h1>
        @if ($setting->school_address || $setting->school_phone)
            <p>
                {{ $setting->school_address }}
                @if ($setting->school_address && $setting->school_phone) · @endif
                @if ($setting->school_phone) Telp. {{ $setting->school_phone }} @endif
            </p>
        @endif
    </div>

    <div class="meta">
        <h2>{{ $title }}</h2>
        <p>{{ $subtitle }}</p>
    </div>

    <table>
        <thead>
            <tr>
                @foreach ($headings as $heading)
                    <th class="{{ $heading['class'] ?? '' }}">{{ $heading['label'] }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>
                    @foreach ($row as $cell)
                        <td class="{{ $cell['class'] ?? '' }}">{{ $cell['value'] }}</td>
                    @endforeach
                </tr>
            @empty
                <tr>
                    <td colspan="{{ count($headings) }}" class="text-center">Tidak ada data untuk periode ini.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <div class="signature-block">
        <table class="signature-table">
            <tr>
                <td>
                    <div>Mengetahui,</div>
                    <div>Kepala Sekolah</div>
                    <div class="signature-space"></div>
                    <div><strong>{{ $setting->principal_name ?: '________________________' }}</strong></div>
                    @if ($setting->principal_nip)
                        <div>NIP. {{ $setting->principal_nip }}</div>
                    @endif
                </td>
                <td>
                    <div>Dicetak pada {{ $printedAt }}</div>
                    <div>Wali Kelas / Petugas</div>
                    <div class="signature-space"></div>
                    <div><strong>________________________</strong></div>
                </td>
            </tr>
        </table>
    </div>
</body>
</html>

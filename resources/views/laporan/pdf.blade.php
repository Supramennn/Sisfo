<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $judul }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; color: #2B3245; font-size: 11px; }
        h1 { color: #1F2A44; font-size: 18px; margin: 0 0 4px 0; }
        p.subjudul { color: #5A6378; margin: 0 0 16px 0; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #C9D1DC; padding: 6px 8px; text-align: left; vertical-align: top; }
        th { background: #EEF1F6; color: #1F2A44; font-weight: bold; }
        table tr:last-child td { font-weight: bold; }
        p.footer { color: #5A6378; font-size: 10px; margin-top: 16px; }
    </style>
</head>
<body>
    <h1>{{ $judul }}</h1>
    <p class="subjudul">{{ $subjudul }}</p>

    <table>
        <thead>
            <tr>
                @foreach($headings as $heading)
                    <th>{{ $heading }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach($rows as $row)
                <tr>
                    @foreach($row as $cell)
                        <td>{{ $cell }}</td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>

    <p class="footer">Dicetak {{ now()->format('d-m-Y H:i') }} | SENJU Omakase</p>
</body>
</html>

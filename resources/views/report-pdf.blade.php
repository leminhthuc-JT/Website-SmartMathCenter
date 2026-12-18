<!doctype html><html lang="vi"><head><meta charset="utf-8">
<style>
@page{margin:34px}body{font-family:"DejaVu Sans",sans-serif;color:#183047;font-size:10px}
h1{font-size:19px;margin:8px 0 16px}p{color:#126960}table{width:100%;border-collapse:collapse;table-layout:fixed}
th{color:white;background:#175951}td,th{text-align:left;padding:6px;border:1px solid #d8e2e5;word-wrap:break-word}
tr:nth-child(even){background:#f0f6f8}thead{display:table-header-group}
</style></head><body>
<p>MATHCENTER · {{ now()->format('d/m/Y H:i') }}</p>
<h1>{{ $title }}</h1>
<table><thead><tr>@foreach($headers as $h)<th>{{ $h }}</th>@endforeach</tr></thead>
<tbody>@foreach($rows as $row)<tr>@foreach($row as $cell)<td>{{ $cell }}</td>@endforeach</tr>@endforeach</tbody></table>
</body></html>
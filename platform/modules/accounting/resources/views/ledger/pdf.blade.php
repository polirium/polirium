<!doctype html>
<html lang="vi"><head><meta charset="utf-8">
<style>
@page { margin: 17mm 16mm 20mm }
body {font: 10pt/1.45 "DejaVu Serif"; color:#111; margin:0}
table {table-layout:fixed;width:100%; border-collapse:collapse}
td,th {vertical-align:top;word-wrap:break-word}
h1 {font-size:15pt; text-align:center; margin:20pt 0 2pt}
.center {text-align:center}
.right {text-align:right}
.meta {font-size:9pt; border-bottom:1pt solid #222; padding-bottom:8pt}
.data {font-size:{{ $wide?'8.5':'9.5' }}pt}
.data td,.data th {padding:{{ $wide?3:5 }}pt; border:.6pt solid #444; vertical-align:middle}
.data th,.total {font-weight:bold;background:#f1f3f5}
tr {page-break-inside:avoid}
thead {display:table-header-group}
.sign {page-break-inside:avoid; margin-top:16pt;text-align:center;font-size:9pt}
.sign td {height:62pt;text-align:center}
small {font-size:8pt}
.footer {position:fixed;bottom:-26pt;width:100%;font-size:8pt;border-top:.5pt solid #555;padding-top:4pt}
</style></head><body>
@php
    $date = explode('-', $entry->date ?? ($ym.'-01'));
    $money = fn($v) => preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', (string)$v);
    $cashForm = in_array($title,['Phiếu thu','Phiếu chi']);
@endphp
<div class="footer">{{ $book->regime }} · {{ $ym }} · Bản nội bộ{{ !empty($profile['demo'])?' · Dữ liệu mẫu':'' }} · Không thay thế hồ sơ khai thuế</div>
<div class="meta">
    <b>{{ $book->entity }}</b><br>
    Địa chỉ: {{ $profile['address']??'...................................................................................' }}<br>
    Mã số thuế: {{ $profile['tax_id']??'..............................' }}
    @if(!empty($profile['phone'])) · Điện thoại: {{ $profile['phone'] }} @endif
</div>
<h1>{{ mb_strtoupper($title) }}</h1>
<div class="center">
    @if($entry)
        Ngày {{ $date[2] }} tháng {{ $date[1] }} năm {{ $date[0] }}<br><b>Số: {{ $entry->reference }}</b>
    @else
        Tháng {{ $date[1] }} năm {{ $date[0] }}
    @endif
</div>
@if($entry)
    <p>{{ $cashForm ? ($entry->kind==='receipt'?'Người nộp tiền':'Người nhận tiền'):'Đối tượng' }}: {{ $entry->partner ?: '...........................................................' }}<br>
    @if($cashForm) Địa chỉ: ................................................................................................................<br> @endif
    {{ $entry->reversal_of?'Điều chỉnh chứng từ #'.$entry->reversal_of:'Nghiệp vụ: '.\Polirium\Modules\Accounting\Services\VietnamLedger::KINDS[$entry->kind] }}</p>
@endif
<div class="right"><small>Đơn vị tính: đồng</small></div>
<table class="data">
<thead><tr>@foreach($headers as $i=>$head)<th style="width:{{ (match(count($headers)){7=>[10,15,15,15,15,15,15],6=>[8,16,34,13,13,16],4=>$entry?[49,13,13,25]:[10,18,50,22],3=>[52,24,24],default=>[68,32]})[$i] }}%">{{ $head }}</th>@endforeach</tr></thead>
<tbody>
@foreach($rows as $row)
<tr class="{{ $loop->last?'total':'' }}">@foreach($row as $i=>$value)<td class="{{ in_array($i,$numeric)?'right':'' }}">{{ in_array($i,$numeric)?$money($value):$value }}</td>@endforeach</tr>
@endforeach
</tbody></table>
@if($entry)
    <p>Số tiền bằng chữ: {{ $words }}.<br>Chứng từ gốc kèm theo: ........................................................................................</p>
@else
    <small>Số liệu theo chứng từ đã ghi sổ. Ngày lập {{ now()->format('d/m/Y') }}.</small>
@endif
<div class="sign">
    <p class="right">Ngày ...... tháng ...... năm ...........</p>
    <table><tr>
    @foreach($cashForm?['Giám đốc','Kế toán trưởng','Người lập phiếu','Thủ quỹ',$entry->kind==='receipt'?'Người nộp tiền':'Người nhận tiền']:['Người lập','Kế toán trưởng','Người đại diện'] as $who)
        <td style="width:{{ $cashForm?20:33 }}%"><b>{{ $who }}</b><br><small>(Ký, ghi rõ họ tên)</small></td>
    @endforeach
    </tr></table>
</div>
</body></html>

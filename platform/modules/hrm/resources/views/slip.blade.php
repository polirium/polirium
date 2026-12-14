<!doctype html><html lang="vi"><head><meta charset="utf-8"><style>
@page{margin:18mm}body{font:10pt "DejaVu Sans";color:#142638}h1{font-size:16pt}table{width:100%;border-collapse:collapse}
td{padding:4pt 7pt;border-bottom:1px solid #ccd5de}.number{text-align:right}.total{font-weight:bold;background:#edf3fa}
</style></head><body>
<h1>PHIẾU LƯƠNG · {{ $run->ym }}</h1>
<p>{{ $p['staff']['code'] }} · {{ $p['staff']['name'] }} · {{ $p['staff']['department'] }} · Chi nhánh #{{ $run->branch_id }}</p>
<p>Ngày làm {{ $p['amounts']['days'] }} · Nghỉ hưởng lương {{ $p['amounts']['paid'] }} · Tăng ca {{ $p['amounts']['overtime'] }} phút</p>
<table>
@foreach($fields as $key=>$label)
@if(!in_array($key,['company_social','company_health','company_job','union','employer','cost','net']))
<tr class="{{ in_array($key,['gross','employee','tax'])?'total':'' }}"><td>{{ $label }}</td><td class="number">{{ number_format($p['amounts'][$key]??0,0,',','.') }}</td></tr>
@endif
@endforeach
<tr class="total"><td>Thực nhận sau ứng (VND)</td><td class="number">{{ number_format($p['amounts']['net'],0,',','.') }}</td></tr>
</table>
<p>Thông tin cá nhân · Lưu hành nội bộ</p></body></html>

@php
    $isContract=$page==='contracts';
    $isPolicy=$page==='policy';
    $fields=$isPolicy?['night_percent'=>'Phụ trội giờ đêm (%)','days'=>'Ngày công chuẩn','personal'=>'Giảm trừ bản thân','dependent'=>'Giảm trừ mỗi người phụ thuộc']+$payroll::LABELS:
        ($isContract?['rate'=>'Đơn giá lương','allowance'=>'Phụ cấp cố định','commission'=>'Hoa hồng (100 = 1%)','social_base'=>'Căn cứ BHXH','health_base'=>'Căn cứ BHYT','job_base'=>'Căn cứ BHTN','children'=>'Số người phụ thuộc']:$payroll::INPUTS);
    $defaults=['night_percent'=>30,'days'=>22,'personal'=>15500000,'dependent'=>6200000]+$payroll::RATES;
@endphp
<div class="card card-body">
    @if($isPolicy)
        <h3>Chính sách từ tháng {{ $ym }}</h3>
        <p>Áp dụng theo tháng hiệu lực đến khi có phiên bản mới. Phụ trội giờ đêm nhập theo %, ví dụ 30. Tỷ lệ bảo hiểm và công đoàn nhập theo điểm cơ bản, 100 tương ứng 1%. Mức gợi ý dành cho trường hợp thông thường năm 2026, cần xác nhận lại từng kỳ.</p>
        <p>Thuế lũy tiến cho cá nhân cư trú theo tháng. Phần thu nhập tính thuế đến 10 triệu áp dụng 5%, phần tiếp đến 30 triệu 10%, đến 60 triệu 20%, đến 100 triệu 30%, phần còn lại 35%.</p>
    @elseif($isContract)
        <p>Lưu một phiên bản mỗi người từ tháng {{ $ym }}. Cập nhật cùng tháng thay phiên bản đó. Nhập mức căn cứ bảo hiểm sau khi kiểm tra đối tượng, giới hạn và điều kiện tham gia. Phụ cấp cố định tính đủ theo tháng.</p>
    @else
        <p>Doanh số tự lấy từ hóa đơn thành công trong chi nhánh theo tài khoản bán hàng đã liên kết, trước khi trừ hàng trả. Chọn nhập tay để dùng số đã đối chiếu. Tạm ứng phải được ghi Nợ 334 trước đó.</p>
    @endif
    @can('hrm.prepare')
    @if(!$frozen)
    <form id="hr-edit" method="post" action="{{ route('hrm.save') }}">
        @include('modules/hrm::context')
        <div class="row g-3">
            @unless($isPolicy){!! $selectStaff()->render() !!}@endunless
            @if($isContract)
                <label class="col-md-3">Số hợp đồng<input class="form-control" name="number" required></label>
                <label class="col-md-3">Hình thức<select class="form-select" name="mode">@foreach($payroll::MODES as $k=>$name)<option value="{{ $k }}">{{ $name }}</option>@endforeach</select></label>
                <label class="col-md-3">Ngày hết hạn nếu có<input class="form-control" type="date" name="until"></label>
                <label class="col-md-3">TK chi phí<input name="expense" class="form-control" required placeholder="Theo chế độ kế toán"></label>
            @endif
            @foreach($fields as $k=>$name)
                <label class="col-sm-6 col-xl-3">{{ $name }}<input type="number" step="1" min="0" class="form-control" name="{{ $k }}" value="{{ $isPolicy?($policy[$k]??$defaults[$k]):0 }}" required></label>
            @endforeach
            @if($isContract)
                <label class="col-md-6">Hồ sơ người phụ thuộc<textarea class="form-control" name="dependents" maxlength="500"></textarea></label>
                <label class="col-md-6">Phụ lục và điều kiện<textarea class="form-control" name="appendix" maxlength="500"></textarea></label>
            @elseif(!$isPolicy)
                <label class="col-md-4">Đơn giá giờ thường để tính ca đêm<input class="form-control" name="night_rate" type="number" min="0" value="0"></label>
                <label class="col-md-4">Bảo hiểm kỳ này<select class="form-select" name="coverage"><option value="auto">Theo hợp đồng</option><option value="keep">Đã rà soát · Giữ nguyên</option><option value="adjust">Điều chỉnh riêng kỳ này</option></select></label>
                <label class="col-md-4">Lý do rà soát<input class="form-control" name="reason" maxlength="300"></label>
                @foreach(['social_base'=>'BHXH','health_base'=>'BHYT','job_base'=>'BHTN'] as $key=>$name)
                    <label class="col-md-4">Căn cứ {{ $name }} khi điều chỉnh<input class="form-control" name="{{ $key }}" type="number" min="0"></label>
                @endforeach
                <label><input name="manual_sales" type="checkbox" value="1"> Dùng doanh số nhập tay</label>
            @endif
        </div>
        <button name="action" value="{{ $isPolicy?'policy':($isContract?'contract':'input') }}" class="btn btn-primary mt-3">Lưu cho kỳ {{ $ym }}</button>
    </form>
    @unless($isPolicy)
    <script>
    (() => {
        const f=document.getElementById('hr-edit');
        const data=@js($isContract?$contracts:$inputs);
        f.elements.staff_id.onchange=function(){
            const row=data[this.value]||{};
            for(const field of f.querySelectorAll('[name]')){
                if(['staff_id','branch','ym','_token','action'].includes(field.name)) continue;
                if(field.type==='checkbox') field.checked=!!row[field.name];
                else field.value=row[field.name]??(['social_base','health_base','job_base'].includes(field.name)&&f.elements.coverage?'':field.type==='number'?0:field.name==='mode'?'month':field.name==='coverage'?'auto':'');
            }
        };
    })();
    </script>
    @endunless
    @endif
    @endcan
    @if($isPolicy)
        <h3 class="mt-3">Phiên bản {{ $policy['since']??'chưa thiết lập' }}</h3>
        @if($policy)<div class="row">@foreach($fields as $k=>$label)<div class="col-md-4 py-1">{{ $label }} · <b>{{ isset($payroll::RATES[$k])?($policy[$k]/100).'%':$money($policy[$k]??$defaults[$k]) }}</b></div>@endforeach</div>@endif
    @endif
</div>
@unless($isPolicy)
<div class="card table-responsive"><table class="table">
<thead><tr><th>Nhân viên</th>@if($isContract)<th>Hợp đồng</th><th>Hiệu lực</th><th>Hết hạn</th><th>Hình thức</th>@endif
@foreach($fields as $label)<th class="text-end">{{ $label }}</th>@endforeach</tr></thead>
<tbody>
@foreach($active as $s)
    @php($r=($isContract?$contracts:$inputs)->get($s->id))
    <tr><td>{{ $s->name }}</td>
        @if(!$r)<td colspan="15" class="text-secondary">Chưa nhập</td>
        @else
            @if($isContract)
                <td>{{ $r['number'] }}</td><td>{{ $r['since'] }}</td>
                <td class="{{ $r['until'] && $r['until']<=date('Y-m-d',strtotime($ym.'-01 +60 days'))?'text-danger':'' }}">{{ $r['until']?:'Không thời hạn' }}</td>
                <td>{{ $payroll::MODES[$r['mode']] }}</td>
            @endif
            @foreach($fields as $k=>$label)<td class="text-end">{{ $money($r[$k]) }}</td>@endforeach
        @endif
    </tr>
@endforeach
</tbody></table></div>
@endunless
@if($isContract)
<details class="card card-body"><summary>Lịch sử hợp đồng và phụ lục</summary>
    @foreach($versions as $version)
        @php($c=json_decode($version->data,true))
        <div class="border-bottom py-2">{{ $version->ym }} · {{ $staff[$version->staff_id]->name }} · {{ $c['number'] }} · {{ $c['expense'] }} · {{ $money($c['rate']) }} ₫ · {{ $c['appendix']??'' }}</div>
    @endforeach
</details>
@endif

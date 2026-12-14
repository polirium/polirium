@php($canWrite=in_array($page,['shifts','time']) || auth()->user()->can('hrm.manage'))
@if($page==='time' && !$locked && ($ym===now()->format('Y-m') || $punches->isNotEmpty()))
    <div class="card card-body">
        <h3>Ghi giờ tại ca · {{ now()->format('d/m/Y') }}</h3>
        <form class="row g-2 align-items-end" method="post" action="{{ route('hrm.save') }}">
            @include('modules/hrm::context')
            {!! $selectStaff()->render() !!}
            <label class="col-md-2">Nghỉ (phút)<input name="break" class="form-control" type="number" value="0" min="0"></label>
            <label class="col-md-3">Trong đó nghỉ đêm (phút)<input name="night_break" class="form-control" type="number" min="0"></label>
                <label class="col-md-2">Tăng ca (phút)<input name="overtime" class="form-control" type="number" value="0" min="0"></label>
            <div class="col-md-5 hr-actions"><button name="action" value="arrive" class="btn btn-primary">Ghi giờ vào</button>
            <button name="action" value="depart" class="btn">Ghi giờ ra</button></div>
        </form>
        <p class="text-secondary mt-2 mb-0">Chọn nhân viên đã phân ca. Nhập phút nghỉ và tăng ca khi ra. Nếu quên chấm ra, ghi bù bằng biểu mẫu ngày công bên dưới.</p>
        @foreach($punches as $punch)<div class="mt-2">{{ $staff[$punch['staff_id']]->name }} · {{ $punch['day'] }} · {{ $punch['start'] }} · Chưa ra</div>@endforeach
    </div>
@endif
@if(!$locked && $canWrite)
<form class="card" method="post" action="{{ route('hrm.save') }}">
    @include('modules/hrm::context')
    <div class="card-body row g-3">
        @if($page==='people')
            @foreach(['code'=>'Mã nhân viên','name'=>'Họ tên','joined'=>'Ngày vào làm','department'=>'Phòng ban','position'=>'Chức vụ','phone'=>'Điện thoại','email'=>'Email','user_id'=>'ID tài khoản bán hàng'] as $k=>$label)
                <label class="col-md-3">{{ $label }}<input class="form-control" type="{{ match($k){'joined'=>'date','email'=>'email','user_id'=>'number',default=>'text'} }}" name="{{ $k }}" @required($loop->index<5)></label>
            @endforeach
        @elseif($page==='history')
            {!! $selectStaff()->render() !!}
            <label class="col-md-3">Nghiệp vụ<select class="form-select" name="event">@foreach($eventsLabel as $k=>$label)<option value="{{ $k }}">{{ $label }}</option>@endforeach</select></label>
            <label class="col-md-3">Ngày<input class="form-control" type="date" name="day" required></label>
            <label class="col-md-3">Phòng ban mới<input name="department" class="form-control"></label>
            <label class="col-md-3">Chức vụ mới<input name="position" class="form-control"></label>
            <label class="col-md-9">Nội dung<input name="note" class="form-control" required maxlength="255"></label>
        @else
            @if($page==='time')
                {!! $selectStaff()->render() !!}
                <label class="col-md-3">Ngày<input class="form-control" type="date" name="day" min="{{ $ym }}-01" max="{{ date('Y-m-t',strtotime($ym.'-01')) }}" required></label>
                <label class="col-md-3">Loại công<select class="form-select" name="type">@foreach($types as $k=>$label)<option value="{{ $k }}">{{ $label }}</option>@endforeach</select></label>
                <label class="col-md-3">Ca<select class="form-select" name="shift">@foreach($shifts as $s)<option>{{ $s['shift'] }}</option>@endforeach</select></label>
            @else
                <label class="col-md-4">Tên ca<input class="form-control" name="shift" required maxlength="40"></label>
            @endif
            <label class="col-md-3">Giờ vào<input class="form-control" type="time" name="start" value="08:00"></label>
            <label class="col-md-3">Giờ ra<input class="form-control" type="time" name="end" value="17:00"></label>
            @if($page==='time')
                <label class="col-md-3">Nghỉ giữa ca (phút)<input type="number" class="form-control" name="break" value="60" min="0"></label>
                <label class="col-md-3">Trong đó nghỉ đêm (phút)<input name="night_break" class="form-control" type="number" min="0"></label>
                <label class="col-md-3">Tăng ca riêng (phút)<input type="number" class="form-control" name="overtime" value="0" min="0"></label>
                <div class="text-secondary">Ca qua đêm ghi theo ngày vào, giờ ra nhỏ hơn giờ vào. Khai phần nghỉ từ 22h đến 6h trong tổng phút nghỉ. Tăng ca tính riêng. Ghi lại cùng ngày sẽ thay công cũ. Chọn nghỉ hưởng lương cho ngày lễ được trả công.</div>
            @endif
        @endif
    </div>
    <div class="card-footer"><button class="btn btn-primary" name="action" value="{{ ['people'=>'staff','history'=>'history','shifts'=>'shift','time'=>'time'][$page] }}">{{ ['people'=>'Thêm nhân viên','history'=>'Ghi nhận thay đổi','shifts'=>'Thêm ca','time'=>'Lưu ngày công'][$page] }}</button></div>
</form>
@if($page==='shifts' && $shifts->count())
<form method="post" action="{{ route('hrm.save') }}" class="card card-body">
    @include('modules/hrm::context')
    <div class="row g-3">{!! $selectStaff()->render() !!}
        <label class="col-md-3">Ca<select class="form-select" name="shift">@foreach($shifts as $s)<option value="{{ $s['shift'] }}">{{ $s['shift'] }} · {{ $s['start'] }} – {{ $s['end'] }}</option>@endforeach</select></label>
    </div>
    <div class="hr-actions my-3">@for($d=1;$d<=date('t',strtotime($ym.'-01'));$d++)<label><input type="checkbox" name="days[]" value="{{ $d }}"> {{ $d }}</label>@endfor</div>
    <button name="action" value="schedule" class="btn align-self-start">Phân ca các ngày đã chọn</button>
</form>
@elseif($page==='time')
<details class="card card-body"><summary>Nhập giờ vào và ra từ máy chấm công</summary>
    <form method="post" enctype="multipart/form-data" action="{{ route('hrm.save') }}">
        @include('modules/hrm::context')
        <p class="mt-3">CSV UTF-8, tối đa 1.000 cặp. Dùng mã nhân viên và tên ca đã tạo. Ba cột cuối ghi phút nghỉ, phần nghỉ ban đêm và tăng ca trên dòng OUT. Không ghi đè công cũ.</p>
        <pre>code,timestamp,event,shift,break,night_break,overtime
NV01,{{ $ym }}-01 21:00,IN,Ca tối,,,
NV01,{{ $ym }}-02 06:00,OUT,Ca tối,60,60,0</pre>
        <input class="form-control mb-2" type="file" name="device_csv" accept=".csv" required>
        <button class="btn btn-primary" name="action" value="device">Kiểm tra và nhập công</button>
    </form>
</details>
<details class="card card-body"><summary>Dán bảng công từ Excel</summary>
    <form method="post" action="{{ route('hrm.save') }}">
        @include('modules/hrm::context')
        <p class="mt-3">Sao chép 8 cột, bỏ dòng tiêu đề. Thứ tự gồm mã nhân viên, ngày (YYYY-MM-DD), loại (work, paid, unpaid), tên ca, giờ vào, giờ ra, nghỉ giữa ca và tăng ca theo phút.</p>
        <textarea aria-label="Bảng công" class="form-control mb-3" name="sheet" rows="5" required></textarea>
        <button class="btn" name="action" value="import">Nhập và thay công trùng ngày</button>
    </form>
</details>
@endif
@endif
@if($page==='people' && $canWrite && !$locked && count($staff))
<details class="card card-body"><summary>Sửa thông tin liên hệ và tài khoản bán hàng</summary>
    <form method="post" action="{{ route('hrm.save') }}" class="row g-3 mt-1" id="hr-contact">
        @include('modules/hrm::context')
        <label class="col-md-3">Nhân viên<select class="form-select" name="staff_id" required><option value="">Chọn hồ sơ</option>@foreach($staff as $s)<option value="{{ $s->id }}">{{ $s->code }} · {{ $s->name }}</option>@endforeach</select></label>
        @foreach(['name'=>'Họ tên','phone'=>'Điện thoại','email'=>'Email','user_id'=>'ID tài khoản'] as $key=>$label)
            <label class="col-md-3">{{ $label }}<input name="{{ $key }}" class="form-control" @required($key==='name')></label>
        @endforeach
        <div><button class="btn" name="action" value="profile">Cập nhật</button></div>
    </form>
    <script>
        (()=>{const f=document.getElementById('hr-contact'), people=@js($staff);
            f.elements.staff_id.onchange=()=>{ for(const k of ['name','phone','email','user_id']) f.elements[k].value=people[f.elements.staff_id.value]?.[k]??''; };
        })();
    </script>
</details>
@endif
@if($page==='time' && in_array($state,['open','locked']))
    @can('hrm.lock')@include('modules/hrm::action',['action'=>$locked?'unlock':'lock'])@endcan
@endif
<div class="card">
<div class="card-header"><h3 class="card-title">{{ $pages[$page][0] }}</h3></div>
<div class="table-responsive"><table class="table table-vcenter">
@if($page==='people')
<thead><tr><th>Mã</th><th>Họ tên</th><th>Phòng ban</th><th>Chức vụ</th><th>Ngày vào</th><th>Ngày nghỉ</th><th>Liên hệ</th></tr></thead>
<tbody>@foreach($staff as $s)<tr><td>{{ $s->code }}</td><td>{{ $s->name }}</td><td>{{ $s->department }}</td><td>{{ $s->position }}</td><td>{{ $s->joined }}</td><td>{{ $s->left_on??'—' }}</td><td>{{ $s->phone }} {{ $s->email }}</td></tr>@endforeach</tbody>
@elseif($page==='history')
<thead><tr><th>Ngày</th><th>Nhân viên</th><th>Loại</th><th>Nội dung</th></tr></thead>
<tbody>@foreach($history as $h)<tr><td>{{ $h['day'] }}</td><td>{{ $staff[$h['staff_id']]->name }}</td><td>{{ $eventsLabel[$h['event']] }}</td><td>{{ $h['previous']??'' }} {{ $h['note'] }}</td></tr>@endforeach</tbody>
@else
<thead><tr><th>Ngày</th><th>Nhân viên</th><th>Ca</th>@if($page==='time')<th>Loại</th><th>Vào – ra</th><th>Phút làm</th><th>Phút đêm</th><th>Muộn / sớm</th><th>Tăng ca</th>@endif</tr></thead>
<tbody>@foreach($days as $d)<tr><td>{{ $d['day'] }}</td><td>{{ $staff[$d['staff_id']]->name }}</td><td>{{ $d['shift']??'—' }}</td>
@if($page==='time')<td>{{ $types[$d['type']] }}</td><td>{{ $d['start'] }} – {{ $d['end'] }} {{ !empty($d['overnight'])?'+1':'' }}</td><td>{{ $d['minutes'] }}</td><td>{{ $d['night']??0 }}</td><td>{{ $d['late'] }} / {{ $d['early'] }}</td><td>{{ $d['overtime'] }}</td>@endif</tr>@endforeach</tbody>
@endif
</table></div></div>

@if($tab==='guide')
    <div class="sheet pad">
        <h2 class="mb-2">Bạn muốn làm gì?</h2>
        <p class="muted">Chọn một việc để bắt đầu. Mẫu thu và chi điền sẵn tài khoản gợi ý, bạn vẫn cần kiểm tra trước khi lưu.</p>
        @include('modules/accounting::ledger.quick')
        <div class="row g-3 mt-1">
            @foreach([
                ['01','Lập phiếu','Chọn tháng và đúng chi nhánh. Nhập số phiếu chưa dùng, ngày, nội dung, số tiền và đối tượng.'],
                ['02','Kiểm tra và lưu','Nhập số tiền bằng đồng, không dùng dấu phân cách. Nếu có nhiều dòng, chênh lệch phải bằng 0. Chọn Lưu chờ duyệt.'],
                ['03','Duyệt ghi sổ','Người khác có quyền duyệt mở Chờ duyệt, bấm số phiếu và chọn Duyệt ghi sổ. Kiểm tra lại trong Nhật ký.']
            ] as [$step,$heading,$text])
                <div class="col-md-4"><div class="border rounded p-3 h-100">
                    <b class="text-primary me-2">{{ $step }}</b><b>{{ $heading }}</b><p class="mt-2">{{ $text }}</p>
                </div></div>
            @endforeach
        </div>
        <div class="tools mt-3">
            <a class="btn" href="{{ $url('review') }}">Chờ duyệt ({{ $pending }})</a>
            <a class="btn" href="{{ $url('journal') }}">Nhật ký</a>
            <a class="btn" href="{{ $url('company') }}">Hồ sơ đơn vị</a>
        </div>
    </div>
    <div class="sheet pad">
        <h2 class="mb-3">Thực hành và xử lý sai sót</h2>
        <details open><summary>Ví dụ lập phiếu chi tiền mặt</summary>
            <p class="my-2">Chọn Chi văn phòng phẩm. Điền PC-001, ngày trong tháng, người nhận, nội dung “Mua giấy in” và 250000 đồng.
            @if($book->regime!=='TT152') Kiểm tra Nợ {{ $book->regime==='TT133'?'6422':'642' }} và Có 111 cho ví dụ chi phí quản lý không tách thuế này. @endif
            Lưu chờ duyệt. Khi đã duyệt, mở Sổ tiền để xem khoản chi và bấm số phiếu ở Nhật ký để in PDF.</p>
        </details>
        <details class="mt-3"><summary>Đã có hóa đơn bán hoặc phiếu nhập</summary>
            <p class="my-2">Mở Bán hàng hoặc Mua hàng, lọc Chưa lập, chọn dòng, kiểm tra công nợ và thuế rồi lập nháp. Tránh nhập tay thêm lần nữa. Thu tiền và trả nhà cung cấp là các bước riêng. Dùng cùng tên hoặc mã đối tượng để khớp công nợ.</p>
        </details>
        <details class="mt-3"><summary>Ghi nhầm hoặc chưa thấy số tiền</summary>
            <p class="my-2">Chọn lại tháng và xem trạng thái trong Nhật ký. Nháp chưa vào sổ. Người duyệt có thể loại nháp sai. Phiếu đã ghi sổ cần lập chứng từ đảo, ghi rõ lý do và duyệt trước khi lập lại. Không khóa tháng khi đang thực hành.</p>
        </details>
        <details class="mt-3"><summary>Phân biệt in phiếu với xuất hóa đơn điện tử</summary>
            <p class="my-2">PDF là bản in kế toán nội bộ. Hóa đơn điện tử cần nhà cung cấp, cấu hình ký và xác nhận phát hành.
                @if(isset($tabs['einvoice']))<a href="{{ $url('einvoice') }}">Kiểm tra dữ liệu hóa đơn</a>@endif
            </p>
        </details>
    </div>
@elseif($tab==='company')
    <div class="sheet pad">
        <div class="line"><h2>{{ $book->entity }}</h2><span class="pill">{{ $book->regime }} · {{ $year }} · VND</span></div>
        @if(!empty($profile['demo']))<p class="notice">Dữ liệu thực hành. Thông tin giả lập, không dùng để giao dịch hoặc phát hành hóa đơn.</p>@endif
        @php($canEdit=auth()->user()->can('accountings.ledger.manage') && !$periods->contains(fn($p)=>$p->closed_at!==null))
        <form method="post" action="{{ route('accountings.ledger.company.save') }}">
            @csrf
            <input type="hidden" name="branch" value="{{ $branch }}"><input type="hidden" name="ym" value="{{ $ym }}">
            <div class="row g-3 my-2">
                @foreach(['tax_id'=>'Mã số thuế','industry'=>'Ngành nghề','address'=>'Địa chỉ trụ sở','phone'=>'Điện thoại','email'=>'Email','director'=>'Người đại diện','accountant'=>'Kế toán trưởng','bank'=>'Ngân hàng','bank_account'=>'Số tài khoản'] as $key=>$label)
                    <label class="col-md-6">{{ $label }}<input class="form-control mt-1" name="{{ $key }}" value="{{ old($key,$profile[$key]??'') }}" @required(in_array($key,['tax_id','address'])) @readonly(!$canEdit)></label>
                @endforeach
            </div>
            @if($canEdit)<button class="btn btn-primary mt-2">Lưu hồ sơ</button>@else<small>Chỉ quản lý sổ được sửa trước khi khóa tháng đầu tiên.</small>@endif
        </form>
    </div>
@else
    <div class="sheet pad">
        <div class="line"><h2>Kiểm tra trước khi xuất hóa đơn</h2><span class="badge bg-orange-lt">Chưa kết nối nhà cung cấp</span></div>
        <p class="my-2">Viettel S-Invoice và MISA meInvoice là hai lựa chọn tích hợp. Chưa gửi dữ liệu, ký số hoặc cấp số hóa đơn.</p>
        <a href="{{ $url('company') }}">Kiểm tra thông tin bên bán</a>
        <p class="mt-2 muted">Đối chiếu lại loại hóa đơn, thông tin người mua, thuế từng mặt hàng và giảm giá. Cảnh báo là gợi ý rà soát dữ liệu.</p>
    </div>
    <div class="sheet">
        <div class="scroll"><table class="vn-table">
            <thead><tr><th>Ngày</th><th>Phiếu bán</th><th>Người mua</th><th class="num">Dòng hàng</th><th class="num">Tổng tiền</th><th>Gợi ý kiểm tra</th></tr></thead>
            <tbody>
            @forelse($invoiceRows as $r)
                <tr><td>{{ substr($r->created_at,0,10) }}</td><td>{{ $r->code }}</td><td>{{ $r->company?:($r->name?:'Khách lẻ') }}</td>
                    <td class="num">{{ $r->items }}</td><td class="num">{{ $money($r->value) }}</td>
                    <td class="wrap">{{ implode(' · ',array_filter([!$r->items?'Thiếu dòng hàng':null,$r->company&&!$r->vat?'Kiểm tra MST':null,$r->company&&!$r->address?'Kiểm tra địa chỉ':null,$r->value<=0?'Kiểm tra giá trị':null])) ?: 'Đối chiếu thuế và bản gốc' }}</td></tr>
            @empty
                <tr><td colspan="6" class="empty">Chưa có phiếu bán thành công trong tháng.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        @include('modules/accounting::ledger.pages',['pager'=>$invoiceRows])
    </div>
@endif

@if($tab==='guide')
    <div class="sheet pad">
        <h2 class="mb-2">Bạn muốn làm gì?</h2>
        <p class="muted">Chọn một việc để bắt đầu. Mẫu thu và chi điền sẵn tài khoản gợi ý, bạn vẫn cần kiểm tra trước khi lưu.</p>
        @include('modules/vnaccounting::ledger.quick')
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
    <div class="sheet pad">
        <h2 class="mb-3">Hướng dẫn theo công việc</h2>
        @php
            $lessons = [
                ['Thiết lập sổ lần đầu', 'company', [
                    'Chọn đúng chi nhánh trên thanh trên cùng và chọn tháng cần làm. Mỗi năm có một sổ riêng.',
                    'Nếu chưa có sổ, nhờ quản lý mở năm, nhập tên đơn vị và chọn chế độ kế toán. Mở Hồ sơ đơn vị, kiểm tra địa chỉ, mã số thuế và người phụ trách.',
                    $book->regime==='TT152'?'Ghi riêng doanh thu, mua hàng và dòng tiền. Không ghi thu tiền lần hai vào doanh thu.':'Trong Cân đối, nhập số dư đầu năm trước khi khóa tháng đầu tiên. Tách từng khách hàng và nhà cung cấp. Tổng Nợ và Có phải bằng nhau. Nhờ người khác duyệt.',
                ]],
                ['Thu tiền mặt từ khách hàng', 'cash', [
                    'Chọn Thu nợ khách ở đầu trang. Điền số PT-001, ngày nhận tiền và nội dung “Thu công nợ tháng trước”.',
                    'Nhập 1500000 và đúng mã đối tượng trên chứng từ gốc. Nếu phiếu bán dùng KH #12 thì phiếu thu cũng phải dùng KH #12.',
                    $book->regime==='TT152'?'Đối chiếu tiền thực nhận với biên nhận.':'Kiểm tra Nợ 111 và Có 131 cho thu tiền mặt. Nếu nhận qua ngân hàng, đổi Nợ thành 112.',
                    'Lưu chờ duyệt. Sau khi được duyệt, kiểm tra Sổ tiền tăng 1.500.000 đồng và đối chiếu lại công nợ.',
                ]],
                ['Thanh toán nhà cung cấp', 'cash', [
                    'Chọn Trả nhà cung cấp, nhập số UNC-001 và ngày ngân hàng ghi nợ. Nhập đúng mã NCC của phiếu mua.',
                    'Nếu đang nợ 5.000.000 đồng và chuyển 2.000.000 đồng thì nhập 2000000. Không nhập lại toàn bộ giá trị phiếu mua.',
                    $book->regime==='TT152'?'Lưu khoản chi theo số thực trả.':'Mẫu gợi ý Nợ 331, Có 112. Nếu chi từ quỹ tiền mặt, đổi Có thành 111. Sau khi duyệt, đối chiếu số nợ còn lại 3.000.000 đồng.',
                ]],
                ['Ghi nhận bán hàng và mua hàng', 'sale', [
                    'Chọn Từ hóa đơn bán hoặc Từ phiếu nhập. Lọc Chưa lập và tìm theo mã. Nếu không thấy, kiểm tra tháng, chi nhánh, trạng thái và bộ lọc.',
                    $book->regime==='TT152'?'Đối chiếu doanh số hoặc giá mua theo chứng từ.':'Nếu tổng hóa đơn là 1.100.000 đồng và chứng từ ghi thuế GTGT 100.000 đồng, nhập 100000 vào cột GTGT. Không nhập tỷ lệ phần trăm.',
                    'Đánh dấu dòng cần lập và xác nhận đã kiểm tra. Chọn Lập nháp chờ duyệt. Chỉ các dòng đã chọn trên trang hiện tại được xử lý.',
                    'Mở Nhật ký để kiểm tra. Không tạo thêm phiếu mua hoặc bán thủ công cho cùng một nguồn. Kiểm tra khoản thanh toán và giá vốn riêng.',
                ]],
                ['Trả hàng và đối chiếu kho', 'inventory', [
                    'Đối chiếu phiếu gốc trước khi mở Khách trả hàng hoặc Trả hàng nhập. Chọn đúng phiếu trả, kiểm tra giá sau giảm giá và số lượng thực trả.',
                    'Nếu có quyền xem giá vốn, mở Giá vốn bán hàng hoặc Hoàn giá vốn tương ứng. Kiểm tra từng dòng bị cảnh báo trước khi lập.',
                    'Mở Nhập xuất tồn, lọc Cần kiểm tra. Cột Lệch so sánh tồn hiện tại với thẻ mới nhất. Dấu gạch ngang là thiếu dữ liệu, không phải tồn bằng 0.',
                ]],
                ['Duyệt, in phiếu và sửa sai', 'review', [
                    'Dùng tài khoản duyệt khác người lập. Mở Chờ duyệt, bấm số chứng từ, kiểm tra chi nhánh, ngày, đối tượng, số tiền và từng dòng trước khi Duyệt ghi sổ.',
                    'Nếu sai khi còn nháp, chọn Loại bản nháp rồi lập lại. Nếu đã ghi sổ, vào Nhật ký, mở phiếu, chọn Lập chứng từ đảo và ghi rõ lý do. Duyệt phiếu đảo trước khi lập lại.',
                    'Muốn in một phiếu, vào Nhật ký, bấm số phiếu đã ghi sổ và chọn In phiếu PDF. Muốn in sổ tháng, chọn tháng và bấm In cả kỳ. Cần quyền xuất.',
                ]],
                ['Kiểm tra trước khi khóa tháng', 'periods', [
                    'Duyệt hoặc loại các phiếu chờ xử lý. Vào Đối chiếu, xem cả bán hàng lẫn nhập hàng và xử lý nguồn bị thay đổi.',
                    'Kiểm tra tiền mặt, sao kê, công nợ, hàng trả lại, giá vốn và thuế. Với sổ doanh nghiệp, đối chiếu Cân đối và Kết quả kinh doanh trước khi kết chuyển.',
                    'Sau khi người khác duyệt kết chuyển, kiểm tra lại số liệu. Chỉ quản lý được phân quyền mới khóa tháng. Không thử khóa trên dữ liệu đang sử dụng.',
                ]],
                ['Thiết lập hóa đơn điện tử', 'einvoice', [
                    'Mở Cài đặt → Nhà cung cấp hóa đơn điện tử. Nếu không thấy, nhờ quản trị viên kiểm tra quyền chỉnh sửa cài đặt.',
                    'Chọn Viettel S-Invoice hoặc MISA meInvoice và môi trường thử nghiệm. Nhập mã số thuế bên bán, tài khoản API, mã mẫu và ký hiệu theo thông tin nhà cung cấp.',
                    'Lưu cấu hình, mở Hóa đơn điện tử để rà soát bên mua, số dòng hàng, giá trị và thuế. Trạng thái Chưa xác thực nghĩa là chưa thử kết nối API.',
                    'Chỉ gửi nháp Viettel trên dữ liệu thử. Kiểm tra bản nháp tại nhà cung cấp trước khi thực hiện quy trình phát hành riêng.',
                ]],
            ];
        @endphp
        @foreach($lessons as [$title,$target,$steps])
            <details class="border-top py-3">
                <summary>{{ $loop->iteration }}. {{ $title }}</summary>
                <ol class="mt-3 mb-2 ps-4">
                    @foreach($steps as $step)<li class="mb-2">{{ $step }}</li>@endforeach
                </ol>
                @if(isset($tabs[$target]))<a class="btn btn-sm" href="{{ $url($target) }}">Mở {{ $tabs[$target] }}</a>@endif
                @if($target==='einvoice')
                    @can('settings.edit')<a class="btn btn-sm" href="{{ route('vnaccounting.provider') }}">Cài đặt nhà cung cấp</a>@endcan
                @endif
            </details>
        @endforeach
    </div>
@elseif($tab==='company')
    <div class="sheet pad">
        <div class="line"><h2>{{ $book->entity }}</h2><span class="pill">{{ $book->regime }} · {{ $year }} · VND</span></div>

        @php($canEdit=auth()->user()->can('vnaccounting.ledger.manage') && !$periods->contains(fn($p)=>$p->closed_at!==null))
        <form method="post" action="{{ route('vnaccounting.ledger.company.save') }}">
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
        <div class="line"><h2>Kiểm tra trước khi xuất hóa đơn</h2><span class="badge bg-orange-lt">{{ $providerName ? 'Chưa xác thực' : 'Chưa cấu hình' }}</span></div>
        <p class="my-2">{{ $providerName ? $providerName.' · '.($providerEnvironment==='sandbox'?'Thử nghiệm':'Chính thức').'.' : 'Chọn Viettel S-Invoice hoặc MISA meInvoice trong Cài đặt.' }} {{ $draftEnabled?'Gửi nháp Viettel với một mức thuế cho toàn phiếu. Chỉ dùng dữ liệu thử.':'Chưa bật gửi nháp.' }} Không ký hoặc cấp số hóa đơn.</p>
        @can('settings.edit')
            <a class="btn me-2" href="{{ route('vnaccounting.provider') }}">Cài đặt nhà cung cấp</a>
        @endcan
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
                    <td class="wrap">{{ implode(' · ',array_filter([!$r->items?'Thiếu dòng hàng':null,$r->company&&!$r->vat?'Kiểm tra MST':null,$r->company&&!$r->address?'Kiểm tra địa chỉ':null,$r->value<=0?'Kiểm tra giá trị':null])) ?: 'Đối chiếu thuế và bản gốc' }}
                    @if($draftEnabled)
                        @if(isset($attempts[$r->id]))
                            <b>{{ $attempts[$r->id]==='sent'?'Đã gửi nháp':'Cần đối chiếu trạng thái với Viettel' }}</b>
                        @else
                            @can('vnaccounting.ledger.manage')
                                <form class="tools mt-2" method="post" action="{{ route('vnaccounting.ledger.invoice-draft') }}">
                                    @csrf
                                    <input type="hidden" name="branch" value="{{ $branch }}"><input type="hidden" name="payment" value="{{ $r->id }}">
                                    <select class="form-select w-auto" name="vat" required><option value="">GTGT</option>@foreach([0,5,8,10] as $rate)<option value="{{ $rate }}">{{ $rate }}%</option>@endforeach</select>
                                    <label><input required type="checkbox" name="confirm"> Dữ liệu thử, giá gồm thuế</label>
                                    <button class="vbtn">Gửi nháp thử</button>
                                </form>
                            @endcan
                        @endif
                    @endif
                    </td></tr>
            @empty
                <tr><td colspan="6" class="empty">Chưa có phiếu bán thành công trong tháng.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        @include('modules/vnaccounting::ledger.pages',['pager'=>$invoiceRows])
    </div>
@endif

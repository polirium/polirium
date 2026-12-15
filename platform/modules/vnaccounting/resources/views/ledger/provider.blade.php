<x-ui.layouts::app>
<div class="row g-3">
    <div class="col-xl-8">
        @if(session('provider_ok'))<div class="alert alert-success">{{ session('provider_ok') }}</div>@endif
        @foreach($errors->all() as $message)<div class="alert alert-danger">{{ $message }}</div>@endforeach
        <form class="card" action="{{ route('vnaccounting.provider.save') }}" method="post" autocomplete="off">
            @csrf
            <input type="hidden" name="branch" value="{{ $branch }}">
            <div class="card-header">
                <h2 class="card-title">Kết nối hóa đơn điện tử</h2>
                <span class="badge bg-orange-lt ms-auto">{{ $settings?'Chưa xác thực':'Chưa cấu hình' }}</span>
            </div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="invoice-provider">Nhà cung cấp</label>
                        <select class="form-select" name="provider" id="invoice-provider" required>
                            @foreach($providers as $code=>$name)
                                <option value="{{ $code }}" @selected(old('provider',$settings?->provider)===$code)>{{ $name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="invoice-env">Môi trường</label>
                        <select class="form-select" name="environment" id="invoice-env">
                            <option value="sandbox">Thử nghiệm</option>
                            <option value="live" @selected(old('environment',$settings?->environment)==='live')>Chính thức</option>
                        </select>
                    </div>
                    @foreach(['tax_id'=>['Mã số thuế bên bán',30],'account'=>['Tài khoản API / Client ID',150],'template'=>['Mã mẫu hóa đơn',60],'series'=>['Ký hiệu hóa đơn',30]] as $key=>[$label,$length])
                        <div class="col-md-6">
                            <label class="form-label" for="invoice-{{ $key }}">{{ $label }}</label>
                            <input class="form-control" id="invoice-{{ $key }}" name="{{ $key }}" value="{{ old($key,$settings?->$key) }}" required maxlength="{{ $length }}">
                        </div>
                    @endforeach
                    <div class="col-12">
                        <label class="form-label" for="invoice-secret">Mật khẩu API / Client secret</label>
                        <input class="form-control" type="password" autocomplete="new-password" id="invoice-secret" name="credential" maxlength="4096" placeholder="{{ $hasSecret?'Đã lưu khóa mã hóa. Để trống nếu giữ nguyên.':'Có thể bổ sung sau' }}">
                        @if($hasSecret)
                            <label class="form-check mt-2"><input type="checkbox" name="clear" class="form-check-input"> Xóa khóa đã lưu</label>
                        @endif
                        <div class="form-hint">Khi thay nhà cung cấp, môi trường, mã số thuế hoặc tài khoản, hãy nhập khóa mới. Khóa cũ sẽ bị xóa.</div>
                    </div>
                </div>
            </div>
            <div class="card-footer d-flex align-items-center flex-wrap gap-2">
                <small class="text-secondary">Chi nhánh #{{ $branch }} @if($settings) · Cập nhật {{ $settings->updated_at }} @endif</small>
                <button class="btn btn-primary ms-auto">Lưu cấu hình</button>
            </div>
        </form>
    </div>
    <div class="col-xl-4">
        <div class="card card-body">
            <h3 class="card-title">Trước khi kết nối</h3>
            <ol class="ps-3">
                <li class="mb-2">Chọn đúng chi nhánh. Mỗi chi nhánh lưu một cấu hình.</li>
                <li class="mb-2">Chọn môi trường thử nghiệm. Dùng thông tin thử do nhà cung cấp cấp, không nhập bí mật thật trên máy chủ dùng thử.</li>
                <li>Đối chiếu mã mẫu và ký hiệu với tài khoản đã đăng ký. Lưu và kiểm tra lại thông tin.</li>
            </ol>
            <p class="text-secondary">Viettel S-Invoice hỗ trợ gửi nháp với tài khoản thử nghiệm khi quản trị viên đã cấu hình máy chủ thử. Chế độ chính thức và MISA chỉ lưu thiết lập. Không ký hay cấp số hóa đơn.</p>
            @can('vnaccounting.ledger.view')<a href="{{ route('vnaccounting.ledger',['tab'=>'guide']) }}">Xem hướng dẫn lập phiếu</a>@endcan
        </div>
    </div>
</div>
</x-ui.layouts::app>

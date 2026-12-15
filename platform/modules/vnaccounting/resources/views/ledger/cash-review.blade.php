@php
    $review=\Polirium\Modules\VnAccounting\Services\CashReview::current($period->id)->firstWhere('account',$account);
    $stale=$review && $review->fingerprint!==\Polirium\Modules\VnAccounting\Services\CashReview::fingerprint(compact('opening','running','movements'));
    $bank=str_starts_with($account,'112');
@endphp
<div class="pad">
    <div class="line">
        <h3>{{ $bank?'Đối chiếu sao kê':'Kiểm kê tiền mặt' }} · TK {{ $account }}</h3>
        <span class="pill">{{ !$review?'Chưa đối chiếu':($stale?'Sổ đã thay đổi':($review->approved_at?'Đã xác nhận':'Chờ xác nhận')) }}</span>
    </div>
    @if($review)
        <p>Hồ sơ {{ $review->reference }} · {{ $money($review->balance) }} ₫ · Người lập #{{ $review->created_by }} · {{ $review->created_at }}
        @if($review->approved_at) · Người duyệt #{{ $review->approved_by }} · {{ $review->approved_at }} @endif</p>
    @endif
    @unless($period->closed_at)
        @if($review && !$stale && !$review->approved_at && $review->created_by!=auth()->id())
            @can('vnaccounting.ledger.post')
                <form action="{{ $store }}" method="post" class="tools">
                    @csrf
                    <input type="hidden" name="branch" value="{{ $branch }}"><input type="hidden" name="ym" value="{{ $ym }}">
                    <input type="hidden" name="review" value="{{ $review->id }}"><input type="hidden" name="account" value="{{ $account }}">
                    <label><input type="checkbox" name="confirm" required> Đã kiểm tra bản gốc và số dư</label>
                    <button class="vbtn primary" name="action" value="accept_cash">Xác nhận đối chiếu</button>
                </form>
            @endcan
        @endif
        @can('vnaccounting.ledger.create')
            <details class="mt-2" @if(!$review || $stale) open @endif>
                <summary>{{ $review?'Lập bản đối chiếu mới':'Lập đối chiếu' }}</summary>
                @if($bank)<p class="muted">CSV UTF-8 có tiêu đề <code>date,reference,amount</code>. Mỗi dòng gồm ngày YYYY-MM-DD, mã chứng từ trên sổ và số tiền nguyên. Ghi dấu âm cho khoản chi.</p>@endif
                <form class="tools mt-2" action="{{ $store }}" method="post" enctype="multipart/form-data">
                    @csrf
                    <input type="hidden" name="branch" value="{{ $branch }}"><input type="hidden" name="ym" value="{{ $ym }}">
                    <input type="hidden" name="account" value="{{ $account }}">
                    <label>Mã hồ sơ<input class="form-control" name="reference" maxlength="100" required></label>
                    <label>Số dư thực tế cuối kỳ<input class="form-control" name="balance" inputmode="numeric" pattern="[0-9]+" required></label>
                    @if($bank)<label>Sao kê CSV<input class="form-control" type="file" name="statement" accept=".csv" required></label>@endif
                    <label><input name="confirm" type="checkbox" required> Đủ dữ liệu cả kỳ</label>
                    <button class="vbtn primary" name="action" value="reconcile">Kiểm tra và trình duyệt</button>
                </form>
            </details>
        @endcan
    @endunless
</div>

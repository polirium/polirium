<div class="tools my-3">
    @can('vnaccounting.ledger.create')
        @unless($period->closed_at)
            @foreach([['receipt','Thu nợ khách','111','131'],['expense','Trả nhà cung cấp','331','112'],['expense','Chi văn phòng phẩm',$book->regime==='TT133'?'6422':'642','111']] as [$kind,$label,$dr,$cr])
                <button type="button" class="btn" data-open="new" data-kind="{{ $kind }}" data-label="{{ $label }}" data-dr="{{ $dr }}" data-cr="{{ $cr }}">{{ $label }}</button>
            @endforeach
        @endunless
    @endcan
    <a class="btn" href="{{ $url('sale',['filter'=>'new']) }}">Từ hóa đơn bán</a>
    <a class="btn" href="{{ $url('purchase',['filter'=>'new']) }}">Từ phiếu nhập</a>
</div>

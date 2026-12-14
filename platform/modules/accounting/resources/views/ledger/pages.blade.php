<div class="line pagers"><small>{{ $pager->firstItem()??0 }}–{{ $pager->lastItem()??0 }} trong {{ $pager->total() }} dòng</small>
    <div class="tools no-print">
        @if($pager->previousPageUrl())<a class="vbtn" href="{{ $pager->previousPageUrl() }}">‹ Trước</a>@endif
        <span>{{ $pager->currentPage() }} / {{ $pager->lastPage() }}</span>
        @if($pager->nextPageUrl())<a class="vbtn" href="{{ $pager->nextPageUrl() }}">Sau ›</a>@endif
    </div>
</div>

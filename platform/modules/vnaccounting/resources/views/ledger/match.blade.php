<div class="sheet">
    <div class="bar"><h2>Đối chiếu chứng từ nguồn</h2>
        <div class="tools">@foreach(['sale'=>'Bán hàng','purchase'=>'Nhập hàng'] as $value=>$label)
            <a class="vbtn {{ $source===$value?'primary':'' }}" href="{{ $url('match',['source'=>$value]) }}">{{ $label }} ({{ $counts[$value]??'—' }})</a>
        @endforeach</div>
    </div>
    <p class="muted px-3 pb-3">Theo ngày tạo, chỉ tính phiếu hoàn thành có giá trị dương. Bản chờ duyệt chưa được tính vào sổ.</p>
    @if($differences)
        <div class="scroll"><table class="vn-table">
            <thead><tr><th>Ngày</th><th>Mã nguồn</th><th class="num">Giá trị nguồn</th><th class="num">Đã ghi</th><th>Trạng thái</th><th></th></tr></thead>
            <tbody>@forelse($differences as $item)
                <tr><td>{{ substr($item->sold,0,10) }}</td><td>{{ $item->code }}</td>
                    <td class="num">{{ $item->value===null?'—':$money($item->value) }}</td>
                    <td class="num">{{ $item->recorded===null?'—':$money($item->recorded) }}</td>
                    <td><span class="pill negative">{{ isset($waiting[$item->id])?'Chờ duyệt':($item->recorded===null?'Chưa ghi':'Nguồn thay đổi') }}</span></td>
                    <td>
                        @if($item->recorded!==null || isset($waiting[$item->id]))
                            <a href="{{ $url('journal',['q'=>$item->code]) }}">Tra nhật ký</a>
                        @elseif(!$period->closed_at)
                            @can('vnaccounting.ledger.create')
                                <button class="vbtn" data-open="{{ $source }}" data-id="{{ $item->id }}" data-code="{{ $item->code }}" data-date="{{ substr($item->sold,0,10) }}" data-amount="{{ $item->value }}">Lập từ phiếu</button>
                            @endcan
                        @endif
                    </td>
                </tr>
            @empty<tr><td class="empty" colspan="6">Không có chênh lệch trong phạm vi đối chiếu.</td></tr>@endforelse</tbody>
        </table></div>
        @include('modules/vnaccounting::ledger.pages',['pager'=>$differences])
    @else
        <div class="empty">Chưa kết nối dữ liệu nguồn.</div>
    @endif
</div>

<dialog id="vn-editor" aria-labelledby="vn-heading">
    <form method="post" action="{{ $store }}" id="vn-form">
        @csrf
        <input type="hidden" name="branch" value="{{ $branch }}">
        <input type="hidden" name="ym" value="{{ $ym }}">
        <input type="hidden" name="action" value="draft">
        <input type="hidden" name="entry">
        <input type="hidden" name="return_tab" value="{{ $tab }}">
        <div class="bar">
            <h2 id="vn-heading">Lập chứng từ</h2>
            <button class="vbtn" type="button" onclick="this.closest('dialog').close()">Đóng</button>
        </div>
        <div class="pad">
            <div class="fields">
                <label>Số chứng từ<input name="reference" maxlength="64" placeholder="Ví dụ PT-001" required></label>
                <label>Ngày ghi sổ<input type="date" name="date" required min="{{ $ym }}-01" max="{{ date('Y-m-t',strtotime($ym.'-01')) }}" value="{{ now()->format('Y-m')===$ym ? now()->toDateString():$ym.'-01' }}"></label>
                <label class="wide">Diễn giải hoặc lý do điều chỉnh<input name="description" maxlength="255" required></label>
            </div>
            <fieldset id="vn-normal" style="border:none;margin:14px 0;padding:0;min-width:0">
                <div class="fields">
                    <label>Nghiệp vụ<select name="kind">
                        @foreach(\Polirium\Modules\VnAccounting\Services\VietnamLedger::MANUAL as $k=>$label)<option value="{{ $k }}" @selected($k==='receipt')>{{ $label }}</option>@endforeach
                    </select></label>
                    <label>Tổng tiền (VND)<input type="text" inputmode="numeric" name="amount" pattern="[1-9][0-9]{0,17}" required placeholder="0"></label>
                    <label class="wide">Đối tượng<input name="partner" maxlength="180" placeholder="Tên khách hàng hoặc nhà cung cấp"></label>
                    <label class="wide" data-source="sale">ID hóa đơn bán<input name="sale_id" type="number" min="1"></label>
                    <label class="wide" data-source="purchase">ID phiếu nhập (nếu có)<input name="purchase_id" type="number" min="1"></label>
                </div>
                @if($book->regime!=='TT152')
                    <datalist id="vn-accounts">
                        @foreach($accounts as $code=>$title)<option value="{{ $code }}">{{ $title }}</option>@endforeach
                    </datalist>
                    <div class="line mt-4"><h2>Định khoản</h2><button class="vbtn" type="button" id="vn-add">+ Thêm dòng</button></div>
                    <div class="leg muted"><span>TK Nợ</span><span>TK Có</span><span>Số tiền</span></div>
                    <template id="vn-line">
                        <div class="leg">
                            <input aria-label="Tài khoản Nợ" list="vn-accounts" data-field="debit" required pattern="[1-9][0-9]{2,15}">
                            <input aria-label="Tài khoản Có" list="vn-accounts" data-field="credit" required pattern="[1-9][0-9]{2,15}">
                            <input aria-label="Số tiền dòng" inputmode="numeric" data-field="amount" required pattern="[1-9][0-9]{0,17}">
                            <button type="button" class="vbtn" aria-label="Xóa dòng">×</button>
                        </div>
                    </template>
                    <div id="vn-lines"></div>
                    <div class="line mt-2"><small>Chênh lệch</small><b id="vn-delta" aria-live="polite"></b></div>
                    <p class="muted mt-2">Danh mục gợi ý. Kiểm tra mã tài khoản theo hệ thống của đơn vị trước khi duyệt.</p>
                @endif
            </fieldset>
            <div class="notice" id="vn-message"></div>
            <button type="submit" class="vbtn primary w-100">Lưu chờ duyệt</button>
        </div>
    </form>
</dialog>
<script>
(() => {
    const dialog = document.getElementById('vn-editor');
    const form = dialog.querySelector('form');
    const f = form.elements;
    const rows = dialog.querySelector('#vn-lines');
    const normal = dialog.querySelector('#vn-normal');
    const message = dialog.querySelector('#vn-message');
    const amountOf = value => /^\d{1,18}$/.test(value) ? BigInt(value) : 0n;
    const update = () => {
        normal.querySelectorAll('[data-source]').forEach(label => {
            const visible = label.dataset.source === f.kind.value;
            label.hidden = !visible;
            label.querySelector('input').disabled = !visible;
        });
        f.sale_id.required = f.kind.value === 'sale';
        if (!rows || normal.disabled) return;
        const fields = rows.querySelectorAll('[data-field=amount]');
        if (fields.length === 1) fields[0].value = f.amount.value;
        const delta = [...fields].reduce((n,field)=>n-amountOf(field.value), amountOf(f.amount.value));
        const output = dialog.querySelector('#vn-delta');
        output.textContent = delta.toLocaleString('vi-VN') + ' ₫';
        output.className = delta ? 'negative' : 'positive';
        fields.forEach(field => field.readOnly = fields.length === 1);
        rows.querySelectorAll('button').forEach(btn => btn.disabled = fields.length === 1);
        dialog.querySelector('#vn-add').disabled = fields.length >= 40;
        f.amount.setCustomValidity(delta ? 'Tổng định khoản chưa khớp.' : '');
    };
    let serial = 0;
    function add(values = {}) {
        const row = dialog.querySelector('#vn-line').content.firstElementChild.cloneNode(true);
        row.querySelectorAll('input').forEach(input => {
            const key = input.dataset.field;
            input.name = 'lines['+serial+']['+key+']';
            input.value = values[key] || '';
        });
        row.querySelector('button').onclick = () => {row.remove(); update()};
        serial++;
        rows.append(row);
    }
    if (rows) dialog.querySelector('#vn-add').onclick = () => {add(); update()};
    form.addEventListener('input',update);
    function open(options, old = {}) {
        form.reset();
        f.amount.setCustomValidity('');
        message.classList.remove('negative');
        if (options.kind) {
            f.kind.value = options.kind;
            f.description.value = options.label;
        }
        const reverse = options.open === 'reverse';
        f.namedItem('action').value = reverse ? 'reverse' : 'draft';
        f.entry.value = old.entry || (reverse ? options.id : '');
        normal.hidden = normal.disabled = reverse;
        dialog.querySelector('#vn-heading').textContent = reverse ? 'Đảo chứng từ '+(options.code || '#'+old.entry) : 'Lập chứng từ';
        message.textContent = reverse ? 'Đảo toàn bộ bút toán gốc sau khi được duyệt.' : 'Chứng từ cần người khác duyệt trước khi ghi sổ.';
        if (options.open === 'sale' || options.open === 'purchase') {
            f.kind.value = options.open;
            f[options.open+'_id'].value = options.id;
            f.date.value = options.date;
            f.amount.value = options.amount;
            f.description.value = f.kind.selectedOptions[0].textContent+' · '+options.code;
        }
        for (const name of ['reference','date','description','kind','amount','partner','sale_id','purchase_id']) {
            if (old[name] != null) f[name].value = old[name];
        }
        if (rows) {
            rows.replaceChildren();
            if (old.lines) Object.values(old.lines).forEach(add); else add({debit:options.dr,credit:options.cr});
        }
        update();
        if (options.kind) {
            dialog.querySelector('#vn-heading').textContent = options.label;
            message.textContent = 'Nhập số phiếu, ngày, số tiền và đối tượng. Kiểm tra lại mẫu trước khi lưu chờ người khác duyệt.';
        }
        dialog.showModal();
    }
    document.querySelectorAll('.vnl [data-open]').forEach(button => button.onclick = () => {
        button.closest('dialog')?.close();
        open(button.dataset);
    });
    @if($errors->any() && in_array(old('action'),['draft','reverse']))
        open({open:@js(old('action'))}, @js(session()->getOldInput()));
        message.textContent = @js($errors->first());
        message.classList.add('negative');
    @endif
})();
</script>

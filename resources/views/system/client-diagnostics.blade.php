<script>
(function () {
    var endpoint = @json(route('client.diagnostic'));
    var trace = @json(session('client.diagnostic_trace'));
    var build = @json(\Polirium\Core\UI\Support\AssetVersion::clientVersion());
    var count = 0, timer = null, status = 0, composing = false, connected = false;
    function badge() {
        if (!document.body) return;
        var el = document.getElementById('pos-support-code');
        if (!el) {
            el = document.createElement('div'); el.id = 'pos-support-code';
            el.style.cssText = 'position:fixed;bottom:4px;right:8px;z-index:1080;font:12px sans-serif;background:#fff;padding:4px 8px;border:1px solid #ddd;border-radius:4px';
            document.body.appendChild(el);
        }
        el.textContent = 'Mã hỗ trợ: ' + trace + (connected ? ' · Đã kết nối' : ' · Đang kết nối');
    }
    function send(data) {
        if (count >= 12) return;
        count++; data.build = build;
        try {
            var xhr = new XMLHttpRequest(); xhr.open('POST', endpoint, true);
            xhr.setRequestHeader('Content-Type', 'application/json');
            xhr.setRequestHeader('Accept', 'application/json');
            xhr.setRequestHeader('X-CSRF-TOKEN', document.querySelector('meta[name="csrf-token"]').content);
            xhr.onload = function () { if (xhr.status === 204) { connected = true; badge(); } };
            xhr.send(JSON.stringify(data));
        } catch (_) {}
    }
    function errorCode(message) {
        if (/Snapshot missing/i.test(message)) return 'snapshot-missing';
        if (/SyntaxError|Unexpected token|Invalid regular expression/i.test(message)) return 'syntax-error';
        if (/ReferenceError|not defined/i.test(message)) return 'reference-error';
        if (/Alpine|Expression Error/i.test(message)) return 'alpine-error';
        return 'js-error';
    }
    window.addEventListener('error', function (e) {
        send({ event: 'js-error', code: errorCode(String(e.message || '')), file: String(e.filename || '').split('?')[0].split('/').pop().replace(/[^a-zA-Z0-9_.-]/g, '').slice(0, 80), line: Math.min(e.lineno || 0, 1000000) });
    });
    window.addEventListener('unhandledrejection', function (e) {
        send({ event: 'js-error', code: errorCode(String(e.reason && e.reason.message || e.reason || '')) });
    });
    if (window.fetch) {
        var originalFetch = window.fetch;
        window.fetch = function (input) {
            var promise = originalFetch.apply(this, arguments);
            var url = typeof input === 'string' ? input : input && input.url || '';
            if (!/\/livewire[^/]*\/update(?:[?]|$)/.test(url)) return promise;
            return promise.then(function (response) {
                status = response.status;
                if (status >= 400) send({ event: 'request-error', code: 'network-error', status: status });
                return response;
            }, function (error) {
                status = 0; send({ event: 'request-error', code: 'network-error', status: 0 }); throw error;
            });
        };
    }
    function isCustomerInput(el) {
        return el && el.getAttribute && el.getAttribute('wire:model.live.debounce.300ms') === 'search.customer';
    }
    function snapshot(event) {
        var all = document.getElementsByTagName('input'), input = null, inputCount = 0;
        for (var i = 0; i < all.length; i++) {
            if (isCustomerInput(all[i]) && all[i].getBoundingClientRect().height > 0) { inputCount++; input = all[i]; }
        }
        var data = { event: event, livewire: !!window.Livewire, alpine: !!window.Alpine, input_count: inputCount, status: status, composing: composing, translated: /translated-ltr|translated-rtl/.test(document.documentElement.className) };
        if (input) {
            data.length = Math.min(input.value.length, 1000); data.focused = document.activeElement === input;
            var root = input;
            while (root && !root.hasAttribute('wire:id')) root = root.parentElement;
            data.bound = !!(root && root.__livewire);
            try {
                var wire = root && window.Livewire && window.Livewire.find(root.getAttribute('wire:id'));
                if (wire && wire.$get) data.model_length = Math.min(String(wire.$get('search.customer') || '').length, 1000);
            } catch (_) {}
            var menu = input.parentElement.parentElement.querySelector('.list-group');
            data.menu = menu ? (getComputedStyle(menu).display === 'none' ? 'hidden' : 'visible') : 'missing';
            data.results = menu ? Math.min(menu.querySelectorAll('button').length, 1000) : 0;
            if (menu) {
                var rect = menu.getBoundingClientRect(), item = menu.querySelector('button');
                data.width = Math.min(Math.round(rect.width), 10000); data.height = Math.min(Math.round(rect.height), 10000);
                data.viewport_width = Math.min(window.innerWidth, 10000); data.viewport_height = Math.min(window.innerHeight, 10000);
                data.visibility_hidden = getComputedStyle(menu).visibility !== 'visible';
                var left = Math.max(rect.left, 0), top = Math.max(rect.top, 0), right = Math.min(rect.right, window.innerWidth), bottom = Math.min(rect.bottom, window.innerHeight);
                var ancestor = menu.parentElement;
                while (ancestor) {
                    var style = getComputedStyle(ancestor), box = ancestor.getBoundingClientRect();
                    if (/auto|scroll|hidden|clip/.test(style.overflowX)) { left = Math.max(left, box.left); right = Math.min(right, box.right); }
                    if (/auto|scroll|hidden|clip/.test(style.overflowY)) { top = Math.max(top, box.top); bottom = Math.min(bottom, box.bottom); }
                    ancestor = ancestor.parentElement;
                }
                data.clipped = right <= left || bottom <= top;
                var hit = null;
                if (item) {
                    var itemRect = item.getBoundingClientRect();
                    hit = document.elementFromPoint(itemRect.left + Math.min(10, itemRect.width / 2), itemRect.top + Math.min(10, itemRect.height / 2));
                }
                data.hit = !!item && item.contains(hit);
            }
        }
        send(data);
    }
    document.addEventListener('input', function (e) {
        if (!isCustomerInput(e.target)) return;
        clearTimeout(timer); timer = setTimeout(function () { snapshot('search'); }, 1800);
    }, true);
    document.addEventListener('compositionstart', function (e) { if (isCustomerInput(e.target)) composing = true; }, true);
    document.addEventListener('compositionend', function (e) { if (isCustomerInput(e.target)) composing = false; }, true);
    send({ event: 'boot', livewire: !!window.Livewire, alpine: !!window.Alpine, fetch: !!window.fetch, promise: !!window.Promise });
    document.addEventListener('DOMContentLoaded', function () { badge(); setTimeout(function () { snapshot('ready'); }, 1500); });
})();
</script>

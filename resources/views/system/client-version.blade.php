<div id="client-update-notice" role="status" hidden
     style="position:fixed;bottom:16px;left:16px;right:16px;z-index:1090;padding:14px;background:#fff3cd;color:#664d03;border:1px solid #ffe69c;border-radius:8px;box-shadow:0 4px 16px #0002">
    Có phiên bản mới. Hoàn tất thao tác đang nhập rồi
    <a href="{{ route('client.refresh') }}" style="font-weight:600;color:inherit">bấm tải lại trang</a>.
</div>
<script>
(() => {
    const initialVersion = @json(\Polirium\Core\UI\Support\AssetVersion::clientVersion());
    const endpoint = @json(route('client.version'));
    let checking = false;
    async function checkVersion() {
        if (checking || document.visibilityState !== 'visible') return;
        checking = true;
        try {
            const response = await fetch(endpoint, { cache: 'no-store', credentials: 'same-origin', headers: { Accept: 'application/json' } });
            if (!response.ok) return;
            const data = await response.json();
            if (data.version && data.version !== initialVersion) {
                document.getElementById('client-update-notice').hidden = false;
            }
        } catch (_) {
            // A temporary network failure must not interrupt a sale.
        } finally {
            checking = false;
        }
    }
    setInterval(checkVersion, 60000);
    document.addEventListener('visibilitychange', checkVersion);
    window.addEventListener('pageshow', checkVersion);
})();
</script>

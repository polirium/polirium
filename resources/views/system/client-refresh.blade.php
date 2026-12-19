<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta http-equiv="refresh" content="2;url={{ $target }}">
    <title>Đang tải phiên bản mới</title>
</head>
<body>
    <p>Đang tải phiên bản mới của trang bán hàng…</p>
    <p><a href="{{ $target }}">Mở trang bán hàng</a></p>
    <script>setTimeout(function () { window.location.replace(@json($target)); }, 250);</script>
</body>
</html>

<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Connecting to Meta...</title>
    <style>
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 100vh;
            margin: 0;
            background: #f4f6fa;
            color: #1e293b;
        }
        .box {
            background: #fff;
            padding: 2rem;
            border-radius: 10px;
            box-shadow: 0 4px 16px rgba(0,0,0,.08);
            text-align: center;
            max-width: 360px;
        }
    </style>
</head>
<body>
<div class="box">
    <h3 style="margin-top:0;">{{ !empty($payload['success']) ? 'Meta Connected!' : 'Connection Notice' }}</h3>
    <p style="font-size:0.9rem; color:#64748b;">
        {{ !empty($payload['success']) ? 'Assets fetched automatically. Returning to Rainbow Properties CRM...' : ($payload['error'] ?? 'Could not connect.') }}
    </p>
</div>
<script>
    (function () {
        const payload = @json($payload);
        if (window.opener && !window.opener.closed) {
            window.opener.postMessage(payload, window.location.origin);
            setTimeout(() => window.close(), 350);
        } else {
            window.location.href = @json(route('settings.meta'));
        }
    })();
</script>
</body>
</html>

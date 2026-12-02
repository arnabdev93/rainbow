<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="{{ asset('images/rainbow-logo.png') }}">
    <title>Rainbow Properties CRM — Agent Mobile App API (Swagger)</title>
    <link rel="stylesheet" href="https://unpkg.com/swagger-ui-dist@5/swagger-ui.css">
    <style>
        html, body {
            margin: 0;
            padding: 0;
            background: #FAF8F4;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
        }
        .api-topbar {
            background: linear-gradient(90deg, #161411 0%, #211C15 100%);
            color: #FAF8F4;
            padding: 14px 24px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 12px;
            border-bottom: 3px solid #B78E2D;
        }
        .api-topbar-title {
            display: flex;
            align-items: center;
            gap: 14px;
            font-size: 15px;
            font-weight: 600;
        }
        .api-topbar-logo {
            height: 34px;
            width: auto;
            object-fit: contain;
        }
        .api-badge {
            background: #B78E2D;
            color: #fff;
            font-size: 11px;
            padding: 3px 9px;
            border-radius: 999px;
            font-weight: 600;
            letter-spacing: 0.03em;
        }
        .api-topbar-actions {
            display: flex;
            align-items: center;
            gap: 12px;
            font-size: 13px;
        }
        .api-topbar-actions a {
            color: #E8C76A;
            text-decoration: none;
            padding: 6px 12px;
            border: 1px solid rgba(183, 142, 45, 0.45);
            border-radius: 6px;
        }
        .api-topbar-actions a:hover {
            background: rgba(183, 142, 45, 0.18);
            color: #fff;
        }
        .swagger-ui .btn.authorize {
            color: #9A7420;
            border-color: #B78E2D;
        }
        .swagger-ui .btn.authorize svg {
            fill: #B78E2D;
        }
        .swagger-ui .topbar {
            display: none;
        }
        #swagger-ui {
            max-width: 1280px;
            margin: 0 auto;
            padding-bottom: 48px;
        }
    </style>
</head>
<body>
    <div class="api-topbar">
        <div class="api-topbar-title">
            <img src="{{ asset('images/rainbow-logo.png') }}" alt="Rainbow Properties" class="api-topbar-logo">
            <span style="color:#D6CFC2;">Agent Mobile App API</span>
            <span class="api-badge">OpenAPI 3.0.3 · Sanctum</span>
        </div>
        <div class="api-topbar-actions">
            <span style="color:#94a3b8;">Seeded Agent: <code style="color:#e2e8f0;">khalid.agent@tpdcrm.com</code> / <code style="color:#e2e8f0;">Agent@123</code></span>
            <a href="{{ $specUrl }}" target="_blank" rel="noopener">Download OpenAPI JSON</a>
            <a href="{{ url('/') }}">Back to Web CRM</a>
        </div>
    </div>

    <div id="swagger-ui"></div>

    <script src="https://unpkg.com/swagger-ui-dist@5/swagger-ui-bundle.js"></script>
    <script src="https://unpkg.com/swagger-ui-dist@5/swagger-ui-standalone-preset.js"></script>
    <script>
        window.onload = function () {
            window.ui = SwaggerUIBundle({
                url: @json($specUrl),
                dom_id: '#swagger-ui',
                deepLinking: true,
                persistAuthorization: true,
                displayRequestDuration: true,
                docExpansion: 'list',
                filter: true,
                tryItOutEnabled: true,
                presets: [
                    SwaggerUIBundle.presets.apis,
                    SwaggerUIStandalonePreset
                ],
                layout: 'BaseLayout'
            });
        };
    </script>
</body>
</html>

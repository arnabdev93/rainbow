<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"/>
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover"/>
    <link rel="icon" type="image/png" href="{{ asset('images/rainbow-logo.png') }}">
    <title>Sign In — Rainbow Properties CRM</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@tabler/core@1.0.0-beta21/dist/css/tabler.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@tabler/icons-webfont@3.19.0/dist/tabler-icons.min.css">
    <style>
        :root {
            --rp-gold: #B78E2D;
            --rp-gold-dark: #9A7420;
            --tblr-primary: #B78E2D;
            --tblr-primary-rgb: 183, 142, 45;
            --tblr-link-color: #9A7420;
        }
        body {
            background: radial-gradient(circle at top, #FFFDF8 0%, #F5EFE2 100%) !important;
        }
        .login-card {
            border-top: 4px solid var(--rp-gold);
        }
        .btn-primary {
            --tblr-btn-bg: var(--rp-gold);
            --tblr-btn-border-color: var(--rp-gold);
            --tblr-btn-hover-bg: var(--rp-gold-dark);
            --tblr-btn-hover-border-color: var(--rp-gold-dark);
            --tblr-btn-active-bg: #846218;
            --tblr-btn-active-border-color: #846218;
            --tblr-btn-color: #ffffff;
        }
        .form-control:focus {
            border-color: var(--rp-gold);
            box-shadow: 0 0 0 0.25rem rgba(183, 142, 45, 0.20);
        }
        .form-check-input:checked {
            background-color: var(--rp-gold);
            border-color: var(--rp-gold);
        }
    </style>
</head>
<body class="d-flex flex-column">
<div class="page page-center">
    <div class="container container-tight py-4">
        <div class="text-center mb-4">
            <img src="{{ asset('images/rainbow-logo.png') }}" alt="Rainbow Properties" style="height: 60px; width: auto; max-width: 100%; object-fit: contain;">
            <div class="text-secondary mt-2">Real Estate CRM & Meta Lead Optimization Platform</div>
        </div>

        <div class="card card-md shadow-sm login-card">
            <div class="card-body">
                <h2 class="h3 text-center mb-4">Sign in to your account</h2>

                @if(session('success'))
                    <div class="alert alert-success">{{ session('success') }}</div>
                @endif

                @if($errors->any())
                    <div class="alert alert-danger">{{ $errors->first() }}</div>
                @endif

                <form action="{{ route('login.submit') }}" method="POST" autocomplete="off">
                    @csrf
                    <div class="mb-3">
                        <label class="form-label">Email address</label>
                        <input type="email" name="email" class="form-control" value="{{ old('email') }}" placeholder="you@tpdcrm.com" required autofocus>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Password</label>
                        <div class="input-group input-group-flat">
                            <input type="password" name="password" id="passwordInput" class="form-control" placeholder="Your password" required>
                            <span class="input-group-text">
                                <a href="#" class="link-secondary" id="togglePassword" title="Show/hide password">
                                    <i class="ti ti-eye" id="eyeIcon"></i>
                                </a>
                            </span>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-check">
                            <input type="checkbox" name="remember" class="form-check-input"/>
                            <span class="form-check-label">Remember me on this device</span>
                        </label>
                    </div>
                    <div class="form-footer">
                        <button type="submit" class="btn btn-primary w-100">
                            <i class="ti ti-login me-2"></i> Sign in
                        </button>
                    </div>
                </form>
            </div>
        </div>
        {{--
        <div class="card mt-3 bg-white border-0 shadow-sm">
            <div class="card-body py-2 px-3 small text-secondary">
                <div class="fw-semibold text-dark mb-1">Demo Accounts (Seeded):</div>
                <div><strong>Super Admin:</strong> <code>admin@tpdcrm.com</code> / <code>Admin@123</code></div>
                <div><strong>Manager:</strong> <code>omar.manager@tpdcrm.com</code> / <code>Manager@123</code></div>
                <div><strong>Agent:</strong> <code>khalid.agent@tpdcrm.com</code> / <code>Agent@123</code></div>
            </div>
        </div>
        --}}
    </div>
</div>

<script>
    document.getElementById('togglePassword').addEventListener('click', function (e) {
        e.preventDefault();
        const input = document.getElementById('passwordInput');
        const icon = document.getElementById('eyeIcon');
        if (input.type === 'password') {
            input.type = 'text';
            icon.className = 'ti ti-eye-off';
        } else {
            input.type = 'password';
            icon.className = 'ti ti-eye';
        }
    });
</script>
</body>
</html>

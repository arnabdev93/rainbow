<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"/>
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover"/>
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Dashboard') — {{ \App\Models\CrmSetting::getValue('company_name', 'TPD Properties') }} CRM</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@tabler/core@1.0.0-beta21/dist/css/tabler.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@tabler/icons-webfont@3.19.0/dist/tabler-icons.min.css">
    <style>
        :root {
            --tblr-font-sans-serif: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            --tblr-primary: #206bc4;
        }
        .sidebar-brand {
            font-weight: 700;
            letter-spacing: -0.02em;
            font-size: 1.15rem;
        }
        .kanban-board {
            display: flex;
            gap: 1rem;
            overflow-x: auto;
            padding-bottom: 1rem;
            align-items: flex-start;
        }
        .kanban-col {
            min-width: 285px;
            max-width: 285px;
            background: #f4f6fa;
            border-radius: 8px;
            border: 1px solid #e6e7e9;
            display: flex;
            flex-direction: column;
            max-height: 72vh;
        }
        .kanban-col-header {
            padding: 0.75rem 0.9rem;
            border-bottom: 1px solid #e6e7e9;
            background: #fff;
            border-radius: 8px 8px 0 0;
        }
        .kanban-cards {
            padding: 0.65rem;
            overflow-y: auto;
            min-height: 120px;
            flex: 1;
        }
        .kanban-card {
            cursor: grab;
            transition: box-shadow .15s ease, transform .15s ease;
        }
        .kanban-card:hover {
            box-shadow: 0 4px 12px rgba(0,0,0,.08);
            transform: translateY(-1px);
        }
        .timeline-item {
            position: relative;
            padding-left: 1.5rem;
            padding-bottom: 1rem;
            border-left: 2px solid #e6e7e9;
        }
        .timeline-item:last-child {
            border-left-color: transparent;
            padding-bottom: 0;
        }
        .timeline-dot {
            position: absolute;
            left: -7px;
            top: 3px;
            width: 12px;
            height: 12px;
            border-radius: 50%;
            background: #206bc4;
            border: 2px solid #fff;
        }
        .status-pill {
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            padding: 0.25rem 0.6rem;
            border-radius: 999px;
            font-size: 0.75rem;
            font-weight: 600;
            color: #fff;
            white-space: nowrap;
        }
        .clickable-card {
            text-decoration: none !important;
            color: inherit;
            display: block;
            transition: transform .12s ease, box-shadow .12s ease;
        }
        .clickable-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 16px rgba(32, 107, 196, .12);
        }
    </style>
    @stack('styles')
</head>
<body>
<div class="page">
    <!-- Sidebar -->
    <aside class="navbar navbar-vertical navbar-expand-lg" data-bs-theme="dark">
        <div class="container-fluid">
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#sidebar-menu">
                <span class="navbar-toggler-icon"></span>
            </button>
            <h1 class="navbar-brand navbar-brand-autodark py-2">
                <a href="{{ route('dashboard') }}" class="d-flex align-items-center gap-2 text-decoration-none text-white sidebar-brand">
                    <span class="avatar avatar-sm bg-primary text-white rounded">TPD</span>
                    <span>TPD CRM</span>
                </a>
            </h1>

            <div class="collapse navbar-collapse" id="sidebar-menu">
                @php($u = auth()->user())
                <ul class="navbar-nav pt-lg-2">
                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('dashboard') ? 'active' : '' }}" href="{{ route('dashboard') }}">
                            <span class="nav-link-icon"><i class="ti ti-layout-dashboard"></i></span>
                            <span class="nav-link-title">Dashboard</span>
                        </a>
                    </li>

                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('leads.*') ? 'active' : '' }}" href="{{ route('leads.index') }}">
                            <span class="nav-link-icon"><i class="ti ti-users-group"></i></span>
                            <span class="nav-link-title">Lead Management</span>
                        </a>
                    </li>

                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('follow-ups.*') ? 'active' : '' }}" href="{{ route('follow-ups.index') }}">
                            <span class="nav-link-icon"><i class="ti ti-bell-ringing"></i></span>
                            <span class="nav-link-title">Follow-Up Reminders</span>
                        </a>
                    </li>

                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('site-visits.*') ? 'active' : '' }}" href="{{ route('site-visits.index') }}">
                            <span class="nav-link-icon"><i class="ti ti-building-estate"></i></span>
                            <span class="nav-link-title">Site Visits</span>
                        </a>
                    </li>

                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('clients.*') ? 'active' : '' }}" href="{{ route('clients.index') }}">
                            <span class="nav-link-icon"><i class="ti ti-briefcase"></i></span>
                            <span class="nav-link-title">Clients & Deals</span>
                        </a>
                    </li>

                    @if($u->hasPermission(\App\Models\User::PERM_MANAGE_MANAGERS))
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('managers.*') ? 'active' : '' }}" href="{{ route('managers.index') }}">
                                <span class="nav-link-icon"><i class="ti ti-user-shield"></i></span>
                                <span class="nav-link-title">Managers</span>
                            </a>
                        </li>
                    @endif

                    @if($u->hasPermission(\App\Models\User::PERM_MANAGE_AGENTS))
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('agents.*') ? 'active' : '' }}" href="{{ route('agents.index') }}">
                                <span class="nav-link-icon"><i class="ti ti-headset"></i></span>
                                <span class="nav-link-title">Agents</span>
                            </a>
                        </li>
                    @endif

                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('reports.*') ? 'active' : '' }}" href="{{ route('reports.index') }}">
                            <span class="nav-link-icon"><i class="ti ti-chart-bar"></i></span>
                            <span class="nav-link-title">Reports & Analytics</span>
                        </a>
                    </li>

                    @if($u->isSuperAdmin() || $u->isManager())
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('audit.*') ? 'active' : '' }}" href="{{ route('audit.index') }}">
                                <span class="nav-link-icon"><i class="ti ti-history"></i></span>
                                <span class="nav-link-title">Audit Trail</span>
                            </a>
                        </li>
                    @endif

                    @if($u->isSuperAdmin())
                        <li class="nav-item mt-3">
                            <div class="px-3 text-uppercase text-secondary small fw-bold mb-1">Admin Configuration</div>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('settings.meta') ? 'active' : '' }}" href="{{ route('settings.meta') }}">
                                <span class="nav-link-icon"><i class="ti ti-brand-meta"></i></span>
                                <span class="nav-link-title">Meta Ads & CAPI</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('settings.statuses.*') ? 'active' : '' }}" href="{{ route('settings.statuses.index') }}">
                                <span class="nav-link-icon"><i class="ti ti-tags"></i></span>
                                <span class="nav-link-title">Lead Statuses</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('settings.general') ? 'active' : '' }}" href="{{ route('settings.general') }}">
                                <span class="nav-link-icon"><i class="ti ti-settings"></i></span>
                                <span class="nav-link-title">General & Sources</span>
                            </a>
                        </li>
                    @endif
                </ul>
            </div>
        </div>
    </aside>

    <!-- Top Header -->
    <header class="navbar navbar-expand-md d-none d-lg-flex d-print-none">
        <div class="container-xl">
            <div class="navbar-nav flex-row order-md-last align-items-center gap-2">
                <div class="nav-item dropdown">
                    <a href="#" class="nav-link d-flex lh-1 text-reset p-0" data-bs-toggle="dropdown">
                        @if(auth()->user()->avatar)
                            <span class="avatar avatar-sm" style="background-image: url({{ asset('storage/' . auth()->user()->avatar) }})"></span>
                        @else
                            <span class="avatar avatar-sm bg-primary-lt">{{ strtoupper(substr(auth()->user()->name, 0, 2)) }}</span>
                        @endif
                        <div class="d-none d-xl-block ps-2">
                            <div class="fw-semibold">{{ auth()->user()->name }}</div>
                            <div class="mt-1 small text-secondary">{{ auth()->user()->roleLabel() }} · {{ auth()->user()->user_code }}</div>
                        </div>
                    </a>
                    <div class="dropdown-menu dropdown-menu-end dropdown-menu-arrow">
                        <a href="{{ route('profile.edit') }}" class="dropdown-item">
                            <i class="ti ti-user-cog me-2"></i> Profile & Password
                        </a>
                        <div class="dropdown-divider"></div>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="dropdown-item text-danger">
                                <i class="ti ti-logout me-2"></i> Sign Out
                            </button>
                        </form>
                    </div>
                </div>
            </div>
            <div class="collapse navbar-collapse">
                <span class="text-secondary small">
                    <i class="ti ti-brand-meta text-primary me-1"></i>
                    {{ \App\Models\CrmSetting::getValue('company_name', 'TPD Properties') }} — Real Estate Lead & Meta CAPI CRM
                </span>
            </div>
        </div>
    </header>

    <!-- Page Wrapper -->
    <div class="page-wrapper">
        <div class="page-header d-print-none">
            <div class="container-xl">
                <div class="row g-2 align-items-center">
                    <div class="col">
                        <div class="page-pretitle">@yield('pretitle', 'TPD CRM')</div>
                        <h2 class="page-title">@yield('title', 'Dashboard')</h2>
                    </div>
                    <div class="col-auto ms-auto d-print-none">
                        @yield('actions')
                    </div>
                </div>
            </div>
        </div>

        <div class="page-body">
            <div class="container-xl">
                @if(session('success'))
                    <div class="alert alert-success alert-dismissible" role="alert">
                        <div class="d-flex">
                            <div><i class="ti ti-check me-2"></i>{{ session('success') }}</div>
                        </div>
                        <a class="btn-close" data-bs-dismiss="alert" aria-label="close"></a>
                    </div>
                @endif

                @if(session('warning'))
                    <div class="alert alert-warning alert-dismissible" role="alert">
                        <div class="d-flex">
                            <div><i class="ti ti-alert-triangle me-2"></i>{{ session('warning') }}</div>
                        </div>
                        <a class="btn-close" data-bs-dismiss="alert" aria-label="close"></a>
                    </div>
                @endif

                @if(session('info'))
                    <div class="alert alert-info alert-dismissible" role="alert">
                        <div class="d-flex">
                            <div><i class="ti ti-info-circle me-2"></i>{{ session('info') }}</div>
                        </div>
                        <a class="btn-close" data-bs-dismiss="alert" aria-label="close"></a>
                    </div>
                @endif

                @if($errors->any())
                    <div class="alert alert-danger alert-dismissible" role="alert">
                        <div class="fw-bold mb-1"><i class="ti ti-alert-circle me-1"></i>Please fix the following errors:</div>
                        <ul class="mb-0 ps-3">
                            @foreach($errors->all() as $err)
                                <li>{{ $err }}</li>
                            @endforeach
                        </ul>
                        <a class="btn-close" data-bs-dismiss="alert" aria-label="close"></a>
                    </div>
                @endif

                @yield('content')
            </div>
        </div>

        <footer class="footer footer-transparent d-print-none py-3">
            <div class="container-xl">
                <div class="text-secondary small d-flex justify-content-between">
                    <span>© {{ date('Y') }} {{ \App\Models\CrmSetting::getValue('company_name', 'TPD Properties') }} CRM</span>
                    <span>Meta Lead Ads + Conversions API (CAPI) Ready</span>
                </div>
            </div>
        </footer>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/@tabler/core@1.0.0-beta21/dist/js/tabler.min.js"></script>
@stack('scripts')
</body>
</html>

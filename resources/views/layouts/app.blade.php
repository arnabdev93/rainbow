<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"/>
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover"/>
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="icon" type="image/png" href="{{ asset('images/rainbow-logo.png') }}">
    <title>@yield('title', 'Dashboard') — {{ \App\Models\CrmSetting::getValue('company_name', 'Rainbow Properties') }} CRM</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@tabler/core@1.0.0-beta21/dist/css/tabler.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@tabler/icons-webfont@3.19.0/dist/tabler-icons.min.css">
    <link href="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/css/tom-select.bootstrap5.min.css" rel="stylesheet">
    <style>
        :root {
            --tblr-font-sans-serif: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            --rp-gold: #B78E2D;
            --rp-gold-dark: #9A7420;
            --rp-gold-light: #FBF6EA;
            --rp-gold-soft: #E5D29F;
            --rp-obsidian: #161411;
            --rp-obsidian-hover: #24201A;
            --tblr-primary: #B78E2D;
            --tblr-primary-rgb: 183, 142, 45;
            --tblr-primary-darken: #9A7420;
            --tblr-primary-lt: #FBF6EA;
            --tblr-link-color: #9A7420;
            --tblr-link-hover-color: #7A5B16;
            --tblr-body-bg: #FAF8F4;
        }
        body {
            background-color: var(--tblr-body-bg);
        }
        .navbar-vertical[data-bs-theme="dark"] {
            background: linear-gradient(180deg, #161411 0%, #1E1A14 100%) !important;
            border-right: 1px solid rgba(183, 142, 45, 0.22);
        }
        .navbar-vertical[data-bs-theme="dark"] .nav-link {
            color: #D6CFC2;
            border-left: 3px solid transparent;
            transition: background-color .15s ease, color .15s ease, border-color .15s ease;
        }
        .navbar-vertical[data-bs-theme="dark"] .nav-link:hover {
            background-color: rgba(183, 142, 45, 0.10);
            color: #F3D98B;
        }
        .navbar-vertical[data-bs-theme="dark"] .nav-link.active {
            background-color: rgba(183, 142, 45, 0.18);
            border-left-color: var(--rp-gold);
            color: #F3D98B;
            font-weight: 600;
        }
        .navbar-vertical[data-bs-theme="dark"] .nav-link.active .nav-link-icon {
            color: var(--rp-gold);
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
        .btn-outline-primary {
            --tblr-btn-color: var(--rp-gold-dark);
            --tblr-btn-border-color: var(--rp-gold);
            --tblr-btn-hover-bg: var(--rp-gold);
            --tblr-btn-hover-border-color: var(--rp-gold);
            --tblr-btn-hover-color: #ffffff;
        }
        .bg-primary {
            background-color: var(--rp-gold) !important;
        }
        .bg-primary-lt {
            background-color: var(--rp-gold-light) !important;
            color: var(--rp-gold-dark) !important;
        }
        .text-primary {
            color: var(--rp-gold-dark) !important;
        }
        .form-control:focus, .form-select:focus {
            border-color: var(--rp-gold);
            box-shadow: 0 0 0 0.25rem rgba(183, 142, 45, 0.20);
        }
        .page-pretitle {
            color: var(--rp-gold-dark);
        }
        .sidebar-brand {
            font-weight: 700;
            letter-spacing: -0.02em;
            font-size: 1.15rem;
        }
        .sidebar-logo {
            height: 36px;
            width: auto;
            max-width: 195px;
            object-fit: contain;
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
            background: #B78E2D;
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
            box-shadow: 0 6px 16px rgba(183, 142, 45, .18);
        }
        /*For Select2 custom css - START*/
            /* box: same size as .form-control-sm */
            .ts-wrapper { padding: 0; border: 0; background: none; box-shadow: none; }
            .ts-wrapper .ts-control {
                min-height: 31px;
                padding: 0 .5rem;
                font-size: .875rem;
                border: 1px solid #dadfe5;
                border-radius: 4px;
                box-shadow: none;
                background-color: #fff;
                flex-wrap: nowrap;
                align-items: center;
            }
            .ts-wrapper.single .ts-control { height: 31px; padding-right: 1.75rem; }
            .ts-wrapper.focus .ts-control {
                border-color: #B78E2D;
                box-shadow: 0 0 0 .2rem rgba(183, 142, 45, .20);
            }
            .ts-control > input { font-size: .875rem; margin: 0 !important; padding: 0 !important; }

            /* multi-select chips */
            .ts-wrapper.multi .ts-control { overflow-x: auto; padding-right: 1.75rem; }
            .ts-wrapper.multi .ts-control > div {
                background: #FBF6EA; color: #9A7420;
                border: 1px solid #E5D29F; border-radius: 3px;
                margin: 0 3px 0 0; padding: 0 .35rem;
                font-size: .8rem; line-height: 20px; white-space: nowrap;
            }
            /* arrow for multi (single already has one from the theme) */
            .ts-wrapper.multi .ts-control::after {
                content: ""; position: absolute; right: .6rem; top: 50%;
                width: .4rem; height: .4rem; margin-top: -.35rem;
                border-right: 1.5px solid #8a94a6; border-bottom: 1.5px solid #8a94a6;
                transform: rotate(45deg); pointer-events: none;
            }

            /* dropdown list: solid white, above everything */
            .ts-dropdown {
                z-index: 2000;
                background: #fff !important;
                font-size: .85rem;
                border: 1px solid #dadfe5;
                border-radius: 4px;
                box-shadow: 0 6px 18px rgba(22, 20, 17, .15);
            }
            .ts-dropdown .option { padding: .25rem .6rem; background: #fff; }
            .ts-dropdown .option.active { background: #FBF6EA; color: #9A7420; }
            /*NEW add for option-group*/
            /*.ts-dropdown .ts-dropdown-content { max-height: 320px; padding: 0 0 4px; }
            .ts-dropdown .optgroup { margin: 0; padding: 0; border: 0; }
            .ts-dropdown .optgroup-header {
                position: sticky; top: 0; z-index: 1;
                padding: .35rem .6rem;
                background: #F4EEDD; color: #7A5C18;
                font-size: .7rem; font-weight: 700;
                letter-spacing: .05em; text-transform: uppercase;
            }
            .ts-dropdown .optgroup .option { padding-left: 1.1rem; }
            .ts-dropdown .dropdown-input-wrap { padding: 6px; }
            .ts-dropdown .dropdown-input { border: 1px solid #dadfe5; border-radius: 4px; padding: .3rem .5rem; }*/

            .ts-dropdown .optgroup,
            .ts-dropdown .optgroup:not(:first-child) {
                margin: 0 !important;
                padding: 0 !important;
                border: 0 !important;
            }
            .ts-dropdown .optgroup::before,
            .ts-dropdown .optgroup::after { display: none !important; }
            .ts-dropdown .optgroup-header { margin: 0 !important; line-height: 1.2; top: 0; z-index: 1;
                padding: .35rem .6rem;
                background: #F4EEDD; color: #7A5C18;
                font-size: .7rem; font-weight: 700;
                letter-spacing: .05em; text-transform: uppercase; }
        /*For Select2 custom css - END*/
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
            <h1 class="navbar-brand navbar-brand-autodark py-3">
                <a href="{{ route('dashboard') }}" class="d-flex align-items-center text-decoration-none sidebar-brand" title="Rainbow Properties">
                    <img src="{{ asset('images/rainbow-logo.png') }}" alt="Rainbow Properties" class="sidebar-logo">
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
                        <a class="nav-link {{ request()->routeIs('reports.*') ? 'active' : '' }}" href="{{ route('reports.index') }}">
                            <span class="nav-link-icon"><i class="ti ti-chart-bar"></i></span>
                            <span class="nav-link-title">Reports & Analytics</span>
                        </a>
                    </li>
                    <!--<li class="nav-item">-->
                    <!--    <a class="nav-link {{ request()->routeIs('follow-ups.*') ? 'active' : '' }}" href="{{ route('follow-ups.index') }}">-->
                    <!--        <span class="nav-link-icon"><i class="ti ti-bell-ringing"></i></span>-->
                    <!--        <span class="nav-link-title">Follow-Up Reminders</span>-->
                    <!--    </a>-->
                    <!--</li>-->

                    <!--<li class="nav-item">-->
                    <!--    <a class="nav-link {{ request()->routeIs('site-visits.*') ? 'active' : '' }}" href="{{ route('site-visits.index') }}">-->
                    <!--        <span class="nav-link-icon"><i class="ti ti-building-estate"></i></span>-->
                    <!--        <span class="nav-link-title">Site Visits</span>-->
                    <!--    </a>-->
                    <!--</li>-->
                    @if($u->isSuperAdmin())
                    
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('clients.*') ? 'active' : '' }}" href="{{ route('clients.index') }}">
                                <span class="nav-link-icon"><i class="ti ti-briefcase"></i></span>
                                <span class="nav-link-title">Clients & Deals</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('managers.*') ? 'active' : '' }}" href="{{ route('managers.index') }}">
                                <span class="nav-link-icon"><i class="ti ti-user-shield"></i></span>
                                <span class="nav-link-title">Managers</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('agents.*') ? 'active' : '' }}" href="{{ route('agents.index') }}">
                                <span class="nav-link-icon"><i class="ti ti-headset"></i></span>
                                <span class="nav-link-title">Agents</span>
                            </a>
                        </li>
                    
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('audit.*') ? 'active' : '' }}" href="{{ route('audit.index') }}">
                                <span class="nav-link-icon"><i class="ti ti-history"></i></span>
                                <span class="nav-link-title">Audit Trail</span>
                            </a>
                        </li>
                        {{--
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('user-data.*') ? 'active' : '' }}" href="{{ route('user-data.index') }}">
                                <span class="nav-link-icon"><i class="ti ti-database-import"></i></span>
                                <span class="nav-link-title">Third Party Leads Import</span>
                            </a>
                        </li>
                        --}}
                    
                        <li class="nav-item mt-3">
                            <div class="px-3 text-uppercase text-secondary small fw-bold mb-1">Admin Configuration</div>
                        </li>
                        {{--
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('adsets.*') ? 'active' : '' }}" href="{{ route('adsets.index') }}">
                                <span class="nav-link-icon"><i class="ti ti-ad-2"></i></span>
                                <span class="nav-link-title">Ad Sets</span>
                            </a>
                        </li>
                        --}}
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('ads.*') ? 'active' : '' }}" href="{{ route('ads.index') }}">
                                <span class="nav-link-icon"><i class="ti ti-speakerphone"></i></span>
                                <span class="nav-link-title">Ads</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('settings.meta') ? 'active' : '' }}" href="{{ route('settings.meta') }}">
                                <span class="nav-link-icon"><i class="ti ti-brand-meta"></i></span>
                                <span class="nav-link-title">Meta Ads & CAPI</span>
                            </a>
                        </li>
                        {{--
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('settings.statuses.*') ? 'active' : '' }}" href="{{ route('settings.statuses.index') }}">
                                <span class="nav-link-icon"><i class="ti ti-tags"></i></span>
                                <span class="nav-link-title">Lead Statuses</span>
                            </a>
                        </li>
                        --}}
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
                    {{ \App\Models\CrmSetting::getValue('company_name', 'Rainbow Properties') }} — Real Estate Lead & Meta CAPI CRM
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
                        <div class="page-pretitle">@yield('pretitle', 'Rainbow Properties')</div>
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
                    <span>© {{ date('Y') }} {{ \App\Models\CrmSetting::getValue('company_name', 'Rainbow Properties') }} CRM</span>
                    <span>Meta Lead Ads + Conversions API (CAPI) Ready</span>
                </div>
            </div>
        </footer>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/@tabler/core@1.0.0-beta21/dist/js/tabler.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/js/tom-select.complete.min.js"></script>
<script>
document.querySelectorAll('select.js-select').forEach(el => {
    new TomSelect(el, {
        allowEmptyOption: true,          // keeps the "All ..." option selectable
        maxOptions: null,                // don't cap the list
        dropdownParent: 'body',
        plugins: el.multiple ? ['remove_button'] : [],
        lockOptgroupOrder: true,
    });
});
</script>
@stack('scripts')
</body>
</html>

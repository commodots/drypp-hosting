<!DOCTYPE html>
<html lang="en">
@php($isAdminPage = auth()->user()?->role === 'admin' || request()->routeIs('admin.*'))

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', $isAdminPage ? 'Drypp Admin' : 'Drypp Workspace') · Drypp</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('styles')
    <style>
        :root {
            --admin-navy: #0c1730;
            --admin-navy-2: #142747;
            --admin-blue: #4169f5;
            --admin-cyan: #48c9dc;
            --admin-ink: #17233d;
            --admin-muted: #71809b;
            --admin-line: #e4eaf4;
            --admin-bg: #f3f6fc
        }

        body.admin-body,
        body.customer-body {
            margin: 0;
            background: var(--admin-bg);
            color: var(--admin-ink);
            font-family: Inter, ui-sans-serif, system-ui, -apple-system, "Segoe UI", sans-serif
        }

        .admin-frame {
            min-height: 100vh;
            display: flex
        }

        .admin-sidebar {
            width: 258px;
            flex: 0 0 258px;
            min-height: 100vh;
            background: linear-gradient(180deg, #101c35 0%, #0a1429 100%);
            color: #dce6fb;
            padding: 24px 16px;
            display: flex;
            flex-direction: column;
            position: sticky;
            top: 0;
            height: 100vh;
            z-index: 70;
            box-shadow: 12px 0 32px rgba(12, 23, 48, .08)
        }

        .admin-sidebar {
            overflow-y: auto
        }

        .customer-sidebar {
            width: 258px;
            flex: 0 0 258px;
            min-height: 100vh;
            align-self: stretch;
            background: linear-gradient(180deg, #10213e 0%, #0b1930 100%);
            color: #dce6fb;
            padding: 24px 16px;
            display: flex;
            flex-direction: column;
            position: relative;
            top: auto;
            height: auto;
            overflow: visible;
            z-index: 60;
            box-shadow: 12px 0 32px rgba(12, 23, 48, .08)
        }

        .customer-brand {
            display: flex;
            align-items: center;
            gap: 11px;
            padding: 3px 10px 24px;
            color: #fff;
            font-size: 23px;
            font-weight: 800;
            letter-spacing: -.7px
        }

        .customer-brand-mark {
            height: 36px;
            width: 36px;
            border-radius: 12px;
            display: grid;
            place-items: center;
            background: linear-gradient(135deg, #4169f5, #48c9dc);
            color: white;
            font-size: 18px
        }

        .customer-brand small {
            margin-left: auto;
            color: #8edbe8;
            font-size: 10px;
            font-weight: 700;
            letter-spacing: .12em;
            text-transform: uppercase
        }

        .customer-nav-label {
            padding: 14px 12px 8px;
            color: #8ca2c5;
            font-size: 10px;
            font-weight: 800;
            letter-spacing: .13em;
            text-transform: uppercase
        }

        .customer-nav {
            display: grid;
            gap: 5px
        }

        .customer-nav a {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 11px 12px;
            border-radius: 11px;
            color: #c5d1e8;
            font-size: 13px;
            font-weight: 600;
            transition: background .18s, color .18s, transform .18s
        }

        .customer-nav a:hover {
            background: #ffffff12;
            color: #fff;
            transform: translateX(2px)
        }

        .customer-nav a.active {
            background: linear-gradient(100deg, #1677ef 0%, #118baf 100%);
            color: #fff;
            box-shadow: 0 8px 20px #1677ef44
        }

        .customer-nav-icon {
            width: 20px;
            height: 20px;
            display: inline-grid;
            place-items: center;
            color: inherit;
            opacity: .95;
            font-size: 15px
        }

        .customer-sidebar-footer {
            margin-top: 28px;
            padding: 16px 8px 4px;
            border-top: 1px solid #ffffff18
        }

        .customer-account {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 0 4px 12px;
            color: #dce6fb;
            font-size: 11px
        }

        .customer-account strong,
        .customer-account small {
            display: block;
            max-width: 175px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap
        }

        .customer-account small {
            margin-top: 3px;
            color: #91a2c0;
            font-size: 10px
        }

        .customer-avatar {
            width: 32px;
            height: 32px;
            flex: 0 0 32px;
            display: grid;
            place-items: center;
            border-radius: 50%;
            background: #1b3d68;
            color: #9de3ed;
            font-weight: 800
        }

        .customer-logout {
            width: 100%;
            border: 0;
            background: transparent;
            color: #c5d1e8;
            text-align: left;
            font: inherit;
            cursor: pointer;
            padding: 11px 12px;
            border-radius: 11px
        }

        .customer-logout:hover {
            background: #ef44441a;
            color: #fecaca
        }

        .admin-brand {
            display: flex;
            align-items: center;
            gap: 11px;
            padding: 3px 10px 28px;
            color: #fff;
            font-size: 23px;
            font-weight: 800;
            letter-spacing: -.7px
        }

        .admin-brand-mark {
            height: 36px;
            width: 36px;
            border-radius: 12px;
            display: grid;
            place-items: center;
            background: linear-gradient(135deg, var(--admin-blue), var(--admin-cyan));
            box-shadow: 0 8px 20px #4169f54d;
            color: white;
            font-size: 18px
        }

        .admin-brand small {
            font-size: 10px;
            font-weight: 600;
            letter-spacing: .12em;
            color: #90a2c4;
            text-transform: uppercase;
            margin-left: auto
        }

        .admin-nav-label {
            padding: 12px 12px 8px;
            color: #8193b4;
            font-size: 10px;
            font-weight: 800;
            letter-spacing: .13em;
            text-transform: uppercase
        }

        .admin-nav {
            display: grid;
            gap: 5px
        }

        .admin-nav a {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 11px 12px;
            border-radius: 11px;
            color: #c5d1e8;
            font-size: 13px;
            font-weight: 600;
            transition: background .18s, color .18s, transform .18s
        }

        .admin-nav a:hover {
            background: #ffffff12;
            color: #fff;
            transform: translateX(2px)
        }

        .admin-nav a.active {
            background: linear-gradient(100deg, #4169f5 0%, #3154d7 100%);
            color: #fff;
            box-shadow: 0 8px 20px #3154d744
        }

        .admin-nav-icon {
            width: 20px;
            height: 20px;
            display: inline-grid;
            place-items: center;
            color: inherit;
            opacity: .95;
            font-size: 15px
        }

        .admin-sidebar-footer {
            margin-top: auto;
            padding: 16px 10px 4px;
            border-top: 1px solid #ffffff18;
            color: #91a2c0;
            font-size: 11px;
            line-height: 1.6
        }

        .admin-logout {
            width: 100%;
            border: 0;
            background: transparent;
            color: #c5d1e8;
            text-align: left;
            font: inherit;
            cursor: pointer;
            padding: 11px 12px;
            border-radius: 11px
        }

        .admin-logout:hover {
            background: #ef44441a;
            color: #fecaca
        }

        .admin-main-wrap {
            min-width: 0;
            flex: 1;
            display: flex;
            flex-direction: column
        }

        .admin-topbar {
            height: 70px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0 clamp(18px, 3vw, 38px);
            background: #fff;
            border-bottom: 1px solid var(--admin-line);
            position: sticky;
            top: 0;
            z-index: 30
        }

        .admin-topbar-left {
            display: flex;
            align-items: center;
            gap: 14px;
            min-width: 0
        }

        .admin-kicker {
            font-size: 11px;
            color: #8190aa;
            font-weight: 700;
            letter-spacing: .08em;
            text-transform: uppercase
        }

        .admin-top-title {
            font-size: 16px;
            font-weight: 750;
            color: #17233d;
            letter-spacing: -.02em
        }

        .admin-user {
            display: flex;
            align-items: center;
            gap: 10px;
            color: #52617d;
            font-size: 12px;
            font-weight: 650
        }

        .admin-avatar {
            width: 34px;
            height: 34px;
            border-radius: 50%;
            display: grid;
            place-items: center;
            background: #e9efff;
            color: #3157df;
            font-weight: 800
        }

        .admin-user-menu {
            position: relative
        }

        .admin-user-trigger {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 6px 8px;
            border: 1px solid transparent;
            border-radius: 12px;
            background: transparent;
            color: #52617d;
            font: inherit;
            text-align: left;
            cursor: pointer;
            transition: background .18s, border-color .18s
        }

        .admin-user-trigger:hover,
        .admin-user-trigger[aria-expanded="true"] {
            background: #f5f7fc;
            border-color: #e4eaf4
        }

        .admin-user-trigger:focus-visible {
            outline: 3px solid #4169f54d;
            outline-offset: 2px
        }

        .admin-user-details {
            display: grid;
            gap: 2px;
            min-width: 0
        }

        .admin-user-name {
            color: #263653;
            font-size: 12px;
            font-weight: 750
        }

        .admin-user-chevron {
            width: 16px;
            height: 16px;
            flex: 0 0 16px;
            transition: transform .18s
        }

        .admin-user-trigger[aria-expanded="true"] .admin-user-chevron {
            transform: rotate(180deg)
        }

        .admin-user-dropdown {
            position: absolute;
            top: calc(100% + 10px);
            right: 0;
            z-index: 80;
            width: 190px;
            padding: 7px;
            border: 1px solid #e4eaf4;
            border-radius: 13px;
            background: #fff;
            box-shadow: 0 16px 40px #17233d1c
        }

        .admin-user-dropdown[hidden] {
            display: none
        }

        .admin-user-dropdown a,
        .admin-user-logout {
            display: block;
            width: 100%;
            padding: 10px 11px;
            border: 0;
            border-radius: 8px;
            background: transparent;
            color: #34435f;
            font: inherit;
            font-size: 12px;
            font-weight: 650;
            text-align: left;
            text-decoration: none;
            cursor: pointer
        }

        .admin-user-dropdown a:hover {
            background: #f3f6fc;
            color: #3157df
        }

        .admin-user-dropdown-divider {
            height: 1px;
            margin: 5px 3px;
            background: #e9edf5
        }

        .admin-user-logout {
            color: #b42332
        }

        .admin-user-logout:hover {
            background: #fff1f2
        }

        .admin-content {
            width: 100%;
            max-width: 1600px;
            margin: 0 auto;
            padding: 30px clamp(18px, 3vw, 38px) 48px;
            flex: 1
        }

        .admin-alert {
            margin: 0 0 18px;
            padding: 13px 16px;
            border: 1px solid;
            border-radius: 12px;
            font-size: 13px;
            font-weight: 650
        }

        .admin-alert-success {
            background: #eafaf3;
            border-color: #c7efdf;
            color: #137b55
        }

        .admin-alert-error {
            background: #fff1f1;
            border-color: #ffd9d9;
            color: #a32929
        }

        .admin-alert-info {
            background: #eef4ff;
            border-color: #cfddff;
            color: #3153a5
        }

        .admin-page-heading {
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
            gap: 16px;
            flex-wrap: wrap;
            margin: 0 0 22px
        }

        .admin-page-heading h1 {
            margin: 0;
            color: #17233d;
            font-size: clamp(23px, 3vw, 30px);
            font-weight: 800;
            letter-spacing: -.04em
        }

        .admin-page-heading p {
            margin: 6px 0 0;
            color: #71809b;
            font-size: 13px;
            line-height: 1.55
        }

        .admin-panel {
            min-width: 0;
            margin: 0 0 18px;
            padding: 21px;
            background: #fff;
            border: 1px solid var(--admin-line);
            border-radius: 16px;
            box-shadow: 0 8px 24px #182e5508
        }

        .admin-panel h2 {
            margin: 0 0 15px;
            color: #182846;
            font-size: 16px;
            font-weight: 800;
            letter-spacing: -.02em
        }

        .admin-table-wrap {
            width: 100%;
            overflow-x: auto;
            border: 1px solid #e7edf6;
            border-radius: 12px
        }

        .admin-table {
            width: 100%;
            min-width: 680px;
            border-collapse: separate;
            border-spacing: 0;
            font-size: 12px;
            color: #4d5d79
        }

        .admin-table th {
            padding: 12px 14px;
            background: #f5f7fc;
            border-bottom: 1px solid #e5ebf5;
            color: #75839d;
            text-align: left;
            text-transform: uppercase;
            letter-spacing: .08em;
            font-size: 10px;
            font-weight: 850;
            white-space: nowrap
        }

        .admin-table td {
            padding: 13px 14px;
            border-bottom: 1px solid #edf1f7;
            vertical-align: middle
        }

        .admin-table tbody tr:last-child td {
            border-bottom: 0
        }

        .admin-table tbody tr:hover {
            background: #fafbff
        }

        .admin-table td strong {
            color: #1b2b49
        }

        .admin-empty {
            padding: 24px;
            border: 1px dashed #cfd9e9;
            border-radius: 12px;
            background: #fafbfe;
            color: #71809b;
            text-align: center;
            font-size: 13px
        }

        .admin-status {
            display: inline-flex;
            align-items: center;
            padding: 5px 9px;
            border-radius: 99px;
            background: #eaf0ff;
            color: #3458d8;
            font-size: 10px;
            font-weight: 800;
            white-space: nowrap
        }

        .admin-status[data-state="failed"],
        .admin-status[data-state="suspended"] {
            background: #fff0f0;
            color: #a32929
        }

        .admin-status[data-state="active"],
        .admin-status[data-state="paid"] {
            background: #eafaf3;
            color: #137b55
        }

        .admin-button {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 36px;
            padding: 0 13px;
            border: 1px solid #dce5f3;
            border-radius: 9px;
            background: #fff;
            color: #31415e;
            font-size: 12px;
            font-weight: 750;
            text-decoration: none;
            cursor: pointer
        }

        .admin-button-primary {
            border-color: #3155dc;
            background: linear-gradient(110deg, #4169f5, #3155dc);
            color: #fff
        }

        .admin-button-danger {
            border-color: #f3c8c8;
            background: #fff7f7;
            color: #a32929
        }

        .admin-button:focus-visible {
            outline: 3px solid #4169f54d;
            outline-offset: 2px
        }

        .admin-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 16px
        }

        @media(max-width:700px) {
            .admin-grid {
                grid-template-columns: 1fr
            }

            .admin-panel {
                padding: 16px
            }
        }

        .admin-mobile-toggle {
            display: none;
            border: 1px solid var(--admin-line);
            background: #fff;
            color: #243653;
            border-radius: 10px;
            width: 38px;
            height: 38px;
            font-size: 19px;
            cursor: pointer
        }

        .admin-overlay {
            display: none
        }

        @media(max-width:900px) {
            .admin-sidebar {
                position: fixed;
                left: 0;
                top: 0;
                transform: translateX(-105%);
                transition: transform .22s ease;
                width: 270px;
                height: 100dvh
            }

            .customer-sidebar {
                position: fixed;
                left: 0;
                top: 0;
                transform: translateX(-105%);
                transition: transform .22s ease;
                width: 270px;
                height: 100dvh
            }

            .admin-sidebar.is-open {
                transform: translateX(0)
            }

            .customer-sidebar.is-open {
                transform: translateX(0)
            }

            .admin-overlay.is-open {
                display: block;
                position: fixed;
                inset: 0;
                background: #08122699;
                z-index: 50
            }

            .admin-mobile-toggle {
                display: grid;
                place-items: center
            }

            .admin-content {
                padding-top: 22px
            }
        }

        @media(max-width:560px) {
            .admin-topbar {
                height: 62px;
                padding: 0 14px
            }

            .admin-user-email {
                display: none
            }

            .admin-content {
                padding: 18px 13px 34px
            }
        }
    </style>
</head>

<body class="{{ $isAdminPage ? 'admin-body' : 'customer-body' }}">
    <div class="admin-frame">
        @if (auth()->user()?->role === 'admin')
            @include('partials.sidebar')
        @elseif (auth()->check())
            @include('partials.customer-sidebar')
        @else
            @include('partials.guest-sidebar')
        @endif
        <div class="admin-overlay" id="adminSidebarOverlay"></div>
        <div class="admin-main-wrap">
            <header class="admin-topbar">
                <div class="admin-topbar-left">
                    <button type="button" class="admin-mobile-toggle" id="adminSidebarToggle"
                        aria-label="Open navigation" aria-expanded="false">☰</button>
                    <div>
                        <div class="admin-kicker">Drypp /
                            {{ $isAdminPage ? 'Administration' : (auth()->check() ? 'Customer workspace' : 'Marketplace') }}
                        </div>
                        <div class="admin-top-title">@yield('title', 'Dashboard')</div>
                    </div>
                </div>
                @auth
                    <div class="admin-user-menu" id="adminUserMenu">
                        <button type="button" class="admin-user-trigger" id="adminUserTrigger"
                            aria-haspopup="true" aria-expanded="false" aria-controls="adminUserDropdown">
                            <span class="admin-avatar">{{ strtoupper(substr(auth()->user()->name ?? 'A', 0, 1)) }}</span>
                            <span class="admin-user-details">
                                <span class="admin-user-name">{{ auth()->user()->name ?? 'Account' }}</span>
                                <span class="admin-user-email">{{ auth()->user()->email ?? '' }}</span>
                            </span>
                            <svg class="admin-user-chevron" viewBox="0 0 20 20" aria-hidden="true">
                                <path d="m5 7.5 5 5 5-5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                            </svg>
                        </button>
                        <div class="admin-user-dropdown" id="adminUserDropdown" hidden>
                            <a href="{{ route('profile.edit') }}">Profile</a>
                            <a href="{{ route('settings.index') }}">Settings</a>
                            <div class="admin-user-dropdown-divider"></div>
                            <form method="POST" action="{{ route('logout', absolute: false) }}">
                                @csrf
                                <button type="submit" class="admin-user-logout">Log out</button>
                            </form>
                        </div>
                    </div>
                @else
                    <div class="flex items-center gap-2">
                        <a href="{{ route('login') }}" class="admin-button">Log in</a>
                        <a href="{{ route('register') }}" class="admin-button admin-button-primary">Create account</a>
                    </div>
                @endauth
            </header>
            <main class="admin-content">
                @if (session('status') || session('success'))
                    <div class="admin-alert admin-alert-success" role="status">
                        {{ session('status') ?: session('success') }}</div>
                @endif
                @if (session('error'))
                    <div class="admin-alert admin-alert-error" role="alert">{{ session('error') }}</div>
                @endif
                @if ($errors->any())
                    <div class="admin-alert admin-alert-error" role="alert">{{ $errors->first() }}</div>
                @endif
                @yield('content')
            </main>
        </div>
    </div>
    @stack('scripts')
    <script>
        (function() {
            const sidebar = document.getElementById('sidebar');
            const toggle = document.getElementById('adminSidebarToggle');
            const close = document.getElementById('closeSidebar');
            const overlay = document.getElementById('adminSidebarOverlay');

            function setOpen(open) {
                if (!sidebar) return;
                sidebar.classList.toggle('is-open', open);
                overlay?.classList.toggle('is-open', open);
                toggle?.setAttribute('aria-expanded', open ? 'true' : 'false');
            }
            toggle?.addEventListener('click', () => setOpen(!sidebar.classList.contains('is-open')));
            close?.addEventListener('click', () => setOpen(false));
            overlay?.addEventListener('click', () => setOpen(false));
            document.addEventListener('keydown', e => {
                if (e.key === 'Escape') setOpen(false)
            });
            const userMenu = document.getElementById('adminUserMenu');
            const userTrigger = document.getElementById('adminUserTrigger');
            const userDropdown = document.getElementById('adminUserDropdown');

            function setUserMenuOpen(open) {
                if (!userTrigger || !userDropdown) return;
                userTrigger.setAttribute('aria-expanded', open ? 'true' : 'false');
                userDropdown.hidden = !open;
            }

            userTrigger?.addEventListener('click', () => {
                setUserMenuOpen(userTrigger.getAttribute('aria-expanded') !== 'true');
            });

            document.addEventListener('click', event => {
                if (userMenu && !userMenu.contains(event.target)) setUserMenuOpen(false);
            });

            document.addEventListener('keydown', event => {
                if (event.key === 'Escape') setUserMenuOpen(false);
            });
            document.querySelectorAll('.admin-content form').forEach(form => form.addEventListener('submit', () => {
                const button = form.querySelector('button[type="submit"],button:not([type])');
                if (!button) return;
                button.disabled = true;
                button.setAttribute('aria-busy', 'true');
                button.dataset.originalLabel = button.textContent;
                button.textContent = button.dataset.loadingLabel || 'Working...';
            }));
        })();
    </script>
</body>

</html>

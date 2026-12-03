<aside id="sidebar" class="admin-sidebar" aria-label="Admin navigation">
    <a href="{{ route('admin.dashboard', absolute: false) }}" class="admin-brand">
        <span class="admin-brand-mark">◒</span><span>drypp</span><small>Admin</small>
    </a>
    <div class="admin-nav-label">Workspace</div>
    <nav class="admin-nav">
        <a href="{{ route('admin.dashboard', absolute: false) }}" class="{{ request()->routeIs('admin.dashboard') ? 'active' : '' }}"><span
                class="admin-nav-icon">▦</span>Dashboard</a>
        <a href="{{ route('admin.customers.index', absolute: false) }}"
            class="{{ request()->routeIs('admin.customers.*') ? 'active' : '' }}"><span
                class="admin-nav-icon">♙</span>Customers</a>
        <a href="{{ route('admin.payments.index', absolute: false) }}"
            class="{{ request()->routeIs('admin.payments.*') ? 'active' : '' }}"><span
                class="admin-nav-icon">＄</span>Payments</a>
        <a href="{{ route('admin.orders.index', absolute: false) }}"
            class="{{ request()->routeIs('admin.orders.*') ? 'active' : '' }}"><span
                class="admin-nav-icon">▤</span>Orders</a>
        <a href="{{ route('admin.refunds.index', absolute: false) }}"
            class="{{ request()->routeIs('admin.refunds.*') ? 'active' : '' }}"><span
                class="admin-nav-icon">↩</span>Refund requests</a>
        <a href="{{ route('admin.support.index', absolute: false) }}"
            class="{{ request()->routeIs('admin.support.*') ? 'active' : '' }}"><span
                class="admin-nav-icon">✉</span>Support tickets</a>
        <a href="{{ route('admin.notifications.index', absolute: false) }}"
            class="{{ request()->routeIs('admin.notifications.*') ? 'active' : '' }}"><span
                class="admin-nav-icon">◉</span>Notifications</a>
        <a href="{{ route('admin.activities.index', absolute: false) }}"
            class="{{ request()->routeIs('admin.activities.*') ? 'active' : '' }}"><span
                class="admin-nav-icon">≡</span>Admin activity</a>
    </nav>
    <div class="admin-nav-label" style="margin-top:18px">Services</div>
    <nav class="admin-nav">
        <a href="{{ route('admin.campaigns.index', absolute: false) }}"
            class="{{ request()->routeIs('admin.campaigns.*') ? 'active' : '' }}"><span
                class="admin-nav-icon">◉</span>Campaigns</a>
        <a href="{{ route('admin.packages.index', absolute: false) }}"
            class="{{ request()->routeIs('admin.packages.*') ? 'active' : '' }}"><span
                class="admin-nav-icon">◇</span>Manage Packages</a>
        <a href="{{ route('admin.smtps.index', absolute: false) }}"
            class="{{ request()->routeIs('admin.smtps.*') ? 'active' : '' }}"><span class="admin-nav-icon">⇄</span>SMTP
            Management</a>
        <a href="{{ route('admin.hosting.index', absolute: false) }}"
            class="{{ request()->routeIs('admin.hosting.index') ? 'active' : '' }}"><span
                class="admin-nav-icon">▤</span>Hosting Control Centre</a>
        <a href="{{ route('admin.hosting.packages', absolute: false) }}"
            class="{{ request()->routeIs('admin.hosting.packages*') ? 'active' : '' }}"><span
                class="admin-nav-icon">◇</span>Manage Hosting Packages</a>
        <a href="{{ route('admin.hosting.servers', absolute: false) }}"
            class="{{ request()->routeIs('admin.hosting.servers*') ? 'active' : '' }}"><span
                class="admin-nav-icon">▥</span>Server Configuration</a>
        <a href="{{ route('admin.domain-pricing.index', absolute: false) }}"
            class="{{ request()->routeIs('admin.domain-pricing.*') ? 'active' : '' }}"><span
                class="admin-nav-icon">◎</span>Domain Pricing</a>
        <a href="{{ route('admin.domains.index', absolute: false) }}"
            class="{{ request()->routeIs('admin.domains.*') ? 'active' : '' }}"><span
                class="admin-nav-icon">⌂</span>Domain Management</a>
        <a href="{{ route('admin.hosting.accounts', absolute: false) }}"
            class="{{ request()->routeIs('admin.hosting.accounts') ? 'active' : '' }}"><span
                class="admin-nav-icon">▣</span>Hosting Accounts</a>
        <a href="{{ route('admin.provisioning.index', absolute: false) }}"
            class="{{ request()->routeIs('admin.provisioning.*') ? 'active' : '' }}"><span
                class="admin-nav-icon">↻</span>Provisioning Queue</a>
        <a href="{{ route('admin.support-renewals.index', absolute: false) }}"
            class="{{ request()->routeIs('admin.support-renewals.*') ? 'active' : '' }}"><span
                class="admin-nav-icon">◷</span>Support & Renewals</a>
    </nav>
    <div class="admin-nav-label" style="margin-top:18px">Account</div>
    <nav class="admin-nav">
        <a href="{{ route('home', absolute: false) }}"><span class="admin-nav-icon">↗</span>View website</a>
    </nav>
    <div class="admin-sidebar-footer">
        <form method="POST" action="{{ route('logout', absolute: false) }}">@csrf<button type="submit" data-loading-text="Signing out..." class="admin-logout">↪ &nbsp;
                Sign out</button></form>
        <div style="padding:5px 12px 0">Drypp Admin · {{ date('Y') }}</div>
    </div>
    <button type="button" id="closeSidebar" aria-label="Close navigation" style="display:none">×</button>
</aside>

@extends('layouts.app')
@section('title', 'Hosting Control Centre')
@section('content')
    @push('styles')
        <style>
            .hosting-admin {
                --ha-ink: #172744;
                --ha-muted: #73819b;
                --ha-line: #e3eaf5;
                --ha-blue: #4169f5;
                color: var(--ha-ink)
            }

            .hosting-admin .ha-hero {
                position: relative;
                overflow: hidden;
                padding: 26px 28px;
                border-radius: 20px;
                background: radial-gradient(circle at 88% 10%, #4b6df4 0, transparent 28%), linear-gradient(115deg, #101d3a, #263e79);
                color: #fff;
                box-shadow: 0 16px 34px #172c5826;
                margin-bottom: 22px
            }

            .hosting-admin .ha-hero:after {
                content: "";
                position: absolute;
                width: 190px;
                height: 190px;
                border: 1px solid #ffffff20;
                border-radius: 50%;
                right: 9%;
                top: -110px;
                box-shadow: 0 0 0 25px #ffffff08, 0 0 0 50px #ffffff06
            }

            .hosting-admin .ha-eyebrow {
                font-size: 10px;
                font-weight: 800;
                letter-spacing: .14em;
                text-transform: uppercase;
                color: #a9c7ff
            }

            .hosting-admin .ha-hero h1 {
                font-size: clamp(24px, 3vw, 32px);
                line-height: 1.15;
                margin: 8px 0 7px;
                font-weight: 800;
                letter-spacing: -.04em;
                color: #fff
            }

            .hosting-admin .ha-hero p {
                margin: 0;
                color: #d3def5;
                font-size: 13px;
                max-width: 690px;
                line-height: 1.6
            }

            .hosting-admin .ha-section-label {
                font-size: 10px;
                text-transform: uppercase;
                letter-spacing: .13em;
                color: #8593ad;
                font-weight: 800;
                margin: 26px 0 10px
            }

            .hosting-admin .cards {
                display: grid;
                grid-template-columns: repeat(3, minmax(0, 1fr));
                gap: 14px;
                margin: 0 0 20px !important
            }

            .hosting-admin .cards>.card {
                position: relative;
                overflow: hidden;
                border: 1px solid var(--ha-line);
                border-radius: 16px;
                padding: 19px 20px;
                background: #fff;
                box-shadow: 0 7px 20px #182e5508;
                min-width: 0
            }

            .hosting-admin .cards>.card:before {
                content: "";
                position: absolute;
                left: 0;
                top: 0;
                bottom: 0;
                width: 4px;
                background: linear-gradient(#4169f5, #4ac8dd)
            }

            .hosting-admin .cards>.card .muted {
                font-size: 11px;
                font-weight: 700;
                color: #71809a
            }

            .hosting-admin .cards>.card .price {
                font-size: 29px;
                font-weight: 850;
                letter-spacing: -.05em;
                color: #142544;
                margin: 5px 0 0
            }

            .hosting-admin .grid2 {
                display: grid;
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 16px;
                margin-bottom: 16px
            }

            .hosting-admin .panel {
                background: #fff;
                border: 1px solid var(--ha-line);
                border-radius: 17px;
                padding: 22px;
                box-shadow: 0 8px 24px #182e5508;
                margin: 0 0 16px;
                min-width: 0
            }

            .hosting-admin .panel h2 {
                font-size: 16px;
                font-weight: 800;
                letter-spacing: -.025em;
                color: #182846;
                margin: 0 0 18px !important;
                display: flex;
                align-items: center;
                gap: 9px
            }

            .hosting-admin .panel h2:before {
                content: "";
                width: 5px;
                height: 18px;
                border-radius: 5px;
                background: linear-gradient(#4169f5, #4ac8dd)
            }

            .hosting-admin .adminform {
                display: grid;
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 13px 14px
            }

            .hosting-admin .field {
                min-width: 0
            }

            .hosting-admin .field.wide,
            .hosting-admin .adminform>.wide {
                grid-column: 1/-1
            }

            .hosting-admin .form-label {
                display: block;
                font-size: 11px;
                font-weight: 750;
                color: #53627e;
                margin: 0 0 6px
            }

            .hosting-admin .form-control {
                width: 100%;
                height: 42px;
                border: 1px solid #dce4f1;
                border-radius: 10px;
                background: #fbfcff;
                color: #1c2d4c;
                padding: 0 12px;
                font-family: inherit;
                font-size: 12px;
                font-weight: 500;
                outline: none;
                transition: border-color .18s, box-shadow .18s
            }

            .hosting-admin .form-control:focus {
                border-color: #6382fa;
                box-shadow: 0 0 0 3px #4169f51a;
                background: #fff
            }

            .hosting-admin .muted {
                color: var(--ha-muted)
            }

            .hosting-admin small.muted {
                display: block;
                font-size: 10px;
                line-height: 1.5;
                margin-top: 5px
            }

            .hosting-admin .checkrow {
                display: flex;
                align-items: center;
                gap: 9px;
                color: #53627e;
                font-size: 11px;
                font-weight: 650
            }

            .hosting-admin input[type=checkbox] {
                accent-color: #4169f5;
                width: 15px;
                height: 15px
            }

            .hosting-admin .btn {
                display: inline-flex;
                align-items: center;
                justify-content: center;
                min-height: 39px;
                padding: 0 16px;
                border-radius: 10px;
                font-size: 11px;
                font-weight: 800;
                border: 1px solid #dce5f3;
                cursor: pointer;
                transition: transform .15s, box-shadow .15s
            }

            .hosting-admin .btn:hover {
                transform: translateY(-1px);
                box-shadow: 0 7px 15px #14254414
            }

            .hosting-admin .btn-primary {
                background: linear-gradient(110deg, #4169f5, #3155dc);
                border-color: transparent;
                color: #fff;
                box-shadow: 0 7px 15px #4169f52b
            }

            .hosting-admin .btn-light {
                background: #f8faff;
                color: #31415e
            }

            .hosting-admin .table-wrap {
                width: 100%;
                overflow-x: auto;
                border: 1px solid #e7edf6;
                border-radius: 12px
            }

            .hosting-admin table {
                width: 100%;
                border-collapse: separate;
                border-spacing: 0;
                min-width: 660px;
                font-size: 11px;
                color: #4d5d79
            }

            .hosting-admin th {
                background: #f5f7fc;
                color: #75839d;
                text-transform: uppercase;
                letter-spacing: .08em;
                font-size: 9px;
                font-weight: 850;
                text-align: left;
                padding: 12px 13px;
                white-space: nowrap;
                border-bottom: 1px solid #e5ebf5
            }

            .hosting-admin td {
                padding: 13px;
                border-bottom: 1px solid #edf1f7;
                vertical-align: middle
            }

            .hosting-admin tbody tr:last-child td {
                border-bottom: 0
            }

            .hosting-admin tbody tr:hover {
                background: #fafbff
            }

            .hosting-admin td strong {
                color: #1b2b49
            }

            .hosting-admin .status {
                display: inline-flex;
                align-items: center;
                padding: 5px 9px;
                border-radius: 99px;
                background: #eaf0ff;
                color: #3458d8;
                font-size: 9px;
                font-weight: 800;
                white-space: nowrap
            }

            .hosting-admin .notice {
                padding: 13px 16px;
                border-radius: 12px;
                background: #eafaf3;
                color: #137b55;
                border: 1px solid #c7efdf;
                font-size: 12px;
                font-weight: 650;
                margin: 0 0 16px
            }

            .hosting-admin .ha-error {
                padding: 13px 16px;
                background: #fff1f1;
                color: #a32929;
                border: 1px solid #ffd9d9;
                border-radius: 12px;
                margin: 0 0 16px;
                font-size: 12px
            }

            @media(max-width:900px) {
                .hosting-admin .grid2 {
                    grid-template-columns: 1fr
                }

                .hosting-admin .cards {
                    grid-template-columns: repeat(3, minmax(0, 1fr))
                }
            }

            @media(max-width:620px) {
                .hosting-admin .ha-hero {
                    padding: 22px 19px
                }

                .hosting-admin .cards {
                    grid-template-columns: 1fr
                }

                .hosting-admin .adminform {
                    grid-template-columns: 1fr
                }

                .hosting-admin .field.wide,
                .hosting-admin .adminform>.wide {
                    grid-column: auto
                }

                .hosting-admin .panel {
                    padding: 17px
                }
            }
        </style>
    @endpush
    <div class="hosting-admin">
        <section class="ha-hero">
            <div class="ha-eyebrow">Infrastructure & services</div>
            <h1>Hosting Control Centre</h1>
            <p>Manage your hosting infrastructure, package limits, server capacity and domain pricing from one place.
                Provider credentials remain safely in your private environment configuration.</p>
        </section>
        <nav aria-label="Hosting administration pages" style="display:flex;gap:8px;flex-wrap:wrap;margin:0 0 18px">
            <a class="btn btn-light" href="{{ route('admin.hosting.packages') }}">Manage hosting packages</a>
            <a class="btn btn-light" href="{{ route('admin.hosting.servers') }}">Server configuration</a>
            <a class="btn btn-light" href="{{ route('admin.domain-pricing.index') }}">Domain pricing</a>
            <a class="btn btn-light" href="{{ route('admin.hosting.accounts') }}">Hosting accounts</a>
            <a class="btn btn-light" href="{{ route('admin.provisioning.index') }}">Provisioning queue</a>
        </nav>
        <div class="ha-section-label">Infrastructure overview</div>


        <div class="cards" style="margin:22px 0">
            <div class="card">
                <div class="muted">Servers</div>
                <div class="price">{{ $servers->count() }}</div>
            </div>
            <div class="card">
                <div class="muted">Hosting packages</div>
                <div class="price">{{ $packages->count() }}</div>
            </div>
            <div class="card">
                <div class="muted">Recent orders</div>
                <div class="price">{{ $orders->count() }}</div>
            </div>
        </div>
        <div class="ha-section-label">Configure servers and products</div>
        <div class="grid2">
            <section class="panel">
                <h2 style="margin-top:0">Add hosting server</h2>
                <form method="POST" action="{{ route('admin.hosting.servers.store') }}" class="adminform">@csrf<div
                        class="field"><label class="form-label">Server name</label><input class="form-control"
                            name="name" required placeholder="Verpex Shared 01"></div>
                    <div class="field"><label class="form-label">Provider</label><select class="form-control"
                            name="provider">
                            <option value="verpex">Verpex</option>
                            <option value="manual">Manual</option>
                            <option value="other">Other</option>
                        </select></div>
                    <div class="field"><label class="form-label">Hostname</label><input class="form-control"
                            name="hostname" placeholder="server.example.com"></div>
                    <div class="field"><label class="form-label">IP address</label><input class="form-control"
                            name="ip_address" placeholder="Optional"></div>
                    <div class="field"><label class="form-label">Maximum accounts</label><input class="form-control"
                            type="number" min="1" name="max_accounts" value="100" required></div>
                    <div class="field"><label class="form-label">Disk limit (GB)</label><input class="form-control"
                            type="number" min="1" name="disk_limit_gb" value="500" required></div>
                    <div class="field"><label class="form-label">Bandwidth limit (GB)</label><input class="form-control"
                            type="number" min="1" name="bandwidth_limit_gb" value="5000" required></div>
                    <div class="field wide"><label class="form-label">Per-package account capacity (JSON,
                            optional)</label><input class="form-control" name="package_capacity"
                            placeholder="{&quot;starter-hosting&quot;:50,&quot;business-hosting&quot;:20}"><small
                            class="muted">Map each hosting package slug to the maximum number of accounts on this
                            server.</small></div>
                    <div class="field"><label class="form-label">Notes</label><input class="form-control" name="notes"
                            placeholder="Internal notes"></div>
                    <div class="wide"><label class="checkrow"><input type="checkbox" name="is_active" value="1"
                                checked> Active and eligible for allocation</label></div>
                    <div class="wide"><button class="btn btn-primary">Save server</button></div>
                </form>
            </section>
            <section class="panel">
                <h2 style="margin-top:0">Add hosting package</h2>
                <form method="POST" action="{{ route('admin.hosting.packages.store') }}" class="adminform">@csrf<div
                        class="field"><label class="form-label">Package name</label><input class="form-control"
                            name="name" required placeholder="Business"></div>
                    <div class="field"><label class="form-label">Exact WHM package name</label><input class="form-control"
                            name="whm_package_name" required maxlength="100" pattern="[A-Za-z0-9_-]+"
                            placeholder="Use the package name configured in Verpex WHM"></div>
                    <div class="field"><label class="form-label">Price (USD / year)</label><input class="form-control"
                            type="number" min="0.01" step="0.01" name="price_usd" required placeholder="50.00">
                    </div>
                    <div class="field"><label class="form-label">Billing cycle</label><select class="form-control"
                            name="billing_cycle">
                            <option value="yearly">Yearly</option>
                            <option value="monthly">Monthly</option>
                            <option value="quarterly">Quarterly</option>
                        </select></div>
                    <div class="field"><label class="form-label">Storage (GB)</label><input class="form-control"
                            type="number" min="1" name="disk_space_gb" value="10" required></div>
                    <div class="field"><label class="form-label">Bandwidth (GB)</label><input class="form-control"
                            type="number" min="1" name="bandwidth_gb" value="100" required></div>
                    <div class="field"><label class="form-label">Email accounts</label><input class="form-control"
                            type="number" min="0" name="email_accounts" value="10" required></div>
                    <div class="field"><label class="form-label">Addon domains</label><input class="form-control"
                            type="number" min="0" name="addon_domains" value="1" required></div>
                    <div class="field"><label class="form-label">Databases</label><input class="form-control"
                            type="number" min="0" name="databases" value="5" required></div>
                    <div class="field"><label class="form-label">Max accounts/server</label><input class="form-control"
                            type="number" min="1" name="max_accounts_per_server" value="100" required></div>
                    <div class="wide"><label class="form-label">Description</label><input class="form-control"
                            name="description" placeholder="Ideal for a small business website"></div>
                    <div class="wide"><label class="checkrow"><input type="checkbox" name="free_website_enabled"
                                value="1" checked> Include free standard website offer</label></div>
                    <div class="wide"><label class="checkrow"><input type="checkbox" name="is_active" value="1"
                                checked> Publish package</label></div>
                    <div class="wide"><button class="btn btn-primary">Create package</button></div>
                </form>
            </section>
        </div>
        <section class="panel">
            <h2 style="margin-top:0">Hosting servers</h2>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Server</th>
                            <th>Provider</th>
                            <th>Host</th>
                            <th>Accounts used</th>
                            <th>Capacity</th>
                            <th>Package limits</th>
                            <th>Status</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($servers as $server)
                            <tr>
                                <td><strong>{{ $server->name }}</strong></td>
                                <td>{{ ucfirst($server->provider) }}</td>
                                <td>{{ $server->hostname ?: '—' }}</td>
                                <td>{{ $server->accounts_count }}</td>
                                <td>{{ $server->max_accounts }}</td>
                                <td>{{ $server->package_capacity ? json_encode($server->package_capacity) : 'Default package limits' }}
                                </td>
                                <td><span class="status">{{ $server->is_active ? 'Active' : 'Inactive' }}</span></td>
                                <td>
                                    <form method="POST" action="{{ route('admin.hosting.servers.toggle', $server) }}">
                                        @csrf @method('PATCH')<button
                                            class="btn btn-light">{{ $server->is_active ? 'Disable' : 'Enable' }}</button>
                                    </form>
                                </td>
                        </tr>@empty<tr>
                                <td colspan="8">No servers configured yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
        <section class="panel">
            <h2>Server capacity</h2>
            @if ($servers->isEmpty())
                <p class="muted">Capacity will appear after at least one hosting server is configured.</p>
            @else
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Server</th>
                                <th>Active / pending accounts</th>
                                <th>Awaiting-payment reservations</th>
                                <th>Effective capacity</th>
                                <th>Utilization</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($servers as $server)
                                @php
                                    $used = $server->active_accounts_count + $server->awaiting_orders_count;
                                    $utilization = min(100, (int) round(($used / max(1, $server->max_accounts)) * 100));
                                @endphp
                                <tr>
                                    <td><strong>{{ $server->name }}</strong></td>
                                    <td>{{ $server->active_accounts_count }}</td>
                                    <td>{{ $server->awaiting_orders_count }}</td>
                                    <td>{{ $used }} / {{ $server->max_accounts }}</td>
                                    <td>
                                        <div aria-label="{{ $utilization }} percent capacity used"
                                            style="height:8px;min-width:100px;border-radius:99px;background:#e8edf6;overflow:hidden">
                                            <span
                                                style="display:block;width:{{ $utilization }}%;height:100%;background:#4169f5"></span>
                                        </div><small>{{ $utilization }}%</small>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
        <section class="panel">
            <h2 style="margin-top:0">Hosting packages</h2>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Package</th>
                            <th>Price</th>
                            <th>Storage</th>
                            <th>Bandwidth</th>
                            <th>Accounts/server</th>
                            <th>Free website</th>
                            <th>Status</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($packages as $package)
                            <tr>
                                <td><strong>{{ $package->name }}</strong>
                                    <div class="muted">{{ $package->billing_cycle }}</div>
                                </td>
                                <td>${{ number_format((float) $package->price_usd, 2) }}</td>
                                <td>{{ $package->disk_space_gb }} GB</td>
                                <td>{{ $package->bandwidth_gb }} GB</td>
                                <td>{{ $package->max_accounts_per_server }}</td>
                                <td>{{ $package->free_website_enabled ? 'Yes' : 'No' }}</td>
                                <td><span class="status">{{ $package->is_active ? 'Published' : 'Hidden' }}</span></td>
                                <td>
                                    <form method="POST" action="{{ route('admin.hosting.packages.toggle', $package) }}">
                                        @csrf @method('PATCH')<button
                                            class="btn btn-light">{{ $package->is_active ? 'Hide' : 'Publish' }}</button>
                                    </form>
                                </td>
                        </tr>@empty<tr>
                                <td colspan="8">No packages configured yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
        <div class="grid2">
            <section class="panel">
                <h2>Domain pricing & markup</h2>
                <p class="muted" style="font-size:13px">Configure fallback registrar estimates and your customer-facing
                    markup. Live Porkbun pricing is checked during domain search and checkout.</p>
                <form method="POST" action="{{ route('admin.hosting.domain-pricing.store') }}" class="adminform">@csrf
                    <div class="field"><label class="form-label">Extension</label><input class="form-control"
                            name="extension" placeholder=".com" required></div>
                    <div class="field"><label class="form-label">Registration cost (NGN)</label><input
                            class="form-control" name="registration_cost_ngn" type="number" min="0"
                            value="0" required></div>
                    <div class="field"><label class="form-label">Renewal cost (NGN)</label><input class="form-control"
                            name="renewal_cost_ngn" type="number" min="0" value="0" required></div>
                    <div class="field"><label class="form-label">Fixed markup (NGN)</label><input class="form-control"
                            name="markup_ngn" type="number" min="0" value="0" required></div>
                    <div class="field"><label class="form-label">Markup (%)</label><input class="form-control"
                            name="markup_percent" type="number" min="0" max="100" value="0" required>
                    </div>
                    <div class="wide"><label class="checkrow"><input type="checkbox" name="is_active" value="1"
                                checked> Active</label></div>
                    <div class="wide"><button class="btn btn-primary" type="submit">Save domain pricing</button></div>
                </form>
                @if ($domainPricing->isNotEmpty())
                    <div class="table-wrap" style="margin-top:16px">
                        <table>
                            <thead>
                                <tr>
                                    <th>TLD</th>
                                    <th>Registration cost</th>
                                    <th>Markup</th>
                                    <th>Estimated sell price</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($domainPricing as $price)
                                    <tr>
                                        <td>{{ $price->extension }}</td>
                                        <td>NGN {{ number_format($price->registration_cost_ngn) }}</td>
                                        <td>{{ $price->markup_percent }}%</td>
                                        <td><strong>NGN {{ number_format($price->sellingPrice()) }}</strong></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <p class="muted">No domain pricing rules have been configured.</p>
                @endif
            </section>
            <section class="panel">
                <h2>Recent orders</h2>
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Order</th>
                                <th>Customer</th>
                                <th>Domain</th>
                                <th>Server reservation</th>
                                <th>Amount</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($orders as $order)
                                <tr>
                                    <td>{{ $order->order_number }}</td>
                                    <td>{{ $order->user?->email ?: '—' }}</td>
                                    <td>{{ $order->domain_name ?: '—' }}</td>
                                    <td>{{ $order->hosting_server_id ? 'Reserved' : 'Unassigned' }}</td>
                                    <td>{{ $order->formattedAmount() }}</td>
                                    <td><span class="status">{{ str_replace('_', ' ', ucfirst($order->status)) }}</span>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6">No orders yet.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        </div>

        <section class="panel">
            <h2>WHM package mapping</h2>
            <p class="muted" style="font-size:13px">Drypp packages must map to an existing WHM package name before
                automated provisioning can succeed.</p>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Drypp package</th>
                            <th>WHM package</th>
                            <th>Status</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($packages as $package)
                            <tr>
                                <td><strong>{{ $package->name }}</strong></td>
                                <td>{{ $package->whm_package_name ?: 'Not mapped' }}</td>
                                <td><span
                                        class="status">{{ $package->whm_package_name ? 'Mapped' : 'Mapping required' }}</span>
                                </td>
                                <td><a class="btn btn-light" href="{{ route('admin.hosting.packages') }}">Manage
                                        mapping</a></td>
                        </tr>@empty<tr>
                                <td colspan="4">No hosting packages configured.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
        <section class="panel">
            <h2>Hosting account provisioning status</h2>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Domain</th>
                            <th>Customer</th>
                            <th>Package</th>
                            <th>Server</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($provisioningAccounts as $account)
                            <tr>
                                <td><strong>{{ $account->domain_name }}</strong></td>
                                <td>{{ $account->user?->email ?: '—' }}</td>
                                <td>{{ $account->package?->name ?: '—' }}</td>
                                <td>{{ $account->server?->name ?: 'Unassigned' }}</td>
                                <td><span class="status">{{ str_replace('_', ' ', ucfirst($account->status)) }}</span></td>
                        </tr>@empty<tr>
                                <td colspan="5">No hosting accounts are awaiting provisioning.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
        <section class="panel">
            <h2>Provisioning failures</h2>
            @if ($failedAccounts->isEmpty())
            <p class="muted">No failed provisioning requests.</p>@else<div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Domain</th>
                                <th>Customer</th>
                                <th>Package</th>
                                <th>Last error</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($failedAccounts as $account)
                                <tr>
                                    <td><strong>{{ $account->domain_name }}</strong></td>
                                    <td>{{ $account->user?->email ?: '—' }}</td>
                                    <td>{{ $account->package?->name ?: '—' }}</td>
                                    <td>{{ \Illuminate\Support\Str::limit(data_get($account->provider_metadata, 'last_error', data_get($account->provider_metadata, 'dispatch_error', 'Provisioning failed.')), 100) }}
                                    </td>
                                    <td>
                                        <form method="POST" action="{{ route('admin.provisioning.retry', $account) }}"
                                            onsubmit="return confirm('Queue this hosting provisioning job again?')">
                                            @csrf<button class="btn btn-primary" type="submit">Retry</button></form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

    </div>
@endsection

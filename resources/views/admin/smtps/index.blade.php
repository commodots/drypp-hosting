@extends('layouts.app')
@section('title', 'SMTP Management')
@section('content')
    <div class="space-y-6">
        <div class="admin-page-heading">
            <div>
                <h1>SMTP servers</h1>
                <p>Configure and monitor the email providers available to campaigns and transactional messages.</p>
            </div>
        </div>

        <section class="admin-panel">
            <h2>Add new server</h2>
            <form action="{{ route('admin.smtps.store') }}" method="POST" class="space-y-5">
                @csrf
                <div class="grid grid-cols-1 gap-4 md:grid-cols-4">
                    <input type="text" name="name" placeholder="Server Name (e.g. Mailgun)"
                        class="rounded-lg border-slate-300 px-3 py-2 focus:border-blue-500 focus:ring-blue-500" required>
                    <select name="type" id="smtpType"
                        class="rounded-lg border-slate-300 px-3 py-2 focus:border-blue-500 focus:ring-blue-500" required>
                        <option value="smtp" {{ old('type') == 'smtp' ? 'selected' : '' }}>SMTP</option>
                        <option value="sendgrid" {{ old('type') == 'sendgrid' ? 'selected' : '' }}>SendGrid</option>
                        <option value="ses" {{ old('type') == 'ses' ? 'selected' : '' }}>Amazon SES</option>
                    </select>
                    <input type="number" name="daily_limit" placeholder="Daily Limit"
                        class="rounded-lg border-slate-300 px-3 py-2 focus:border-blue-500 focus:ring-blue-500" required>
                    <label class="flex items-center gap-2 text-sm font-medium text-slate-700">
                        <input type="checkbox" name="is_transactional" value="1"
                            class="h-4 w-4 rounded border-slate-300 text-blue-600 focus:ring-blue-500"> Transactional
                    </label>
                </div>

                <div class="grid grid-cols-1 gap-4 md:grid-cols-3 smtp-smtp-fields">
                    <input type="text" name="host" placeholder="Host IP / URL"
                        class="rounded-lg border-slate-300 px-3 py-2 focus:border-blue-500 focus:ring-blue-500">
                    <input type="text" name="port" placeholder="Port"
                        class="rounded-lg border-slate-300 px-3 py-2 focus:border-blue-500 focus:ring-blue-500">
                    <input type="text" name="username" placeholder="Username"
                        class="rounded-lg border-slate-300 px-3 py-2 focus:border-blue-500 focus:ring-blue-500">
                    <input type="password" name="password" placeholder="Password"
                        class="rounded-lg border-slate-300 px-3 py-2 focus:border-blue-500 focus:ring-blue-500">
                    <select name="encryption"
                        class="rounded-lg border-slate-300 px-3 py-2 focus:border-blue-500 focus:ring-blue-500">
                        <option value="tls">TLS</option>
                        <option value="ssl">SSL</option>
                        <option value="none">None</option>
                    </select>
                </div>

                <div class="smtp-sendgrid-fields hidden">
                    <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
                        <input type="text" name="api_key" placeholder="SendGrid API Key"
                            class="rounded-lg border-slate-300 px-3 py-2 focus:border-blue-500 focus:ring-blue-500">
                        <input type="text" name="region" placeholder="Region (optional)"
                            class="rounded-lg border-slate-300 px-3 py-2 focus:border-blue-500 focus:ring-blue-500">
                    </div>
                </div>

                <div class="smtp-ses-fields hidden">
                    <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
                        <input type="text" name="access_key" placeholder="AWS Access Key"
                            class="rounded-lg border-slate-300 px-3 py-2 focus:border-blue-500 focus:ring-blue-500">
                        <input type="password" name="secret_key" placeholder="AWS Secret Key"
                            class="rounded-lg border-slate-300 px-3 py-2 focus:border-blue-500 focus:ring-blue-500">
                        <input type="text" name="region" placeholder="AWS Region"
                            class="rounded-lg border-slate-300 px-3 py-2 focus:border-blue-500 focus:ring-blue-500">
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-3">
                    <label class="flex items-center gap-2 text-sm font-medium text-slate-700">
                        <input type="checkbox" name="warmup_enabled" value="1"
                            class="h-4 w-4 rounded border-slate-300 text-blue-600 focus:ring-blue-500"> Enable Warmup
                    </label>
                    <span class="text-xs text-slate-500">Enable SMTP warmup for this server.</span>
                </div>

                <button class="admin-button admin-button-primary">Add Server</button>
            </form>
        </section>

        <section class="admin-panel !p-0">
            <div class="border-b border-slate-200 px-5 py-4">
                <h2 class="!mb-0">Configured servers</h2>
            </div>
            <div class="admin-table-wrap !border-0 !rounded-none">
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Type</th>
                            <th>Host / Provider</th>
                            <th>Limit</th>
                            <th>Transactional</th>
                            <th>Warmup</th>
                            <th class="text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($servers as $server)
                            <tr>
                                <td><strong>{{ $server->name }}</strong></td>
                                <td>{{ ucfirst($server->type ?? 'smtp') }}</td>
                                <td class="font-mono text-xs">
                                    {{ $server->host ?? ($server->type === 'sendgrid' ? 'SendGrid' : ($server->type === 'ses' ? 'Amazon SES' : 'N/A')) }}
                                </td>
                                <td>{{ number_format($server->daily_limit) }}</td>
                                <td>{{ $server->is_transactional ? 'Yes' : 'No' }}</td>
                                <td>{{ $server->warmup_enabled ? 'Yes' : 'No' }}</td>
                                <td class="text-right">
                                    <form action="{{ route('admin.smtps.destroy', $server) }}" method="POST"
                                        onsubmit="return confirm('Remove this SMTP server? Existing campaigns using it may be affected.')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="admin-button admin-button-danger">Remove</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7"><div class="admin-empty">No servers added yet.</div></td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    <script>
        function toggleServerFields() {
            const typeSelect = document.getElementById('smtpType');
            const smtpFields = document.querySelectorAll('.smtp-smtp-fields');
            const sendgridFields = document.querySelectorAll('.smtp-sendgrid-fields');
            const sesFields = document.querySelectorAll('.smtp-ses-fields');

            const selectedType = typeSelect.value;

            smtpFields.forEach(el => el.classList.toggle('hidden', selectedType !== 'smtp'));
            sendgridFields.forEach(el => el.classList.toggle('hidden', selectedType !== 'sendgrid'));
            sesFields.forEach(el => el.classList.toggle('hidden', selectedType !== 'ses'));
        }

        document.addEventListener('DOMContentLoaded', function () {
            const typeSelect = document.getElementById('smtpType');
            if (!typeSelect) return;
            typeSelect.addEventListener('change', toggleServerFields);
            toggleServerFields();
        });
    </script>
@endsection

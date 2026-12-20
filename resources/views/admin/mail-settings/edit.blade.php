@extends('layouts.app')

@section('title', 'Mail (SMTP) Settings')

@section('content')
<div class="container-fluid">
    <x-breadcrumb :items="[['label' => 'Admin', 'url' => route('admin.dashboard')], ['label' => 'Settings'], ['label' => 'Mail (SMTP)']]" />

    <div class="app-hero-card p-4 mb-4">
        <div class="d-flex align-items-center gap-3">
            <span class="app-stat-icon" style="width:46px;height:46px;border-radius:15px;font-size:20px;"><i class="bi bi-envelope-at" aria-hidden="true"></i></span>
            <div>
                <div class="app-hero-eyebrow">Admin / Settings</div>
                <h3 class="app-hero-title mb-0">Mail (SMTP) Settings</h3>
                <div class="text-muted small">All emails from the system (daily production summary, approvals, bookings) are sent with these details.</div>
            </div>
        </div>
    </div>

    <x-flash />
    @if(! $s['enabled'] && in_array($driver, ['log', 'array'], true))
        <div class="alert alert-warning border-0 shadow-sm rounded-3"><b>Mail is not connected.</b> The server only writes mails to a log file, so nobody receives them. Fill the form below, tick "Use these settings" and save.</div>
    @elseif($s['enabled'])
        <div class="alert alert-success border-0 shadow-sm rounded-3">Using these settings: <b>{{ $s['host'] }}:{{ $s['port'] }}</b>. Send a test mail below to confirm they work.</div>
    @endif

    <div class="row g-4">
        <div class="col-xl-7">
            <form method="POST" action="{{ route('admin.mail-settings.update') }}" class="card border-0 shadow-sm" style="border-radius:var(--gx-radius);">
                @csrf @method('PUT')
                <div class="card-body p-4">
                    <h5 class="mb-3">SMTP server</h5>
                    <div class="form-check form-switch mb-3">
                        <input class="form-check-input" type="checkbox" role="switch" id="enabled" name="enabled" value="1" @checked(old('enabled', $s['enabled']))>
                        <label class="form-check-label fw-semibold" for="enabled">Use these settings to send mail</label>
                    </div>
                    <div class="row g-3">
                        <div class="col-md-8"><label class="form-label fw-semibold" for="host">SMTP host</label><input id="host" name="host" class="form-control" value="{{ old('host', $s['host']) }}" placeholder="smtp.office365.com"></div>
                        <div class="col-md-4"><label class="form-label fw-semibold" for="port">Port</label><input id="port" type="number" name="port" class="form-control" value="{{ old('port', $s['port']) }}" required></div>
                        <div class="col-md-6"><label class="form-label fw-semibold" for="encryption">Security</label>
                            <select id="encryption" name="encryption" class="form-select">
                                @foreach(['tls' => 'TLS / STARTTLS (usually port 587)', 'ssl' => 'SSL (usually port 465)', 'none' => 'None (usually port 25)'] as $k => $l)<option value="{{ $k }}" @selected(old('encryption', $s['encryption']) === $k)>{{ $l }}</option>@endforeach
                            </select></div>
                        <div class="col-md-6"><label class="form-label fw-semibold" for="username">Username</label><input id="username" name="username" class="form-control" value="{{ old('username', $s['username']) }}" autocomplete="off"></div>
                        <div class="col-md-6"><label class="form-label fw-semibold" for="password">Password</label><input id="password" type="password" name="password" class="form-control" autocomplete="new-password" placeholder="{{ $s['has_password'] ? 'Saved. Leave blank to keep it.' : '' }}">
                            @if($s['has_password'])<div class="form-check mt-1"><input class="form-check-input" type="checkbox" id="clear_password" name="clear_password" value="1"><label class="form-check-label small" for="clear_password">Remove saved password</label></div>@endif</div>
                        <div class="col-md-6"></div>
                        <div class="col-md-6"><label class="form-label fw-semibold" for="from_address">From email</label><input id="from_address" type="email" name="from_address" class="form-control" value="{{ old('from_address', $s['from_address']) }}" placeholder="reports@humanaapparels.com"></div>
                        <div class="col-md-6"><label class="form-label fw-semibold" for="from_name">From name</label><input id="from_name" name="from_name" class="form-control" value="{{ old('from_name', $s['from_name']) }}" placeholder="HAPL Threadloop"></div>
                    </div>
                    <div class="form-text mt-2">The password is stored encrypted and is never shown again.</div>
                </div>
                <div class="card-footer bg-white border-0 px-4 pb-4"><button class="btn btn-primary"><i class="bi bi-check2-circle me-1" aria-hidden="true"></i>Save settings</button></div>
            </form>
        </div>
        <div class="col-xl-5">
            <form method="POST" action="{{ route('admin.mail-settings.test') }}" class="card border-0 shadow-sm mb-3" style="border-radius:var(--gx-radius);">
                @csrf
                <div class="card-body p-4">
                    <h5 class="mb-1">Send a test mail</h5>
                    <p class="text-muted small">Save the settings first, then send a test to your own address.</p>
                    <label class="form-label fw-semibold" for="test_to">Send to</label>
                    <input id="test_to" type="email" name="test_to" class="form-control mb-3" value="{{ old('test_to', auth()->user()->email) }}" required>
                    <button class="btn btn-outline-primary"><i class="bi bi-send me-1" aria-hidden="true"></i>Send test mail</button>
                </div>
            </form>
            <div class="card border-0 shadow-sm" style="border-radius:var(--gx-radius);"><div class="card-body p-4 small text-muted">
                <b class="text-body">Common settings</b>
                <ul class="mb-0 mt-2"><li>Office 365: smtp.office365.com, port 587, TLS</li><li>Gmail: smtp.gmail.com, port 587, TLS (use an App Password)</li><li>Company mail server: ask IT for host, port and security</li></ul>
            </div></div>
        </div>
    </div>
</div>
@endsection

@extends('layouts.app')

@section('title', 'My account')

@section('content')
@php
    $err = fn (string $bag, string $field) => $errors->getBag($bag)->first($field);
@endphp
<div class="dash bk">
    <x-ix.head title="My account">
        Signed in as <strong>{{ $user->email }}</strong>. Keep your sign-in safe: customers' ID proofs and payments are behind it.
    </x-ix.head>

    @if ($user->isCompanyAdmin() && ! $user->hasTwoFactor())
        <p class="fm-warn acc-tip">You are an admin. Switching on two-step login below means a stolen password alone cannot open your company's data.</p>
    @endif

    <div class="bk-grid is-even">
        <div class="bk-col">
            <section class="dash-panel is-bookings" aria-labelledby="pw-title">
                <x-dash.panel-head id="pw-title" icon="people" title="Your password" sub="Other devices are signed out when you change it" />
                <form method="POST" action="{{ route('account.password') }}" class="acc-form">
                    @csrf
                    @method('PUT')
                    <label class="bk-label">Current password
                        <input type="password" name="current_password" required autocomplete="current-password" class="bk-input">
                    </label>
                    @if ($m = $err('password', 'current_password')) <p class="fm-error">{{ $m }}</p> @endif
                    <label class="bk-label">New password
                        <input type="password" name="password" required minlength="10" autocomplete="new-password" class="bk-input">
                        <small>At least 10 characters, with letters and numbers.</small>
                    </label>
                    @if ($m = $err('password', 'password')) <p class="fm-error">{{ $m }}</p> @endif
                    <label class="bk-label">Type it again
                        <input type="password" name="password_confirmation" required minlength="10" autocomplete="new-password" class="bk-input">
                    </label>
                    <div class="bk-form-end"><button type="submit" class="bk-btn is-main">Change password</button></div>
                </form>
            </section>

            <section class="dash-panel is-neutral" id="devices" aria-labelledby="dev-title">
                <x-dash.panel-head id="dev-title" icon="people" title="Signed in on"
                    :sub="$sessions->count() >= 20 ? 'The 20 most recent' : 'Devices that used your account'" />
                @if ($sessions->isEmpty())
                    <p class="dash-none">Only this device.</p>
                @else
                    <ul class="acc-devices">
                        @foreach ($sessions as $session)
                            <li>
                                <span><b>{{ $session['device'] }}</b>@if ($session['current']) <span class="ix-tag hue-green">This device</span>@endif
                                    <small>{{ $session['ip'] ?? 'Unknown place' }} · {{ $session['current'] ? 'Now' : 'Last used '.$session['last']->diffForHumans() }}</small></span>
                            </li>
                        @endforeach
                    </ul>
                @endif
                <details class="bk-fold acc-fold" @if ($errors->getBag('sessions')->any()) open @endif>
                    <summary class="bk-text-btn is-danger">Lost a phone, or used a shared computer? Sign out everywhere else</summary>
                    <form method="POST" action="{{ route('account.sessions.destroy') }}" class="acc-form">
                        @csrf
                        @method('DELETE')
                        <label class="bk-label">Your password
                            <input type="password" name="current_password" required autocomplete="current-password" class="bk-input">
                        </label>
                        @if ($m = $err('sessions', 'current_password')) <p class="fm-error">{{ $m }}</p> @endif
                        <div class="bk-form-end"><button type="submit" class="bk-btn is-danger">Sign out other devices</button></div>
                    </form>
                </details>
            </section>
        </div>

        <div class="bk-col">
            <section class="dash-panel is-invoices" id="two-factor" aria-labelledby="tf-title">
                <x-dash.panel-head id="tf-title" icon="checklist" title="Two-step login" :tag="$user->hasTwoFactor() ? null : 'Optional'"
                    :sub="$user->hasTwoFactor() ? 'On since '.$user->two_factor_confirmed_at->format('j M Y') : 'After your password, a code from an app on your phone'" />

                @if ($recoveryCodes)
                    <div class="acc-codes">
                        <p><b>Recovery codes.</b> Write them down or save them somewhere safe. Each works once, if you lose your phone. They are not shown again.</p>
                        <ul>@foreach ($recoveryCodes as $code)<li>{{ $code }}</li>@endforeach</ul>
                    </div>
                @endif

                @if ($user->hasTwoFactor())
                    <p class="acc-text">Signing in needs your password and the 6-digit code from your authenticator app. {{ count($user->two_factor_recovery_codes ?? []) }} recovery {{ Str::plural('code', count($user->two_factor_recovery_codes ?? [])) }} left.</p>
                    <details class="bk-fold acc-fold" @if ($errors->getBag('recovery')->any()) open @endif>
                        <summary class="bk-text-btn">Make new recovery codes</summary>
                        <form method="POST" action="{{ route('account.recovery-codes') }}" class="acc-form">
                            @csrf
                            <label class="bk-label">Your password
                                <input type="password" name="current_password" required autocomplete="current-password" class="bk-input">
                            </label>
                            @if ($m = $err('recovery', 'current_password')) <p class="fm-error">{{ $m }}</p> @endif
                            <div class="bk-form-end"><button type="submit" class="bk-btn">Make new codes</button></div>
                        </form>
                    </details>
                    <details class="bk-fold acc-fold" @if ($errors->getBag('twoFactorOff')->any()) open @endif>
                        <summary class="bk-text-btn is-danger">Switch two-step login off</summary>
                        <form method="POST" action="{{ route('account.two-factor.disable') }}" class="acc-form">
                            @csrf
                            @method('DELETE')
                            <label class="bk-label">Your password
                                <input type="password" name="current_password" required autocomplete="current-password" class="bk-input">
                            </label>
                            @if ($m = $err('twoFactorOff', 'current_password')) <p class="fm-error">{{ $m }}</p> @endif
                            <div class="bk-form-end"><button type="submit" class="bk-btn is-danger">Switch it off</button></div>
                        </form>
                    </details>
                @elseif ($pendingSecret)
                    <ol class="acc-steps">
                        <li>Install an authenticator app on your phone: Google Authenticator or Microsoft Authenticator are free.</li>
                        <li>In the app, add an account and scan this code.
                            <div class="acc-qr" role="img" aria-label="QR code for your authenticator app">{!! $pendingQr !!}</div>
                            <small>Cannot scan? Type this key instead: <code class="acc-key">{{ trim(chunk_split($pendingSecret, 4, ' ')) }}</code></small>
                        </li>
                        <li>Type the 6-digit code the app shows.</li>
                    </ol>
                    <form method="POST" action="{{ route('account.two-factor.confirm') }}" class="acc-form">
                        @csrf
                        <label class="bk-label">Code from the app
                            <input name="code" inputmode="numeric" autocomplete="one-time-code" required maxlength="10" placeholder="123456" class="bk-input is-big">
                        </label>
                        @if ($m = $err('twoFactor', 'code')) <p class="fm-error">{{ $m }}</p> @endif
                        <div class="bk-form-end"><button type="submit" class="bk-btn is-main">Switch it on</button></div>
                    </form>
                @else
                    <p class="acc-text">Even if someone learns your password, they cannot sign in without your phone. It takes two minutes to set up.</p>
                    <form method="POST" action="{{ route('account.two-factor.start') }}" class="acc-form">
                        @csrf
                        <div class="bk-form-end"><button type="submit" class="bk-btn is-main">Set up two-step login</button></div>
                    </form>
                @endif
            </section>
        </div>
    </div>
</div>
@endsection

@extends('layouts.app')

@section('title', 'Profile & security')

@section('content')
    {{-- Profile picture --}}
    <div class="card">
        <h2>Profile picture</h2>

        <div class="row">
            @if ($user->avatarUrl())
                <img class="avatar" src="{{ $user->avatarUrl() }}" alt="Your profile picture" width="96" height="96">
            @else
                <div class="avatar" aria-hidden="true"></div>
            @endif

            <form method="POST" action="{{ route('avatar.update') }}" enctype="multipart/form-data" style="flex:1; min-width:240px">
                @csrf
                <label for="avatar">Upload a new picture</label>
                <input id="avatar" type="file" name="avatar" accept="image/jpeg,image/png,image/webp" required>
                <div class="hint">JPEG, PNG or WebP, up to 4 MB. It will be cropped to a 512 × 512 square.</div>
                @error('avatar') <div class="error">{{ $message }}</div> @enderror
                <button type="submit">Upload</button>
            </form>
        </div>
    </div>

    {{-- Two-factor authentication (Fortify endpoints) --}}
    <div class="card">
        <h2>Two-factor authentication</h2>

        @if (! $user->two_factor_secret)
            <p>Add a second step to logging in: a 6-digit code from an authenticator app such as Google Authenticator, 1Password or Authy.</p>
            <form method="POST" action="{{ url('/user/two-factor-authentication') }}">
                @csrf
                <button type="submit">Turn on two-factor authentication</button>
            </form>

        @elseif (! $user->two_factor_confirmed_at)
            <p>Scan this QR code with your authenticator app, then enter the 6-digit code it shows.</p>
            <div class="qr">{!! $user->twoFactorQrCodeSvg() !!}</div>
            <p class="hint">Can't scan it? Setup key: <code>{{ decrypt($user->two_factor_secret) }}</code></p>

            <form method="POST" action="{{ url('/user/confirmed-two-factor-authentication') }}">
                @csrf
                <label for="code">Code</label>
                <input id="code" type="text" name="code" inputmode="numeric" pattern="[0-9]*" maxlength="6" autocomplete="one-time-code" required>
                @php $codeError = $errors->confirmTwoFactorAuthentication->first('code') ?: $errors->first('code'); @endphp
                @if ($codeError) <div class="error">{{ $codeError }}</div> @endif
                <button type="submit">Confirm and turn on</button>
            </form>

            <form method="POST" action="{{ url('/user/two-factor-authentication') }}">
                @csrf
                @method('DELETE')
                <button type="submit" class="secondary">Cancel</button>
            </form>

        @else
            <p>Two-factor authentication is <strong>on</strong>.</p>

            <details @if (in_array(session('status'), ['two-factor-authentication-confirmed', 'recovery-codes-generated'], true)) open @endif>
                <summary>Recovery codes</summary>
                <p class="hint">Each code works once if you lose your phone. Keep them in a password manager.</p>
                <ul class="codes">
                    @foreach ((array) $user->recoveryCodes() as $code)
                        <li>{{ $code }}</li>
                    @endforeach
                </ul>
                <form method="POST" action="{{ url('/user/two-factor-recovery-codes') }}">
                    @csrf
                    <button type="submit" class="secondary">Generate new recovery codes</button>
                </form>
            </details>

            <form method="POST" action="{{ url('/user/two-factor-authentication') }}">
                @csrf
                @method('DELETE')
                <button type="submit" class="danger">Turn off two-factor authentication</button>
            </form>
        @endif
    </div>
@endsection

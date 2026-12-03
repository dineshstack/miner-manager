@extends('layouts.app')

@section('title', 'Two-factor authentication')

@section('content')
    <div class="card narrow">
        <h1>Two-factor authentication</h1>
        <p class="hint">Enter the 6-digit code from your authenticator app.</p>

        <form method="POST" action="{{ url('/two-factor-challenge') }}">
            @csrf

            <label for="code">Authentication code</label>
            <input id="code" type="text" name="code" inputmode="numeric" pattern="[0-9]*" maxlength="6" autocomplete="one-time-code" autofocus>
            @error('code') <div class="error">{{ $message }}</div> @enderror

            <button type="submit">Verify</button>
        </form>

        <details style="margin-top:18px">
            <summary>Lost your device? Use a recovery code</summary>
            <form method="POST" action="{{ url('/two-factor-challenge') }}">
                @csrf
                <label for="recovery_code">Recovery code</label>
                <input id="recovery_code" type="text" name="recovery_code" autocomplete="off">
                @error('recovery_code') <div class="error">{{ $message }}</div> @enderror
                <button type="submit" class="secondary">Use recovery code</button>
            </form>
        </details>
    </div>
@endsection

@extends('layouts.app')

@section('title', 'Confirm password')

@section('content')
    <div class="card narrow">
        <h1>Confirm your password</h1>
        <p class="hint">This is a sensitive action. Please confirm your password to continue.</p>

        <form method="POST" action="{{ url('/user/confirm-password') }}">
            @csrf

            <label for="password">Password</label>
            <input id="password" type="password" name="password" required autofocus autocomplete="current-password">
            @error('password') <div class="error">{{ $message }}</div> @enderror

            <button type="submit">Confirm</button>
        </form>
    </div>
@endsection

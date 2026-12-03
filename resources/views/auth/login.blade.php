@extends('layouts.app')

@section('title', 'Log in')

@section('content')
    <div class="card narrow">
        <h1>Log in</h1>

        <form method="POST" action="{{ url('/login') }}">
            @csrf

            <label for="email">Email</label>
            <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username">
            @error('email') <div class="error">{{ $message }}</div> @enderror

            <label for="password">Password</label>
            <input id="password" type="password" name="password" required autocomplete="current-password">
            @error('password') <div class="error">{{ $message }}</div> @enderror

            <label style="font-weight:400"><input type="checkbox" name="remember" value="1"> Remember me</label>

            <button type="submit">Log in</button>
        </form>

        <p class="hint">No account yet? <a href="{{ url('/register') }}">Register</a></p>
    </div>
@endsection

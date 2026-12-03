@extends('layouts.app')

@section('title', 'Register')

@section('content')
    <div class="card narrow">
        <h1>Create an account</h1>

        <form method="POST" action="{{ url('/register') }}">
            @csrf

            <label for="name">Name</label>
            <input id="name" type="text" name="name" value="{{ old('name') }}" required autofocus autocomplete="name">
            @error('name') <div class="error">{{ $message }}</div> @enderror

            <label for="email">Email</label>
            <input id="email" type="email" name="email" value="{{ old('email') }}" required autocomplete="username">
            @error('email') <div class="error">{{ $message }}</div> @enderror

            <label for="password">Password</label>
            <input id="password" type="password" name="password" required autocomplete="new-password">
            <div class="hint">At least 12 characters.</div>
            @error('password') <div class="error">{{ $message }}</div> @enderror

            <label for="password_confirmation">Confirm password</label>
            <input id="password_confirmation" type="password" name="password_confirmation" required autocomplete="new-password">

            <button type="submit">Register</button>
        </form>

        <p class="hint">Already registered? <a href="{{ url('/login') }}">Log in</a></p>
    </div>
@endsection

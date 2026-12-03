@extends('layouts.app')

@section('title', 'Add miner')

@section('content')
    <div class="card narrow">
        <h1>Add a miner</h1>

        <form method="POST" action="{{ route('miners.store') }}">
            @csrf

            <label for="name">Name</label>
            <input id="name" type="text" name="name" value="{{ old('name') }}" required maxlength="100" placeholder="Rack A · Rig 01">
            @error('name') <div class="error">{{ $message }}</div> @enderror

            <label for="ip_address">IP address</label>
            <input id="ip_address" type="text" name="ip_address" value="{{ old('ip_address') }}" required placeholder="10.0.0.21">
            @error('ip_address') <div class="error">{{ $message }}</div> @enderror

            <label for="pool_url">Pool URL</label>
            <input id="pool_url" type="text" name="pool_url" value="{{ old('pool_url') }}" required maxlength="255" placeholder="stratum+tcp://pool.example.com:3333" autocomplete="off" spellcheck="false">
            <div class="hint">Must start with stratum+tcp:// or stratum+ssl:// and include a port.</div>
            @error('pool_url') <div class="error">{{ $message }}</div> @enderror

            <label for="worker_name">Worker name</label>
            <input id="worker_name" type="text" name="worker_name" value="{{ old('worker_name') }}" required maxlength="64" placeholder="account.rig01" autocomplete="off" spellcheck="false">
            @error('worker_name') <div class="error">{{ $message }}</div> @enderror

            <button type="submit">Add miner</button>
        </form>
    </div>
@endsection

@extends('layouts.app')

@section('title', 'Change pool · '.$miner->name)

@section('content')
    <div class="card narrow">
        <h1>Change pool</h1>
        <p class="hint">{{ $miner->name }} · <span class="mono">{{ $miner->ip_address }}</span> · worker <span class="mono">{{ $miner->worker_name }}</span></p>

        <form method="POST" action="{{ route('miners.pool.update', $miner) }}">
            @csrf
            @method('PUT')

            <label for="pool_url">Pool URL</label>
            <input id="pool_url" type="text" name="pool_url" value="{{ old('pool_url', $miner->pool_url) }}" required maxlength="255" autocomplete="off" spellcheck="false">
            <div class="hint">stratum+tcp://host:port or stratum+ssl://host:port. Every change is logged.</div>
            @error('pool_url') <div class="error">{{ $message }}</div> @enderror

            <button type="submit">Save pool URL</button>
        </form>
    </div>

    <div class="card">
        <h2>Pool change history</h2>

        @if ($changes->isEmpty())
            <p class="hint">No changes yet.</p>
        @else
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr><th>When (UTC)</th><th>By</th><th>From</th><th>To</th><th>IP</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($changes as $change)
                            <tr>
                                <td>{{ $change->created_at?->utc()->format('Y-m-d H:i:s') }}</td>
                                <td>{{ $change->user?->name ?? 'Deleted user' }}</td>
                                <td class="mono">{{ $change->old_pool_url }}</td>
                                <td class="mono">{{ $change->new_pool_url }}</td>
                                <td class="mono">{{ $change->ip_address }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    <p><a href="{{ route('miners.index') }}">← Back to miners</a></p>
@endsection

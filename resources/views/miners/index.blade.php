@extends('layouts.app')

@section('title', 'Miners')

@section('content')
    <div class="card">
        <div class="row" style="justify-content:space-between">
            <h1>Your miners</h1>
            <a class="button" href="{{ route('miners.create') }}" style="margin-top:0">Add miner</a>
        </div>

        @if ($miners->isEmpty())
            <p class="hint">No miners yet. Add your first one.</p>
        @else
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr><th>Name</th><th>IP address</th><th>Pool URL</th><th>Worker</th><th></th></tr>
                    </thead>
                    <tbody>
                        @foreach ($miners as $miner)
                            <tr>
                                <td>{{ $miner->name }}</td>
                                <td class="mono">{{ $miner->ip_address }}</td>
                                <td class="mono">{{ $miner->pool_url }}</td>
                                <td class="mono">{{ $miner->worker_name }}</td>
                                <td><a href="{{ route('miners.pool.edit', $miner) }}">Change pool</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{ $miners->links('pagination::simple-bootstrap-5') }}
        @endif
    </div>
@endsection

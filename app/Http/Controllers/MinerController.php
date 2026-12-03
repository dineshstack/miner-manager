<?php

namespace App\Http\Controllers;

use App\Actions\Miners\ChangeMinerPool;
use App\Http\Requests\StoreMinerRequest;
use App\Http\Requests\UpdateMinerPoolRequest;
use App\Models\Miner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MinerController extends Controller
{
    public function index(Request $request): View
    {
        // Always scoped to the current user: other users' miners are never queried.
        $miners = $request->user()->miners()->latest()->paginate(20);

        return view('miners.index', ['miners' => $miners]);
    }

    public function create(): View
    {
        return view('miners.create');
    }

    public function store(StoreMinerRequest $request): RedirectResponse
    {
        // Created through the relationship, so user_id always comes from the session,
        // never from the request body.
        $request->user()->miners()->create($request->validated());

        return redirect()->route('miners.index')->with('status', 'Miner added.');
    }

    /**
     * Route middleware: auth, password.confirm, can:update,miner (404 for non-owners).
     */
    public function editPool(Miner $miner): View
    {
        return view('miners.pool', [
            'miner' => $miner,
            'changes' => $miner->poolChanges()->with('user:id,name')->latest('id')->limit(20)->get(),
        ]);
    }

    /**
     * Route middleware: auth, password.confirm, throttle:pool-updates, can:update,miner.
     */
    public function updatePool(UpdateMinerPoolRequest $request, Miner $miner, ChangeMinerPool $changeMinerPool): RedirectResponse
    {
        $changed = $changeMinerPool->handle(
            miner: $miner,
            newPoolUrl: $request->validated('pool_url'),
            actor: $request->user(),
            ip: $request->ip(),
            userAgent: $request->userAgent(),
        );

        return redirect()
            ->route('miners.pool.edit', $miner)
            ->with('status', $changed ? 'Pool URL updated.' : 'That is already the pool URL. Nothing changed.');
    }
}

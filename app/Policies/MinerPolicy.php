<?php

namespace App\Policies;

use App\Models\Miner;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class MinerPolicy
{
    /**
     * Only the owner may see or change a miner.
     *
     * Everyone else gets a 404 rather than a 403, so the response doesn't even
     * confirm that a miner with that ID exists.
     */
    public function view(User $user, Miner $miner): Response
    {
        return $this->ownerOnly($user, $miner);
    }

    public function update(User $user, Miner $miner): Response
    {
        return $this->ownerOnly($user, $miner);
    }

    private function ownerOnly(User $user, Miner $miner): Response
    {
        return $miner->user()->is($user)
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}

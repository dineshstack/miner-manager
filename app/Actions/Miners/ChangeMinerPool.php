<?php

namespace App\Actions\Miners;

use App\Models\Miner;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Changes a miner's pool URL and writes the audit record in the same transaction:
 * either both happen or neither does. The row is locked so two simultaneous
 * changes can't record the wrong "old value".
 *
 * Authorisation is NOT done here; the route's `can:update,miner` middleware has
 * already guaranteed that $actor owns $miner.
 */
final class ChangeMinerPool
{
    /**
     * @return bool true if the pool URL changed, false if it was already that value
     */
    public function handle(Miner $miner, string $newPoolUrl, User $actor, ?string $ip, ?string $userAgent): bool
    {
        return DB::transaction(function () use ($miner, $newPoolUrl, $actor, $ip, $userAgent): bool {
            $locked = Miner::query()->whereKey($miner->getKey())->lockForUpdate()->firstOrFail();

            $oldPoolUrl = $locked->pool_url;

            if ($oldPoolUrl === $newPoolUrl) {
                return false;
            }

            $locked->pool_url = $newPoolUrl;
            $locked->save();

            $locked->poolChanges()->create([
                'user_id' => $actor->getKey(),
                'old_pool_url' => $oldPoolUrl,
                'new_pool_url' => $newPoolUrl,
                'ip_address' => $ip,
                'user_agent' => $userAgent === null ? null : mb_substr($userAgent, 0, 512),
            ]);

            $miner->setRawAttributes($locked->getAttributes(), true);

            return true;
        });
    }
}

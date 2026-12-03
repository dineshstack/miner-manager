<?php

namespace App\Models;

use Database\Factories\MinerFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Miner extends Model
{
    /** @use HasFactory<MinerFactory> */
    use HasFactory, HasUlids;

    /**
     * ULID primary keys: miner IDs in URLs are not sequential, so they can't be
     * enumerated. (Ownership is still enforced by MinerPolicy; this is only a bonus.)
     *
     * user_id is deliberately NOT fillable: ownership is set through
     * $user->miners()->create(...), never from request input.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'ip_address',
        'pool_url',
        'worker_name',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<MinerPoolChange, $this>
     */
    public function poolChanges(): HasMany
    {
        return $this->hasMany(MinerPoolChange::class);
    }
}

<?php

namespace Database\Factories;

use App\Models\Miner;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Miner>
 */
class MinerFactory extends Factory
{
    protected $model = Miner::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'name' => 'Rig '.fake()->unique()->numberBetween(1, 99999),
            'ip_address' => fake()->unique()->localIpv4(),
            'pool_url' => 'stratum+tcp://pool.example.com:3333',
            'worker_name' => 'account.rig'.fake()->unique()->numberBetween(1, 99999),
        ];
    }
}

<?php

namespace Database\Seeders;

use App\Models\Miner;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Two demo accounts (password: "password") so the ownership rules can be tried by hand.
     */
    public function run(): void
    {
        $alice = User::factory()->create(['name' => 'Alice', 'email' => 'alice@example.com']);
        $bob = User::factory()->create(['name' => 'Bob', 'email' => 'bob@example.com']);

        Miner::factory()->count(3)->for($alice)->create();
        Miner::factory()->count(2)->for($bob)->create();
    }
}

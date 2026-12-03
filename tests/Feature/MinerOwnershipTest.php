<?php

namespace Tests\Feature;

use App\Models\Miner;
use App\Models\MinerPoolChange;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Requirement: "a user cannot change another user's miner".
 */
class MinerOwnershipTest extends TestCase
{
    use RefreshDatabase;

    private const LEGIT_POOL = 'stratum+tcp://legit-pool.example.com:3333';

    private const ATTACKER_POOL = 'stratum+tcp://attacker-pool.example.net:3333';

    public function test_a_user_cannot_change_the_pool_url_of_another_users_miner(): void
    {
        $owner = User::factory()->create();
        $attacker = User::factory()->create();
        $miner = Miner::factory()->for($owner)->create(['pool_url' => self::LEGIT_POOL]);

        $this->actingAsWithConfirmedPassword($attacker)
            ->put(route('miners.pool.update', $miner), ['pool_url' => self::ATTACKER_POOL])
            ->assertNotFound();

        $this->assertSame(self::LEGIT_POOL, $miner->fresh()->pool_url);
        $this->assertSame(0, MinerPoolChange::count());
    }

    public function test_ownership_is_checked_before_validation_so_nothing_leaks(): void
    {
        $miner = Miner::factory()->create();
        $attacker = User::factory()->create();

        // Invalid input from a non-owner gets 404, not 422 with validation errors.
        $this->actingAsWithConfirmedPassword($attacker)
            ->put(route('miners.pool.update', $miner), ['pool_url' => 'not-a-url'])
            ->assertNotFound()
            ->assertSessionHasNoErrors();
    }

    public function test_a_user_cannot_open_the_pool_form_of_another_users_miner(): void
    {
        $miner = Miner::factory()->create();

        $this->actingAsWithConfirmedPassword(User::factory()->create())
            ->get(route('miners.pool.edit', $miner))
            ->assertNotFound();
    }

    public function test_the_miner_list_only_shows_the_users_own_miners(): void
    {
        $user = User::factory()->create();
        Miner::factory()->for($user)->create(['name' => 'My Own Rig']);
        Miner::factory()->create(['name' => 'Someone Elses Rig']);

        $this->actingAs($user)
            ->get(route('miners.index'))
            ->assertOk()
            ->assertSee('My Own Rig')
            ->assertDontSee('Someone Elses Rig');
    }

    public function test_the_owner_can_change_their_own_pool_url(): void
    {
        $owner = User::factory()->create();
        $miner = Miner::factory()->for($owner)->create(['pool_url' => self::LEGIT_POOL]);

        $this->actingAsWithConfirmedPassword($owner)
            ->put(route('miners.pool.update', $miner), ['pool_url' => 'stratum+ssl://new-pool.example.com:443'])
            ->assertRedirect(route('miners.pool.edit', $miner))
            ->assertSessionHasNoErrors();

        $this->assertSame('stratum+ssl://new-pool.example.com:443', $miner->fresh()->pool_url);
    }

    public function test_user_id_in_the_request_cannot_assign_a_miner_to_someone_else(): void
    {
        $user = User::factory()->create();
        $victim = User::factory()->create();

        $this->actingAs($user)->post(route('miners.store'), [
            'user_id' => $victim->id,
            'name' => 'Rig 1',
            'ip_address' => '10.0.0.21',
            'pool_url' => self::LEGIT_POOL,
            'worker_name' => 'account.rig1',
        ])->assertRedirect(route('miners.index'));

        $this->assertTrue(Miner::sole()->user()->is($user));
    }

    public function test_guests_are_sent_to_the_login_page(): void
    {
        $miner = Miner::factory()->create(['pool_url' => self::LEGIT_POOL]);

        $this->put(route('miners.pool.update', $miner), ['pool_url' => self::ATTACKER_POOL])
            ->assertRedirect('/login');

        $this->assertSame(self::LEGIT_POOL, $miner->fresh()->pool_url);
    }

    private function actingAsWithConfirmedPassword(User $user): static
    {
        return $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);
    }
}

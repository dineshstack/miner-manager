<?php

namespace Tests\Feature;

use App\Models\Miner;
use App\Models\MinerPoolChange;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Pool URL validation, audit log, rate limit and password confirmation.
 */
class MinerPoolUpdateTest extends TestCase
{
    use RefreshDatabase;

    private const OLD_POOL = 'stratum+tcp://old-pool.example.com:3333';

    public function test_every_pool_change_is_written_to_the_audit_log(): void
    {
        [$user, $miner] = $this->userWithMiner();

        $this->actingAsWithConfirmedPassword($user)
            ->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])
            ->withHeader('User-Agent', 'FeatureTest/1.0')
            ->put(route('miners.pool.update', $miner), ['pool_url' => 'stratum+ssl://new-pool.example.com:4444'])
            ->assertRedirect(route('miners.pool.edit', $miner));

        $this->assertDatabaseHas('miner_pool_changes', [
            'miner_id' => $miner->id,
            'user_id' => $user->id,
            'old_pool_url' => self::OLD_POOL,
            'new_pool_url' => 'stratum+ssl://new-pool.example.com:4444',
            'ip_address' => '203.0.113.7',
            'user_agent' => 'FeatureTest/1.0',
        ]);

        $this->assertNotNull(MinerPoolChange::sole()->created_at);
    }

    public function test_saving_the_same_pool_url_does_not_create_an_audit_entry(): void
    {
        [$user, $miner] = $this->userWithMiner();

        $this->actingAsWithConfirmedPassword($user)
            ->put(route('miners.pool.update', $miner), ['pool_url' => self::OLD_POOL])
            ->assertRedirect(route('miners.pool.edit', $miner));

        $this->assertSame(0, MinerPoolChange::count());
    }

    public function test_only_the_pool_url_can_be_changed_through_this_endpoint(): void
    {
        [$user, $miner] = $this->userWithMiner();
        $originalWorker = $miner->worker_name;

        $this->actingAsWithConfirmedPassword($user)
            ->put(route('miners.pool.update', $miner), [
                'pool_url' => 'stratum+tcp://new-pool.example.com:3333',
                'worker_name' => 'attacker.rig',
                'user_id' => User::factory()->create()->id,
            ]);

        $miner->refresh();
        $this->assertSame($originalWorker, $miner->worker_name);
        $this->assertTrue($miner->user()->is($user));
    }

    #[DataProvider('invalidPoolUrls')]
    public function test_invalid_pool_urls_are_rejected(mixed $poolUrl): void
    {
        [$user, $miner] = $this->userWithMiner();

        $this->actingAsWithConfirmedPassword($user)
            ->put(route('miners.pool.update', $miner), ['pool_url' => $poolUrl])
            ->assertSessionHasErrors('pool_url');

        $this->assertSame(self::OLD_POOL, $miner->fresh()->pool_url);
        $this->assertSame(0, MinerPoolChange::count());
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function invalidPoolUrls(): array
    {
        return [
            'empty' => [''],
            'http scheme' => ['http://pool.example.com:3333'],
            'no port' => ['stratum+tcp://pool.example.com'],
            'credentials / host confusion' => ['stratum+tcp://legit-pool.com:3333@attacker.net:3333'],
            'CRLF injection' => ["stratum+tcp://pool.example.com:3333\r\nworker=attacker"],
            'path' => ['stratum+tcp://pool.example.com:3333/payout'],
            'javascript' => ['javascript:alert(1)'],
            'array instead of string' => [['stratum+tcp://pool.example.com:3333']],
        ];
    }

    public function test_the_pool_endpoint_is_rate_limited(): void
    {
        [$user, $miner] = $this->userWithMiner();

        for ($i = 1; $i <= 5; $i++) {
            $this->actingAsWithConfirmedPassword($user)
                ->put(route('miners.pool.update', $miner), ['pool_url' => "stratum+tcp://pool{$i}.example.com:3333"])
                ->assertRedirect(route('miners.pool.edit', $miner));
        }

        $this->actingAsWithConfirmedPassword($user)
            ->put(route('miners.pool.update', $miner), ['pool_url' => 'stratum+tcp://pool6.example.com:3333'])
            ->assertStatus(429);

        $this->assertSame('stratum+tcp://pool5.example.com:3333', $miner->fresh()->pool_url);
        $this->assertSame(5, MinerPoolChange::count());
    }

    public function test_changing_the_pool_requires_a_recently_confirmed_password(): void
    {
        [$user, $miner] = $this->userWithMiner();

        // Logged in (e.g. a stolen session cookie) but no recent password confirmation.
        $this->actingAs($user)
            ->put(route('miners.pool.update', $miner), ['pool_url' => 'stratum+tcp://attacker.example.net:3333'])
            ->assertRedirect(route('password.confirm'));

        $this->assertSame(self::OLD_POOL, $miner->fresh()->pool_url);
    }

    public function test_audit_log_entries_cannot_be_edited_or_deleted_through_the_app(): void
    {
        [$user, $miner] = $this->userWithMiner();

        $this->actingAsWithConfirmedPassword($user)
            ->put(route('miners.pool.update', $miner), ['pool_url' => 'stratum+tcp://new-pool.example.com:3333']);

        $entry = MinerPoolChange::sole();

        try {
            $entry->update(['new_pool_url' => 'stratum+tcp://rewritten.example.com:3333']);
            $this->fail('Updating an audit entry should throw.');
        } catch (LogicException) {
            // expected
        }

        $this->expectException(LogicException::class);
        $entry->delete();
    }

    /**
     * @return array{0: User, 1: Miner}
     */
    private function userWithMiner(): array
    {
        $user = User::factory()->create();
        $miner = Miner::factory()->for($user)->create(['pool_url' => self::OLD_POOL]);

        return [$user, $miner];
    }

    private function actingAsWithConfirmedPassword(User $user): static
    {
        return $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);
    }
}

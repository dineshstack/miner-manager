<?php

namespace Tests\Unit;

use App\Rules\StratumUrl;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class StratumUrlTest extends TestCase
{
    #[DataProvider('validUrls')]
    public function test_it_accepts_valid_stratum_urls(string $url): void
    {
        $this->assertTrue($this->passes($url), "Expected {$url} to be accepted");
    }

    #[DataProvider('invalidUrls')]
    public function test_it_rejects_everything_else(mixed $value): void
    {
        $this->assertFalse($this->passes($value), 'Expected '.json_encode($value).' to be rejected');
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function validUrls(): array
    {
        return [
            'tcp with hostname' => ['stratum+tcp://pool.example.com:3333'],
            'ssl with hostname' => ['stratum+ssl://eu1.pool.example.org:25443'],
            'ipv4' => ['stratum+tcp://10.0.0.5:3333'],
            'ipv6' => ['stratum+tcp://[2001:db8::1]:3333'],
            'single-label host (local proxy)' => ['stratum+tcp://stratum-proxy:3333'],
        ];
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function invalidUrls(): array
    {
        return [
            'null' => [null],
            'integer' => [3333],
            'array' => [['stratum+tcp://pool.example.com:3333']],
            'empty' => [''],
            'http' => ['http://pool.example.com:3333'],
            'other stratum transport' => ['stratum+udp://pool.example.com:3333'],
            'upper-case scheme' => ['STRATUM+TCP://pool.example.com:3333'],
            'missing slashes' => ['stratum+tcp:pool.example.com:3333'],
            'missing port' => ['stratum+tcp://pool.example.com'],
            'port zero' => ['stratum+tcp://pool.example.com:0'],
            'port too high' => ['stratum+tcp://pool.example.com:70000'],
            'non-numeric port' => ['stratum+tcp://pool.example.com:abc'],
            'empty host' => ['stratum+tcp://:3333'],
            'credentials' => ['stratum+tcp://user:pass@pool.example.com:3333'],
            'host confusion' => ['stratum+tcp://legit-pool.com:3333@attacker.net:3333'],
            'path' => ['stratum+tcp://pool.example.com:3333/payout'],
            'trailing slash' => ['stratum+tcp://pool.example.com:3333/'],
            'query' => ['stratum+tcp://pool.example.com:3333?wallet=attacker'],
            'fragment' => ['stratum+tcp://pool.example.com:3333#x'],
            'leading space' => [' stratum+tcp://pool.example.com:3333'],
            'inner space' => ['stratum+tcp://pool.example .com:3333'],
            'CRLF injection' => ["stratum+tcp://pool.example.com:3333\r\nworker=attacker"],
            'null byte' => ["stratum+tcp://pool.example.com:3333\0"],
            'invalid IPv4' => ['stratum+tcp://999.1.1.1:3333'],
            'invalid IPv6' => ['stratum+tcp://[2001:db8::zz]:3333'],
            'leading hyphen' => ['stratum+tcp://-pool.example.com:3333'],
            'empty label' => ['stratum+tcp://pool..example.com:3333'],
            'underscore' => ['stratum+tcp://pool_1.example.com:3333'],
            'percent-encoded host' => ['stratum+tcp://pool%2eexample.com:3333'],
            'too long' => ['stratum+tcp://'.str_repeat('a', 63).'.'.str_repeat('b', 63).'.'.str_repeat('c', 63).'.'.str_repeat('d', 63).'.com:3333'],
            'javascript' => ['javascript:alert(1)'],
        ];
    }

    private function passes(mixed $value): bool
    {
        $failed = false;

        (new StratumUrl)->validate('pool_url', $value, function () use (&$failed): void {
            $failed = true;
        });

        return ! $failed;
    }
}

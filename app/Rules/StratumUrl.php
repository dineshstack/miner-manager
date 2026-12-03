<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Accepts only stratum+tcp:// and stratum+ssl:// URLs of the exact shape scheme://host:port.
 *
 * Why so strict: the pool URL decides where a miner sends its hashrate, i.e. who gets paid.
 * Anything beyond scheme, host and port has no legitimate use here and is a known attack vector:
 *  - userinfo confusion:   stratum+tcp://real-pool.com:3333@attacker.net:3333 (host is attacker.net)
 *  - CR/LF or whitespace:  extra lines injected into the config that is later pushed to the miner
 *  - paths, queries, fragments, other schemes, oversized strings
 */
final class StratumUrl implements ValidationRule
{
    public const SCHEMES = ['stratum+tcp', 'stratum+ssl'];

    public const MAX_LENGTH = 255;

    private const FORMAT_MESSAGE = 'The :attribute must look like stratum+tcp://host:port or stratum+ssl://host:port.';

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $problem = $this->problemWith($value);

        if ($problem !== null) {
            $fail($problem);
        }
    }

    private function problemWith(mixed $value): ?string
    {
        if (! is_string($value) || $value === '') {
            return self::FORMAT_MESSAGE;
        }

        if (strlen($value) > self::MAX_LENGTH) {
            return 'The :attribute may not be longer than '.self::MAX_LENGTH.' characters.';
        }

        // No whitespace or control characters anywhere (blocks CR/LF injection).
        if (preg_match('/[\s\x00-\x1F\x7F]/', $value) === 1) {
            return self::FORMAT_MESSAGE;
        }

        // Exact, lower-case scheme followed by an authority.
        if (preg_match('#^stratum\+(?:tcp|ssl)://#', $value) !== 1) {
            return self::FORMAT_MESSAGE;
        }

        $parts = parse_url($value);

        if ($parts === false || ! isset($parts['scheme'], $parts['host'])
            || ! in_array($parts['scheme'], self::SCHEMES, true)) {
            return self::FORMAT_MESSAGE;
        }

        // Only scheme, host and port are allowed: no user:pass@, path, query or fragment.
        foreach (['user', 'pass', 'path', 'query', 'fragment'] as $forbidden) {
            if (array_key_exists($forbidden, $parts)) {
                return self::FORMAT_MESSAGE;
            }
        }

        if (! $this->isValidHost($parts['host'])) {
            return 'The :attribute must use a valid hostname or IP address.';
        }

        if (! isset($parts['port']) || $parts['port'] < 1 || $parts['port'] > 65535) {
            return 'The :attribute must include a port between 1 and 65535, for example :3333.';
        }

        return null;
    }

    private function isValidHost(string $host): bool
    {
        // IPv6 literal, e.g. [2001:db8::1]
        if (str_starts_with($host, '[') && str_ends_with($host, ']')) {
            return filter_var(substr($host, 1, -1), FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false;
        }

        // Anything made only of digits and dots must be a real IPv4 address (rejects 999.1.1.1).
        if (preg_match('/^[0-9.]+$/', $host) === 1) {
            return filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false;
        }

        return filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) !== false;
    }
}

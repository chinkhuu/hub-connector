<?php

namespace Chinkhuu\HubConnector\Tests\Unit;

use Chinkhuu\HubConnector\Signing\Signer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SignerTest extends TestCase
{
    private const SECRET = 'golden-secret-0123456789abcdef0123456789abcdef';

    /**
     * Guards the wire format: the hub signs with a copy of this class, so a
     * change that alters this value breaks every installed site.
     */
    public function test_signature_matches_the_published_test_vector(): void
    {
        $signature = Signer::sign(
            self::SECRET,
            'GET',
            '/_hub/v1/streams/invoices',
            ['limit' => '2', 'cursor' => 'abc'],
            1700000000,
            'nonce-0123456789abcdef',
        );

        $this->assertSame('206862dbca63a4c9f2eb86a892e411909c91f40895c17b590d08c200c0210d82', $signature);
    }

    public function test_payload_lists_every_signed_part_in_a_fixed_order(): void
    {
        $payload = Signer::payload('get', '_hub/v1/health', ['b' => 'x y', 'a' => '1'], 1700000000, 'nonce', 'body');

        $this->assertSame(implode("\n", [
            'v1',
            'GET',
            '/_hub/v1/health',
            'a=1&b=x%20y',
            '1700000000',
            'nonce',
            hash('sha256', 'body'),
        ]), $payload);
    }

    public function test_query_order_does_not_change_the_signature(): void
    {
        $first = Signer::sign(self::SECRET, 'GET', '/path', ['from' => '2026-11-01', 'to' => '2026-11-30'], 1, 'nonce');
        $second = Signer::sign(self::SECRET, 'GET', '/path', ['to' => '2026-11-30', 'from' => '2026-11-01'], 1, 'nonce');

        $this->assertSame($first, $second);
    }

    /**
     * @param  array<string, mixed>  $changed
     */
    #[DataProvider('changedParts')]
    public function test_changing_any_signed_part_changes_the_signature(array $changed): void
    {
        $original = [
            'secret' => self::SECRET,
            'method' => 'GET',
            'path' => '/_hub/v1/health',
            'query' => ['limit' => '10'],
            'timestamp' => 1700000000,
            'nonce' => 'nonce-0123456789abcdef',
            'body' => '',
        ];

        $this->assertNotSame(
            Signer::sign(...$original),
            Signer::sign(...array_merge($original, $changed)),
        );
    }

    /**
     * @return array<string, array{0: array<string, mixed>}>
     */
    public static function changedParts(): array
    {
        return [
            'secret' => [['secret' => 'another-secret-0123456789abcdef0123456789']],
            'method' => [['method' => 'POST']],
            'path' => [['path' => '/_hub/v1/manifest']],
            'query' => [['query' => ['limit' => '1000']]],
            'timestamp' => [['timestamp' => 1700000001]],
            'nonce' => [['nonce' => 'nonce-fedcba9876543210']],
            'body' => [['body' => '{}']],
        ];
    }

    public function test_headers_carry_the_key_and_a_fresh_nonce(): void
    {
        $first = Signer::headers('site', self::SECRET, 'GET', '/path');
        $second = Signer::headers('site', self::SECRET, 'GET', '/path');

        $this->assertSame('site', $first[Signer::HEADER_KEY]);
        $this->assertMatchesRegularExpression('/\A[a-f0-9]{32}\z/', $first[Signer::HEADER_NONCE]);
        $this->assertNotSame($first[Signer::HEADER_NONCE], $second[Signer::HEADER_NONCE]);
        $this->assertSame(
            Signer::sign(self::SECRET, 'GET', '/path', [], (int) $first[Signer::HEADER_TIMESTAMP], $first[Signer::HEADER_NONCE]),
            $first[Signer::HEADER_SIGNATURE],
        );
    }
}

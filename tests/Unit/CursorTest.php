<?php

namespace Chinkhuu\HubConnector\Tests\Unit;

use Chinkhuu\HubConnector\Support\Cursor;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CursorTest extends TestCase
{
    public function test_a_change_cursor_survives_encoding(): void
    {
        $decoded = Cursor::decode((new Cursor(42, '2026-11-29 12:00:00'))->encode());

        $this->assertSame(42, $decoded?->key);
        $this->assertSame('2026-11-29 12:00:00', $decoded?->position);
    }

    public function test_a_window_cursor_has_no_position_and_keeps_string_keys(): void
    {
        $decoded = Cursor::decode((new Cursor('01JABCDEF'))->encode());

        $this->assertSame('01JABCDEF', $decoded?->key);
        $this->assertNull($decoded?->position);
    }

    public function test_encoded_cursor_is_safe_to_put_in_a_url(): void
    {
        $encoded = (new Cursor(1, '2026-11-29 12:00:00'))->encode();

        $this->assertMatchesRegularExpression('/\A[A-Za-z0-9_-]+\z/', $encoded);
    }

    #[DataProvider('malformedCursors')]
    public function test_malformed_cursors_are_rejected(string $value): void
    {
        $this->assertNull(Cursor::decode($value));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function malformedCursors(): array
    {
        $raw = fn (string $value): string => rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
        $encode = fn (mixed $payload): string => $raw(json_encode($payload));

        return [
            'not base64' => ['***'],
            'not json' => [$raw('{broken')],
            'json scalar' => [$encode(5)],
            'missing key' => [$encode(['t' => '2026-11-29 12:00:00'])],
            'empty key' => [$encode(['k' => ''])],
            'array key' => [$encode(['k' => [1]])],
            'non-string position' => [$encode(['k' => 1, 't' => 5])],
        ];
    }
}

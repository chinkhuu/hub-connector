<?php

namespace Chinkhuu\HubConnector\Tests\Unit;

use Chinkhuu\HubConnector\Support\Normalizer;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class NormalizerTest extends TestCase
{
    #[DataProvider('amounts')]
    public function test_amounts_become_whole_currency_units(mixed $stored, int $expected): void
    {
        $this->assertSame($expected, Normalizer::amount($stored));
    }

    /**
     * @return array<string, array{0: mixed, 1: int}>
     */
    public static function amounts(): array
    {
        return [
            'integer column' => [9900, 9900],
            'decimal string' => ['9900.00', 9900],
            'sqlite float' => [9900.0, 9900],
            'float rounding error' => [29999.999999, 30000],
            'null sum of no rows' => [null, 0],
            'non numeric' => ['abc', 0],
        ];
    }

    public function test_app_timezone_strings_become_utc(): void
    {
        $this->assertSame('2026-11-29T04:00:00Z', Normalizer::utc('2026-11-29 12:00:00', 'Asia/Ulaanbaatar'));
        $this->assertSame('2026-11-29T12:00:00Z', Normalizer::utc('2026-11-29 12:00:00', 'UTC'));
    }

    public function test_a_date_becomes_local_midnight_in_utc(): void
    {
        $this->assertSame('2026-11-27T16:00:00Z', Normalizer::utc('2026-11-28', 'Asia/Ulaanbaatar'));
    }

    public function test_date_objects_keep_their_own_timezone(): void
    {
        $moment = Carbon::parse('2026-11-29 12:00:00', 'Asia/Ulaanbaatar');

        $this->assertSame('2026-11-29T04:00:00Z', Normalizer::utc($moment, 'UTC'));
    }

    public function test_missing_timestamps_stay_null(): void
    {
        $this->assertNull(Normalizer::utc(null, 'UTC'));
        $this->assertNull(Normalizer::utc('', 'UTC'));
    }
}

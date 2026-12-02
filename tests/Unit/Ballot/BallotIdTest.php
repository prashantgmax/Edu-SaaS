<?php

namespace Tests\Unit\Ballot;

use App\Support\Ballot\BallotId;
use PHPUnit\Framework\TestCase;

/**
 * Ballot ids must be random RFC 4122 v4 UUIDs with no time ordering.
 */
class BallotIdTest extends TestCase
{
    public function test_generates_valid_version_4_uuids(): void
    {
        for ($i = 0; $i < 500; $i++) {
            $id = BallotId::generate();

            $this->assertTrue(BallotId::isValid($id), $id);
            $this->assertSame('4', $id[14], 'version nibble');
            $this->assertContains($id[19], ['8', '9', 'a', 'b'], 'variant nibble');
        }
    }

    public function test_ids_are_unique(): void
    {
        $ids = [];
        for ($i = 0; $i < 5000; $i++) {
            $ids[] = BallotId::generate();
        }

        $this->assertCount(5000, array_unique($ids));
    }

    public function test_generation_order_is_not_sort_order(): void
    {
        // Time-ordered ids (UUIDv7 / ordered UUIDs) come out already sorted.
        // Random v4 ids generated in sequence must not.
        $ids = [];
        for ($i = 0; $i < 200; $i++) {
            $ids[] = BallotId::generate();
        }

        $sorted = $ids;
        sort($sorted);

        $this->assertNotSame($sorted, $ids);

        // The leading characters must vary (an ordered UUID shares a time prefix).
        $prefixes = array_unique(array_map(fn (string $id) => substr($id, 0, 4), $ids));
        $this->assertGreaterThan(150, count($prefixes));
    }

    public function test_rejects_non_v4_values(): void
    {
        $this->assertFalse(BallotId::isValid('018f3c4e-7b2a-7c3d-8e4f-123456789abc')); // v7
        $this->assertFalse(BallotId::isValid('1'));
        $this->assertFalse(BallotId::isValid('not-a-uuid'));
    }
}

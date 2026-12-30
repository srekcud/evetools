<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry;

use App\Service\Industry\PublicContractVolumeIndex;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

#[CoversClass(PublicContractVolumeIndex::class)]
#[Group('issue-2057')]
final class PublicContractVolumeIndexTest extends TestCase
{
    private const string CACHE_KEY = 'public_contract_volumes_forge';

    private ArrayAdapter $publicContractsCache;

    private PublicContractVolumeIndex $index;

    protected function setUp(): void
    {
        $this->publicContractsCache = new ArrayAdapter();
        $this->index = new PublicContractVolumeIndex($this->publicContractsCache);
    }

    public function testTheForgeContractsAreUnknownBeforeAnySync(): void
    {
        $this->assertNull($this->index->theForgeContracts());
    }

    public function testTheForgeContractsAreReadFromTheSyncedIndex(): void
    {
        $this->publicContractsCache->save(
            $this->publicContractsCache->getItem(self::CACHE_KEY)->set([['price' => 900_000.0, 'volume' => 120.5]]),
        );

        $this->assertSame([['price' => 900_000.0, 'volume' => 120.5]], $this->index->theForgeContracts());
    }

    public function testAnEmptySyncedIndexIsKnownAsNoContractNotUnknown(): void
    {
        $this->publicContractsCache->save($this->publicContractsCache->getItem(self::CACHE_KEY)->set([]));

        $this->assertSame([], $this->index->theForgeContracts());
    }
}

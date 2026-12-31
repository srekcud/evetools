<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project;

use App\Entity\Sde\InvCategory;
use App\Entity\Sde\InvGroup;
use App\Entity\Sde\InvType;
use App\Repository\Sde\InvTypeRepository;
use App\Repository\TypePackagedVolumeRepository;
use App\Service\Industry\Project\ProductPackagedVolumes;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

#[CoversClass(ProductPackagedVolumes::class)]
#[Group('issue-2159')]
final class ProductPackagedVolumesTest extends TestCase
{
    private const int LACHESIS_TYPE_ID = 11965;
    private const int RECON_GROUP_ID = 833;
    private const int UNLISTED_SHIP_GROUP_ID = 99999;
    private const int SHIP_CATEGORY_ID = 6;
    private const int MODULE_CATEGORY_ID = 7;
    private const int MODULE_TYPE_ID = 2185;
    private const float ASSEMBLED_VOLUME = 92_000.0;
    private const float SYNCED_VOLUME = 10_000.0;

    private TypePackagedVolumeRepository&Stub $syncedVolumes;
    private InvTypeRepository&Stub $types;

    protected function setUp(): void
    {
        $this->syncedVolumes = $this->createStub(TypePackagedVolumeRepository::class);
        $this->types = $this->createStub(InvTypeRepository::class);
    }

    public function testTheVolumeSyncedFromTheGameWinsOverEverything(): void
    {
        $this->syncedVolumes->method('findByTypeId')->willReturn(self::SYNCED_VOLUME);
        $this->types->method('find')->willReturn($this->type(self::LACHESIS_TYPE_ID, self::SHIP_CATEGORY_ID, self::RECON_GROUP_ID, self::ASSEMBLED_VOLUME));

        self::assertSame(self::SYNCED_VOLUME, $this->volumes()->volumeOf(self::LACHESIS_TYPE_ID));
    }

    public function testAShipWithoutSyncedVolumeUsesThePackagedVolumeOfItsGroupNeverTheAssembledOne(): void
    {
        $this->syncedVolumes->method('findByTypeId')->willReturn(null);
        $this->types->method('find')->willReturn($this->type(self::LACHESIS_TYPE_ID, self::SHIP_CATEGORY_ID, self::RECON_GROUP_ID, self::ASSEMBLED_VOLUME));

        self::assertSame(10_000.0, $this->volumes()->volumeOf(self::LACHESIS_TYPE_ID));
    }

    public function testAShipOfAGroupWithoutKnownPackagedVolumeIsUnknown(): void
    {
        $this->syncedVolumes->method('findByTypeId')->willReturn(null);
        $this->types->method('find')->willReturn($this->type(self::LACHESIS_TYPE_ID, self::SHIP_CATEGORY_ID, self::UNLISTED_SHIP_GROUP_ID, self::ASSEMBLED_VOLUME));

        self::assertNull($this->volumes()->volumeOf(self::LACHESIS_TYPE_ID));
    }

    public function testAnItemThatIsNotAShipUsesItsVolumeFromTheSde(): void
    {
        $this->syncedVolumes->method('findByTypeId')->willReturn(null);
        $this->types->method('find')->willReturn($this->type(self::MODULE_TYPE_ID, self::MODULE_CATEGORY_ID, 55, 5.0));

        self::assertSame(5.0, $this->volumes()->volumeOf(self::MODULE_TYPE_ID));
    }

    public function testATypeAbsentFromTheSdeIsUnknown(): void
    {
        $this->syncedVolumes->method('findByTypeId')->willReturn(null);
        $this->types->method('find')->willReturn(null);

        self::assertNull($this->volumes()->volumeOf(self::MODULE_TYPE_ID));
    }

    private function volumes(): ProductPackagedVolumes
    {
        return new ProductPackagedVolumes($this->syncedVolumes, $this->types);
    }

    private function type(int $typeId, int $categoryId, int $groupId, float $volume): InvType
    {
        $group = (new InvGroup())->setGroupId($groupId)->setCategory((new InvCategory())->setCategoryId($categoryId));

        return (new InvType())->setTypeId($typeId)->setGroup($group)->setVolume($volume);
    }
}

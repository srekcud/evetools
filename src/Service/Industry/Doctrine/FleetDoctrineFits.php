<?php

declare(strict_types=1);

namespace App\Service\Industry\Doctrine;

use App\Constant\EveConstants;
use App\Entity\FleetDoctrineFit;
use App\Entity\Sde\InvType;
use App\Industry\Domain\FleetDoctrine\EftFit;
use App\Industry\Domain\FleetDoctrine\EftLine;
use App\Industry\Domain\FleetDoctrine\EftLineKind;
use App\Industry\Domain\FleetDoctrine\EftReader;
use App\Industry\Domain\FleetDoctrine\InvalidEft;
use App\Repository\Sde\InvTypeRepository;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

final readonly class FleetDoctrineFits
{
    private const array DRONE_CATEGORY_IDS = [EveConstants::DRONE_CATEGORY_ID, EveConstants::FIGHTER_CATEGORY_ID];

    public function __construct(private InvTypeRepository $invTypeRepository)
    {
    }

    /**
     * @return list<FleetDoctrineFit>
     *
     * @throws UnprocessableEntityHttpException
     */
    public function fromEft(string $eft): array
    {
        try {
            $eftFits = EftReader::read($eft);
        } catch (InvalidEft $invalidEft) {
            throw new UnprocessableEntityHttpException($invalidEft->getMessage(), $invalidEft);
        }

        $typesByName = $this->publishedTypesByName($eftFits);
        $categoryIdByTypeId = $this->categoryIdByTypeId($typesByName);

        return array_map(fn (EftFit $eftFit): FleetDoctrineFit => $this->fitOf($eftFit, $typesByName, $categoryIdByTypeId), $eftFits);
    }

    /**
     * @param list<EftFit> $eftFits
     *
     * @return array<string, InvType>
     */
    private function publishedTypesByName(array $eftFits): array
    {
        $names = [];
        foreach ($eftFits as $eftFit) {
            $names[] = $eftFit->hullName;
            foreach ($eftFit->lines as $line) {
                $names[] = $line->name;
            }
        }

        return array_filter(
            $this->invTypeRepository->findByNames(array_values(array_unique($names))),
            static fn (InvType $type): bool => $type->isPublished(),
        );
    }

    /**
     * @param array<string, InvType> $typesByName
     *
     * @return array<int, int>
     */
    private function categoryIdByTypeId(array $typesByName): array
    {
        $typeIds = array_values(array_unique(array_map(static fn (InvType $type): int => $type->getTypeId(), $typesByName)));

        return array_map(
            static fn (InvType $type): int => $type->getGroup()->getCategory()->getCategoryId(),
            [] === $typeIds ? [] : $this->invTypeRepository->findByTypeIds($typeIds),
        );
    }

    /**
     * @param array<string, InvType> $typesByName
     * @param array<int, int> $categoryIdByTypeId
     */
    private function fitOf(EftFit $eftFit, array $typesByName, array $categoryIdByTypeId): FleetDoctrineFit
    {
        $hull = $typesByName[$eftFit->hullName] ?? null;
        if (null === $hull || EveConstants::SHIP_CATEGORY_ID !== ($categoryIdByTypeId[$hull->getTypeId()] ?? null)) {
            throw new UnprocessableEntityHttpException(\sprintf('The hull "%s" is not a published ship.', $eftFit->hullName));
        }

        $entries = [];
        $unresolvedNames = [];
        foreach ($eftFit->lines as $line) {
            $type = $typesByName[$line->name] ?? null;
            if (null === $type) {
                $unresolvedNames[] = $line->name;
                continue;
            }
            $kind = $this->kindOf($line, $categoryIdByTypeId[$type->getTypeId()] ?? null);
            if (null !== $kind) {
                $entries[] = ['typeId' => $type->getTypeId(), 'typeName' => $type->getTypeName(), 'kind' => $kind];
            }
        }

        return (new FleetDoctrineFit())
            ->setName($eftFit->name)
            ->setEft($eftFit->text)
            ->setHullTypeId($hull->getTypeId())
            ->setHullName($hull->getTypeName())
            ->setEntries($entries)
            ->setUnresolvedNames(array_values(array_unique($unresolvedNames)));
    }

    private function kindOf(EftLine $line, ?int $categoryId): ?string
    {
        return match ($line->kind) {
            EftLineKind::Module => 'module',
            EftLineKind::Charge => 'charge',
            EftLineKind::Quantity => \in_array($categoryId, self::DRONE_CATEGORY_IDS, true) ? 'drone' : null,
        };
    }
}

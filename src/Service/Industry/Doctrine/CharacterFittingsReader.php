<?php

declare(strict_types=1);

namespace App\Service\Industry\Doctrine;

use App\Constant\EveConstants;
use App\Dto\CharacterFitting;
use App\Dto\CharacterFittingItem;
use App\Entity\Character;
use App\Entity\Sde\InvType;
use App\Entity\User;
use App\Enum\CharacterSyncFailureReason;
use App\Industry\Domain\FleetDoctrine\EftWriter;
use App\Repository\Sde\InvTypeRepository;
use App\Service\ESI\CharacterFittingsService;
use App\Service\Sync\CharacterSyncFailure;

class CharacterFittingsReader
{
    private const string READ_STATUS = 'read';

    public function __construct(
        private readonly CharacterFittingsService $fittingsService,
        private readonly InvTypeRepository $invTypeRepository,
    ) {
    }

    /**
     * @return list<CharacterFittingsReport>
     */
    public function of(User $user): array
    {
        $characters = $user->getCharacters()->getValues();
        usort($characters, static fn (Character $left, Character $right): int => strcmp($left->getName(), $right->getName()));

        return array_map($this->reportOf(...), $characters);
    }

    private function reportOf(Character $character): CharacterFittingsReport
    {
        $refusal = $this->refusalOf($character);
        if (null !== $refusal) {
            return $this->unreadReport($character, $refusal);
        }

        try {
            $fittings = $this->fittingsService->getFittings($character);
        } catch (\Throwable $throwable) {
            return $this->unreadReport($character, CharacterSyncFailure::fromThrowable($character, $throwable)->reason->value);
        }

        return new CharacterFittingsReport(
            $character->getEveCharacterId(),
            $character->getName(),
            self::READ_STATUS,
            $this->describe($fittings),
        );
    }

    private function refusalOf(Character $character): ?string
    {
        $token = $character->getEveToken();
        if (null === $token) {
            return CharacterSyncFailureReason::MissingToken->value;
        }
        if (!$character->isAuthValid()) {
            return CharacterSyncFailureReason::AuthenticationRequired->value;
        }
        if (!$token->hasScope(EveConstants::CHARACTER_FITTINGS_SCOPE)) {
            return CharacterSyncFailureReason::MissingScope->value;
        }

        return null;
    }

    private function unreadReport(Character $character, string $status): CharacterFittingsReport
    {
        return new CharacterFittingsReport($character->getEveCharacterId(), $character->getName(), $status, []);
    }

    /**
     * @param list<CharacterFitting> $fittings
     *
     * @return list<array{fittingId: int, name: string, hullTypeId: int, hullName: string, itemCount: int, eft: string}>
     */
    private function describe(array $fittings): array
    {
        if ([] === $fittings) {
            return [];
        }
        usort($fittings, static fn (CharacterFitting $left, CharacterFitting $right): int => strcmp($left->name, $right->name));
        $types = $this->invTypeRepository->findByTypeIds($this->typeIdsOf($fittings));

        return array_map(fn (CharacterFitting $fitting): array => [
            'fittingId' => $fitting->fittingId,
            'name' => $fitting->name,
            'hullTypeId' => $fitting->shipTypeId,
            'hullName' => $this->nameOf($fitting->shipTypeId, $types),
            'itemCount' => \count($fitting->items),
            'eft' => EftWriter::write(
                $this->nameOf($fitting->shipTypeId, $types),
                $fitting->name,
                array_map(fn (CharacterFittingItem $item): array => [
                    'flag' => $item->flag,
                    'typeName' => $this->nameOf($item->typeId, $types),
                    'isCharge' => $this->isCharge($item->typeId, $types),
                    'quantity' => $item->quantity,
                ], $fitting->items),
            ),
        ], $fittings);
    }

    /**
     * @param list<CharacterFitting> $fittings
     *
     * @return list<int>
     */
    private function typeIdsOf(array $fittings): array
    {
        $typeIds = [];
        foreach ($fittings as $fitting) {
            $typeIds[$fitting->shipTypeId] = $fitting->shipTypeId;
            foreach ($fitting->items as $item) {
                $typeIds[$item->typeId] = $item->typeId;
            }
        }

        return array_values($typeIds);
    }

    /**
     * @param array<int, InvType> $types
     */
    private function nameOf(int $typeId, array $types): string
    {
        return isset($types[$typeId]) ? $types[$typeId]->getTypeName() : 'Type #'.$typeId;
    }

    /**
     * @param array<int, InvType> $types
     */
    private function isCharge(int $typeId, array $types): bool
    {
        return isset($types[$typeId]) && EveConstants::CHARGE_CATEGORY_ID === $types[$typeId]->getGroup()->getCategory()->getCategoryId();
    }
}

<?php

declare(strict_types=1);

namespace App\State\Provider\Ledger;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Ledger\MiningEntryResource;
use App\Entity\MiningEntry;
use App\Repository\MiningEntryRepository;
use App\Service\Account\AuthenticatedUser;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * @implements ProviderInterface<MiningEntryResource>
 */
class MiningEntryProvider implements ProviderInterface
{
    public function __construct(
        private readonly AuthenticatedUser $authenticatedUser,
        private readonly MiningEntryRepository $miningEntryRepository,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): MiningEntryResource
    {
        $user = $this->authenticatedUser->require();

        $id = $uriVariables['id'] ?? null;
        if ($id === null) {
            throw new NotFoundHttpException('Mining entry not found');
        }

        $entry = $this->miningEntryRepository->find($id);

        if ($entry === null || $entry->getUser()->getId()?->toRfc4122() !== $user->getId()?->toRfc4122()) {
            throw new NotFoundHttpException('Mining entry not found');
        }

        return $this->toResource($entry);
    }

    private function toResource(MiningEntry $entry): MiningEntryResource
    {
        $resource = new MiningEntryResource();
        $resource->id = $entry->getId()?->toRfc4122() ?? '';
        $resource->characterId = $entry->getCharacterId();
        $resource->characterName = $entry->getCharacterName();
        $resource->date = $entry->getDate()->format('Y-m-d');
        $resource->typeId = $entry->getTypeId();
        $resource->typeName = $entry->getTypeName();
        $resource->solarSystemId = $entry->getSolarSystemId();
        $resource->solarSystemName = $entry->getSolarSystemName();
        $resource->quantity = $entry->getQuantity();
        $resource->unitPrice = $entry->getUnitPrice();
        $resource->totalValue = $entry->getTotalValue();
        $resource->usage = $entry->getUsage();
        $resource->linkedProjectId = $entry->getLinkedProjectId();
        $resource->linkedCorpProjectId = $entry->getLinkedCorpProjectId();
        $resource->syncedAt = $entry->getSyncedAt()->format('c');

        return $resource;
    }
}

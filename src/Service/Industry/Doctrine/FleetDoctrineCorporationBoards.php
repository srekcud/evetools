<?php

declare(strict_types=1);

namespace App\Service\Industry\Doctrine;

use App\Entity\FleetDoctrine;
use App\Entity\User;
use App\Repository\CharacterRepository;

final readonly class FleetDoctrineCorporationBoards
{
    public function __construct(
        private CharacterRepository $characterRepository,
        private FleetDoctrinePilots $pilots,
    ) {
    }

    /**
     * @return list<CorporationBoard>
     */
    public function of(FleetDoctrine $doctrine, User $viewer): array
    {
        $corporationNames = [];
        foreach ($viewer->getCharacters() as $character) {
            if ($character->isAuthValid() && $character->isInPlayerCorporation()) {
                $corporationNames[$character->getCorporationId()] = $character->getCorporationName();
            }
        }
        ksort($corporationNames);

        $sharingByCorporation = array_fill_keys(array_keys($corporationNames), []);
        foreach ($this->characterRepository->findSharingSkillsInCorporations(array_keys($corporationNames)) as $character) {
            $sharingByCorporation[$character->getCorporationId()][] = $character;
        }

        $boards = [];
        foreach ($corporationNames as $corporationId => $corporationName) {
            $boards[] = new CorporationBoard(
                $corporationId,
                $corporationName,
                $this->pilots->reportsForCharacters($doctrine, $sharingByCorporation[$corporationId]),
            );
        }

        return $boards;
    }
}

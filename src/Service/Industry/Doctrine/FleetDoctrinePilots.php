<?php

declare(strict_types=1);

namespace App\Service\Industry\Doctrine;

use App\Entity\Character;
use App\Entity\FleetDoctrine;
use App\Entity\FleetDoctrineFit;
use App\Industry\Application\TypeSkillRequirements;
use App\Industry\Domain\CharacterSkills;
use App\Industry\Domain\FleetDoctrine\FlyingVerdict;
use App\Industry\Domain\FleetDoctrine\SkillRequirements;
use App\Industry\Domain\MissingSkillsRule;
use App\Industry\Domain\SkillGap;
use App\Repository\CachedCharacterSkillRepository;
use App\Repository\Sde\InvTypeRepository;

final readonly class FleetDoctrinePilots
{
    public function __construct(
        private TypeSkillRequirements $typeSkillRequirements,
        private CachedCharacterSkillRepository $cachedCharacterSkillRepository,
        private InvTypeRepository $invTypeRepository,
    ) {
    }

    /**
     * @return list<FitReport>
     */
    public function reportsOf(FleetDoctrine $doctrine): array
    {
        return $this->reportsForCharacters($doctrine, $doctrine->getOwner()->getCharacters()->getValues());
    }

    /**
     * @param list<Character> $characters
     *
     * @return list<FitReport>
     */
    public function reportsForCharacters(FleetDoctrine $doctrine, array $characters): array
    {
        $requirementsByFit = [];
        foreach ($doctrine->getFits() as $fit) {
            $requirementsByFit[] = $this->requirementsOf($fit);
        }

        $skillNames = $this->skillNamesOf($requirementsByFit);
        $skillsByCharacter = $this->skillsOfCharacters($characters);

        $reports = [];
        foreach ($doctrine->getFits()->getValues() as $index => $fit) {
            $reports[] = $this->reportOf($fit, $requirementsByFit[$index], $skillNames, $skillsByCharacter);
        }

        return $reports;
    }

    /**
     * @return list<array{skillId: int, level: int}>
     */
    private function requirementsOf(FleetDoctrineFit $fit): array
    {
        $typeIds = [$fit->getHullTypeId()];
        foreach ($fit->getEntries() as $entry) {
            $typeIds[] = $entry['typeId'];
        }

        return SkillRequirements::highestOf(array_map(
            fn (int $typeId): array => $this->typeSkillRequirements->of($typeId),
            array_values(array_unique($typeIds)),
        ));
    }

    /**
     * @param list<list<array{skillId: int, level: int}>> $requirementsByFit
     *
     * @return array<int, string>
     */
    private function skillNamesOf(array $requirementsByFit): array
    {
        $skillIds = [];
        foreach ($requirementsByFit as $requirements) {
            foreach ($requirements as $requirement) {
                $skillIds[$requirement['skillId']] = $requirement['skillId'];
            }
        }

        return $this->invTypeRepository->findNamesByTypeIds(array_values($skillIds));
    }

    /**
     * @param list<Character> $characters
     *
     * @return array<int, array{character: Character, skills: CharacterSkills}>
     */
    private function skillsOfCharacters(array $characters): array
    {
        $synchronisedIds = [];
        foreach ($characters as $character) {
            if (null !== $character->getAllSkillsSyncedAt()) {
                $synchronisedIds[] = $character->getEveCharacterId();
            }
        }
        $levelsByCharacter = $this->cachedCharacterSkillRepository->findLevelsByEveCharacterIds($synchronisedIds);

        $skillsByCharacter = [];
        foreach ($characters as $character) {
            $skillsByCharacter[$character->getEveCharacterId()] = [
                'character' => $character,
                'skills' => null === $character->getAllSkillsSyncedAt()
                    ? CharacterSkills::neverSynchronised()
                    : CharacterSkills::synchronised($levelsByCharacter[$character->getEveCharacterId()] ?? []),
            ];
        }

        return $skillsByCharacter;
    }

    /**
     * @param list<array{skillId: int, level: int}> $requirements
     * @param array<int, string> $skillNames
     * @param array<int, array{character: Character, skills: CharacterSkills}> $skillsByCharacter
     */
    private function reportOf(FleetDoctrineFit $fit, array $requirements, array $skillNames, array $skillsByCharacter): FitReport
    {
        $hasUnresolvedNames = [] !== $fit->getUnresolvedNames();
        $pilots = [];
        $countByVerdict = array_fill_keys(array_column(FlyingVerdict::cases(), 'value'), 0);
        $ranks = [];
        foreach ($skillsByCharacter as $eveCharacterId => ['character' => $character, 'skills' => $skills]) {
            $coverage = MissingSkillsRule::coverageOf($requirements, $skills);
            $verdict = FlyingVerdict::of($coverage, $hasUnresolvedNames);
            ++$countByVerdict[$verdict->value];
            $ranks[] = $verdict->rank();
            $pilots[] = [
                'characterId' => $eveCharacterId,
                'characterName' => $character->getName(),
                'verdict' => $verdict->value,
                'gaps' => array_map(
                    static fn (SkillGap $gap): array => [
                        'skillId' => $gap->skillId,
                        'skillName' => $skillNames[$gap->skillId] ?? null,
                        'requiredLevel' => $gap->requiredLevel,
                        'heldLevel' => $gap->heldLevel,
                    ],
                    $coverage->gaps,
                ),
            ];
        }
        array_multisort($ranks, SORT_ASC, array_column($pilots, 'characterName'), SORT_ASC, SORT_STRING | SORT_FLAG_CASE, $pilots);

        return new FitReport(
            $fit,
            array_map(
                static fn (array $requirement): array => [
                    'skillId' => $requirement['skillId'],
                    'skillName' => $skillNames[$requirement['skillId']] ?? null,
                    'level' => $requirement['level'],
                ],
                $requirements,
            ),
            $pilots,
            $countByVerdict,
        );
    }
}

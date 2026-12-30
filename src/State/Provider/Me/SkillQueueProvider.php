<?php

declare(strict_types=1);

namespace App\State\Provider\Me;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Me\SkillQueueEntryResource;
use App\ApiResource\Me\SkillQueueResource;
use App\Entity\Character;
use App\Service\Account\AuthenticatedUser;
use App\Service\ESI\EsiClient;
use App\Service\ESI\TokenManager;
use App\Service\TypeNameResolver;

/**
 * @implements ProviderInterface<SkillQueueResource>
 */
class SkillQueueProvider implements ProviderInterface
{
    public function __construct(
        private readonly AuthenticatedUser $authenticatedUser,
        private readonly EsiClient $esiClient,
        private readonly TokenManager $tokenManager,
        private readonly TypeNameResolver $typeNameResolver,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): SkillQueueResource
    {
        $user = $this->authenticatedUser->require();

        $resource = new SkillQueueResource();
        $queues = [];

        foreach ($user->getCharacters() as $character) {
            $token = $character->getEveToken();
            if ($token === null) {
                continue;
            }

            try {
                $this->tokenManager->getValidAccessToken($token);

                $queue = $this->esiClient->getWithCache(
                    "/characters/{$character->getEveCharacterId()}/skillqueue/",
                    $token
                );

                // Find the currently training skill (first with finish_date in the future)
                $now = new \DateTimeImmutable();
                $currentSkill = null;

                foreach ($queue as $item) {
                    if (!isset($item['finish_date'])) {
                        continue;
                    }
                    $finishDate = new \DateTimeImmutable($item['finish_date']);
                    if ($finishDate > $now) {
                        $currentSkill = $item;
                        break;
                    }
                }

                if ($currentSkill !== null) {
                    $skillName = $this->resolveTypeName($currentSkill['skill_id']);

                    $entry = new SkillQueueEntryResource();
                    $entry->characterId = $character->getId()?->toRfc4122() ?? '';
                    $entry->skillId = $currentSkill['skill_id'];
                    $entry->skillName = $skillName;
                    $entry->finishedLevel = $currentSkill['finished_level'] ?? null;
                    $entry->finishDate = $currentSkill['finish_date'];
                    $entry->queueSize = count(array_filter(
                        $queue,
                        fn ($i) => isset($i['finish_date']) && new \DateTimeImmutable($i['finish_date']) > $now
                    ));

                    $queues[] = $entry;
                }
            } catch (\Throwable) {
                $queues[] = $this->unknownEntryFor($character);
            }
        }

        $resource->skillQueues = $queues;

        return $resource;
    }

    private function unknownEntryFor(Character $character): SkillQueueEntryResource
    {
        $entry = new SkillQueueEntryResource();
        $entry->characterId = $character->getId()?->toRfc4122() ?? '';
        $entry->unknown = true;

        return $entry;
    }

    private function resolveTypeName(int $typeId): ?string
    {
        return $this->typeNameResolver->findName($typeId);
    }
}

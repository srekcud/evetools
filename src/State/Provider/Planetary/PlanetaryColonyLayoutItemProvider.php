<?php

declare(strict_types=1);

namespace App\State\Provider\Planetary;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Planetary\PlanetaryColonyLayoutResource;
use App\Repository\PlanetaryColonyLayoutRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\Planetary\Layout\PlanetaryColonyLayoutSummarizer;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Uid\Uuid;

/**
 * @implements ProviderInterface<PlanetaryColonyLayoutResource>
 */
final readonly class PlanetaryColonyLayoutItemProvider implements ProviderInterface
{
    public function __construct(
        private AuthenticatedUser $authenticatedUser,
        private PlanetaryColonyLayoutRepository $layoutRepository,
        private PlanetaryColonyLayoutSummarizer $summarizer,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): PlanetaryColonyLayoutResource
    {
        $user = $this->authenticatedUser->require();

        $id = (string) $uriVariables['id'];

        if (!Uuid::isValid($id)) {
            throw new NotFoundHttpException('Colony layout not found');
        }

        $layout = $this->layoutRepository->findOneByUserAndId($user, Uuid::fromString($id));

        if ($layout === null) {
            throw new NotFoundHttpException('Colony layout not found');
        }

        return PlanetaryColonyLayoutResource::fromEntity($layout, $this->summarizer->summarize($layout->getTemplate()));
    }
}

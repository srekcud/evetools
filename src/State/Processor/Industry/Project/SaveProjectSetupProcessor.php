<?php

declare(strict_types=1);

namespace App\State\Processor\Industry\Project;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\Industry\Project\ProjectSetupResource;
use App\ApiResource\Input\Industry\Project\SaveProjectSetupInput;
use App\Repository\IndustryProjectBomLineRepository;
use App\Repository\IndustryProjectRepository;
use App\Service\Industry\Project\IndustryProjectService;
use App\Service\Industry\Project\ProjectWorkStationChoices;
use App\Service\Industry\Project\SourcingMarketAccess;
use App\Service\Mercure\MercurePublisherService;
use App\State\Provider\Industry\Project\ProjectAccessChecker;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * @implements ProcessorInterface<SaveProjectSetupInput, ProjectSetupResource>
 */
final readonly class SaveProjectSetupProcessor implements ProcessorInterface
{
    public function __construct(
        private Security $security,
        private IndustryProjectRepository $projectRepository,
        private ProjectAccessChecker $accessChecker,
        private SourcingMarketAccess $access,
        private ProjectWorkStationChoices $workStationChoices,
        private IndustryProjectService $projectService,
        private IndustryProjectBomLineRepository $bomLineRepository,
        private EntityManagerInterface $entityManager,
        private MercurePublisherService $mercurePublisher,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ProjectSetupResource
    {
        throw new \LogicException('not implemented');
    }
}

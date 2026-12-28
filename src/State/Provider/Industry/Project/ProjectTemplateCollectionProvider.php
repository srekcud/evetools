<?php

declare(strict_types=1);

namespace App\State\Provider\Industry\Project;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Industry\Project\IndustryProjectTemplateResource;
use App\Entity\IndustryProjectTemplate;
use App\Repository\IndustryProjectRepository;
use App\Repository\IndustryProjectTemplateRepository;
use App\Service\Account\AuthenticatedUser;

/**
 * @implements ProviderInterface<IndustryProjectTemplateResource>
 */
class ProjectTemplateCollectionProvider implements ProviderInterface
{
    public function __construct(
        private readonly AuthenticatedUser $authenticatedUser,
        private readonly IndustryProjectTemplateRepository $templateRepository,
        private readonly IndustryProjectRepository $projectRepository,
    ) {
    }

    /** @return list<IndustryProjectTemplateResource> */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        $user = $this->authenticatedUser->require();

        $templates = $this->templateRepository->findVisibleTo($user);
        $usageCounts = $this->projectRepository->countByTemplate($templates);

        return array_map(
            static fn (IndustryProjectTemplate $template): IndustryProjectTemplateResource => IndustryProjectTemplateResource::fromTemplate($template, $user, $usageCounts[(string) $template->getId()]),
            $templates,
        );
    }
}

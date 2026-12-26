<?php

declare(strict_types=1);

namespace App\State\Provider\Industry\Project;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Industry\Project\ProjectDistributionResource;
use App\Entity\User;
use App\Repository\IndustryProjectRepository;
use App\Service\Industry\Project\DistributionResult;
use App\Service\Industry\Project\ProjectDistributionService;
use App\Service\Industry\Project\ParticipantDistribution;
use App\Service\Industry\Project\UnclaimedStockLine;
use App\Service\Industry\Project\UnmatchedSale;
use App\Service\Industry\Project\UnsoldProduct;
use App\Service\UuidOrNotFound;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;

/**
 * @implements ProviderInterface<ProjectDistributionResource>
 */
class ProjectDistributionProvider implements ProviderInterface
{
    public function __construct(
        private readonly Security $security,
        private readonly IndustryProjectRepository $projectRepository,
        private readonly ProjectAccessChecker $accessChecker,
        private readonly ProjectDistributionService $distributionService,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): ProjectDistributionResource
    {
        $user = $this->security->getUser();

        if (!$user instanceof User) {
            throw new UnauthorizedHttpException('Bearer', 'Unauthorized');
        }

        $projectId = $uriVariables['projectId'] ?? null;
        if ($projectId === null) {
            throw new NotFoundHttpException('Project not found');
        }

        $project = $this->projectRepository->find(UuidOrNotFound::of($projectId, 'Project not found'));
        if ($project === null) {
            throw new NotFoundHttpException('Project not found');
        }

        $this->accessChecker->assertAcceptedMember($user, $project);

        $result = $this->distributionService->calculateDistribution($project);

        return $this->mapToResource($projectId, $result);
    }

    private function mapToResource(string $projectId, DistributionResult $result): ProjectDistributionResource
    {
        $resource = new ProjectDistributionResource();
        $resource->id = $projectId;
        $resource->totalRevenue = $result->totalRevenue;
        $resource->marketRevenue = $result->marketRevenue;
        $resource->contractRevenue = $result->contractRevenue;
        $resource->contractFees = $result->contractFees;
        $resource->brokerFee = $result->brokerFee;
        $resource->salesTax = $result->salesTax;
        $resource->netRevenue = $result->netRevenue;
        $resource->totalProjectCost = $result->totalProjectCost;
        $resource->committedCost = $result->committedCost;
        $resource->marginPercent = $result->marginPercent;
        $resource->awaitingSales = $result->awaitingSales;
        $resource->unsoldProducts = array_map(
            static fn (UnsoldProduct $unsoldProduct): array => [
                'typeId' => $unsoldProduct->typeId,
                'typeName' => $unsoldProduct->typeName,
                'unsoldQuantity' => $unsoldProduct->unsoldQuantity,
                'lastUnitPrice' => $unsoldProduct->lastUnitPrice,
            ],
            $result->unsoldProducts,
        );
        $resource->unmatchedSales = array_map(
            static fn (UnmatchedSale $unmatchedSale): array => [
                'typeId' => $unmatchedSale->typeId,
                'typeName' => $unmatchedSale->typeName,
                'quantity' => $unmatchedSale->quantity,
                'revenue' => $unmatchedSale->revenue,
            ],
            $result->unmatchedSales,
        );
        $resource->projectedMarginPercent = $result->projectedMarginPercent;
        $resource->breakEvenPerUnit = $result->breakEvenPerUnit;
        $resource->breakEvenUnknownReason = $result->breakEvenUnknownReason;
        $resource->costPerUnit = $result->costPerUnit;
        $resource->costPerUnitUnknownReason = $result->costPerUnitUnknownReason;
        $resource->surplusStored = $result->surplusStored;
        $resource->storedSurplusValue = $result->storedSurplusValue;
        $resource->unclaimedStockLines = array_map(
            static fn (UnclaimedStockLine $line): array => [
                'bomLineId' => $line->bomLineId,
                'typeId' => $line->typeId,
                'typeName' => $line->typeName,
                'quantity' => $line->quantity,
            ],
            $result->unclaimedStockLines,
        );
        $resource->members = array_values(array_map(
            fn (ParticipantDistribution $member) => [
                'memberId' => $member->memberId,
                'characterName' => $member->characterName,
                'totalCostsEngaged' => $member->totalCostsEngaged,
                'materialCosts' => $member->materialCosts,
                'jobInstallCosts' => $member->jobInstallCosts,
                'bpcCosts' => $member->bpcCosts,
                'lineRentalCosts' => $member->lineRentalCosts,
                'courierCosts' => $member->courierCosts,
                'sharePercent' => $member->sharePercent,
                'profitPart' => $member->profitPart,
                'payoutTotal' => $member->payoutTotal,
            ],
            $result->members,
        ));

        return $resource;
    }
}

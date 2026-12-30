<?php

declare(strict_types=1);

namespace App\ApiResource\Industry\Project;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Link;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model;
use App\ApiResource\Input\Industry\Project\RecordSaleFromContractInput;
use App\ApiResource\Input\Industry\Project\RecordSaleFromWalletTransactionInput;
use App\ApiResource\Input\Industry\Project\RecordSaleInput;
use App\ApiResource\Input\Industry\Project\RecordSalesFromWalletTransactionsInput;
use App\ApiResource\Input\Industry\Project\UpdateSaleInput;
use App\Entity\IndustryProjectSale;
use App\Entity\User;
use App\Service\Industry\Project\PilotName;
use App\State\Processor\Industry\Project\DeleteSaleProcessor;
use App\State\Processor\Industry\Project\RecordSaleFromContractProcessor;
use App\State\Processor\Industry\Project\RecordSaleFromWalletTransactionProcessor;
use App\State\Processor\Industry\Project\RecordSaleProcessor;
use App\State\Processor\Industry\Project\RecordSalesFromWalletTransactionsProcessor;
use App\State\Processor\Industry\Project\UpdateSaleProcessor;
use App\State\Provider\Industry\Project\ProjectSaleCollectionProvider;
use App\State\Provider\Industry\Project\ProjectSaleItemProvider;

#[ApiResource(
    shortName: 'IndustryProjectSale',
    description: 'Sales recorded for a group industry project',
    operations: [
        new GetCollection(
            uriTemplate: '/industry/projects/{projectId}/sales',
            uriVariables: [
                'projectId' => new Link(fromClass: IndustryProjectResource::class),
            ],
            provider: ProjectSaleCollectionProvider::class,
            openapi: new Model\Operation(
                summary: 'List project sales',
                description: 'Returns all sales recorded for the project',
                tags: ['Group Industry - Sales'],
            ),
        ),
        new Post(
            uriTemplate: '/industry/projects/{projectId}/sales',
            uriVariables: [
                'projectId' => new Link(fromClass: IndustryProjectResource::class),
            ],
            processor: RecordSaleProcessor::class,
            input: RecordSaleInput::class,
            openapi: new Model\Operation(
                summary: 'Record a sale',
                description: 'Records a new sale for the project (accepted participants)',
                tags: ['Group Industry - Sales'],
            ),
        ),
        new Post(
            uriTemplate: '/industry/projects/{projectId}/sales/from-wallet-transaction',
            uriVariables: [
                'projectId' => new Link(fromClass: IndustryProjectResource::class),
            ],
            processor: RecordSaleFromWalletTransactionProcessor::class,
            input: RecordSaleFromWalletTransactionInput::class,
            openapi: new Model\Operation(
                summary: 'Record a sale from a wallet transaction',
                description: 'Records a sale of the project from a sale of one of your wallet transactions (accepted participants)',
                tags: ['Group Industry - Sales'],
            ),
        ),
        new Post(
            uriTemplate: '/industry/projects/{projectId}/sales/from-wallet-transactions',
            uriVariables: [
                'projectId' => new Link(fromClass: IndustryProjectResource::class),
            ],
            processor: RecordSalesFromWalletTransactionsProcessor::class,
            input: RecordSalesFromWalletTransactionsInput::class,
            output: RecordedSalesBatchResource::class,
            openapi: new Model\Operation(
                summary: 'Record several sales from wallet transactions',
                description: 'Records a sale for each listed sale of your wallet transactions and publishes a single project event; refused lines are returned with their message (accepted participants)',
                tags: ['Group Industry - Sales'],
            ),
        ),
        new Post(
            uriTemplate: '/industry/projects/{projectId}/sales/from-contract',
            uriVariables: [
                'projectId' => new Link(fromClass: IndustryProjectResource::class),
            ],
            processor: RecordSaleFromContractProcessor::class,
            input: RecordSaleFromContractInput::class,
            openapi: new Model\Operation(
                summary: 'Record a sale from a finished contract',
                description: 'Records a sale of the project from a finished item exchange contract of one of your characters (accepted participants)',
                tags: ['Group Industry - Sales'],
            ),
        ),
        new Patch(
            uriTemplate: '/industry/projects/{projectId}/sales/{id}',
            uriVariables: [
                'projectId' => new Link(fromClass: IndustryProjectResource::class),
                'id' => new Link(fromClass: self::class),
            ],
            provider: ProjectSaleItemProvider::class,
            processor: UpdateSaleProcessor::class,
            input: UpdateSaleInput::class,
            openapi: new Model\Operation(
                summary: 'Correct a sale',
                description: 'Corrects a recorded sale of the project (owner, admin, or the participant whose character sold it)',
                tags: ['Group Industry - Sales'],
            ),
        ),
        new Delete(
            uriTemplate: '/industry/projects/{projectId}/sales/{id}',
            uriVariables: [
                'projectId' => new Link(fromClass: IndustryProjectResource::class),
                'id' => new Link(fromClass: self::class),
            ],
            provider: ProjectSaleItemProvider::class,
            processor: DeleteSaleProcessor::class,
            openapi: new Model\Operation(
                summary: 'Delete a sale',
                description: 'Deletes a recorded sale of the project (owner, admin, or the participant whose character sold it)',
                tags: ['Group Industry - Sales'],
            ),
        ),
    ],
    security: "is_granted('ROLE_USER')",
    paginationEnabled: false,
    normalizationContext: ['skip_null_values' => false],
)]
class ProjectSaleResource
{
    #[ApiProperty(required: true, identifier: true)]
    public string $id;

    #[ApiProperty(required: true)]
    public int $typeId;

    #[ApiProperty(required: true)]
    public string $typeName;

    #[ApiProperty(required: true)]
    public int $quantity;

    #[ApiProperty(required: true)]
    public float $unitPrice;

    #[ApiProperty(required: true)]
    public float $totalPrice;

    #[ApiProperty(required: true)]
    public ?string $venue = null;

    #[ApiProperty(required: true, schema: ['type' => 'string', 'enum' => ProjectLedgerSchema::SALE_CHANNELS])]
    public string $channel = 'market';

    #[ApiProperty(required: true)]
    public ?int $contractId = null;

    #[ApiProperty(required: true)]
    public ?float $contractFees = null;

    #[ApiProperty(required: true)]
    public string $soldAt;

    #[ApiProperty(required: true)]
    public ?string $recordedByCharacterName = null;

    #[ApiProperty(required: true)]
    public ?int $sellerCharacterId = null;

    #[ApiProperty(required: true)]
    public ?string $sellerCharacterName = null;

    #[ApiProperty(required: true)]
    public bool $linkedToWalletTransaction = false;

    #[ApiProperty(required: true)]
    public bool $heldByViewer = false;

    #[ApiProperty(required: true)]
    public string $createdAt;

    public static function fromSale(IndustryProjectSale $sale, User $viewer, ?float $contractFees = null): self
    {
        $resource = new self();
        $resource->id = $sale->getId()->toRfc4122();
        $resource->typeId = $sale->getTypeId();
        $resource->typeName = $sale->getTypeName();
        $resource->quantity = $sale->getQuantity();
        $resource->unitPrice = $sale->getUnitPrice();
        $resource->totalPrice = $sale->getTotalPrice();
        $resource->venue = $sale->getVenue();
        $resource->channel = $sale->getChannel()->value;
        $resource->contractId = $sale->getContractId();
        $resource->contractFees = $contractFees;
        $resource->soldAt = $sale->getSoldAt()->format(\DateTimeInterface::ATOM);
        $resource->recordedByCharacterName = PilotName::of($sale->getRecordedBy());
        $seller = $sale->getSeller();
        if ($seller === null) {
            $resource->sellerCharacterId = null;
            $resource->sellerCharacterName = null;
        } elseif ($viewer->getCharacters()->contains($seller)) {
            $resource->sellerCharacterId = $seller->getEveCharacterId();
            $resource->sellerCharacterName = $seller->getName();
        } else {
            $sellerUser = $seller->getUser();
            $resource->sellerCharacterId = $sellerUser?->getMainCharacter()?->getEveCharacterId();
            $resource->sellerCharacterName = PilotName::of($sellerUser);
        }
        $resource->linkedToWalletTransaction = $sale->getWalletTransaction() !== null;
        $resource->heldByViewer = $sale->isHeldBy($viewer);
        $resource->createdAt = $sale->getCreatedAt()->format(\DateTimeInterface::ATOM);

        return $resource;
    }
}

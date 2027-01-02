<?php

declare(strict_types=1);

namespace App\Tests\Unit\State\Processor\Industry\Project;

use ApiPlatform\Metadata\Post;
use App\ApiResource\Input\Industry\Project\CreateProjectInput;
use App\Entity\IndustryProject;
use App\Entity\Sde\IndustryActivityProduct;
use App\Entity\Sde\InvType;
use App\Entity\User;
use App\Industry\Application\InventionRecipe;
use App\Industry\Domain\Runs;
use App\Repository\IndustryProjectParticipantRepository;
use App\Repository\IndustryProjectTemplateRepository;
use App\Repository\IndustryUserSettingsRepository;
use App\Repository\Sde\IndustryActivityProductRepository;
use App\Repository\Sde\InvTypeRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\Industry\ProfitMarginService;
use App\Service\Industry\Project\CreateProjectData;
use App\Service\Industry\Project\IndustryProjectService;
use App\Service\Industry\Project\PastedEfficiencyInventionDecryptor;
use App\Service\Industry\Project\ProjectSellStructures;
use App\Service\Industry\SalesFees\SellerSalesFeesResolver;
use App\Service\Memory\ReadScopeMemory;
use App\State\Mapper\Industry\Project\ProjectResourceMapper;
use App\State\Processor\Industry\Project\CreateProjectProcessor;
use App\Tests\Unit\Industry\Application\Double\InMemoryDecryptors;
use App\Tests\Unit\Industry\Application\Double\InMemoryInventionCatalog;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use App\Service\Industry\Project\ProjectRawMaterialSafetyMargins;

#[CoversClass(CreateProjectProcessor::class)]
#[AllowMockObjectsWithoutExpectations]
#[Group('issue-2185')]
final class CreateProjectProcessorSdeReadsTest extends TestCase
{
    private const int REDEEMER_TYPE_ID = 17_715;
    private const int SABRE_TYPE_ID = 22_456;

    private InvTypeRepository&MockObject $types;
    private IndustryActivityProductRepository&MockObject $producers;
    private CreateProjectProcessor $processor;
    private ?CreateProjectData $createdProjectData = null;

    protected function setUp(): void
    {
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn($this->createStub(User::class));
        $projectService = $this->createStub(IndustryProjectService::class);
        $projectService->method('createProject')->willReturnCallback(function (User $owner, CreateProjectData $data): IndustryProject {
            $this->createdProjectData = $data;

            return new IndustryProject(new User());
        });
        $this->types = $this->createMock(InvTypeRepository::class);
        $this->producers = $this->createMock(IndustryActivityProductRepository::class);
        $this->processor = new CreateProjectProcessor(
            new AuthenticatedUser($security),
            $projectService,
            $this->createStub(IndustryProjectParticipantRepository::class),
            $this->createStub(ProjectResourceMapper::class),
            $this->types,
            $this->producers,
            $this->createStub(SellerSalesFeesResolver::class),
            $this->createStub(IndustryProjectTemplateRepository::class),
            new ProjectSellStructures(),
            new PastedEfficiencyInventionDecryptor(
                InMemoryDecryptors::none(),
                new InMemoryInventionCatalog([self::SABRE_TYPE_ID => new InventionRecipe(1, 2, 0.34, new Runs(10), [])]),
                $this->createStub(ProfitMarginService::class),
                $this->createStub(IndustryUserSettingsRepository::class),
            ),
            new ReadScopeMemory(),
            new ProjectRawMaterialSafetyMargins($this->createStub(IndustryUserSettingsRepository::class)),
        );
    }

    public function testEachDistinctNamePastedIsResolvedOnceWhateverTheNumberOfItems(): void
    {
        $resolved = [];
        $this->types->expects(self::exactly(2))->method('findOneByName')->willReturnCallback(function (string $name) use (&$resolved): InvType {
            $resolved[] = $name;

            return $this->typeNamed($name);
        });
        $this->producers->method('findBlueprintForProduct')->willReturn($this->blueprintOf(self::REDEEMER_TYPE_ID));

        $this->processor->process($this->pastedInput(['Redeemer', 'Sabre', 'Redeemer', ' Redeemer ', 'Sabre']), new Post());

        self::assertSame(['Redeemer', 'Sabre'], $resolved);
        self::assertNotNull($this->createdProjectData);
        self::assertSame(
            ['Redeemer', 'Sabre', 'Redeemer', 'Redeemer', 'Sabre'],
            array_column($this->createdProjectData->items, 'typeName'),
        );
        self::assertSame(
            [self::REDEEMER_TYPE_ID, self::SABRE_TYPE_ID, self::REDEEMER_TYPE_ID, self::REDEEMER_TYPE_ID, self::SABRE_TYPE_ID],
            array_column($this->createdProjectData->items, 'typeId'),
        );
    }

    public function testNameNotFoundIsAskedOnceAndStillReportedForEachItem(): void
    {
        $this->types->expects(self::once())->method('findOneByName')->willReturn(null);

        try {
            $this->processor->process($this->pastedInput(['Ghost ship', 'Ghost ship']), new Post());
            self::fail('An unknown name must be refused');
        } catch (BadRequestHttpException $exception) {
            self::assertSame('Unknown item(s): Ghost ship, Ghost ship. Check the spelling and try again.', $exception->getMessage());
        }
    }

    private function pastedInput(array $names): CreateProjectInput
    {
        $input = new CreateProjectInput();
        $input->items = array_map(fn (string $name): array => $this->itemOf(0, $name), $names);

        return $input;
    }

    private function itemOf(int $typeId, string $typeName): array
    {
        return ['typeId' => $typeId, 'typeName' => $typeName, 'meLevel' => 2, 'teLevel' => 4, 'runs' => 1];
    }

    private function typeNamed(string $name): InvType
    {
        $typeId = 'sabre' === strtolower($name) ? self::SABRE_TYPE_ID : self::REDEEMER_TYPE_ID;

        return (new InvType())->setTypeId($typeId)->setTypeName(ucfirst(strtolower($name)));
    }

    private function blueprintOf(int $productTypeId): IndustryActivityProduct
    {
        return (new IndustryActivityProduct())->setTypeId($productTypeId + 1)->setActivityId(1)->setProductTypeId($productTypeId)->setQuantity(1);
    }
}

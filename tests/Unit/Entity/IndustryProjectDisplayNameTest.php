<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\IndustryProject;
use App\Entity\IndustryProjectProduct;
use App\Entity\User;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(IndustryProject::class)]
#[Group('issue-1795')]
final class IndustryProjectDisplayNameTest extends TestCase
{
    private const int RIFTER = 587;
    private const int MERLIN = 603;
    private const int NOMAD = 34_328;

    public function testNamedProjectKeepsItsNameWhateverItsProducts(): void
    {
        $project = (new IndustryProject(new User()))->rename('Fuel batch');
        $this->product($project, self::RIFTER, 'Rifter', 2);

        self::assertSame('Fuel batch', $project->getDisplayName());
    }

    #[DataProvider('absentNames')]
    public function testProjectWithoutAUsableNameIsLabelledByItsFirstProduct(?string $name): void
    {
        $project = (new IndustryProject(new User()))->rename($name);
        $this->product($project, self::NOMAD, 'Nomad', 3);

        self::assertSame('3x Nomad', $project->getDisplayName());
    }

    /**
     * @return iterable<string, array{?string}>
     */
    public static function absentNames(): iterable
    {
        yield 'null' => [null];
        yield 'empty' => [''];
        yield 'blank' => ['   '];
    }

    public function testRunsOfTheLinesOfTheSameTypeAreAddedWithAThousandsSeparator(): void
    {
        $project = new IndustryProject(new User());
        $this->product($project, self::NOMAD, 'Nomad', 600);
        $this->product($project, self::NOMAD, 'Nomad', 600);

        self::assertSame('1,200x Nomad', $project->getDisplayName());
    }

    public function testOtherTypesAreCountedAfterTheFirstOne(): void
    {
        $project = new IndustryProject(new User());
        $this->product($project, self::RIFTER, 'Rifter', 2);
        $this->product($project, self::MERLIN, 'Merlin', 1);
        $this->product($project, self::NOMAD, 'Nomad', 4);
        $this->product($project, self::MERLIN, 'Merlin', 1);

        self::assertSame('2x Rifter +2', $project->getDisplayName());
    }

    public function testUnnamedProjectWithoutProductHasNoDisplayName(): void
    {
        self::assertNull((new IndustryProject(new User()))->getDisplayName());
    }

    private function product(IndustryProject $project, int $typeId, string $typeName, int $runs): void
    {
        $project->addProduct((new IndustryProjectProduct())->setTypeId($typeId)->setTypeName($typeName)->setRuns($runs));
    }
}

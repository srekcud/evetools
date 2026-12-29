<?php

declare(strict_types=1);

namespace App\Tests\Integration\ApiResource;

use ApiPlatform\Metadata\HttpOperation;
use ApiPlatform\Metadata\Resource\Factory\ResourceMetadataCollectionFactoryInterface;
use ApiPlatform\Metadata\Resource\Factory\ResourceNameCollectionFactoryInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

#[Group('issue-1942')]
final class UriVariableLinksTest extends KernelTestCase
{
    public function testEveryUriVariableOfAnOperationIsLinkedToASingleIdentifier(): void
    {
        $compositeLinks = [];
        $readLinksCount = 0;
        foreach ($this->operations() as $operation) {
            foreach ($operation->getUriVariables() ?? [] as $parameterName => $link) {
                ++$readLinksCount;
                if (\count($link->getIdentifiers() ?? []) > 1) {
                    $compositeLinks[] = $operation->getUriTemplate() . ' ' . $parameterName;
                }
            }
        }

        self::assertGreaterThan(0, $readLinksCount);
        self::assertSame([], $compositeLinks);
    }

    /**
     * @return iterable<HttpOperation>
     */
    private function operations(): iterable
    {
        self::bootKernel();
        $container = self::getContainer();
        $metadataFactory = $container->get(ResourceMetadataCollectionFactoryInterface::class);
        foreach ($container->get(ResourceNameCollectionFactoryInterface::class)->create() as $resourceClass) {
            foreach ($metadataFactory->create($resourceClass) as $resourceMetadata) {
                foreach ($resourceMetadata->getOperations() ?? [] as $operation) {
                    if ($operation instanceof HttpOperation) {
                        yield $operation;
                    }
                }
            }
        }
    }
}

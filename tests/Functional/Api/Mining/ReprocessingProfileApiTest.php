<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\Mining;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

#[Group('issue-2246')]
final class ReprocessingProfileApiTest extends WebTestCase
{
    private const string ENDPOINT = '/api/mining/reprocessing-profile';
    private const array UNKNOWN_FIELDS = [
        'characterId',
        'oreProcessingSkillTypeId',
        'location',
        'rigTier',
        'security',
        'implantPercent',
        'reprocessingLevel',
        'reprocessingEfficiencyLevel',
        'oreProcessingLevel',
        'reprocessYield',
        'failure',
        'computedAt',
    ];

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        self::getContainer()->set('logger', new NullLogger());
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $pilot = new User();
        $entityManager->persist($pilot);
        $entityManager->flush();
        $this->client->loginUser($pilot, 'api');
    }

    public function testAPilotWithoutProfileGetsEveryUnknownFieldAsAnExplicitNull(): void
    {
        $this->client->request('GET', self::ENDPOINT, server: ['HTTP_ACCEPT' => 'application/json']);

        self::assertResponseStatusCodeSame(200);
        $json = json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertFalse($json['configured'] ?? null);
        foreach (self::UNKNOWN_FIELDS as $unknownField) {
            self::assertArrayHasKey($unknownField, $json);
            self::assertNull($json[$unknownField], $unknownField);
        }
    }
}

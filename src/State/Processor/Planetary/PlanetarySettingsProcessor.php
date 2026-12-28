<?php

declare(strict_types=1);

namespace App\State\Processor\Planetary;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use ApiPlatform\Validator\Exception\ValidationException;
use App\ApiResource\Planetary\PlanetarySettingsResource;
use App\Entity\User;
use App\Service\Planetary\PlanetaryHomeLocationCatalog;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;

/**
 * @implements ProcessorInterface<PlanetarySettingsResource, PlanetarySettingsResource>
 */
final readonly class PlanetarySettingsProcessor implements ProcessorInterface
{
    public const int MIN_COVERAGE_WEEKS = 1;
    public const int MAX_COVERAGE_WEEKS = 52;
    public const int MAX_EXCLUDED_TYPES = 200;
    public const int MAX_SUPPLY_DAYS = 90;
    public const array SUPPLY_ROUNDING_STEPS = [User::NO_PLANETARY_SUPPLY_ROUNDING_STEP, 100, 1000];

    public function __construct(
        private Security $security,
        private EntityManagerInterface $entityManager,
        private PlanetaryHomeLocationCatalog $catalog,
        private int $defaultMarketStructureId,
        private string $defaultMarketStructureName,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): PlanetarySettingsResource
    {
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            throw new UnauthorizedHttpException('Bearer', 'Authentication required');
        }

        assert($data instanceof PlanetarySettingsResource);

        $violations = new ConstraintViolationList();
        $this->checkCoverageWeeks($data->coverageWeeks, $violations);
        $this->checkExcludedTypeIds($data->excludedTypeIds, $violations);
        $this->checkSupplyDays($data->supplyDays, $violations);
        $this->checkSupplyRoundingStep($data->supplyRoundingStep, $violations);
        $homeLocationName = $this->resolveHomeLocationName($user, $data->homeLocationId, $violations);

        if ($violations->count() > 0) {
            throw new ValidationException($violations);
        }

        $user->setPlanetaryCoverageWeeks($data->coverageWeeks);
        $user->setPlanetaryExcludedTypeIds($data->excludedTypeIds);
        $user->setPlanetaryHomeLocation($data->homeLocationId, $homeLocationName);
        $user->setPlanetarySupplyRefill($data->supplyDays, $data->supplyRoundingStep, $data->supplyOptimized);
        $this->entityManager->flush();

        return PlanetarySettingsResource::forUser($user, $this->defaultMarketStructureId, $this->defaultMarketStructureName);
    }

    private function checkCoverageWeeks(int $coverageWeeks, ConstraintViolationList $violations): void
    {
        if ($coverageWeeks >= self::MIN_COVERAGE_WEEKS && $coverageWeeks <= self::MAX_COVERAGE_WEEKS) {
            return;
        }

        $message = sprintf('The coverage must be between %d and %d weeks.', self::MIN_COVERAGE_WEEKS, self::MAX_COVERAGE_WEEKS);
        $violations->add(new ConstraintViolation($message, $message, [], $coverageWeeks, 'coverageWeeks', $coverageWeeks));
    }

    private function checkSupplyDays(float $supplyDays, ConstraintViolationList $violations): void
    {
        if (is_finite($supplyDays) && $supplyDays > 0 && $supplyDays <= self::MAX_SUPPLY_DAYS) {
            return;
        }

        $message = sprintf('The refill duration must be above 0 and at most %d days.', self::MAX_SUPPLY_DAYS);
        $violations->add(new ConstraintViolation($message, $message, [], $supplyDays, 'supplyDays', $supplyDays));
    }

    private function checkSupplyRoundingStep(int $roundingStep, ConstraintViolationList $violations): void
    {
        if (\in_array($roundingStep, self::SUPPLY_ROUNDING_STEPS, true)) {
            return;
        }

        $message = sprintf('The rounding step must be one of %s.', implode(', ', self::SUPPLY_ROUNDING_STEPS));
        $violations->add(new ConstraintViolation($message, $message, [], $roundingStep, 'supplyRoundingStep', $roundingStep));
    }

    /**
     * @param list<int> $excludedTypeIds
     */
    private function checkExcludedTypeIds(array $excludedTypeIds, ConstraintViolationList $violations): void
    {
        if (\count($excludedTypeIds) > self::MAX_EXCLUDED_TYPES) {
            $message = sprintf('At most %d products can be excluded.', self::MAX_EXCLUDED_TYPES);
            $violations->add(new ConstraintViolation($message, $message, [], $excludedTypeIds, 'excludedTypeIds', $excludedTypeIds));

            return;
        }

        foreach ($excludedTypeIds as $typeId) {
            if (!\is_int($typeId) || $typeId < 1) {
                $message = 'Each excluded product must be a positive integer type identifier.';
                $violations->add(new ConstraintViolation($message, $message, [], $excludedTypeIds, 'excludedTypeIds', $excludedTypeIds));

                return;
            }
        }
    }

    private function resolveHomeLocationName(User $user, ?int $locationId, ConstraintViolationList $violations): ?string
    {
        if ($locationId === null) {
            return null;
        }

        if ($locationId === $user->getPlanetaryHomeLocationId()) {
            return $user->getPlanetaryHomeLocationName();
        }

        foreach ($this->catalog->forUser($user) as $candidate) {
            if ($candidate['locationId'] === $locationId) {
                return $candidate['locationName'];
            }
        }

        $message = 'This location is not known to any of your characters.';
        $violations->add(new ConstraintViolation($message, $message, [], $locationId, 'homeLocationId', $locationId));

        return null;
    }
}

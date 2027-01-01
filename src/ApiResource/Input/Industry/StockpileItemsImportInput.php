<?php

declare(strict_types=1);

namespace App\ApiResource\Input\Industry;

use App\Entity\FleetDoctrine;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

class StockpileItemsImportInput
{
    public const int MAXIMUM_MULTIPLIER = 1000;

    #[Assert\NotNull]
    #[Assert\Choice(choices: ['eft', 'multibuy', 'doctrine'])]
    public ?string $source = null;

    #[Assert\Length(max: FleetDoctrine::MAXIMUM_EFT_LENGTH)]
    public ?string $text = null;

    public ?string $doctrineId = null;

    #[Assert\Range(min: 1, max: self::MAXIMUM_MULTIPLIER)]
    public int $multiplier = 1;

    #[Assert\Choice(choices: ['replace', 'merge'])]
    public string $mode = 'merge';

    #[Assert\Callback]
    public function validateSource(ExecutionContextInterface $context): void
    {
        if ('doctrine' === $this->source) {
            if (null === $this->doctrineId || '' === trim($this->doctrineId)) {
                $context->buildViolation('A doctrine is required.')->atPath('doctrineId')->addViolation();
            }

            return;
        }

        if (null !== $this->source && (null === $this->text || '' === trim($this->text))) {
            $context->buildViolation('The text must not be blank.')->atPath('text')->addViolation();
        }
    }
}

<?php

declare(strict_types=1);

namespace App\ApiResource\Input\Industry\Project;

use App\Enum\SourcingMarket;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

class SaveProjectSetupInput
{
    public const int MAXIMUM_MARKETS = 500;

    /** @var array<string, string|null> */
    #[Assert\Count(max: UpdateProjectInput::MAXIMUM_WORK_STATIONS)]
    #[Assert\All([new Assert\Type('string'), new Assert\Uuid()])]
    public array $workStations = [];

    /** @var list<int>|null */
    #[Assert\Count(max: UpdateProjectInput::MAXIMUM_BLACKLIST_ENTRIES)]
    #[Assert\All([new Assert\NotNull(), new Assert\Type('int'), new Assert\Positive(), new Assert\LessThanOrEqual(UpdateProjectInput::MAXIMUM_TYPE_ID)])]
    public ?array $blacklistTypeIds = null;

    /** @var array<int|string, string> */
    #[Assert\Count(max: self::MAXIMUM_MARKETS)]
    #[Assert\All([new Assert\NotNull(), new Assert\Choice(choices: [SourcingMarket::Jita->value, SourcingMarket::Structure->value])])]
    public array $markets = [];

    #[Assert\Callback]
    public function validateTheMarketKeys(ExecutionContextInterface $context): void
    {
        foreach (array_keys($this->markets) as $typeId) {
            if (!\is_int($typeId) || $typeId <= 0 || $typeId > UpdateProjectInput::MAXIMUM_TYPE_ID) {
                $context->buildViolation('The key of a market must be the type id of a material, as a positive integer.')
                    ->atPath('markets')
                    ->addViolation();

                return;
            }
        }
    }
}

<?php

declare(strict_types=1);

namespace App\ApiResource\Input\Industry\Project;

use Symfony\Component\Validator\Constraints as Assert;

class AllocateAllUnclaimedStockInput
{
    #[Assert\NotBlank]
    #[Assert\Choice(choices: [AllocateUnclaimedStockInput::MODE_ASSIGN, AllocateUnclaimedStockInput::MODE_DONATE])]
    public ?string $mode = null;

    #[Assert\Uuid]
    public ?string $participantId = null;
}

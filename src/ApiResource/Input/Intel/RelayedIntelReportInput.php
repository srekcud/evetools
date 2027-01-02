<?php

declare(strict_types=1);

namespace App\ApiResource\Input\Intel;

use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

class RelayedIntelReportInput
{
    public const int MAXIMUM_SOLAR_SYSTEM_ID = 2_147_483_647;
    public const int MAXIMUM_HOSTILE_COUNT = 999;
    public const int MAXIMUM_NAMES = 20;
    public const int MAXIMUM_NAME_LENGTH = 100;
    public const string STATUS_HOSTILE = 'hostile';
    public const string STATUS_CLEAR = 'clear';

    #[Assert\Sequentially([
        new Assert\NotNull(),
        new Assert\Type('int'),
        new Assert\Range(min: 1, max: self::MAXIMUM_SOLAR_SYSTEM_ID),
    ])]
    public mixed $solarSystemId = null;

    #[Assert\Sequentially([
        new Assert\NotNull(),
        new Assert\Type('string'),
        new Assert\Choice(choices: [self::STATUS_HOSTILE, self::STATUS_CLEAR]),
    ])]
    public mixed $status = null;

    #[Assert\Type('int')]
    #[Assert\Range(min: 0, max: self::MAXIMUM_HOSTILE_COUNT)]
    public mixed $hostileCount = null;

    #[Assert\Sequentially([
        new Assert\NotNull(),
        new Assert\Type('array'),
        new Assert\Count(max: self::MAXIMUM_NAMES),
        new Assert\All([
            new Assert\Sequentially([
                new Assert\Type('string'),
                new Assert\NotBlank(normalizer: 'trim'),
                new Assert\Length(max: self::MAXIMUM_NAME_LENGTH),
            ]),
        ]),
    ])]
    public mixed $pilots = null;

    #[Assert\Sequentially([
        new Assert\NotNull(),
        new Assert\Type('array'),
        new Assert\Count(max: self::MAXIMUM_NAMES),
        new Assert\All([
            new Assert\Sequentially([
                new Assert\Type('string'),
                new Assert\NotBlank(normalizer: 'trim'),
                new Assert\Length(max: self::MAXIMUM_NAME_LENGTH),
            ]),
        ]),
    ])]
    public mixed $ships = null;

    #[Assert\Sequentially([
        new Assert\Type('array'),
        new Assert\Count(max: self::MAXIMUM_NAMES),
        new Assert\All([
            new Assert\Collection(
                fields: [
                    'pilot' => new Assert\Sequentially([
                        new Assert\NotNull(),
                        new Assert\Type('string'),
                        new Assert\NotBlank(normalizer: 'trim'),
                        new Assert\Length(max: self::MAXIMUM_NAME_LENGTH),
                    ]),
                    'ships' => new Assert\Sequentially([
                        new Assert\NotNull(),
                        new Assert\Type('array'),
                        new Assert\Count(min: 1, max: self::MAXIMUM_NAMES),
                        new Assert\All([
                            new Assert\Sequentially([
                                new Assert\Type('string'),
                                new Assert\NotBlank(normalizer: 'trim'),
                                new Assert\Length(max: self::MAXIMUM_NAME_LENGTH),
                            ]),
                        ]),
                    ]),
                ],
            ),
        ]),
    ])]
    public mixed $pilotShips = null;

    #[Assert\Sequentially([
        new Assert\NotNull(),
        new Assert\Type('string'),
        new Assert\NotBlank(normalizer: 'trim'),
        new Assert\Length(max: self::MAXIMUM_NAME_LENGTH),
    ])]
    public mixed $channel = null;

    #[Assert\Sequentially([
        new Assert\NotNull(),
        new Assert\Type('int'),
    ])]
    public mixed $at = null;

    #[Assert\Callback]
    public function validatePairedShipCount(ExecutionContextInterface $context): void
    {
        if (!\is_array($this->pilotShips)) {
            return;
        }

        $pairedShipCount = 0;
        foreach ($this->pilotShips as $pair) {
            if (\is_array($pair) && \is_array($pair['ships'] ?? null)) {
                $pairedShipCount += \count($pair['ships']);
            }
        }

        if ($pairedShipCount > self::MAXIMUM_NAMES) {
            $context->buildViolation('A report pairs at most {{ limit }} ships with its pilots.')
                ->setParameter('{{ limit }}', (string) self::MAXIMUM_NAMES)
                ->atPath('pilotShips')
                ->addViolation();
        }
    }

    /** @param array<array-key, mixed> $values */
    public static function fromArray(array $values): self
    {
        $input = new self();
        $input->solarSystemId = $values['solarSystemId'] ?? null;
        $input->status = $values['status'] ?? null;
        $input->hostileCount = $values['hostileCount'] ?? null;
        $input->pilots = $values['pilots'] ?? null;
        $input->ships = $values['ships'] ?? null;
        $input->pilotShips = $values['pilotShips'] ?? null;
        $input->channel = $values['channel'] ?? null;
        $input->at = $values['at'] ?? null;

        return $input;
    }

    /**
     * @return array{solarSystemId: int, status: string, hostileCount: int|null, pilots: list<string>, ships: list<string>, pilotShips: list<array{pilot: string, ships: list<string>}>, channel: string, at: int}
     */
    public function toValidatedReport(): array
    {
        if (
            !\is_int($this->solarSystemId)
            || !\is_string($this->status)
            || (null !== $this->hostileCount && !\is_int($this->hostileCount))
            || !\is_array($this->pilots)
            || !\is_array($this->ships)
            || (null !== $this->pilotShips && !\is_array($this->pilotShips))
            || !\is_string($this->channel)
            || !\is_int($this->at)
        ) {
            throw new \LogicException('The relayed report is validated before it is read');
        }

        return [
            'solarSystemId' => $this->solarSystemId,
            'status' => $this->status,
            'hostileCount' => $this->hostileCount,
            'pilots' => array_values(array_map(strval(...), $this->pilots)),
            'ships' => array_values(array_map(strval(...), $this->ships)),
            'pilotShips' => $this->validatedPilotShips(),
            'channel' => $this->channel,
            'at' => $this->at,
        ];
    }

    /**
     * @return list<array{pilot: string, ships: list<string>}>
     */
    private function validatedPilotShips(): array
    {
        $pairs = [];
        foreach ($this->pilotShips ?? [] as $pair) {
            if (!\is_array($pair) || !\is_string($pair['pilot'] ?? null) || !\is_array($pair['ships'] ?? null)) {
                throw new \LogicException('The relayed report is validated before it is read');
            }
            $pairs[] = [
                'pilot' => $pair['pilot'],
                'ships' => array_values(array_map(strval(...), $pair['ships'])),
            ];
        }

        return $pairs;
    }
}

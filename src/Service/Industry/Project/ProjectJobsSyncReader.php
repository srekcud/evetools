<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

use App\Entity\Character;
use App\Entity\User;

final readonly class ProjectJobsSyncReader
{
    /**
     * @param list<User> $installers
     *
     * @return list<array{name: string, isViewer: bool, lastSyncedAt: string|null}>
     */
    public function of(array $installers, User $viewer): array
    {
        return array_map(
            static fn (User $installer): array => [
                'name' => PilotName::of($installer) ?? throw new \LogicException('An installer is always a user'),
                'isViewer' => $installer === $viewer,
                'lastSyncedAt' => self::oldestOf(array_map(
                    static fn (Character $character): ?\DateTimeImmutable => $character->getIndustryJobsSyncedAt(),
                    array_values($installer->getCharacters()->toArray()),
                ))?->format(\DateTimeInterface::ATOM),
            ],
            $installers,
        );
    }

    /**
     * @param list<\DateTimeImmutable|null> $dates
     */
    private static function oldestOf(array $dates): ?\DateTimeImmutable
    {
        $known = array_values(array_filter($dates, static fn (?\DateTimeImmutable $date): bool => null !== $date));

        return [] === $known ? null : min($known);
    }
}

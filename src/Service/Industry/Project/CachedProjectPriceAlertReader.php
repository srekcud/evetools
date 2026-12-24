<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

use App\Entity\IndustryProject;
use App\Entity\IndustryProjectBomLine;
use App\Entity\IndustryProjectContribution;
use App\Entity\IndustryProjectSale;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\Clock\ClockInterface;

class CachedProjectPriceAlertReader
{
    private const string KEY_PREFIX = 'project_price_alert.';
    private const int LIFETIME_SECONDS = 300;
    private const string ALERT_FIELD = 'alert';

    public function __construct(
        private readonly ProjectPriceAlertReader $reader,
        private readonly CacheItemPoolInterface $cache,
        private readonly ClockInterface $clock,
    ) {
    }

    public function of(IndustryProject $project): ?ProjectPriceAlert
    {
        $item = $this->cache->getItem(self::KEY_PREFIX.$project->getId()->toRfc4122().'.'.$this->versionOf($project));
        $cached = $item->get();
        if ($item->isHit() && \is_array($cached) && \array_key_exists(self::ALERT_FIELD, $cached)) {
            return $this->alertOf($cached[self::ALERT_FIELD]);
        }

        $alert = $this->reader->of($project);
        $this->cache->save($item->set([self::ALERT_FIELD => $this->fieldsOf($alert)])->expiresAt($this->clock->now()->modify(\sprintf('+%d seconds', self::LIFETIME_SECONDS))));

        return $alert;
    }

    /**
     * @return array{typeId: int, typeName: string, quantity: int, jitaUnitPrice: float, breakEvenPerUnit: float}|null
     */
    private function fieldsOf(?ProjectPriceAlert $alert): ?array
    {
        if ($alert === null) {
            return null;
        }

        return [
            'typeId' => $alert->typeId,
            'typeName' => $alert->typeName,
            'quantity' => $alert->quantity,
            'jitaUnitPrice' => $alert->jitaUnitPrice,
            'breakEvenPerUnit' => $alert->breakEvenPerUnit,
        ];
    }

    /**
     * @param array{typeId: int, typeName: string, quantity: int, jitaUnitPrice: float, breakEvenPerUnit: float}|null $fields
     */
    private function alertOf(?array $fields): ?ProjectPriceAlert
    {
        if ($fields === null) {
            return null;
        }

        return new ProjectPriceAlert($fields['typeId'], $fields['typeName'], $fields['quantity'], $fields['jitaUnitPrice'], $fields['breakEvenPerUnit']);
    }

    private function versionOf(IndustryProject $project): string
    {
        return hash('xxh128', json_encode([
            $project->getStatus()->value,
            $project->isPersonalUse(),
            $project->getUpdatedAt()?->format(\DATE_ATOM),
            $project->getBrokerFeePercent(),
            $project->getSalesTaxPercent(),
            array_map(
                static fn (IndustryProjectBomLine $line): array => [$line->getTypeId(), $line->getRequiredQuantity(), $line->getFulfilledQuantity(), $line->isJob(), $line->getJobGroup(), $line->getDeliveredRuns(), $line->getEstimatedPrice()],
                $project->getBomItems()->toArray(),
            ),
            array_map(
                static fn (IndustryProjectSale $sale): array => [$sale->getTypeId(), $sale->getQuantity(), $sale->getUnitPrice(), $sale->getTotalPrice(), $sale->getChannel()->value],
                $project->getSales()->toArray(),
            ),
            array_map(
                static fn (IndustryProjectContribution $contribution): array => [$contribution->getStatus()->value, $contribution->getType()->value, $contribution->getQuantity(), $contribution->getEstimatedValue()],
                $project->getContributions()->toArray(),
            ),
        ], \JSON_THROW_ON_ERROR));
    }
}

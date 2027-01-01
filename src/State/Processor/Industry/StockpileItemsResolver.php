<?php

declare(strict_types=1);

namespace App\State\Processor\Industry;

use App\ApiResource\Input\Industry\StockpileItemsImportInput;
use App\Entity\User;
use App\Repository\FleetDoctrineRepository;
use App\Service\Industry\Stockpile\ItemsToStock;
use App\Service\Industry\Stockpile\ItemsToStockReader;
use App\Service\UuidOrNotFound;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final readonly class StockpileItemsResolver
{
    public function __construct(
        private ItemsToStockReader $reader,
        private FleetDoctrineRepository $doctrineRepository,
    ) {
    }

    public function resolve(User $user, StockpileItemsImportInput $input): ItemsToStock
    {
        if ('doctrine' === $input->source) {
            \assert(null !== $input->doctrineId);
            $doctrine = $this->doctrineRepository->findOwned(UuidOrNotFound::of($input->doctrineId, 'Doctrine not found'), $user);
            if (null === $doctrine) {
                throw new NotFoundHttpException('Doctrine not found');
            }

            return $this->reader->fromDoctrine($doctrine, $input->multiplier);
        }

        \assert(null !== $input->text);

        return 'eft' === $input->source
            ? $this->reader->fromEft($input->text, $input->multiplier)
            : $this->reader->fromMultibuy($input->text, $input->multiplier);
    }
}

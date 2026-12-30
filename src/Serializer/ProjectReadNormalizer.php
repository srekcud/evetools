<?php

declare(strict_types=1);

namespace App\Serializer;

use App\ApiResource\Industry\Project\PlacedActionResource;
use App\ApiResource\Industry\Project\ProjectBomLineResource;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

final readonly class ProjectReadNormalizer implements NormalizerInterface
{
    private const array SUPPORTED_FORMATS = ['json', 'jsonld'];

    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return \in_array($format, self::SUPPORTED_FORMATS, true)
            && ($data instanceof ProjectBomLineResource || $data instanceof PlacedActionResource);
    }

    public function getSupportedTypes(?string $format): array
    {
        return [
            ProjectBomLineResource::class => true,
            PlacedActionResource::class => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function normalize(mixed $data, ?string $format = null, array $context = []): array
    {
        \assert($data instanceof ProjectBomLineResource || $data instanceof PlacedActionResource);

        return get_object_vars($data);
    }
}

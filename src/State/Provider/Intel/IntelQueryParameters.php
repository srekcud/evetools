<?php

declare(strict_types=1);

namespace App\State\Provider\Intel;

use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

final class IntelQueryParameters
{
    private const int MAX_IDENTIFIER = 2147483647;

    private const string LIST_SEPARATOR = ',';

    /**
     * @param array<string, mixed> $context
     *
     * @return InputBag<string>
     */
    public static function of(array $context): InputBag
    {
        $request = $context['request'] ?? null;
        if (!$request instanceof Request) {
            throw new BadRequestHttpException('No request to read the query parameters from');
        }

        return $request->query;
    }

    /**
     * @param InputBag<string> $query
     */
    public static function requiredPositiveInt(InputBag $query, string $name): int
    {
        $value = $query->get($name);
        if (null === $value) {
            throw new UnprocessableEntityHttpException(\sprintf('The "%s" parameter is required', $name));
        }

        return self::positiveInt((string) $value, $name);
    }

    /**
     * @param InputBag<string> $query
     */
    public static function optionalPositiveInt(InputBag $query, string $name): ?int
    {
        $value = $query->get($name);

        return null === $value ? null : self::positiveInt((string) $value, $name);
    }

    /**
     * @param InputBag<string> $query
     *
     * @return list<int>
     */
    public static function positiveIntList(InputBag $query, string $name, int $maximum): array
    {
        $value = $query->get($name);
        if (null === $value || '' === $value) {
            return [];
        }

        $ids = array_map(static fn (string $item): int => self::positiveInt($item, $name), explode(self::LIST_SEPARATOR, (string) $value));
        $ids = array_values(array_unique($ids));
        if ($maximum < \count($ids)) {
            throw new UnprocessableEntityHttpException(\sprintf('The "%s" parameter accepts at most %d ids', $name, $maximum));
        }

        return $ids;
    }

    /**
     * @param InputBag<string> $query
     */
    public static function flag(InputBag $query, string $name, bool $whenAbsent): bool
    {
        $value = $query->get($name);
        if (null === $value) {
            return $whenAbsent;
        }

        return match ((string) $value) {
            '1' => true,
            '0' => false,
            default => throw new UnprocessableEntityHttpException(\sprintf('The "%s" parameter must be 0 or 1', $name)),
        };
    }

    /**
     * @template T of \BackedEnum
     *
     * @param InputBag<string> $query
     * @param class-string<T> $enumClass
     * @param T $whenAbsent
     *
     * @return T
     */
    public static function choice(InputBag $query, string $name, string $enumClass, \BackedEnum $whenAbsent): \BackedEnum
    {
        $value = $query->get($name);
        if (null === $value) {
            return $whenAbsent;
        }

        return $enumClass::tryFrom((string) $value) ?? throw new UnprocessableEntityHttpException(\sprintf(
            'The "%s" parameter must be one of: %s',
            $name,
            implode(', ', array_map(static fn (\BackedEnum $case): string => (string) $case->value, $enumClass::cases())),
        ));
    }

    private static function positiveInt(string $value, string $name): int
    {
        $integer = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => self::MAX_IDENTIFIER]]);
        if (false === $integer) {
            throw new UnprocessableEntityHttpException(\sprintf('The "%s" parameter must be a positive integer', $name));
        }

        return $integer;
    }
}

<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Market;

use PHPUnit\Framework\TestCase;

final class JitaMarketServiceFacadeHasNoLogicTest extends TestCase
{
    private const array FORBIDDEN_TOKENS = [
        T_IF, T_ELSE, T_ELSEIF, T_FOREACH, T_FOR, T_WHILE, T_DO, T_SWITCH, T_MATCH, T_TRY, T_FN, T_COALESCE, T_COALESCE_EQUAL,
    ];

    public function testTheFacadeMethodsContainNoControlStructure(): void
    {
        $source = file_get_contents(dirname(__DIR__, 4) . '/src/Service/JitaMarketService.php');
        $this->assertIsString($source);

        $violations = array_map(
            static fn (\PhpToken $token): string => $token->getTokenName() . '@' . $token->line,
            $this->forbiddenTokensInMethodBodies($source),
        );

        $this->assertSame([], $violations);
    }

    public function testTheAnalysisFlagsEveryControlStructureOfAMethodBody(): void
    {
        $source = <<<'PHP'
        <?php
        final class Sample
        {
            public function logic(?int $value): ?int
            {
                if ($value === null) {
                    return 0;
                } elseif ($value > 1) {
                    return 1;
                } else {
                    return 2;
                }
                foreach ([] as $item) {
                }
                for (;;) {
                }
                while (true) {
                }
                do {
                } while (true);
                switch ($value) {
                    default:
                }
                $matched = match ($value) {
                    default => 1,
                };
                try {
                } catch (\Throwable) {
                }
                $closure = fn () => 1;
                $coalesced = $value ?? 1;
                $value ??= 1;
                $ternary = $value ? 1 : 2;
            }
        }
        PHP;

        $names = array_map(
            static fn (\PhpToken $token): string => $token->getTokenName(),
            $this->forbiddenTokensInMethodBodies($source),
        );

        $this->assertSame(
            ['T_IF', 'T_ELSEIF', 'T_ELSE', 'T_FOREACH', 'T_FOR', 'T_WHILE', 'T_DO', 'T_WHILE', 'T_SWITCH', 'T_MATCH', 'T_TRY', 'T_FN', 'T_COALESCE', 'T_COALESCE_EQUAL', '?'],
            $names,
        );
    }

    public function testTheAnalysisIgnoresNullableTypesAndDocblocksOutsideTheMethodBodies(): void
    {
        $source = <<<'PHP'
        <?php
        final class Sample
        {
            private ?string $cached = null;

            /**
             * @return array{price: float}|null if the type is missing
             */
            public function delegated(?int $typeId, ?float $percentile = null): ?array
            {
                return $this->priceReader->read($typeId, $percentile);
            }
        }
        PHP;

        $this->assertSame([], $this->forbiddenTokensInMethodBodies($source));
    }

    private function forbiddenTokensInMethodBodies(string $source): array
    {
        $tokens = array_values(array_filter(\PhpToken::tokenize($source), static fn (\PhpToken $token): bool => !$token->isIgnorable()));
        $tokenCount = count($tokens);
        $forbidden = [];

        for ($index = 0; $index < $tokenCount; ++$index) {
            if (!$tokens[$index]->is(T_FUNCTION)) {
                continue;
            }

            $parenthesisDepth = 0;
            for (; $index < $tokenCount; ++$index) {
                $text = $tokens[$index]->text;
                if ($text === '(') {
                    ++$parenthesisDepth;
                } elseif ($text === ')') {
                    --$parenthesisDepth;
                } elseif ($parenthesisDepth === 0 && ($text === '{' || $text === ';')) {
                    break;
                }
            }
            if (!isset($tokens[$index]) || $tokens[$index]->text !== '{') {
                continue;
            }

            $braceDepth = 1;
            for (++$index; $index < $tokenCount && $braceDepth > 0; ++$index) {
                $token = $tokens[$index];
                if ($token->text === '{' || $token->is([T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES])) {
                    ++$braceDepth;
                } elseif ($token->text === '}') {
                    --$braceDepth;
                } elseif ($token->is(self::FORBIDDEN_TOKENS) || $token->text === '?') {
                    $forbidden[] = $token;
                }
            }
            --$index;
        }

        return $forbidden;
    }
}

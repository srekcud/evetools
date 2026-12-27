<?php

declare(strict_types=1);

namespace App\Industry\Application;

final class StructureChoiceMemory
{
    /** @var array<string, StructureChoice> */
    private array $choices = [];

    /**
     * @param \Closure(): StructureChoice $compute
     */
    public function choiceOf(string $key, \Closure $compute): StructureChoice
    {
        return $this->choices[$key] ??= $compute();
    }
}

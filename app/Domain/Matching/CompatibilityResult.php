<?php

namespace App\Domain\Matching;

final readonly class CompatibilityResult
{
    /**
     * @param  list<string>  $matchedReasons
     * @param  list<string>  $dealbreakers
     */
    public function __construct(
        public int $score,
        public bool $compatible,
        public array $matchedReasons = [],
        public array $dealbreakers = [],
    ) {}
}

<?php

declare(strict_types=1);

namespace PhpstanFunctional\Support;

/**
 * Outcome of DeepImmutabilityAnalyzer: a MutabilityKind, the reason at the end of the
 * path and the path of property hops that led there (`Order::$box`, `Box<DateTime>::$value`).
 */
final readonly class DeepMutability
{
    /**
     * @param list<string> $path
     */
    private function __construct(
        public MutabilityKind $kind,
        /** Why the type is mutable or unknown; null for Immutable. */
        public ?string $reason,
        public array $path = [],
    ) {}

    public static function immutable(): self
    {
        return new self(MutabilityKind::Immutable, null);
    }

    public static function mutable(string $reason): self
    {
        return new self(MutabilityKind::Mutable, $reason);
    }

    public static function unknown(string $reason): self
    {
        return new self(MutabilityKind::Unknown, $reason);
    }

    /** Prepends a property hop to the path. */
    public function via(string $step): self
    {
        return $this->kind === MutabilityKind::Immutable
            ? $this
            : new self($this->kind, $this->reason, [$step, ...$this->path]);
    }
}

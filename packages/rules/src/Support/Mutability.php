<?php

declare(strict_types=1);

namespace PhpstanFunctional\Support;

/**
 * Outcome of classifying a type with TypeMutabilityClassifier (design §6.1).
 *
 * Unknown is an explicit outcome, not a synonym for either side: the recommended
 * configuration does not report it (fail-open), `functional.reportUnknownTypes`
 * does.
 */
final readonly class Mutability
{
    private function __construct(
        public MutabilityKind $kind,
        /** Why the type is mutable or unknown; null for Immutable. */
        public ?string $reason,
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

    /**
     * Union semantics: every branch must be immutable. The first mutable branch wins
     * over the first unknown one, so a known problem is never hidden behind an unknown.
     *
     * @param list<self> $parts
     */
    public static function all(array $parts): self
    {
        $unknown = null;
        foreach ($parts as $part) {
            if ($part->kind === MutabilityKind::Mutable) {
                return $part;
            }
            if ($part->kind === MutabilityKind::Unknown) {
                $unknown ??= $part;
            }
        }

        return $unknown ?? self::immutable();
    }

    public function via(string $path): self
    {
        return $this->kind === MutabilityKind::Immutable
            ? $this
            : new self($this->kind, sprintf('%s (via %s)', $this->reason, $path));
    }
}

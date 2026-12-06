<?php

declare(strict_types=1);

namespace Shop\Domain;

use PhpstanFunctional\Attribute\Mutable;
use PhpstanFunctional\Attribute\Mutates;

final class Order
{
    public const string STATUS_OPEN = 'open';
    public const string STATUS_CANCELLED = 'cancelled';

    #[Mutable(reason: 'An order moves through its lifecycle in place')]
    private string $status = self::STATUS_OPEN;

    /** @var list<string> */
    #[Mutable(reason: 'Audit trail of state transitions')]
    private array $history = [];

    public function __construct(
        public readonly string $id,
        public readonly Money $total,
    ) {
        $this->history[] = 'created';
    }

    #[Mutates(reason: 'Cancellation is a state transition of the aggregate')]
    public function cancel(): void
    {
        $this->status = self::STATUS_CANCELLED;
        $this->history[] = 'cancelled';
    }

    public function status(): string
    {
        return $this->status;
    }

    /**
     * @return list<string>
     */
    public function history(): array
    {
        return $this->history;
    }

    public function withTotal(Money $total): self
    {
        return new self($this->id, $total);
    }
}

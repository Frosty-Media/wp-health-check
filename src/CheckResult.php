<?php

declare(strict_types=1);

namespace FrostyMedia\WpHealthCheck;

use function round;

/**
 * The outcome of one check.
 * @package FrostyMedia\WpHealthCheck
 */
final readonly class CheckResult
{

    private const int TIME_PRECISION = 2;

    /**
     * CheckResult constructor.
     * @param Status $status The check's status.
     * @param string|null $message What went wrong (or a note), null when there's nothing to say.
     * @param float $time_ms How long the check took, in milliseconds.
     */
    public function __construct(
        public Status $status,
        public ?string $message = null,
        public float $time_ms = 0.0
    ) {
    }

    /**
     * A copy of this result with its duration set.
     * @param float $time_ms
     * @return self
     */
    public function withTime(float $time_ms): self
    {
        return new self($this->status, $this->message, $time_ms);
    }

    /**
     * The JSON shape of this result. The message is cleaned for public output (see Message::clean()).
     * @return array{status: string, message: string|null, time_ms: float}
     */
    public function toArray(): array
    {
        return [
            'status' => $this->status->value,
            'message' => $this->message !== null ? Message::clean($this->message) : null,
            'time_ms' => round($this->time_ms, self::TIME_PRECISION),
        ];
    }
}

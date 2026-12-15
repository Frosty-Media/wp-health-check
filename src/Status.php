<?php

declare(strict_types=1);

namespace FrostyMedia\WpHealthCheck;

/**
 * Health status of a single check, or of the whole response.
 * @package FrostyMedia\WpHealthCheck
 */
enum Status: string
{

    case OK = 'OK';
    case WARN = 'WARN';
    case FAIL = 'FAIL';

    private const int HTTP_OK = 200;
    private const int HTTP_SERVICE_UNAVAILABLE = 503;

    /**
     * The worst of a set of statuses (FAIL > WARN > OK). An empty set is OK.
     * phpcs:disable PHPCompatibility.FunctionDeclarations.NewParamTypeDeclarations.SelfOutsideClassScopeFound -- PHPCompatibility 9.3 predates enums.
     * @param self ...$statuses
     * @return self
     */
    public static function worst(self ...$statuses): self
    {
        $worst = self::OK;
        foreach ($statuses as $status) {
            if ($status->severity() > $worst->severity()) {
                $worst = $status;
            }
        }

        return $worst;
    }
    // phpcs:enable PHPCompatibility.FunctionDeclarations.NewParamTypeDeclarations.SelfOutsideClassScopeFound

    /**
     * The HTTP status code for a response with this status.
     * WARN is still a 200: a degraded-but-working server should stay in a load balancer's rotation.
     * @return int
     */
    public function httpCode(): int
    {
        // phpcs:ignore PHPCompatibility.Variables.ForbiddenThisUseContexts -- enum methods have `$this`.
        return $this === self::FAIL ? self::HTTP_SERVICE_UNAVAILABLE : self::HTTP_OK;
    }

    /**
     * Severity, for comparing statuses.
     * @return int
     */
    private function severity(): int
    {
        // phpcs:ignore PHPCompatibility.Variables.ForbiddenThisUseContexts -- enum methods have `$this`.
        return match ($this) {
            self::OK => 0,
            self::WARN => 1,
            self::FAIL => 2,
        };
    }
}

<?php

declare(strict_types=1);

namespace App\StateContainerInitializers;

final readonly class AppInfo
{
    /**
     * @param array<string, bool> $features
     */
    public function __construct(
        public string $name,
        public string $version,
        public string $builtAt,
        public array $features,
    ) {
    }

    public function isEnabled(string $feature): bool
    {
        return (bool) ($this->features[$feature] ?? false);
    }
}

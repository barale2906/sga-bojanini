<?php

declare(strict_types=1);

namespace App\Modules\Site\Application\DTOs;

readonly class SiteData
{
    public function __construct(
        public string $name,
        public ?string $address = null,
        public ?bool $isActive = null,
    ) {}
}

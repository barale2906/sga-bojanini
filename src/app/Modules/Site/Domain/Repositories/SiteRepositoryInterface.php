<?php

declare(strict_types=1);

namespace App\Modules\Site\Domain\Repositories;

use App\Modules\Site\Domain\Entities\Site;
use App\Modules\Site\Domain\ValueObjects\SiteUsage;

interface SiteRepositoryInterface
{
    public function findById(int $id): ?Site;

    public function findByName(string $name): ?Site;

    /** Id de una sede eliminada que aún ocupa el nombre. */
    public function findDeletedIdByName(string $name): ?int;

    /** Id de la sede activa cuando solo hay una; `null` si no hay ninguna o hay varias. */
    public function soleActiveId(): ?int;

    public function save(Site $site): Site;

    public function delete(int $id): void;

    public function usage(int $id): SiteUsage;
}

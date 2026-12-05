<?php

declare(strict_types=1);

namespace Alxarafe\Arp\Dictionary\Cds;

/** Optional publication restriction, independent of technical activation and application authorization. */
interface PublishedTargets
{
    public function permits(string $target, string $operation, array $registration): bool;
}

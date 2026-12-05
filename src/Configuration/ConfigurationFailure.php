<?php

declare(strict_types=1);

namespace Alxarafe\Arp\Dictionary\Configuration;

/** Deliberately excludes source contents, registry keys and provider exceptions. */
final class ConfigurationFailure extends \RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct($reason);
    }
}

<?php

declare(strict_types=1);

namespace JakubBoucek\HttpStrictProxy\DI;

use JakubBoucek\HttpStrictProxy\ProxyRequestFactory;

final class Config
{
    /** @var string[] */
    public array $pskKeys = [];

    /** @var non-empty-string */
    public string $header = ProxyRequestFactory::DefaultHeader;
}

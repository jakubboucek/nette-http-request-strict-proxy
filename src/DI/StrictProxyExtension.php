<?php

declare(strict_types=1);

namespace JakubBoucek\HttpStrictProxy\DI;

use JakubBoucek\HttpStrictProxy\ProxyRequestFactory;
use Nette\Bridges\HttpDI\HttpExtension;
use Nette\DI\CompilerExtension;
use Nette\DI\Definitions\ServiceDefinition;
use Nette\InvalidStateException;
use Nette\Schema\Expect;
use Nette\Schema\Schema;

/**
 * Replaces the `http.request` service creation: the connecting peer is passed
 * to the Nette RequestFactory as a trusted proxy only when the request carries
 * a valid PSK header (see ProxyRequestFactory).
 */
final class StrictProxyExtension extends CompilerExtension
{
    public function getConfigSchema(): Schema
    {
        return Expect::structure([
            'pskKeys' => Expect::listOf(Expect::string()->min(1)),
            'header' => Expect::string(ProxyRequestFactory::DefaultHeader)->pattern('[A-Za-z0-9-]+'),
        ])->castTo(Config::class);
    }

    public function beforeCompile(): void
    {
        $builder = $this->getContainerBuilder();
        $config = $this->getConfig();
        assert($config instanceof Config);

        $httpExtensions = $this->compiler->getExtensions(HttpExtension::class);
        $httpExtension = reset($httpExtensions);

        if (!$httpExtension instanceof HttpExtension) {
            throw new InvalidStateException(sprintf(
                "Extension '%s' requires the Nette HTTP extension (%s) to be registered.",
                $this->name,
                HttpExtension::class,
            ));
        }

        $factoryName = $httpExtension->prefix('requestFactory');
        $requestName = $httpExtension->prefix('request');

        $httpConfig = $httpExtension->getConfig();
        $staticProxies = is_object($httpConfig) && isset($httpConfig->proxy) ? $httpConfig->proxy : [];

        $builder->addDefinition($this->prefix('requestFactory'))
            ->setFactory(ProxyRequestFactory::class, [
                $config->pskKeys,
                $config->header,
                $staticProxies,
                '@' . $factoryName,
            ]);

        $requestDefinition = $builder->getDefinition($requestName);
        assert($requestDefinition instanceof ServiceDefinition);
        $requestDefinition->setFactory('@' . $this->prefix('requestFactory') . '::createRequest');
    }
}

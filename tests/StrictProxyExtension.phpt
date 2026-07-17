<?php

declare(strict_types=1);

use JakubBoucek\HttpStrictProxy\DI\StrictProxyExtension;
use JakubBoucek\HttpStrictProxy\ProxyRequestFactory;
use Nette\Bridges\HttpDI\HttpExtension;
use Nette\DI\Compiler;
use Nette\DI\Container;
use Nette\DI\ContainerLoader;
use Nette\Http\IRequest;
use Nette\Http\RequestFactory;
use Tester\Assert;

require __DIR__ . '/bootstrap.php';

const ProxyIp = '192.0.2.10';
const ClientIp = '203.0.113.7';

function buildContainer(array $config = [], bool $withHttpExtension = true): Container
{
    $loader = new ContainerLoader(getTempDir(), true);

    $class = $loader->load(function (Compiler $compiler) use ($config, $withHttpExtension): void {
        if ($withHttpExtension) {
            $compiler->addExtension('http', new HttpExtension(true));
        }
        $compiler->addExtension('strictProxy', new StrictProxyExtension());
        $compiler->addConfig($config);
    }, md5(serialize([$config, $withHttpExtension])));

    return new $class();
}

setUp(function () {
    $_SERVER = ['REMOTE_ADDR' => ProxyIp];
});


test('Request service resolves client IP when PSK is valid', function () {
    $_SERVER['HTTP_X_PROXY_VERIFY_PSK'] = 'valid-secret';
    $_SERVER['HTTP_X_FORWARDED_FOR'] = ClientIp;

    $container = buildContainer(['strictProxy' => ['pskKeys' => ['valid-secret']]]);
    $request = $container->getByType(IRequest::class);

    Assert::same(ClientIp, $request->getRemoteAddress());
});


test('Request service keeps peer IP when PSK is missing', function () {
    $_SERVER['HTTP_X_FORWARDED_FOR'] = ClientIp;

    $container = buildContainer(['strictProxy' => ['pskKeys' => ['valid-secret']]]);
    $request = $container->getByType(IRequest::class);

    Assert::same(ProxyIp, $request->getRemoteAddress());
});


test('Custom header name is honored', function () {
    $_SERVER['HTTP_X_CDN_AUTH'] = 'valid-secret';
    $_SERVER['HTTP_X_FORWARDED_FOR'] = ClientIp;

    $container = buildContainer([
        'strictProxy' => [
            'pskKeys' => ['valid-secret'],
            'header' => 'X-Cdn-Auth',
        ],
    ]);
    $request = $container->getByType(IRequest::class);

    Assert::same(ClientIp, $request->getRemoteAddress());
});


test('Statically trusted proxies from http.proxy still work without PSK', function () {
    $_SERVER['HTTP_X_FORWARDED_FOR'] = ClientIp;

    $container = buildContainer([
        'http' => ['proxy' => ['192.0.2.0/24']],
        'strictProxy' => ['pskKeys' => ['valid-secret']],
    ]);
    $request = $container->getByType(IRequest::class);

    Assert::same(ClientIp, $request->getRemoteAddress());
});


test('Statically trusted proxies from http.proxy are merged with PSK-verified peer', function () {
    $_SERVER['HTTP_X_PROXY_VERIFY_PSK'] = 'valid-secret';
    $_SERVER['HTTP_X_FORWARDED_FOR'] = ClientIp . ', 10.0.0.5';

    $container = buildContainer([
        'http' => ['proxy' => ['10.0.0.0/8']],
        'strictProxy' => ['pskKeys' => ['valid-secret']],
    ]);
    $request = $container->getByType(IRequest::class);

    Assert::same(ClientIp, $request->getRemoteAddress());
});


test('Original RequestFactory service and autowiring stay untouched', function () {
    $container = buildContainer(['strictProxy' => ['pskKeys' => ['valid-secret']]]);

    Assert::type(RequestFactory::class, $container->getByType(RequestFactory::class));
    Assert::type(ProxyRequestFactory::class, $container->getByType(ProxyRequestFactory::class));
    Assert::type(IRequest::class, $container->getService('http.request'));
});


test('Empty configuration compiles and is fail-closed', function () {
    $_SERVER['HTTP_X_PROXY_VERIFY_PSK'] = 'anything';
    $_SERVER['HTTP_X_FORWARDED_FOR'] = ClientIp;

    $container = buildContainer();
    $request = $container->getByType(IRequest::class);

    Assert::same(ProxyIp, $request->getRemoteAddress());
});


test('Missing Nette HTTP extension throws meaningful exception', function () {
    Assert::exception(
        fn() => buildContainer(['strictProxy' => ['pskKeys' => ['valid-secret']]], false),
        Nette\InvalidStateException::class,
        "Extension 'strictProxy' requires the Nette HTTP extension (%a%) to be registered.",
    );
});


test('Empty string in pskKeys is rejected by config schema', function () {
    Assert::exception(
        fn() => buildContainer(['strictProxy' => ['pskKeys' => ['']]]),
        Nette\DI\InvalidConfigurationException::class,
    );
});

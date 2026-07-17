<?php

declare(strict_types=1);

use JakubBoucek\HttpStrictProxy\ProxyRequestFactory;
use Tester\Assert;

require __DIR__ . '/bootstrap.php';

const ProxyIp = '192.0.2.10';
const ClientIp = '203.0.113.7';

setUp(function () {
    $_SERVER = ['REMOTE_ADDR' => ProxyIp];
});


test('Peer with valid PSK is trusted as proxy, client IP is read from X-Forwarded-For', function () {
    $_SERVER['HTTP_X_PROXY_VERIFY_PSK'] = 'valid-secret';
    $_SERVER['HTTP_X_FORWARDED_FOR'] = ClientIp;

    $factory = new ProxyRequestFactory(['valid-secret']);
    $request = $factory->createRequest();

    Assert::same(ClientIp, $request->getRemoteAddress());
});


test('Missing PSK header keeps peer untrusted, X-Forwarded-For is ignored', function () {
    $_SERVER['HTTP_X_FORWARDED_FOR'] = ClientIp;

    $factory = new ProxyRequestFactory(['valid-secret']);
    $request = $factory->createRequest();

    Assert::same(ProxyIp, $request->getRemoteAddress());
});


test('Invalid PSK keeps peer untrusted', function () {
    $_SERVER['HTTP_X_PROXY_VERIFY_PSK'] = 'invalid-secret';
    $_SERVER['HTTP_X_FORWARDED_FOR'] = ClientIp;

    $factory = new ProxyRequestFactory(['valid-secret']);
    $request = $factory->createRequest();

    Assert::same(ProxyIp, $request->getRemoteAddress());
});


test('Empty key list never trusts the peer (fail-closed)', function () {
    $_SERVER['HTTP_X_PROXY_VERIFY_PSK'] = '';
    $_SERVER['HTTP_X_FORWARDED_FOR'] = ClientIp;

    $factory = new ProxyRequestFactory([]);
    $request = $factory->createRequest();

    Assert::same(ProxyIp, $request->getRemoteAddress());
});


test('Any of multiple keys is accepted (key rotation)', function () {
    $_SERVER['HTTP_X_PROXY_VERIFY_PSK'] = 'new-secret';
    $_SERVER['HTTP_X_FORWARDED_FOR'] = ClientIp;

    $factory = new ProxyRequestFactory(['old-secret', 'new-secret']);
    $request = $factory->createRequest();

    Assert::same(ClientIp, $request->getRemoteAddress());
});


test('Custom header name is used for verification', function () {
    $_SERVER['HTTP_X_CDN_AUTH'] = 'valid-secret';
    $_SERVER['HTTP_X_FORWARDED_FOR'] = ClientIp;

    $factory = new ProxyRequestFactory(['valid-secret'], 'X-Cdn-Auth');
    $request = $factory->createRequest();

    Assert::same('HTTP_X_CDN_AUTH', $factory->serverKey());
    Assert::same(ClientIp, $request->getRemoteAddress());
});


test('Static proxies are merged with the PSK-verified peer', function () {
    $_SERVER['HTTP_X_PROXY_VERIFY_PSK'] = 'valid-secret';
    $_SERVER['HTTP_X_FORWARDED_FOR'] = ClientIp . ', 10.0.0.5';

    $factory = new ProxyRequestFactory(['valid-secret'], ProxyRequestFactory::DefaultHeader, ['10.0.0.0/8']);
    $request = $factory->createRequest();

    Assert::same(ClientIp, $request->getRemoteAddress());
});


test('Missing REMOTE_ADDR does not trust anything and does not fail', function () {
    $_SERVER = [
        'HTTP_X_PROXY_VERIFY_PSK' => 'valid-secret',
        'HTTP_X_FORWARDED_FOR' => ClientIp,
    ];

    $factory = new ProxyRequestFactory(['valid-secret']);
    $request = $factory->createRequest();

    Assert::null($request->getRemoteAddress());
});

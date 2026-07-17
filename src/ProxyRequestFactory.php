<?php

declare(strict_types=1);

namespace JakubBoucek\HttpStrictProxy;

use Nette\Http\Request;
use Nette\Http\RequestFactory;

/**
 * Creates the Nette HTTP Request with the connecting peer trusted as a proxy
 * only when the request carries a valid pre-shared key (PSK) header.
 *
 * Fail-closed: when the PSK header is missing or does not match any known key,
 * the request is created without any dynamically trusted proxy.
 */
final class ProxyRequestFactory
{
    public const DefaultHeader = 'X-Proxy-Verify-PSK';

    /**
     * @param string[] $pskKeys List of valid PSK values (more than one allows seamless key rotation).
     * @param non-empty-string $header Name of the HTTP header carrying the PSK.
     * @param string[] $staticProxies Statically trusted proxies (IPs/CIDR ranges) merged with the verified peer.
     */
    public function __construct(
        private readonly array $pskKeys,
        private readonly string $header = self::DefaultHeader,
        private readonly array $staticProxies = [],
        private readonly RequestFactory $requestFactory = new RequestFactory(),
    ) {
    }

    public function createRequest(): Request
    {
        $remoteAddr = $_SERVER['REMOTE_ADDR'] ?? null;
        $psk = $_SERVER[$this->serverKey()] ?? null;

        if (
            is_string($remoteAddr) && $remoteAddr !== ''
            && is_string($psk) && $this->verifyKey($psk)
        ) {
            $this->requestFactory->setProxy(array_merge(array_values($this->staticProxies), [$remoteAddr]));
        }

        return $this->requestFactory->fromGlobals();
    }

    public function serverKey(): string
    {
        return 'HTTP_' . str_replace('-', '_', strtoupper($this->header));
    }

    private function verifyKey(string $psk): bool
    {
        $valid = false;

        // Always compare against every key to keep the timing independent of which key matches
        foreach ($this->pskKeys as $key) {
            if (hash_equals($key, $psk)) {
                $valid = true;
            }
        }

        return $valid;
    }
}

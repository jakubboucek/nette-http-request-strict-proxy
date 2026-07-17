# CLAUDE.md — dev notes

User-facing docs (what the package does, configuration, security notes) are in [README.md](README.md).
This file records development context that is not obvious from the code or README.

## Commands

```shell
composer run test       # Nette Tester
composer run phpstan    # PHPStan, level 9 (src/ only)
```

## Design decisions — do not "simplify" these away

- **`ProxyRequestFactory` receives the `http.requestFactory` service** instead of creating
  `new RequestFactory()`. The original app code created a fresh factory and thereby lost the
  `http:` section configuration (`setProxy` setup); this was fixed during extraction. It also
  keeps autowiring of `Nette\Http\RequestFactory` intact (the extension adds its own service,
  it does not replace the Nette one).
- **`verifyKey()` iterates all keys without early return** — intentional, keeps timing
  independent of which key matched (`hash_equals` per key). Don't optimize into early `return`.
- **`HttpExtension` is located via `$this->compiler->getExtensions(HttpExtension::class)` and
  `prefix()`**, not via a hardcoded `http.` prefix — the extension may be registered under a
  different name. The original code hardcoded the prefix.
- **Static proxies are passed at compile time** (read from `HttpExtension` config in
  `beforeCompile()`) because `RequestFactory` has no getter for its proxy list, so they cannot
  be read back at runtime. On valid PSK the factory calls
  `setProxy(staticProxies + [REMOTE_ADDR])`; on invalid PSK it touches nothing, so a static
  `http › proxy` config keeps working on its own.
- **Wiring happens in `beforeCompile()`** — all `loadConfiguration()` phases (incl. HttpExtension's)
  are guaranteed to be finished there.
- Known untested edge: `http › proxy` declared as a *dynamic* parameter arrives as
  `Nette\DI\DynamicParameter`, possibly as a string (its `castTo('array')` may not apply).
  Considered exotic; fails loudly on the `array` type hint if it ever happens.

## Origin & migration

- Extracted (2026-07) from the skradbuza.cz project, files
  `web/app/Config/Overrides/{NetteRequestOverriderExtension,ProxyRequestFactory}.php` — those
  originals still exist there and are registered as extension `httpDynamicProxy` with the same
  `pskKeys` option. That project can migrate by requiring this package and swapping the
  extension class in config; config shape is compatible (`header` option is new here).
- The server-side counterpart of the mechanism is a Cloudflare *Request Header Transform Rule*
  plus optionally an `.htaccess` hard deny — both documented in README.

## Conventions & constraints

- Tooling and repo layout mirror the author's other packages (jakubboucek/legacy-escape):
  composer scripts, GitHub Actions matrix (highest/lowest deps, lowest = experimental),
  `export-ignore` in `.gitattributes`.
- Indent with **4 spaces everywhere, including `.neon` files** (author's preference; overrides
  the Nette tabs convention).
- PHP floor `~8.1` is dictated by readonly promoted properties and new-in-initializers in
  `ProxyRequestFactory`; `nette/di ^3.2` itself requires PHP 8.1. Verified locally on
  PHP 8.4 with nette/http 3.4; CI matrix covers PHP 8.1–8.5.
- Tests mutate `$_SERVER` directly — safe because each `.phpt` file runs in its own process.
  DI tests compile real containers into `tests/tmp/<pid>/` (purged by `getTempDir()` in
  `tests/bootstrap.php`).

## Status

- Not yet published on Packagist; git repo initialized but **no commits yet**.
- Namespace `JakubBoucek\HttpStrictProxy` is intentionally shorter than the package name
  (full package name as namespace would be unwieldy); suggested extension registration
  name is `strictProxy`.

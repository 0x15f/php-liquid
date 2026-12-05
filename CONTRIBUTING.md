# Contributing

Use PHP 8.2+ with mbstring and Composer, or the isolated Docker development image below. The package keeps its core framework-independent; Laravel integrations are tested with Orchestra Testbench. Preserve upstream attribution and add regression coverage for Liquid semantics or cache lifecycle changes.

```bash
docker build -f tools/Dockerfile -t php-liquid-dev .
docker network create php-liquid-tests
docker run -d --name php-liquid-redis --network php-liquid-tests redis:7.4-alpine
docker run --rm --network php-liquid-tests \
  -e LIQUID_REDIS_HOST=php-liquid-redis \
  -v "$PWD:/package" -w /package php-liquid-dev \
  sh -c 'composer install && vendor/bin/pest && vendor/bin/phpstan analyse && vendor/bin/pint --test'
```

The development container includes PhpRedis. For standalone installations, Redis is optional. Without `LIQUID_REDIS_HOST`, the real Redis integration test is skipped; the other cache tests still run with Laravel's array store. CI runs Redis integration on Laravel 12 and 13. Keep Redis integration tests isolated; never point them at an application Redis instance.

For a framework-specific dependency set, use `composer require --dev 'orchestra/testbench:^10.0' -W` for Laravel 12 or `^11.0` for Laravel 13 inside the container. Do not commit `vendor`, root `composer.lock`, generated templates, local configuration or benchmark databases.

Pure rendering tests cover parsed and compiled backends; use `vendor/bin/pest tests/Laravel` for the integration suite. `vendor/bin/phpstan analyse` checks library source and existing performance adapters. The separate Rust/WASM benchmark uses runtime-generated classes/FFI and has its documented analysis exclusion.

See [performance/README.md](performance/README.md) for benchmarks. Do not compare timings collected under coverage/debugging extensions, publish batch averages as request p99, or infer production capacity from local fixtures. Changes to benchmark fixtures require independent Shopify reference regeneration. Preserve old raw measurements as historical snapshots rather than silently rewriting their numbers or fingerprints.

Cache/compiler changes should test revision isolation, cross-request state, partial rendering and invalidation. Generated PHP belongs on trusted local disk; shared caches are trusted application infrastructure. Prefer immutable deployment revisions and keep cache clearing scoped to this package's namespace.

Please report security issues using [SECURITY.md](SECURITY.md). For normal bugs include PHP/framework versions, a minimal Liquid template, input data, expected/actual output and the cache backend. Use synthetic data in public reports.

## Commits and local hooks

Install Composer dependencies, then run `npm ci` with Node.js 24+ to install the development-only tooling and activate Husky. The pre-commit hook lints staged PHP, formats supported staged files with Prettier, then runs PHPStan, Pint in check mode, and the PHP tests. The commit-msg hook enforces Conventional Commits through commitlint. CI also checks PR titles, because the squash commit becomes the release input.

Use `fix(parser): handle empty input` for patches, `feat(renderer): add streaming` for features, and `feat(api)!: change the render contract` (or a `BREAKING CHANGE:` footer) for breaking changes. Other types include `docs`, `test`, `refactor`, `perf`, `build`, `ci`, `chore`, `style`, and `revert`. Squash merge with a conventional PR title; preserve breaking-change footers in the squash message. Ordinary commits on a feature branch are checked locally; existing history is not rewritten.

## Releases

After verified changes reach `main`, Release Please opens or updates a release PR containing `CHANGELOG.md`, `VERSION`, and the release manifest. Review and squash merge that PR to create a verified stable `vMAJOR.MINOR.PATCH` release with a source ZIP and `SHA256SUMS`. Features bump minor, fixes bump patch, and breaking changes bump major. Composer versions come from Git tags; no `version` field is added to `composer.json`.

The release workflow runs the existing PHP CI before creating a draft, uploads assets directly, then publishes it. It explicitly dispatches CI for bot-created release PRs, since `GITHUB_TOKEN` events do not start further workflows. GitHub Actions must be allowed to create pull requests in the repository Actions settings. No personal access token is required. Existing published releases remain unchanged. If asset publication fails, rerun the Release workflow on its tag; manual stable tags on `main` use the same verification and packaging path. The previous release-event changelog writer is replaced by the release PR process.

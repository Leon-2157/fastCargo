# Technology inventory

FastCargo uses Laravel, Blade and Livewire for the portals, Sanctum for bearer credentials, Spatie Permission for grants, and MySQL for transactional records. Tailwind and Vite build the interface. MapLibre GL JS renders maps. The QR scanners use the bundled jsQR decoder. The payment and WhatsApp gateways are written in Go. Redis, Soketi and scheduled workers support the runtime. [Architecture](ARCHITECTURE.md) · [Compose services](../compose.yaml) · [Bundled asset credits](ATTRIBUTIONS.md)

## AI in the product

According to the maintainer, Google AI Studio supplies the primary Gemini endpoint, using `gemini-flash-lite-latest`. Laravel also supports a configurable OpenAI-compatible endpoint. During integration testing the maintainer routed requests through 9Router using the labels **Gemini 3.8 Flash Medium** and **Gemini Hydrogen Medium**. These are recorded as test configuration labels. The selected engine, enabled features and access depend on the deployment. [AI configuration](../config/ai.php)

## Development tooling

The maintainer reported using Antigravity IDE with Gemini 4 Neon (ExtraHigh) for planning and Gemini 4 Hydrogen (ExtraHigh) for implementation. The alternative workflow used VS Code with GPT 6.2 Astra (High) for planning and GPT 6.2 Sol (Medium) for implementation. These are the labels reported for the development environment.

## Dependency inventory

Versions below describe the resolved dependency graph at `7fd7b70`. Development, optional platform packages and transitive modules are included. A listed dependency can be build-only or test-only. Third-party credits are in [Attributions](ATTRIBUTIONS.md).


## Laravel application · PHP

[Composer lockfile](../composer.lock)

| Package or module | Version | Relationship |
|---|---|---|
| `aws/aws-crt-php` | `v1.2.7` | Transitive |
| `aws/aws-sdk-php` | `3.403.3` | Transitive |
| `bacon/bacon-qr-code` | `v3.1.1` | Direct |
| `barryvdh/laravel-dompdf` | `v3.1.2` | Direct |
| `brick/math` | `1.0.0` | Transitive |
| `carbonphp/carbon-doctrine-types` | `3.2.1` | Transitive |
| `composer/semver` | `3.6.0` | Transitive development |
| `dasprid/enum` | `1.0.7` | Transitive |
| `dflydev/dot-access-data` | `v3.0.3` | Transitive |
| `doctrine/inflector` | `2.1.1` | Transitive |
| `doctrine/lexer` | `3.0.3` | Transitive |
| `dompdf/dompdf` | `v3.1.6` | Transitive |
| `dompdf/php-font-lib` | `1.0.2` | Transitive |
| `dompdf/php-svg-lib` | `1.0.2` | Transitive |
| `dragonmantank/cron-expression` | `v3.6.1` | Transitive |
| `egulias/email-validator` | `4.0.4` | Transitive |
| `fakerphp/faker` | `v1.24.1` | Direct development |
| `filp/whoops` | `2.19.3` | Transitive development |
| `fruitcake/php-cors` | `v1.4.0` | Transitive |
| `graham-campbell/result-type` | `v1.2.0` | Transitive |
| `guzzlehttp/guzzle` | `8.3.1` | Transitive |
| `guzzlehttp/promises` | `3.1.0` | Transitive |
| `guzzlehttp/psr7` | `3.2.0` | Transitive |
| `guzzlehttp/uri-template` | `v2.0.1` | Transitive |
| `hamcrest/hamcrest-php` | `v3.0.0` | Transitive development |
| `laravel/agent-detector` | `v2.0.5` | Transitive development |
| `laravel/boost` | `v2.10.4` | Direct development |
| `laravel/framework` | `v13.42.0` | Direct |
| `laravel/mcp` | `v1.2.0` | Transitive development |
| `laravel/pail` | `v1.3.0` | Direct development |
| `laravel/pao` | `v1.1.5` | Direct development |
| `laravel/pint` | `v1.32.2` | Direct development |
| `laravel/prompts` | `v0.3.27` | Transitive |
| `laravel/roster` | `v1.0.0` | Transitive development |
| `laravel/sanctum` | `v4.5.0` | Direct |
| `laravel/serializable-closure` | `v2.2.0` | Transitive |
| `laravel/tinker` | `v3.1.0` | Direct |
| `league/commonmark` | `2.10.7` | Transitive |
| `league/config` | `v1.2.0` | Transitive |
| `league/flysystem` | `3.36.0` | Transitive |
| `league/flysystem-aws-s3-v3` | `3.35.3` | Direct |
| `league/flysystem-local` | `3.35.3` | Transitive |
| `league/mime-type-detection` | `1.17.0` | Transitive |
| `league/uri` | `7.10.0` | Transitive |
| `league/uri-interfaces` | `7.10.0` | Transitive |
| `livewire/livewire` | `v3.8.11` | Direct |
| `masterminds/html5` | `2.12.0` | Transitive |
| `mockery/mockery` | `1.6.15` | Direct development |
| `monolog/monolog` | `3.12.1` | Transitive |
| `mtdowling/jmespath.php` | `2.9.2` | Transitive |
| `myclabs/deep-copy` | `1.14.0` | Transitive development |
| `nesbot/carbon` | `3.15.1` | Transitive |
| `nette/schema` | `v1.4.0` | Transitive |
| `nette/utils` | `v4.1.6` | Transitive |
| `nikic/php-parser` | `v5.9.0` | Transitive |
| `nunomaduro/collision` | `v8.9.6` | Direct development |
| `nunomaduro/termwind` | `v2.4.1` | Transitive |
| `phar-io/manifest` | `2.0.4` | Transitive development |
| `phar-io/version` | `3.2.1` | Transitive development |
| `phpoption/phpoption` | `1.10.0` | Transitive |
| `phpunit/php-code-coverage` | `12.5.8` | Transitive development |
| `phpunit/php-file-iterator` | `6.0.2` | Transitive development |
| `phpunit/php-invoker` | `6.0.0` | Transitive development |
| `phpunit/php-text-template` | `5.0.1` | Transitive development |
| `phpunit/php-timer` | `8.0.0` | Transitive development |
| `phpunit/phpunit` | `12.5.43` | Direct development |
| `psr/clock` | `1.0.0` | Transitive |
| `psr/container` | `2.0.2` | Transitive |
| `psr/event-dispatcher` | `1.0.0` | Transitive |
| `psr/http-client` | `1.0.3` | Transitive |
| `psr/http-factory` | `1.1.0` | Transitive |
| `psr/http-message` | `2.0` | Transitive |
| `psr/log` | `3.0.2` | Transitive |
| `psr/simple-cache` | `3.0.0` | Transitive |
| `psy/psysh` | `v0.12.24` | Transitive |
| `ramsey/collection` | `2.1.1` | Transitive |
| `ramsey/uuid` | `4.9.4` | Transitive |
| `resend/resend-php` | `v1.19.0` | Direct |
| `sabberworm/php-css-parser` | `v9.5.0` | Transitive |
| `sebastian/cli-parser` | `4.2.1` | Transitive development |
| `sebastian/comparator` | `7.1.8` | Transitive development |
| `sebastian/complexity` | `5.0.0` | Transitive development |
| `sebastian/diff` | `7.0.1` | Transitive development |
| `sebastian/environment` | `8.1.2` | Transitive development |
| `sebastian/exporter` | `7.0.3` | Transitive development |
| `sebastian/global-state` | `8.0.3` | Transitive development |
| `sebastian/lines-of-code` | `4.0.1` | Transitive development |
| `sebastian/object-enumerator` | `7.0.0` | Transitive development |
| `sebastian/object-reflector` | `5.0.0` | Transitive development |
| `sebastian/recursion-context` | `7.0.1` | Transitive development |
| `sebastian/type` | `6.0.4` | Transitive development |
| `sebastian/version` | `6.0.2` | Transitive development |
| `spatie/laravel-permission` | `6.25.0` | Direct |
| `staabm/side-effects-detector` | `1.0.5` | Transitive development |
| `symfony/clock` | `v8.1.9` | Transitive |
| `symfony/console` | `v8.1.11` | Transitive |
| `symfony/css-selector` | `v8.1.10` | Transitive |
| `symfony/deprecation-contracts` | `v3.8.1` | Transitive |
| `symfony/error-handler` | `v8.1.10` | Transitive |
| `symfony/event-dispatcher` | `v8.1.5` | Transitive |
| `symfony/event-dispatcher-contracts` | `v3.8.1` | Transitive |
| `symfony/filesystem` | `v8.1.11` | Transitive |
| `symfony/finder` | `v8.1.11` | Transitive |
| `symfony/http-foundation` | `v8.1.11` | Transitive |
| `symfony/http-kernel` | `v8.1.11` | Transitive |
| `symfony/mailer` | `v8.1.10` | Transitive |
| `symfony/mime` | `v8.1.10` | Transitive |
| `symfony/polyfill-ctype` | `v1.37.0` | Transitive |
| `symfony/polyfill-intl-grapheme` | `v1.43.3` | Transitive |
| `symfony/polyfill-intl-idn` | `v1.43.0` | Transitive |
| `symfony/polyfill-intl-normalizer` | `v1.43.0` | Transitive |
| `symfony/polyfill-mbstring` | `v1.43.3` | Transitive |
| `symfony/polyfill-php80` | `v1.43.0` | Transitive |
| `symfony/polyfill-php82` | `v1.43.0` | Transitive |
| `symfony/polyfill-php84` | `v1.43.0` | Transitive |
| `symfony/polyfill-php85` | `v1.43.0` | Transitive |
| `symfony/polyfill-php86` | `v1.43.0` | Transitive |
| `symfony/polyfill-time` | `v1.42.0` | Transitive |
| `symfony/polyfill-uuid` | `v1.43.0` | Transitive |
| `symfony/process` | `v8.1.10` | Transitive |
| `symfony/routing` | `v8.1.11` | Transitive |
| `symfony/service-contracts` | `v3.8.1` | Transitive |
| `symfony/string` | `v8.1.10` | Transitive |
| `symfony/translation` | `v8.1.11` | Transitive |
| `symfony/translation-contracts` | `v3.8.1` | Transitive |
| `symfony/uid` | `v8.1.9` | Transitive |
| `symfony/var-dumper` | `v8.1.10` | Transitive |
| `symfony/yaml` | `v8.1.11` | Transitive development |
| `theseer/tokenizer` | `2.0.1` | Transitive development |
| `tijsverkoyen/css-to-inline-styles` | `v2.4.0` | Transitive |
| `vlucas/phpdotenv` | `v5.8.0` | Transitive |
| `voku/portable-ascii` | `2.1.1` | Transitive |

## Laravel application · JavaScript

[npm lockfile](../package-lock.json)

| Package or module | Version | Relationship |
|---|---|---|
| `@alcalzone/ansi-tokenize` | `0.3.2` | Transitive |
| `@emnapi/core` | `1.11.3` | Transitive |
| `@emnapi/core` | `2.0.0-beta.2` | Transitive |
| `@emnapi/runtime` | `1.11.3` | Transitive |
| `@emnapi/runtime` | `2.0.0-beta.2` | Transitive |
| `@emnapi/wasi-threads` | `1.2.3` | Transitive |
| `@emnapi/wasi-threads` | `2.2.0` | Transitive |
| `@jridgewell/gen-mapping` | `0.3.13` | Transitive |
| `@jridgewell/remapping` | `2.3.5` | Transitive |
| `@jridgewell/resolve-uri` | `3.1.3` | Transitive |
| `@jridgewell/sourcemap-codec` | `1.6.0` | Transitive |
| `@jridgewell/trace-mapping` | `0.3.31` | Transitive |
| `@laravel/multiplex` | `0.4.5` | Direct optional |
| `@mapbox/jsonlint-lines-primitives` | `2.0.3` | Transitive |
| `@mapbox/point-geometry` | `1.1.0` | Transitive |
| `@mapbox/tiny-sdf` | `2.3.0` | Transitive |
| `@mapbox/unitbezier` | `0.0.1` | Transitive |
| `@mapbox/unitbezier` | `1.0.0` | Transitive |
| `@mapbox/vector-tile` | `2.0.5` | Transitive |
| `@mapbox/whoots-js` | `3.1.0` | Transitive |
| `@maplibre/geojson-vt` | `6.3.3` | Transitive |
| `@maplibre/maplibre-gl-style-spec` | `24.10.0` | Transitive |
| `@maplibre/mlt` | `1.3.0` | Transitive |
| `@maplibre/vt-pbf` | `4.3.3` | Transitive |
| `@napi-rs/wasm-runtime` | `1.2.2` | Transitive |
| `@napi-rs/wasm-runtime` | `1.2.6` | Transitive |
| `@oxc-project/types` | `0.156.0` | Transitive |
| `@rolldown/binding-android-arm-eabi` | `1.2.19` | Transitive |
| `@rolldown/binding-android-arm64` | `1.2.19` | Transitive |
| `@rolldown/binding-darwin-arm64` | `1.2.19` | Transitive |
| `@rolldown/binding-darwin-x64` | `1.2.19` | Transitive |
| `@rolldown/binding-freebsd-x64` | `1.2.19` | Transitive |
| `@rolldown/binding-linux-arm-gnueabihf` | `1.2.19` | Transitive |
| `@rolldown/binding-linux-arm64-gnu` | `1.2.19` | Transitive |
| `@rolldown/binding-linux-arm64-musl` | `1.2.19` | Transitive |
| `@rolldown/binding-linux-ppc64-gnu` | `1.2.19` | Transitive |
| `@rolldown/binding-linux-s390x-gnu` | `1.2.19` | Transitive |
| `@rolldown/binding-linux-x64-gnu` | `1.2.19` | Transitive |
| `@rolldown/binding-linux-x64-musl` | `1.2.19` | Transitive |
| `@rolldown/binding-openharmony-arm64` | `1.2.19` | Transitive |
| `@rolldown/binding-wasm32-wasi` | `1.2.19` | Transitive |
| `@rolldown/binding-win32-arm64-msvc` | `1.2.19` | Transitive |
| `@rolldown/binding-win32-x64-msvc` | `1.2.19` | Transitive |
| `@rolldown/pluginutils` | `1.1.1` | Transitive |
| `@tailwindcss/node` | `4.3.5` | Transitive |
| `@tailwindcss/oxide` | `4.3.5` | Transitive |
| `@tailwindcss/oxide-android-arm64` | `4.3.5` | Transitive |
| `@tailwindcss/oxide-darwin-arm64` | `4.3.5` | Transitive |
| `@tailwindcss/oxide-darwin-x64` | `4.3.5` | Transitive |
| `@tailwindcss/oxide-freebsd-x64` | `4.3.5` | Transitive |
| `@tailwindcss/oxide-linux-arm-gnueabihf` | `4.3.5` | Transitive |
| `@tailwindcss/oxide-linux-arm64-gnu` | `4.3.5` | Transitive |
| `@tailwindcss/oxide-linux-arm64-musl` | `4.3.5` | Transitive |
| `@tailwindcss/oxide-linux-x64-gnu` | `4.3.5` | Transitive |
| `@tailwindcss/oxide-linux-x64-musl` | `4.3.5` | Transitive |
| `@tailwindcss/oxide-wasm32-wasi` | `4.3.5` | Transitive |
| `@tailwindcss/oxide-win32-arm64-msvc` | `4.3.5` | Transitive |
| `@tailwindcss/oxide-win32-x64-msvc` | `4.3.5` | Transitive |
| `@tailwindcss/vite` | `4.3.5` | Direct development |
| `@tybys/wasm-util` | `0.10.3` | Transitive |
| `@tybys/wasm-util` | `0.10.5` | Transitive |
| `@types/geojson` | `7946.0.16` | Transitive |
| `ansi-escapes` | `7.3.0` | Transitive |
| `ansi-regex` | `6.6.0` | Transitive |
| `ansi-styles` | `6.2.3` | Transitive |
| `ansi-styles` | `7.0.0` | Transitive |
| `auto-bind` | `5.0.1` | Transitive |
| `chalk` | `5.6.2` | Transitive |
| `cli-boxes` | `4.0.1` | Transitive |
| `cli-cursor` | `4.0.0` | Transitive |
| `cli-truncate` | `6.2.0` | Transitive |
| `cliui` | `9.0.1` | Transitive |
| `code-excerpt` | `4.0.0` | Transitive |
| `commander` | `15.1.0` | Transitive |
| `concurrently` | `10.0.7` | Direct development |
| `convert-to-spaces` | `2.0.1` | Transitive |
| `detect-libc` | `2.1.2` | Transitive |
| `earcut` | `3.2.4` | Transitive |
| `emoji-regex` | `10.6.0` | Transitive |
| `enhanced-resolve` | `5.27.0` | Transitive |
| `environment` | `1.1.0` | Transitive |
| `es-toolkit` | `1.53.2` | Transitive |
| `escalade` | `3.2.0` | Transitive |
| `escape-string-regexp` | `2.0.0` | Transitive |
| `fdir` | `6.5.0` | Transitive |
| `fsevents` | `2.3.3` | Transitive |
| `get-caller-file` | `2.0.5` | Transitive |
| `get-east-asian-width` | `1.7.0` | Transitive |
| `gl-matrix` | `3.4.4` | Transitive |
| `graceful-fs` | `4.2.12` | Transitive |
| `indent-string` | `5.0.0` | Transitive |
| `ink` | `7.1.1` | Transitive |
| `is-fullwidth-code-point` | `5.1.0` | Transitive |
| `is-in-ci` | `2.0.0` | Transitive |
| `jiti` | `2.7.0` | Transitive |
| `json-stringify-pretty-compact` | `4.0.0` | Transitive |
| `kdbush` | `4.1.0` | Transitive |
| `laravel-vite-plugin` | `3.2.1` | Direct development |
| `lightningcss` | `1.33.0` | Transitive |
| `lightningcss-android-arm64` | `1.33.0` | Transitive |
| `lightningcss-darwin-arm64` | `1.33.0` | Transitive |
| `lightningcss-darwin-x64` | `1.33.0` | Transitive |
| `lightningcss-freebsd-x64` | `1.33.0` | Transitive |
| `lightningcss-linux-arm-gnueabihf` | `1.33.0` | Transitive |
| `lightningcss-linux-arm64-gnu` | `1.33.0` | Transitive |
| `lightningcss-linux-arm64-musl` | `1.33.0` | Transitive |
| `lightningcss-linux-x64-gnu` | `1.33.0` | Transitive |
| `lightningcss-linux-x64-musl` | `1.33.0` | Transitive |
| `lightningcss-win32-arm64-msvc` | `1.33.0` | Transitive |
| `lightningcss-win32-x64-msvc` | `1.33.0` | Transitive |
| `magic-string` | `1.4.5` | Transitive |
| `maplibre-gl` | `5.24.1` | Direct |
| `mimic-fn` | `2.1.0` | Transitive |
| `minimist` | `1.2.8` | Transitive |
| `murmurhash-js` | `1.0.0` | Transitive |
| `nanoid` | `3.3.20` | Transitive |
| `onetime` | `5.1.2` | Transitive |
| `patch-console` | `2.0.0` | Transitive |
| `pbf` | `4.0.2` | Transitive |
| `pbf` | `5.2.0` | Transitive |
| `picocolors` | `1.1.1` | Transitive |
| `picomatch` | `2.3.2` | Transitive |
| `picomatch` | `4.0.7` | Transitive |
| `postcss` | `8.5.33` | Transitive |
| `potpack` | `2.1.0` | Transitive |
| `protocol-buffers-schema` | `3.6.1` | Transitive |
| `quickselect` | `3.0.0` | Transitive |
| `react` | `19.3.1` | Transitive |
| `react-reconciler` | `0.33.0` | Transitive |
| `resolve-protobuf-schema` | `2.1.0` | Transitive |
| `restore-cursor` | `4.0.0` | Transitive |
| `rolldown` | `1.2.19` | Transitive |
| `rxjs` | `7.8.2` | Transitive |
| `scheduler` | `0.27.0` | Transitive |
| `shell-quote` | `1.12.0` | Transitive |
| `signal-exit` | `3.0.7` | Transitive |
| `slice-ansi` | `10.0.1` | Transitive |
| `slice-ansi` | `9.0.1` | Transitive |
| `source-map-js` | `1.2.4` | Transitive |
| `stack-utils` | `2.0.6` | Transitive |
| `string-width` | `7.2.0` | Transitive |
| `string-width` | `8.3.0` | Transitive |
| `strip-ansi` | `7.2.0` | Transitive |
| `supports-color` | `10.2.2` | Transitive |
| `tagged-tag` | `1.0.0` | Transitive |
| `tailwindcss` | `4.3.5` | Direct development |
| `tapable` | `2.3.4` | Transitive |
| `terminal-size` | `4.0.1` | Transitive |
| `tinyglobby` | `0.2.17` | Transitive |
| `tinyqueue` | `3.0.0` | Transitive |
| `tree-kill` | `1.2.2` | Transitive |
| `tslib` | `2.8.1` | Transitive |
| `tslib` | `2.9.1` | Transitive |
| `type-fest` | `5.10.0` | Transitive |
| `vite` | `8.3.8` | Direct development |
| `vite-plugin-full-reload` | `1.2.0` | Transitive |
| `widest-line` | `6.0.0` | Transitive |
| `wrap-ansi` | `10.0.2` | Transitive |
| `wrap-ansi` | `9.0.2` | Transitive |
| `ws` | `8.23.0` | Transitive |
| `y18n` | `5.0.8` | Transitive |
| `yargs` | `18.0.0` | Transitive |
| `yargs-parser` | `22.0.0` | Transitive |
| `yoga-layout` | `3.2.1` | Transitive |

## WhatsApp gateway dashboard · JavaScript

[npm lockfile](../services/waG/package-lock.json)

| Package or module | Version | Relationship |
|---|---|---|
| `@alloc/quick-lru` | `5.3.0` | Transitive |
| `@jridgewell/gen-mapping` | `0.3.13` | Transitive |
| `@jridgewell/resolve-uri` | `3.1.2` | Transitive |
| `@jridgewell/sourcemap-codec` | `1.6.0` | Transitive |
| `@jridgewell/trace-mapping` | `0.3.31` | Transitive |
| `@nodelib/fs.scandir` | `2.1.5` | Transitive |
| `@nodelib/fs.stat` | `2.0.5` | Transitive |
| `@nodelib/fs.walk` | `1.2.8` | Transitive |
| `@vue/reactivity` | `3.1.5` | Transitive |
| `@vue/shared` | `3.1.5` | Transitive |
| `alpinejs` | `3.14.9` | Direct development |
| `any-promise` | `1.3.0` | Transitive |
| `anymatch` | `3.1.3` | Transitive |
| `arg` | `5.0.2` | Transitive |
| `binary-extensions` | `2.3.0` | Transitive |
| `braces` | `3.0.3` | Transitive |
| `camelcase-css` | `2.0.1` | Transitive |
| `chokidar` | `3.6.0` | Transitive |
| `commander` | `4.1.1` | Transitive |
| `cssesc` | `3.0.0` | Transitive |
| `didyoumean` | `1.2.2` | Transitive |
| `dlv` | `1.1.3` | Transitive |
| `es-errors` | `1.3.0` | Transitive |
| `fast-glob` | `3.3.3` | Transitive |
| `fastq` | `1.20.3` | Transitive |
| `fdir` | `6.5.0` | Transitive |
| `fill-range` | `7.1.1` | Transitive |
| `fsevents` | `2.3.3` | Transitive |
| `function-bind` | `1.1.2` | Transitive |
| `glob-parent` | `5.1.2` | Transitive |
| `glob-parent` | `6.0.2` | Transitive |
| `hasown` | `2.0.4` | Transitive |
| `is-binary-path` | `2.1.0` | Transitive |
| `is-core-module` | `2.17.0` | Transitive |
| `is-extglob` | `2.1.1` | Transitive |
| `is-glob` | `4.0.3` | Transitive |
| `is-number` | `7.0.0` | Transitive |
| `jiti` | `1.21.7` | Transitive |
| `lilconfig` | `3.1.4` | Transitive |
| `lines-and-columns` | `1.2.4` | Transitive |
| `merge2` | `1.4.1` | Transitive |
| `micromatch` | `4.0.8` | Transitive |
| `mz` | `2.7.0` | Transitive |
| `nanoid` | `3.3.20` | Transitive |
| `normalize-path` | `3.0.0` | Transitive |
| `object-assign` | `4.1.1` | Transitive |
| `object-hash` | `3.0.0` | Transitive |
| `path-parse` | `1.0.7` | Transitive |
| `picocolors` | `1.1.1` | Transitive |
| `picomatch` | `2.3.2` | Transitive |
| `picomatch` | `4.0.7` | Transitive |
| `pirates` | `4.0.7` | Transitive |
| `postcss` | `8.5.32` | Transitive |
| `postcss-import` | `15.1.0` | Transitive |
| `postcss-js` | `4.1.0` | Transitive |
| `postcss-load-config` | `4.0.2` | Transitive |
| `postcss-nested` | `6.2.0` | Transitive |
| `postcss-selector-parser` | `6.1.5` | Transitive |
| `postcss-value-parser` | `4.2.0` | Transitive |
| `queue-microtask` | `1.2.3` | Transitive |
| `read-cache` | `1.0.2` | Transitive |
| `readdirp` | `3.6.0` | Transitive |
| `resolve` | `1.22.13` | Transitive |
| `reusify` | `1.1.0` | Transitive |
| `run-parallel` | `1.2.0` | Transitive |
| `source-map-js` | `1.2.2` | Transitive |
| `sucrase` | `3.35.1` | Transitive |
| `supports-preserve-symlinks-flag` | `1.0.0` | Transitive |
| `tailwindcss` | `3.4.17` | Direct development |
| `thenify` | `3.3.1` | Transitive |
| `thenify-all` | `1.6.0` | Transitive |
| `tinyglobby` | `0.2.17` | Transitive |
| `to-regex-range` | `5.0.1` | Transitive |
| `ts-interface-checker` | `0.1.13` | Transitive |
| `util-deprecate` | `1.0.2` | Transitive |
| `yaml` | `2.9.1` | Transitive |

## payG · Go

Go module graph from `go list -m all`. [Module](../services/payG/go.mod) · [Checksums](../services/payG/go.sum)

| Package or module | Version | Relationship |
|---|---|---|
| `github.com/go-chi/chi/v5` | `v5.2.1` | Direct |
| `rsc.io/qr` | `v0.2.0` | Direct |

## waG · Go

Go module graph from `go list -m all`. [Module](../services/waG/go.mod) · [Checksums](../services/waG/go.sum)

| Package or module | Version | Relationship |
|---|---|---|
| `filippo.io/edwards25519` | `v1.2.0` | Transitive |
| `github.com/DATA-DOG/go-sqlmock` | `v1.5.2` | Transitive |
| `github.com/agnivade/levenshtein` | `v1.2.1` | Transitive |
| `github.com/andreyvit/diff` | `v0.0.0-20170406064948-c7f18ee00883` | Transitive |
| `github.com/beeper/argo-go` | `v1.1.2` | Transitive |
| `github.com/bytedance/gopkg` | `v0.1.3` | Transitive |
| `github.com/bytedance/sonic` | `v1.15.0` | Transitive |
| `github.com/bytedance/sonic/loader` | `v0.5.0` | Transitive |
| `github.com/cloudwego/base64x` | `v0.1.6` | Transitive |
| `github.com/coder/websocket` | `v1.8.15` | Transitive |
| `github.com/coreos/go-systemd/v22` | `v22.7.0` | Transitive |
| `github.com/davecgh/go-spew` | `v1.1.1` | Transitive |
| `github.com/dustin/go-humanize` | `v1.1.0` | Transitive |
| `github.com/elliotchance/orderedmap/v3` | `v3.1.0` | Transitive |
| `github.com/gabriel-vasile/mimetype` | `v1.4.12` | Transitive |
| `github.com/gin-contrib/sse` | `v1.1.0` | Transitive |
| `github.com/gin-gonic/gin` | `v1.12.0` | Direct |
| `github.com/go-playground/assert/v2` | `v2.2.0` | Transitive |
| `github.com/go-playground/locales` | `v0.14.1` | Transitive |
| `github.com/go-playground/universal-translator` | `v0.18.1` | Transitive |
| `github.com/go-playground/validator/v10` | `v10.30.1` | Transitive |
| `github.com/goccy/go-json` | `v0.10.5` | Transitive |
| `github.com/goccy/go-yaml` | `v1.19.2` | Transitive |
| `github.com/golang/protobuf` | `v1.5.0` | Transitive |
| `github.com/google/go-cmp` | `v0.7.0` | Transitive |
| `github.com/google/gofuzz` | `v1.0.0` | Transitive |
| `github.com/google/pprof` | `v0.0.0-20261016150608-1facf8f91b50` | Transitive |
| `github.com/google/uuid` | `v1.6.0` | Transitive |
| `github.com/hashicorp/golang-lru/v2` | `v2.0.7` | Transitive |
| `github.com/joho/godotenv` | `v1.5.1` | Direct |
| `github.com/jordanlewis/gcassert` | `v0.0.0-20250430164644-389ef753e22e` | Transitive |
| `github.com/json-iterator/go` | `v1.1.12` | Transitive |
| `github.com/klauspost/compress` | `v1.17.6` | Transitive |
| `github.com/klauspost/cpuid/v2` | `v2.3.0` | Transitive |
| `github.com/kr/pretty` | `v0.3.1` | Transitive |
| `github.com/kr/text` | `v0.2.0` | Transitive |
| `github.com/leodido/go-urn` | `v1.4.0` | Transitive |
| `github.com/mattn/go-colorable` | `v0.1.14` | Transitive |
| `github.com/mattn/go-isatty` | `v0.0.24` | Transitive |
| `github.com/mattn/go-sqlite3` | `v1.14.52` | Transitive |
| `github.com/modern-go/concurrent` | `v0.0.0-20180306012644-bacd9c7ef1dd` | Transitive |
| `github.com/modern-go/reflect2` | `v1.0.2` | Transitive |
| `github.com/ncruces/go-strftime` | `v1.1.0` | Transitive |
| `github.com/pelletier/go-toml/v2` | `v2.2.4` | Transitive |
| `github.com/petermattis/goid` | `v0.0.0-20260918085751-abfca077860b` | Transitive |
| `github.com/pkg/errors` | `v0.9.1` | Transitive |
| `github.com/pmezard/go-difflib` | `v1.0.0` | Transitive |
| `github.com/quic-go/qpack` | `v0.6.0` | Transitive |
| `github.com/quic-go/quic-go` | `v0.59.0` | Transitive |
| `github.com/remyoudompheng/bigfft` | `v0.0.0-20230129092748-24d4a6f8daec` | Transitive |
| `github.com/rogpeppe/go-internal` | `v1.10.0` | Transitive |
| `github.com/rs/xid` | `v1.6.0` | Transitive |
| `github.com/rs/zerolog` | `v1.35.1` | Transitive |
| `github.com/sergi/go-diff` | `v1.3.1` | Transitive |
| `github.com/skip2/go-qrcode` | `v0.0.0-20200617195104-da1b6568686e` | Direct |
| `github.com/stretchr/objx` | `v0.5.2` | Transitive |
| `github.com/stretchr/testify` | `v1.12.0` | Transitive |
| `github.com/twitchyliquid64/golang-asm` | `v0.15.1` | Transitive |
| `github.com/ugorji/go/codec` | `v1.3.1` | Transitive |
| `github.com/vektah/gqlparser/v2` | `v2.5.27` | Transitive |
| `github.com/xdg-go/pbkdf2` | `v1.0.0` | Transitive |
| `github.com/xdg-go/scram` | `v1.2.0` | Transitive |
| `github.com/xdg-go/stringprep` | `v1.0.4` | Transitive |
| `github.com/youmark/pkcs8` | `v0.0.0-20240726163527-a2c0da244d78` | Transitive |
| `go.mau.fi/libsignal` | `v0.2.2` | Transitive |
| `go.mau.fi/util` | `v0.11.0` | Transitive |
| `go.mau.fi/whatsmeow` | `v0.0.0-20261102152715-54038813c47f` | Direct |
| `go.mongodb.org/mongo-driver/v2` | `v2.5.0` | Transitive |
| `go.uber.org/mock` | `v0.6.0` | Transitive |
| `golang.org/x/arch` | `v0.22.0` | Transitive |
| `golang.org/x/crypto` | `v0.58.0` | Direct |
| `golang.org/x/exp` | `v0.0.0-20261014143641-f0251eb4aa3e` | Transitive |
| `golang.org/x/mod` | `v0.42.0` | Transitive |
| `golang.org/x/net` | `v0.61.0` | Transitive |
| `golang.org/x/sync` | `v0.24.0` | Transitive |
| `golang.org/x/sys` | `v0.49.0` | Transitive |
| `golang.org/x/term` | `v0.47.0` | Transitive |
| `golang.org/x/text` | `v0.43.0` | Transitive |
| `golang.org/x/tools` | `v0.52.0` | Transitive |
| `golang.org/x/tools/go/expect` | `v0.1.1-deprecated` | Transitive |
| `golang.org/x/tools/go/packages/packagestest` | `v0.1.1-deprecated` | Transitive |
| `google.golang.org/protobuf` | `v1.36.12` | Direct |
| `gopkg.in/check.v1` | `v1.0.0-20201130134442-10cb98267c6c` | Transitive |
| `gopkg.in/yaml.v3` | `v3.0.1` | Transitive |
| `modernc.org/cc/v4` | `v4.30.3` | Transitive |
| `modernc.org/ccgo/v4` | `v4.37.0` | Transitive |
| `modernc.org/fileutil` | `v1.4.0` | Transitive |
| `modernc.org/gc/v2` | `v2.6.5` | Transitive |
| `modernc.org/gc/v3` | `v3.2.0` | Transitive |
| `modernc.org/goabi0` | `v0.2.0` | Transitive |
| `modernc.org/libc` | `v1.79.0` | Transitive |
| `modernc.org/mathutil` | `v1.7.1` | Transitive |
| `modernc.org/memory` | `v1.12.1` | Transitive |
| `modernc.org/opt` | `v0.2.0` | Transitive |
| `modernc.org/sortutil` | `v1.2.1` | Transitive |
| `modernc.org/sqlite` | `v1.61.1` | Direct |
| `modernc.org/strutil` | `v1.2.1` | Transitive |
| `modernc.org/token` | `v1.1.0` | Transitive |
| `rsc.io/pdf` | `v0.1.1` | Transitive |

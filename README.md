# Bright Nucleus Options Store

[![Latest Stable Version](https://img.shields.io/packagist/v/brightnucleus/options-store.svg)](https://packagist.org/packages/brightnucleus/options-store)
[![Total Downloads](https://img.shields.io/packagist/dt/brightnucleus/options-store.svg)](https://packagist.org/packages/brightnucleus/options-store)
[![Latest Unstable Version](https://img.shields.io/packagist/vpre/brightnucleus/options-store.svg)](https://packagist.org/packages/brightnucleus/options-store)
[![License](https://img.shields.io/packagist/l/brightnucleus/options-store.svg)](https://packagist.org/packages/brightnucleus/options-store)

Abstract options store that allows for exchangeable persistence mechanisms. (WIP)

## Table Of Contents

* [Installation](#installation)
* [Basic Usage](#basic-usage)
* [Advanced Usage](#advanced-usage)
* [Contributing](#contributing)
* [License](#license)

## Installation

The best way to use this package is through Composer:

```BASH
composer require brightnucleus/options-store
```

This package remains experimental. The proposed 0.2.0 release requires
PHP 8.0 or later. On PHP 7.4, keep `brightnucleus/options-store:^0.1`.
Check the installed Config and Values versions before upgrading. Config
v0.5.1 fails on PHP 8.0 and Values v0.2.0 emits a deprecation on PHP 8.1+.
If you persist PHP objects containing Keys, [coordinate the reader upgrade](https://github.com/brightnucleus/duct-tape/issues/23)
before allowing Keys 0.2.0 through a transitive update.

No storage rewrite is required. A repository can reload a decimal string
such as `"42"` into an `IntegerOption` as the integer `42`. The stored value
remains a string. Only lossless conversions in the PHP integer range qualify.
Keep passing integers to the public setter and retain the existing empty-value
flag when allowing zero. Other option types keep their own validation rules.

When multiple repositories use the same key, fetch the option from its store
and keep that store alive while editing. An aggregate looks up the first
matching repository. Direct identity map lookups and standalone options
still use the last registration for that key. After `IdentityMap::purge()`,
fetch a fresh option before writing. A stale option can raise
`UnknownOptionKey`. Check the store's `persist()` result for write failures
and retry on that store.

On WordPress, upgrade all bundled copies together or isolate their namespaces.
If another plugin loads the old repository or option trait first, writes can
still reach the wrong prefix. Check both prefixes for earlier misdirected
writes before switching versions. The upgrade cannot identify those records.

## Basic Usage

> TODO

## Advanced Usage

> TODO

## Contributing

All feedback / bug reports / pull requests are welcome.

## License

Copyright (c) 2017 Alain Schlesser, Bright Nucleus

This code is licensed under the [MIT License](LICENSE).

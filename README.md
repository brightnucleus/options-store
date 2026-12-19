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

## Basic Usage

> TODO

## Advanced Usage

> TODO

## Contributing

All feedback / bug reports / pull requests are welcome.

## License

Copyright (c) 2017 Alain Schlesser, Bright Nucleus

This code is licensed under the [MIT License](LICENSE).

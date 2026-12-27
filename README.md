# shopware-carve

[![Packagist Version](https://img.shields.io/packagist/v/markup-carve/shopware-carve.svg)](https://packagist.org/packages/markup-carve/shopware-carve)
[![CI](https://github.com/markup-carve/shopware-carve/actions/workflows/ci.yml/badge.svg)](https://github.com/markup-carve/shopware-carve/actions/workflows/ci.yml)
[![PHP Version](https://img.shields.io/packagist/php-v/markup-carve/shopware-carve.svg)](https://packagist.org/packages/markup-carve/shopware-carve)
[![License](https://img.shields.io/packagist/l/markup-carve/shopware-carve.svg)](LICENSE)

shopware-carve renders [Carve](https://markup-carve.github.io/carve/) markup in Shopware 6 for store owners and theme developers. It provides Twig filters, CMS and commerce fields, administration preview, mail and review rendering, and CLI tools.

## Install

Requires PHP 8.2 or newer and Shopware 6.6 or 6.7. Composer installs the required carve-php 0.2 series.

```bash
composer require markup-carve/shopware-carve
bin/console plugin:refresh
bin/console plugin:install --activate ShopwareCarve
bin/console database:migrate --all ShopwareCarve
bin/console bundle:dump
bin/build-administration.sh
bin/console assets:install
bin/console theme:compile
bin/console cache:clear
```

## Usage

Render a product description in a Twig template:

```twig
{{ product.translated.description | carve }}
```

Use `carve_ctx` when content contains `:product[SKU]` references. See the [Twig filter reference](https://github.com/markup-carve/shopware-carve/blob/main/docs/reference.md#surfaces) for HTML, plain text, and Markdown output.

## Documentation

- [Carve documentation](https://markup-carve.github.io/carve/)
- [Installation, configuration, and integration reference](https://github.com/markup-carve/shopware-carve/blob/main/docs/reference.md)
- [Authoring and commerce elements](https://github.com/markup-carve/shopware-carve/blob/main/docs/authoring.md)
- [Shared content with includes](https://github.com/markup-carve/shopware-carve/blob/main/docs/includes.md)
- [Security](https://github.com/markup-carve/shopware-carve/blob/main/docs/security.md)
- [Transactional mail](https://github.com/markup-carve/shopware-carve/blob/main/docs/mail.md)
- [Custom elements](https://github.com/markup-carve/shopware-carve/blob/main/docs/custom-elements.md)
- [Gallery](https://github.com/markup-carve/shopware-carve/blob/main/GALLERY.md)

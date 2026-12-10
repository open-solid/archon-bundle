# ArchonBundle

ArchonBundle is a Symfony bundle for checking architectural boundaries during container compilation. The initial scaffold provides the bundle entry point. Architecture rules are planned.

## Local development

Run `composer install` from the repository root.

To try the local package in a Symfony application, run these commands from the application root, adjusting the path to this checkout.

```sh
composer config repositories.archon path ../archon-bundle
composer require open-solid/archon-bundle:@dev
```

Ensure the application registers the bundle in `config/bundles.php`.

```php
OpenSolid\ArchonBundle\ArchonBundle::class => ['all' => true],
```

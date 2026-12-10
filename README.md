# ArchonBundle

ArchonBundle is a Symfony bundle that checks architectural boundaries during container compilation. If a service breaks a rule, the container does not compile.

## Declare the architecture

Create `config/archon.php` in the application. The file returns a closure that declares the modules.

```php
use OpenSolid\ArchonBundle\Architecture;

return static function (Architecture $architecture): void {
    $architecture
        ->module('Ordering')
            ->namespace('App\Module\Ordering')
            ->imports('Billing')
            ->exports('Api')
        ->module('Billing')
            ->namespace('App\Module\Billing')
            ->exports('Api')
        ->preventCircularDependencies()
    ;
};
```

To use a different file, set the `architecture_file` option.

```yaml
# config/packages/archon.yaml
archon:
    architecture_file: '%kernel.project_dir%/config/architecture.php'
```

## Rules

- Services in the same module can depend on each other.
- A module can depend only on the modules that it imports.
- A module is internal by default. Other modules can use only the namespaces or classes that the module exports. Each export is relative to the module namespace.
- A service is also exported when an alias in an exported namespace points to it. Thus a module can export an interface and keep the implementation internal.
- `preventCircularDependencies()` rejects dependency cycles between modules.
- Services outside all modules are not checked.

## Violations

The bundle collects all violations and reports them in one `ArchitectureViolationException`.

```text
Architecture violations found (2):

  1. "App\Module\Ordering\Application\PlaceOrder" cannot depend on "App\Module\Billing\Internal\PaymentGateway": module "Billing" does not export it.
  2. Circular dependency between modules: Billing -> Ordering -> Billing.
```

## Limits

The bundle checks the dependencies between services in the container. It does not find direct `new` calls, static calls, or dependencies through a service locator. Use a static analysis tool for those.

## Tests

Run `vendor/bin/phpunit`.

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

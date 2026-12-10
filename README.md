# ArchonBundle

ArchonBundle is a Symfony bundle that checks architectural boundaries during container compilation. If a service breaks a rule, the container does not compile.

Refer to the [guide](docs/guide.md) for all features.

## Declare the architecture

Create `config/archon.php` in the application. The file returns a closure that declares the modules.

```php
use OpenSolid\ArchonBundle\Config\Architecture;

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

## Configuration

```yaml
# config/packages/archon.yaml
archon:
    # "enforce" (default) or "report"
    mode: enforce
    # The default is "%kernel.project_dir%/config/archon.php"
    architecture_file: '%kernel.project_dir%/config/architecture.php'
```

## Rules

- Services in the same module can depend on each other.
- A module can depend only on the modules that it imports. An import is not transitive by default. Use `->imports('Billing', transitive: true)` to also get access to the modules that Billing can use.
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

## Report mode

In `enforce` mode, a violation stops the container compilation. In `report` mode, the container compiles, and the `debug:architecture` command shows the violations. Use `report` mode to add the bundle to an existing application.

```yaml
# config/packages/archon.yaml
archon:
    mode: enforce

when@dev:
    archon:
        mode: report
```

## Baseline

`ignore()` accepts a known violation. Give the class of the service and the class of its dependency.

```php
$architecture
    ->module('Ordering')
        // ...
    ->ignore(\App\Module\Ordering\Application\PlaceOrder::class, \App\Module\Billing\Internal\PaymentGateway::class)
;
```

An ignored dependency is not part of a circular dependency check. An entry that is not a violation is an error, thus the baseline stays current.

To make a baseline for an existing application, set `report` mode and run this command. It prints one `ignore()` call for each violation.

```sh
php bin/console debug:architecture --baseline
```

## Debug command

The command needs `symfony/console`.

```sh
# Show all modules, their real dependencies, and the violations
php bin/console debug:architecture

# Show the dependencies of one module, in the two directions
php bin/console debug:architecture Ordering
```

If the container does not compile because of a violation, the command cannot start. Set `report` mode to use it.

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

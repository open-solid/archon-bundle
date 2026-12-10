# ArchonBundle guide

ArchonBundle checks the boundaries between the modules of a Symfony application. It does the check during the container compilation.

The bundle is a development tool. Use it in the `dev` and `test` environments only. The production container does not need the check, because the tests and the CI pipeline do it first.

## Install

```sh
composer require --dev open-solid/archon-bundle
```

Register the bundle in `config/bundles.php` if Symfony Flex did not.

```php
OpenSolid\ArchonBundle\ArchonBundle::class => ['dev' => true, 'test' => true],
```

Do not register the bundle for the `prod` environment. The package is a `require-dev` dependency, thus its classes are not installed there.

## Declare the architecture

Create `config/archon.php`. The file returns a closure.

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

| Method | Function |
| --- | --- |
| `module(name)` | Starts a module. |
| `namespace(namespace)` | Sets the root namespace of the module. It is mandatory. |
| `imports(modules, transitive: false)` | Names the modules that this module can use. Give one name or a list of names. Refer to [Transitive imports](#transitive-imports). |
| `exports(...names)` | Names the namespaces or classes that other modules can use. Each name is relative to the module namespace. |
| `preventCircularDependencies()` | Rejects dependency cycles between modules. |
| `preventUncoveredServices(...namespaces)` | Rejects services that are in no module. Refer to [Uncovered services](#uncovered-services). |
| `ignore(source, target)` | Accepts a known violation. Refer to [Baseline](#baseline). |

## Rules

- Services in the same module can depend on each other.
- A module can depend only on the modules that it imports. An import is not transitive by default.
- A module is internal by default. Other modules can use only its exports.
- A service is also exported when an alias in an exported namespace points to it. Thus a module can export an interface and keep the implementation internal.
- Services outside all modules are not checked, unless you use `preventUncoveredServices()`.

## Transitive imports

An import gives access to the named modules only. It is not transitive by default.

```php
$architecture
    ->module('Ordering')->namespace('App\Module\Ordering')->imports('Billing')
    ->module('Billing')->namespace('App\Module\Billing')->imports('Payments')->exports('Api')
    ->module('Payments')->namespace('App\Module\Payments')->exports('Api')
;
```

Here, Ordering can use Billing, but not Payments.

Set `transitive` to `true` to also get access to the modules that the imported modules can use.

```php
->imports('Billing', transitive: true)
->imports(['Shipping', 'Catalog'], transitive: true)
```

With the first line, Ordering can use Billing and Payments. The exports rule still applies: Ordering can use only the exports of Payments.

The flag of each import controls one level. If Billing imports Payments without the flag, Ordering does not get the imports of Payments.

The `debug:architecture` command shows such an import as `Billing (transitive)`.

## Uncovered services

By default, the bundle does not check a service that is in no module. Thus a new directory outside all modules gets no checks.

`preventUncoveredServices()` rejects such services. Give one or more namespaces. Each service with a class in these namespaces must be in a module.

```php
$architecture
    ->module('Ordering')->namespace('App\Module\Ordering')
    ->module('Billing')->namespace('App\Module\Billing')
    ->preventUncoveredServices('App\Module')
;
```

Here, a service with the class `App\Module\Shared\Clock` is a violation. To correct it, declare a module for the `App\Module\Shared` namespace.

The check does not include abstract services and synthetic services, such as the kernel.

## Violations

The bundle collects all violations and reports them together.

```text
Architecture violations found (2):

  1. "App\Module\Ordering\Application\PlaceOrder" cannot depend on "App\Module\Billing\Internal\PaymentGateway": module "Billing" does not export it.
  2. Circular dependency between modules: Billing -> Ordering -> Billing.
```

There are four types of violation:

- A dependency on a module that is not imported, or on a service that is not exported.
- A circular dependency between modules.
- A service that is in no module.
- A baseline entry that is not a violation.

## Configuration

```yaml
# config/packages/archon.yaml
when@dev:
    archon:
        mode: enforce
        architecture_file: '%kernel.project_dir%/config/archon.php'

when@test:
    archon:
        mode: enforce
        architecture_file: '%kernel.project_dir%/config/archon.php'
```

Put the configuration below `when@dev` and `when@test`. The bundle is not registered in the `prod` environment, thus an `archon` key at the top level stops the production container compilation.

The configuration is optional. Without it, the bundle uses the defaults.

| Option | Default | Function |
| --- | --- | --- |
| `mode` | `enforce` | `enforce` or `report`. Refer to [Modes](#modes). |
| `architecture_file` | `config/archon.php` | The file that declares the architecture. |

If the default file does not exist, the bundle does no checks.

## Modes

| Mode | Result of a violation |
| --- | --- |
| `enforce` | The container does not compile. The bundle throws `ArchitectureViolationException`. |
| `report` | The container compiles. The `debug:architecture` command shows the violations. |

To set a different mode for each environment:

```yaml
when@dev:
    archon:
        mode: report

when@test:
    archon:
        mode: enforce
```

Here, a violation does not stop the work in the `dev` environment, and the tests fail on a violation.

## Baseline

A baseline lets you add the bundle to an application that has violations.

```php
$architecture
    // ...
    ->ignore(PlaceOrder::class, PaymentGateway::class)
;
```

- The first argument is the class of the service. The second argument is the class of its dependency.
- An ignored dependency is not part of a circular dependency check.
- An entry that is not a violation is an error. Remove it.

To make a baseline:

1. Set the `report` mode.
2. Run `php bin/console debug:architecture --baseline`.
3. Copy the `ignore()` calls into `config/archon.php`.
4. Set the `enforce` mode.

## Debug command

The command needs `symfony/console`.

| Command | Result |
| --- | --- |
| `debug:architecture` | Shows the mode, the modules, their real dependencies, and the violations. |
| `debug:architecture Ordering` | Shows the service dependencies of one module, in the two directions. |
| `debug:architecture --baseline` | Prints one `ignore()` call for each violation. |

Each dependency has a status: `allowed`, `ignored`, or `violation`.

In `enforce` mode, a violation stops the container compilation, and the command cannot start. Set the `report` mode to use the command.

## Use the pass without the bundle

```php
use OpenSolid\ArchonBundle\DependencyInjection\Compiler\ArchitecturePass;
use OpenSolid\ArchonBundle\Config\Mode;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;

$container->addCompilerPass(
    new ArchitecturePass($architecture, Mode::Enforce),
    PassConfig::TYPE_BEFORE_REMOVING,
);
```

## Custom rules

A rule implements `DependencyRuleInterface`. It returns the reason why a dependency is not permitted, or `null`.

```php
use OpenSolid\ArchonBundle\Analysis\ArchitectureAnalyzer;
use OpenSolid\ArchonBundle\Analysis\Rule\ExportRule;
use OpenSolid\ArchonBundle\Analysis\Rule\ImportRule;

$analyzer = new ArchitectureAnalyzer([new ImportRule(), new ExportRule(), new MyRule()]);

$container->addCompilerPass(
    new ArchitecturePass($architecture, Mode::Enforce, analyzer: $analyzer),
    PassConfig::TYPE_BEFORE_REMOVING,
);
```

The first rule that does not permit a dependency gives the reason.

## Performance

The check adds about 73 ms to the compilation of a container with 16,000 services. Refer to the [performance](performance.md) page for more numbers and for the items that change the cost.

## Limits

The bundle checks the dependencies between services in the container. It does not find these:

- `new` calls, static calls, and `use` statements.
- Dependencies through a service locator.
- Classes that are not services.

Use a static analysis tool, such as Deptrac, for those.

## Development

Run `composer install` from the repository root.

| Command | Function |
| --- | --- |
| `make cs` | Fixes the coding standards. |
| `make stan` | Runs the static analysis. |
| `make test` | Runs the tests. |
| `make qa` | Runs all checks. |

To try the local package in a Symfony application, run these commands from the application root. Adjust the path to this checkout.

```sh
composer config repositories.archon path ../archon-bundle
composer require --dev open-solid/archon-bundle:@dev
```

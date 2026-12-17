# ArchonBundle guide

ArchonBundle checks the boundaries between the layers of a Symfony application. It does the check during the container compilation.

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
        ->layer('Domain')
        ->layer('Application')->canUse('Domain')
        ->layer('Infrastructure')->canUse('Application', 'Domain')
        ->layer('Presentation')->canUse('Application')
        ->preventCircularDependencies()
        ->preventUncoveredServices('App\Shared\Core', 'App\Store', 'App\Billing')
    ;
};
```

## Rules

By default, each layer can use services in its own layer. Use `canUse()` to allow direct
dependencies on other layers. In this example, Presentation can use Application.
It cannot use Domain directly even though Application can.

### Shared Core

The same rules apply to Shared Core, Store and Billing.

| Source under `App` | Target under `App` | Result |
| --- | --- | --- |
| `Store\Product\Application\Publish` | `Shared\Core\Domain\Money` | Allowed |
| `Store\Product\Infrastructure\Queue\Handler` | `Shared\Core\Infrastructure\Worker\Job` | Allowed |
| `Store\Product\Application\Publish` | `Shared\Core\Infrastructure\Worker\Job` | Violation |
| `Billing\Presentation\Controller` | `Shared\Core\Domain\Money` | Violation |

### Interfaces

The target of a dependency is the type that the code declares, when that type
is in a layer. It is not the class of the service that the container injects.
Thus the Application layer can use a repository interface of the Domain layer,
although its implementation is in the Infrastructure layer:

```php
namespace App\Store\Order\Application\Place;

use App\Store\Order\Domain\Repository\OrderRepository;

final readonly class PlaceOrderHandler
{
    // The container injects DoctrineOrderRepository.
    public function __construct(private OrderRepository $orders) {}
}
```

| Declaration in `PlaceOrderHandler` | Target of the dependency | Result |
| --- | --- | --- |
| `OrderRepository $orders` | The interface, in Domain | Allowed |
| `DoctrineOrderRepository $orders` | The class, in Infrastructure | Violation |
| `#[Autowire(service: DoctrineOrderRepository::class)] OrderRepository $orders` | The class, in Infrastructure | Violation |
| `#[AutowireServiceClosure(OrderRepository::class)] \Closure $orders` | The interface, in Domain | Allowed |

The rules of the layer of the interface apply, so an interface does not bypass a rule.

Archon reads the declared type from a constructor parameter, a parameter of a
method call or of a static factory, and a property. How the container selects
the implementation has no effect: an alias, an alias of named autowiring, a
decorator, a lazy argument and an explicit argument give the same result.

Archon uses the class of the injected service in the other cases: the declared
type is in no layer, the parameter has no type or a union type, or the service
comes through a factory service, an iterator, a locator, an inline service or
an expression.

If a baseline has an `ignore()` entry for a handler and the implementation of
an interface, remove the entry. Archon reports an entry that matches no
violation.

### Isolate a layer

Use `isolated()` to keep implicit same-layer access and short names in
`canUse()` local to the source module. To share a layer across modules,
add its full namespace to the same list.

```php
$architecture
    ->layer('Domain')->isolated()
        ->canUse('App\Shared\Core\Domain')
    ->layer('Application')->isolated()
        ->canUse(['Domain', 'App\Shared\Core\Domain'])
    ->layer('Infrastructure')
        ->canUse('Application', 'Domain')
;
```

The module is the namespace before the matched layer segment. For
`App\Store\Product\Domain\Model\Product`, it is `App\Store\Product`.
For a layer with an explicit namespace, Archon uses the parent of that namespace.

| Source under `App` | Target under `App` | Result |
| --- | --- | --- |
| `Store\Product\Domain\Product` | `Store\Product\Domain\Model\Price` | Allowed |
| `Store\Product\Domain\Product` | `Shared\Core\Domain\Money` | Allowed |
| `Store\Product\Domain\Product` | `Billing\Domain\Invoice` | Violation |
| `Store\Product\Domain\Product` | `Shared\Core\Infrastructure\Worker` | Violation |
| `Store\Product\Infrastructure\Handler` | `Billing\Domain\Invoice` | Allowed |

An isolated Application service can use its local Domain and the shared
core Domain. It cannot use Billing's Domain from Store. A full namespace
matches the exact root of a declared layer, including services nested under
that root. It grants no access to sibling layers in the shared module.

Infrastructure can use Application, Domain and Infrastructure in any module.
Isolation applies to the source of a dependency. Services outside all declared
layers still follow the [coverage rules](#uncovered-services).

### Matching services

By default, `layer('Domain')` matches a complete namespace segment anywhere in
a service class, including vendor namespaces. It matches `App\Domain\Order`
and `App\Store\Domain\Order`. It skips `App\DomainEvents\Order` and the class
`App\Store\Domain`. If multiple segments match, the deepest one wins.

To limit a layer to a particular namespace, declare its root explicitly.

```php
$architecture->layer('Presentation')->namespace('App\Http')->canUse('Application');
```

An explicit root replaces name matching for that layer. The longest matching
explicit root takes precedence over any segment match.

| Method | Effect |
| --- | --- |
| `layer(name)` | Declares a layer with a unique name. |
| `namespace(namespace)` | Sets an explicit root for the current layer. |
| `canUse(...layers)` | Accepts layer names and full layer namespaces as separate arguments or arrays. Repeated calls combine permissions. |
| `isolated()` | Requires a full layer namespace in `canUse()` for access to another module. |
| `preventCircularDependencies()` | Rejects cycles in actual dependencies between layers. |
| `preventUncoveredServices(...namespaces)` | Requires every service under the given roots to belong to a layer. |
| `ignore(source, target)` | Accepts a known violation in the baseline. |

## Uncovered services

Archon skips dependencies when either service belongs to no layer. The coverage
check above flags `App\Shared\Core\Clock` as uncovered. Move it into a layer
or declare one for its namespace. Coverage roots only control this extra check.
They do not limit where layer names match.

## Violations

In enforce mode, a forbidden dependency stops compilation with a message like this.

```text
"App\Store\Product\Application\Publish" cannot depend on "App\Shared\Core\Infrastructure\Worker\Job": layer "Application" cannot use layer "Infrastructure".
```

Archon also reports cycles and uncovered services when enabled, and stale baseline entries.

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
| `debug:architecture` | Shows the mode, the layers, their real dependencies, and the violations. |
| `debug:architecture Application` | Shows the service dependencies of one layer, in the two directions. |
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
use OpenSolid\ArchonBundle\Analysis\Rule\LayerRule;

$analyzer = new ArchitectureAnalyzer([new LayerRule(), new MyRule()]);

$container->addCompilerPass(
    new ArchitecturePass($architecture, Mode::Enforce, analyzer: $analyzer),
    PassConfig::TYPE_BEFORE_REMOVING,
);
```

The first rule that does not permit a dependency gives the reason.

## Performance

See [performance](performance.md) for what affects compilation time and memory use.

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

# ArchonBundle

ArchonBundle is a Symfony bundle that checks architectural boundaries during container compilation. If a service breaks a rule, the container does not compile.

The bundle is a development tool. Use it in the `dev` and `test` environments only.

## Install

```sh
composer require --dev open-solid/archon-bundle
```

## Declare the architecture

Create `config/archon.php` in the application. The file returns a closure that declares the layers.

```php
use OpenSolid\ArchonBundle\Config\Architecture;

return static function (Architecture $architecture): void {
    $architecture
        ->layer('Domain')
        ->layer('Application')->canUse('Domain')
        ->layer('Infrastructure')->canUse('Application', 'Domain')
        ->layer('Presentation')->canUse('Application')
    ;
};
```

Archon matches each layer name to a namespace segment. For example,
`App\Store\Application\PlaceOrder` can use `App\Shared\Core\Domain\Money`.
Injecting an `Infrastructure` service into that application service fails compilation.

## Learn more

Refer to the [guide](docs/guide.md) for the bundle registration, the rules, the configuration, the baseline, and the debug command.

Refer to the [performance](docs/performance.md) page for details on compilation time and memory use.

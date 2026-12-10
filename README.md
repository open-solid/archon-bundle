# ArchonBundle

ArchonBundle is a Symfony bundle that checks architectural boundaries during container compilation. If a service breaks a rule, the container does not compile.

The bundle is a development tool. Use it in the `dev` and `test` environments only.

## Install

```sh
composer require --dev open-solid/archon-bundle
```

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

## Learn more

Refer to the [guide](docs/guide.md) for the bundle registration, the rules, the configuration, the baseline, and the debug command.

Refer to the [performance](docs/performance.md) page for the time and the memory that the check adds to the container compilation.

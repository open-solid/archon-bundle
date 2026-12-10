# TODO

Features to add later. Most of them come from a comparison with Deptrac.

## High value, small work

- **Internal attribute.** An `#[Internal]` attribute on a class overrides the exports of its module. An `#[Export]` attribute does the opposite. Both let a class declare its own visibility, without an `Api` namespace.
- **Transitive imports.** `->imports('Billing', transitive: true)` imports Billing and all the modules that Billing imports.

## High value, medium work

- **Mermaid diagram.** `debug:architecture --format=mermaid` writes the real module graph. `ArchitectureReport` already has the necessary data.
- **Uncovered services.** An option reports the application services that are in no module. Without this, a new directory outside all modules gets no checks.
- **Service locator checks.** The compiler pass follows a dependency through a service locator to its targets. This is the largest blind spot of the current pass.

## Lower value

- **More selection methods.** Select the services of a module by attribute or by service tag, not only by namespace.
- **Layers in a module.** A rule such as "Domain cannot depend on Infrastructure" in each module.

## Not planned

- **Source parsing.** Detection of `new`, static calls, and `use` statements needs a PHP parser. Use Deptrac or PHPStan for this.
- **CI report formats.** JUnit, Code Climate, and GitHub annotations need file and line numbers. The container does not have them.

# TODO

Features to add later. Most of them come from a comparison with Deptrac.

## High value, medium work

- **Mermaid diagram.** `debug:architecture --format=mermaid` writes the real layer graph. `ArchitectureReport` already has the necessary data.
- **Service locator checks.** The compiler pass follows a dependency through a service locator to its targets. This is the largest blind spot of the current pass.

## Lower value

- **More selection methods.** Select the services of a layer by attribute or by service tag, not only by namespace.

## Not planned

- **Source parsing.** Detection of `new`, static calls, and `use` statements needs a PHP parser. Use Deptrac or PHPStan for this.
- **CI report formats.** JUnit, Code Climate, and GitHub annotations need file and line numbers. The container does not have them.

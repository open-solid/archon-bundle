# Performance

ArchonBundle does its check during the container compilation. This page tells you what affects compilation time and memory use.

## When the check runs

The check runs one time for each container compilation. It does not run when Symfony uses a cached container.

- In the `dev` environment, Symfony compiles the container again after you change a service, a configuration file, or `config/archon.php`.
- In the `test` environment, Symfony usually compiles the container one time for a test run.
- A request or a command that uses a cached container has no cost from the bundle.

The bundle is for the `dev` and `test` environments only, thus it adds nothing to the production container.

## What affects compilation

- Archon resolves each service class and caches the layer for its namespace. Explicit roots and layer names are indexed separately.
- The collector reads references only for services in declared layers. Broad layer names can include vendor services.
- Archon records each distinct pair of source and target classes across layers once. The cycle check traverses the resulting layer graph.
- Each dependency rule runs at most once per pair. Avoid I/O in custom rules.

## The report in the container

The compiler pass packs dependencies and violations into two strings. Each class
name occurs once in the dependency string. The report unpacks these strings
when Symfony creates the report service for `debug:architecture`.

## Measuring a project

Compare clean container builds with the bundle enabled and disabled using
the same PHP settings, environment and set of service definitions. Measure
several builds to account for filesystem caching. A command that reuses a
compiled container will skip the check.

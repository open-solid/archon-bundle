# Performance

ArchonBundle does its check during the container compilation. This page tells you how much time and memory the check adds, and what changes these numbers.

## When the check runs

The check runs one time for each container compilation. It does not run when Symfony uses a cached container.

- In the `dev` environment, Symfony compiles the container again after you change a service, a configuration file, or `config/archon.php`.
- In the `test` environment, Symfony usually compiles the container one time for a test run.
- A request or a command that uses a cached container has no cost from the bundle.

The bundle is for the `dev` and `test` environments only, thus it adds nothing to the production container.

## Numbers

The numbers are for the compiler pass alone. Each row is one run on a synthetic container.

| Services | Services in modules | Modules | Dependencies between modules | Time | Peak memory |
| --- | --- | --- | --- | --- | --- |
| 2,100 | 600 | 20 | 780 | 14 ms | 1.8 MB |
| 16,000 | 12,000 | 150 | 16,000 | 73 ms | 10.2 MB |
| 48,000 | 40,000 | 400 | 53,000 | 296 ms | 31.5 MB |

For comparison, one run of the `AnalyzeServiceReferencesPass` of Symfony on the container with 16,000 services takes 167 ms and 28 MB. Symfony runs that pass more than one time in each compilation.

### How the numbers were measured

- PHP 8.5 on one developer laptop, without OPcache and without Xdebug.
- Symfony DependencyInjection 8.2.
- Each module service has 5 or 6 references: to its module, to a vendor service, and to another module.
- The architecture has the circular dependencies check and the uncovered services check.
- The first run in a process also loads the source files of the bundle. A second run in the same process for 16,000 services takes about 55 ms.

Your numbers can be different. Xdebug makes all of them larger.

## The report in the container

The bundle keeps the dependencies between modules in the container, for the `debug:architecture` command. They are in one packed string, in which each class name occurs one time.

| Dependencies between modules | Size of the packed string |
| --- | --- |
| 16,000 | 0.8 MB |
| 53,000 | 2.9 MB |

The bundle unpacks the string only when the `debug:architecture` command runs. For 16,000 dependencies, this takes about 10 ms.

In `report` mode, a second packed string has the violations. In `enforce` mode, a compiled container has no violations, thus this string is empty.

## What changes the cost

| Item | Effect |
| --- | --- |
| Services in modules | The largest effect. The bundle reads each reference of these services. |
| Services outside all modules | Almost no effect. The bundle reads only their class. |
| Dependencies between modules | Each one adds a rule check and one entry in the report. |
| Modules | Almost no effect. The search for the module of a class does not depend on the number of modules. |
| Transitive imports | Almost no effect. The bundle visits each module one time for each module that has dependencies. |
| Baseline entries | Almost no effect. Each entry is one array key. |
| Violations in `report` mode | Each one adds a message to the report and to the compiler log. |
| Cycles between modules | Each cycle adds a message. An architecture with hundreds of cycles adds some milliseconds. |

## Design

These decisions keep the cost low:

- **No Symfony reference graph.** The bundle reads the service definitions directly. It does not make an object for each service and each reference of the container.
- **Module services only.** The bundle does not read the references of a service that is in no module.
- **Namespace lookup.** The bundle finds the module of a class with one array lookup for each level of the namespace. It keeps the answer for each namespace.
- **One visit for each module.** The resolution of transitive imports and the search for cycles visit each module one time. They have no recursion, thus a long chain of modules cannot exceed the call stack.
- **Packed report.** The container gets two strings, not one array for each dependency. Thus the container dump stays fast and the container file stays small.

## Custom collectors and rules

A custom `DependencyCollectorInterface` or `DependencyRuleInterface` runs in the same loop, thus it changes these numbers.

- A rule runs one time for each dependency between two modules. Keep it free of input and output operations.
- A collector gets the `ArchitectureDefinition`. Use `moduleOf()` to ignore a service that is in no module before you read its references.

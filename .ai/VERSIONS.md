# Core version constraints

Read when a CQRS class or a core behaviour an endpoint relies on is missing
or different on one of the supported cores. The conventions of the module
are in [`CONTEXT.md`](./CONTEXT.md); the reference branch to read is defined
in `CONTEXT.md` → "Working with the core"; the test side (skips, version-
dependent expectations) is in [`TESTING.md`](./TESTING.md) → "Version-dependent
endpoints".

The supported cores (`CONTEXT.md` → "Core versions") are the CI matrix
of `.github/workflows/integration.yml`. Some endpoints rely on
CQRS classes or core behaviour that only exist (or only work) from a
given PrestaShop version. Declare that constraint on the operation with
the `minVersion` / `maxVersion` extra properties:

```php
new CQRSPartialUpdate(
    uriTemplate: '/products/{productId}/stock',
    // ...
    extraProperties: [
        'minVersion' => '9.2.0',
    ],
),
```

On a core outside the declared range the operation is filtered out of
the API entirely: requests return 404 and the operation disappears from
the OpenAPI documentation. The filtering is handled by the module's
`CoreVersionCompatibilityMetadataCollectionFactoryDecorator` on
PrestaShop < 9.2 and by its core twin on >= 9.2; both compare against
`PrestaShop\PrestaShop\Core\Version::VERSION` with inclusive
`version_compare` semantics, and both expose every operation when the
experimental endpoints feature flag is on.

Independently of `minVersion`, the core drops, operation by operation,
every operation whose `CQRSQuery` / `CQRSCommand` class or
`gridDataFactory` service does not exist
(`CQRSNotFoundMetadataCollectionFactoryDecorator`,
`ApiResourceScopesExtractor`): the other operations of the class stay,
the route answers 404 and the scope disappears. That filtering is off
when the experimental endpoints are enabled (the missing class then
fails at runtime), and PHPStan on the older legs needs the scoped
`class.notFound` ignore either way. Only these three references are
filtered: a constant of a class missing on an older core (an attribute
argument, an `enum` list) breaks the parsing of the API resources there,
so the values are written as literals (`Discount::$productConditions`).
`minVersion` adds what the automatic filtering cannot: a class that
exists but misbehaves, a gate the tests and the documentation know
(`isVersionAtLeast`, the version in the description).

Use it when the backing CQRS command/query does not exist on older
supported cores, or exists but misbehaves there (e.g. the stock update
endpoints require 9.2.0 because older cores cannot create stock
movements for API clients). Real examples:
`src/ApiPlatform/Resources/Product/ProductStock.php`,
`src/ApiPlatform/Resources/TaxRule/TaxRuleList.php`. The filtering
itself is covered end-to-end by
`tests/Integration/ApiPlatform/VersionedEndpointsTest.php`.

A version-constrained endpoint needs matching test handling (see
`TESTING.md` → "Version-dependent endpoints"). Three limits:

- `minVersion` documents a real dependency (a CQRS class, a setter, a
  cast that only exists from that version). It never hides a 500 on an
  older core: a bug there is fixed in the core, on the lowest branch. A
  guard or a check that a later core adds is no dependency either: the
  endpoint stays available, its description states the difference per
  version and the test asserts the contract of each version
  (`Country`: unknown zone, default country, 3-letter ISO code on
  creation, which differ before 9.2.2). The one exception is a page behind
  a feature flag, see the next section.
- An endpoint already shipped in a tagged release that gets gated behind
  a newer version disappears from the older cores. Weigh the loss, keep
  the operations that work everywhere (e.g. `POST /customers/{customerId}/carts`
  kept for every core while `GET` needs 9.2.2), and list it as a BC break.
- A prerequisite that lands in `develop` gates the endpoint on the next
  minor (`CONTEXT.md` → "Working with the core"): when a solution works
  on every supported core, prefer it (a configuration-level fix, a
  literal `Choice` list rather than an enum only the newer core has).

The named operation arguments (`minVersion`, `maxVersion`,
`defaultValues`, `CQRSQuery` on a `CQRSDelete`…) are copied by the core
into `extraProperties`, but a core that does not know an argument
rejects it: pass the ones younger than 9.0.3 through `extraProperties:
[...]` so the resource still loads there (`experimentalOperation` is a
named argument since 9.0.0 and needs no such care). An unknown argument
or operation class is not an endpoint failure: the core instantiates
every resource while building its container (scopes extraction), so the
back office and the whole API answer 500 on that core. From 9.2.2 the
core ignores such a resource instead, with a warning in the logs (an
unknown class outside `PrestaShopBundle\` and `PrestaShop\PrestaShop\`, a typo in a class of the
module, still fails: PHPStan reports both kinds on its legs).

The operation classes younger than the oldest supported core are used
through a class of the module, `src/ApiPlatform/Metadata/`
(`CQRSCreateCollection`, `CQRSUpdateCollection`,
`CQRSPartialUpdateCollection`, `CQRSDeleteCollection` of 9.2.2), which
the resources import instead of the one of `PrestaShopBundle`. On a core
that has the operation it is an alias of it (`class_alias`), so the core
handles its own class; on an older core it is a stand-in: it moves the
arguments its parent operation does not know to `extraProperties` and
requires the version of the class, so the version filter removes the
operation (unless the experimental endpoints are enabled, like any
operation of a newer core) and the rest of the resource stays (`ProductFeatureValueList`:
its `GET` on every core, its `PUT` and `DELETE` from 9.2.2). A new
operation class of the core used by the module gets its class in the
same PR; they go, and the resources import the core ones, when the
oldest supported core ships the class.

These classes are loaded by the PSR-4 autoloader of the module like any
other, never through a `files` entry of `composer.json`: the core
installs the module with composer, so its own autoloader would require
that file on every request, back office and front office included, and
any version of the module without it in the folder (an older release, a
rollback) is a fatal error. Nothing of the module is loaded
unconditionally by the core.

## Endpoints of a page behind a feature flag

A CQRS contract is stable when the page that uses it is. An operation
whose command, query or grid serves a page behind a core feature flag
(`install-dev/data/xml/feature_flag.xml`) follows the state of the flag:

| Flag | Operation |
|------|-----------|
| beta | `experimentalOperation: true` (plus `minVersion` when a class requires it) |
| stable | no longer experimental because of the flag, `minVersion` = the version that made the flag stable, or later; none when the oldest supported core already has it stable (`carrier`) |
| none (page fully migrated, flag removed) | no constraint from the flag |

A stable flag only settles the core side. An operation whose API contract
is still incomplete stays experimental, with the `minVersion` of the table
(`CONTEXT.md` → "Do"): `POST /tax-rules` does not read the created rule
back. The rule below does not report it, the reason goes in a comment on
the operation.

The older cores ship the same classes behind a beta flag, hence the
`minVersion` even when the endpoint works there. The exception is a
contract that was already final before the flag became stable: compare the
command or query, its handler and its result between the core tags, then
list the class (or grid) under `unchangedSince` in the registry with the
version of its last change. It is decided per class, never by lowering
`stability`, which would let through the classes of the page that did
change (`DeleteCountryCommand` is unchanged since 9.0.3, the create, get
and edit ones changed in 9.2.0).

`tests/PHPStan/FeatureFlagRegistry.php` maps each flag to its stability,
its CQRS classes and its grids. The `ApiResourceFeatureFlagRule` PHPStan
rule fails on an operation that does not follow the table, and the
"Feature flags in sync with the core" job fails when a flag is added or
changes stability on the core `develop` branch. The registry is written by
hand: when a flagged page uses a class outside the listed namespaces
(`Product\Query\SearchProductsForFreeGift` for the discounts), add it.

## Features per core version

The features of the core API layer the resources rely on are listed by the
core, which adds a row with each of them: `.ai/Component/AdminAPI/CONTEXT.md`
→ "What changed per core version" in the PrestaShop repository (the
`develop` branch has every row, a version branch the rows up to its own
releases).

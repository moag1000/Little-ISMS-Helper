# Cross-Framework Compliance Mappings

Mappings connect a requirement of one framework with a requirement of another, so that work
done once counts twice: a control implemented for ISO 27001 contributes to NIS2, DORA, TISAX
and others. How the percentage of a requirement is derived from controls, mappings and records
is described in [`docs/user-guide/ERFUELLUNG_AUS_DATEN.md`](../user-guide/ERFUELLUNG_AUS_DATEN.md);
the catalogue and loader architecture in [`docs/COMPLIANCE_CATALOG_ARCHITECTURE.md`](../COMPLIANCE_CATALOG_ARCHITECTURE.md);
the sources of the catalogues in [`docs/CATALOGUE_SOURCES.md`](../CATALOGUE_SOURCES.md).
Counts of frameworks, requirements and mappings are not kept here (they go stale); the
commands below and the Mapping hub in the UI show the current state.

## Data model

| Entity | Role |
|---|---|
| `ComplianceFramework` | A norm or catalogue (global data, not tenant-owned) |
| `ComplianceRequirement` | One requirement of a framework; `dataSourceMapping` names the ISMS records that evidence it |
| `ComplianceMapping` | Pair source requirement -> target requirement |
| `Control` | The organisation's own implementation (tenant-owned), tracked separately from requirements |

Fields of `ComplianceMapping` (see `src/Entity/ComplianceMapping.php`): `sourceRequirement`,
`targetRequirement`, `mappingPercentage` (0 to 150), `mappingType` (`weak` 0-49, `partial` 50-99,
`full` 100, `exceeds` above 100), `relationship`, `bidirectional`, `confidence`
(`low`/`medium`/`high`), `mappingRationale`, `verifiedBy`, verification date. One row per pair;
the reverse direction is read through the `bidirectional` flag, not stored twice.

## Getting mappings in

```bash
php bin/console list app | grep app:load  # catalogue loaders, one per framework
php bin/console list app:mapping       # library import and checks
```

| Way | Command or place |
|---|---|
| Library YAML (reviewed, with provenance) | `php bin/console app:mapping:library:import [file]` (default: all `fixtures/library/mappings/*.yaml`). Format: [`fixtures/library/README.md`](../../fixtures/library/README.md) |
| Seeds of the ISO 27001 hub | `app:seed-*-iso27001-mappings`, also in the UI (Compliance > Mappings > Seeds) |
| Derived from `dataSourceMapping` | `php bin/console app:create-cross-framework-mappings [--clear]` |
| Consultant CSV | `php bin/console app:import-cross-framework-mappings <file> --source=<code> --target=<code> [--verified-by=...] [--dry-run]`, or the import page in the Mapping hub |
| Quality checks | `app:mapping:check-reciprocity`, `app:analyze-mapping-quality`, `app:audit-catalog-mappings`, `app:mapping:library:smoke-test` |

Rules for a new mapping file: use only keys the importer reads (`MappingLibraryLoader`,
`MappingValidatorService`; a `targets:` list is supported), refer to requirement ids the loaders
really create, and import it once to see the result. Pairs with unknown ids are skipped and
reported, so read the import output.

## CrossFrameworkLookupService

`src/Service/CrossFrameworkLookupService.php` provides programmatic forward, reverse, and
transitive requirement lookup without duplicating DB rows.

### Strategy: Symmetric Query

One row per pair in the DB. The service queries both directions in PHP:

- **Outbound** (`cm.sourceRequirement = :req`) — always returned.
- **Inbound** (`cm.targetRequirement = :req`) — only returned when `bidirectional = true`.

This avoids a second materialised "reverse" row and keeps the data model simple.
The repository method `ComplianceMappingRepository::findByEitherSourceOrTarget()` executes
two sub-queries and deduplicates by mapping ID.

### Bidirectional Flag Semantics

A mapping row with `bidirectional = true` means the relationship is symmetric:
if TISAX ISA 1.1.1 ≡ ISO A.5.1, then ISO A.5.1 ≡ TISAX ISA 1.1.1.
ENX-sourced `equivalent`-relationship mappings should have `bidirectional = true`.
Partial/weak mappings are typically directional only.

### In-Memory Cache

`CrossFrameworkLookupService` holds a `private array $cache` keyed by
`"<requirementId>:<frameworkCode|*>"`. Cache lifetime = single HTTP request.
No external cache component needed — avoids invalidation complexity.

### Provenance Tags

`computeProvenanceTags()` returns string tags describing how each relationship
was inferred:

| Tag | Meaning |
|-----|---------|
| `direct_forward` | Mapping row where this req is the source |
| `direct_reverse` | Mapping row where this req is the target (bidirectional) |
| `transitive_via_ISO27001-2022` | Reachable via ISO 27001 as intermediate |

### Transitive Walk (DFS)

`findTransitiveEquivalents($req, maxDepth: 2)` uses depth-first search with a
`$visited` set (requirement IDs as keys) to prevent infinite loops in cyclic graphs.
Default max depth = 2 (grandchild equivalents). Increase cautiously — depth 3+ on
dense mapping graphs can be expensive.

### API

```php
// Direct equivalents, grouped for UI rendering
$grouped = $service->findEquivalentsGroupedByFramework($requirement);
// Returns: array<frameworkCode, list<{requirement, mapping, direction, via, depth}>>

// Forward only
$forward = $service->findMappingsForward($req, 'ISO27001-2022');

// Reverse only (respects bidirectional flag)
$reverse = $service->findMappingsReverse($req, 'VDA-ISA-6');

// All direct equivalents, deduped (strongest wins)
$all = $service->findEquivalents($req);

// Transitive up to depth N
$transitive = $service->findTransitiveEquivalents($req, maxDepth: 2);

// Provenance tags for coverage rollup
$tags = $service->computeProvenanceTags($req);
```

### Controller Integration

`ComplianceRequirementController::show()` passes `cross_framework_equivalents` to
`templates/compliance/requirement/show.html.twig`, which renders the
"Äquivalente in anderen Frameworks" / "Equivalents in Other Frameworks" card
when any equivalents exist.

### Tests

`tests/Service/CrossFrameworkLookupServiceTest.php` covers:
forward lookup, framework-code filter, reverse excludes non-bidirectional,
reverse includes bidirectional, deduplication, in-memory cache, transitive depth-2,
and cycle guard.

# Entity to Table Mapping

The old hand-kept mapping table (2025-11, early entities only) was dropped: it went stale with the
first new entity. The mapping lives in the entity attributes and the migrations; ask the tools.

## Which table belongs to an entity

- Default: Doctrine's naming strategy (`Asset` -> `asset`, `BusinessProcess` -> `business_process`).
- Explicit names where a word is reserved or the plural reads better: `#[ORM\Table(name: 'users')]`
  on `User`, `roles` on `Role`. Reserved words are checked by `check_entity_reserved_words.py`
  (Gate 48) and `check_migration_reserved_words.sh` (Gate 3).
- Join tables are named in `#[ORM\JoinTable(name: '...')]` on the owning side of a ManyToMany.

```bash
php bin/console doctrine:mapping:info                         # all mapped entities
grep -rn "ORM\\\\Table\|ORM\\\\JoinTable" src/Entity/<Entity>.php  # explicit names
grep -ln "targetEntity: Tenant" src/Entity/*.php               # tenant-owned entities
```

## Is the schema complete

| Question | Command or job |
|---|---|
| Does the database match the entities? | `php bin/console doctrine:schema:validate` |
| What differs, without changing anything? | `php bin/console app:schema:reconcile --dry-run` |
| Does the migration chain create everything on a fresh database? | CI job `fresh-install-migrations` (`.github/workflows/ci.yml`) |
| Does an upgrade of the last release with data still work? | CI job `upgrade-migrations` |
| Is every entity part of the backup? | `python3 scripts/quality/check_backup_entity_coverage.py` (Gate 43) |
| Is the tenant relation on every tenant-owned entity? | PHPStan rule `TenantlessRowRule` (Gate 72), see "Security Checklist" in [`CLAUDE.md`](../../CLAUDE.md) |

Writing a migration: [`migrations/README.md`](../../migrations/README.md). Operators repair drift with
`/quick-fix` ([`docs/user-guide/QUICK_FIX.md`](../user-guide/QUICK_FIX.md)).

## Workflow entities

`Workflow` and `WorkflowStep` are deprecated database mirrors of the YAML definitions in
`config/workflows/regulatory/`; only `Workflow\Mirror\RegulatoryWorkflowMirror` writes them
(see "Workflow System" in `CLAUDE.md`). `WorkflowInstance` holds running approvals.

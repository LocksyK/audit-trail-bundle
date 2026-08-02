# AuditTrailBundle

Append-only audit trails over Doctrine flushes, split along a simple
seam: the bundle owns the **mechanics** - changeset capture across
onFlush/postFlush, value normalization (enums, dates, entity refs),
sensitive-field skipping, and the guarded second flush that keeps the
writer from recording itself - while your application owns the
**semantics**: which entities are audited, what an entry looks like,
who the actor was, and what verbs mean.

```php
final class Thing implements AuditableInterface { /* … */ }

// Your entry persistence (actor, associations, verb naming):
final class MyEntryWriter implements AuditEntryWriterInterface { /* … */ }
// Your subject descriptions ({id, label}), one service for all types:
final class MyDescriber implements AuditSubjectDescriberInterface { /* … */ }
```

```yaml
# config/packages/audit_trail.yaml
audit_trail:
    writer: App\History\MyEntryWriter
    describer: App\History\MyDescriber
    skip_fields: [secretHash, tokenHash, lastUsedAt]
```

Workflow-style entities can implement `AuditActionProviderInterface` to
replace the generic "updated" with a domain action ("approved", with a
note) - such updates are recorded even when every changed field was
skip-listed, so pure transitions still land on the record.

Entry immutability is yours to enforce where the entries live (e.g. a
Postgres trigger rejecting UPDATE/DELETE).

## License

GPL-2.0-only.

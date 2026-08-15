<?php

declare(strict_types=1);

/*
 * This file is part of the AuditTrailBundle package.
 *
 * (c) Kris Shannon <kris@shannon.id.au>
 *
 * This program is free software; you can redistribute it and/or modify it
 * under the terms of the GNU General Public License version 2 as published
 * by the Free Software Foundation.
 */

namespace LocksyK\AuditTrailBundle;

use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\PersistentCollection;
use Doctrine\ORM\UnitOfWork;

/**
 * Writes an audit record for every create/update/delete of an
 * AuditableInterface entity. Runs on Doctrine flush, so mutations from
 * controllers, console commands and domain services are all recorded.
 *
 * The entries ride the SAME flush - and therefore the same database
 * transaction - as the changes they describe: the writer is invoked
 * during onFlush and whatever it persists is folded into the unit of
 * work already flushing. A failed entry write rolls the business
 * change back with it; the trail can never silently miss a committed
 * change. The price is that write() runs before the INSERTs, so
 * subjects must carry application-assigned identifiers (e.g. UUIDs) -
 * a database-generated id is not available yet when a creation is
 * described.
 *
 * Payload shapes: a creation carries plain snapshot values, an update
 * carries [old, new] pairs, and a deletion carries the subject's full
 * reference ({id, type, parts}) - after the row is gone, that
 * reference is all a reader has. Subjects appearing as values inside
 * payloads are normalized through the describer to the same
 * reference shape.
 *
 * Field names listed in $skipFields never land in payloads (credential
 * material, per-use bookkeeping like lastUsedAt); an update whose
 * entire changeset was skipped writes nothing - unless the entity
 * provided an action (AuditActionProviderInterface), which always
 * writes, replacing the generic "updated".
 *
 * Owning-side many-to-many changes are captured too: an update payload
 * carries `field: {added: [...], removed: [...]}` (elements normalized
 * like any other value, so auditable elements go through the
 * describer), a creation payload carries the initial contents as a
 * plain list, and an update entry is written even when ONLY collections
 * changed. Inverse-side mutations are invisible by Doctrine's own
 * rules (only the owning side is persisted), and a deleted owner's
 * collections are not enumerated - the deletion entry already
 * identifies the subject.
 */
final class AuditTrailRecorder
{
    private bool $writing = false;

    /**
     * @param list<string> $skipFields
     */
    public function __construct(
        private readonly AuditEntryWriterInterface $writer,
        private readonly AuditSubjectDescriberInterface $describer,
        private readonly array $skipFields = [],
    ) {
    }

    public function onFlush(OnFlushEventArgs $args): void
    {
        if ($this->writing) {
            return;
        }

        $entityManager = $args->getObjectManager();
        $uow = $entityManager->getUnitOfWork();

        /** @var list<array{entity: AuditableInterface, action: string, payload: array<string, mixed>, note?: ?string}> $records */
        $records = [];

        $collectionChanges = $this->collectCollectionChanges($uow);

        foreach ($uow->getScheduledEntityInsertions() as $entity) {
            if ($entity instanceof AuditableInterface) {
                $payload = $this->normalizeChangeSet($uow->getEntityChangeSet($entity), newValuesOnly: true);
                if ($collectionChanges->contains($entity)) {
                    // A creation snapshot carries plain values, so the
                    // initial contents land as a plain list.
                    foreach ($collectionChanges[$entity] as $field => $diff) {
                        if ([] !== $diff['added']) {
                            $payload[$field] = $diff['added'];
                        }
                    }
                    $collectionChanges->detach($entity);
                }
                $records[] = [
                    'entity' => $entity,
                    'action' => 'created',
                    'payload' => $payload,
                ];
            }
        }

        foreach ($uow->getScheduledEntityUpdates() as $entity) {
            if ($entity instanceof AuditableInterface) {
                $payload = $this->normalizeChangeSet($uow->getEntityChangeSet($entity), newValuesOnly: false);
                if ($collectionChanges->contains($entity)) {
                    $payload += $collectionChanges[$entity];
                    $collectionChanges->detach($entity);
                }
                $context = $entity instanceof AuditActionProviderInterface ? $entity->getAuditAction() : null;
                if ([] !== $payload || null !== $context) {
                    $records[] = [
                        'entity' => $entity,
                        'action' => $context['action'] ?? 'updated',
                        'payload' => $payload,
                        'note' => $context['note'] ?? null,
                    ];
                }
            }
        }

        foreach ($uow->getScheduledEntityDeletions() as $entity) {
            if ($entity instanceof AuditableInterface) {
                // A deleted owner's collections are not enumerated - the
                // deletion entry already identifies the subject.
                $collectionChanges->detach($entity);
                $records[] = [
                    'entity' => $entity,
                    // Deletions are rare in deactivate-not-delete domains,
                    // but when one happens it must be on record - and the
                    // full reference is the record: after the row is gone,
                    // the payload parts are all a reader has.
                    'action' => 'deleted',
                    'payload' => $this->describer->describe($entity),
                ];
            }
        }

        // Owners whose ONLY change this flush was a collection - they are
        // not in any scheduled-entity list, yet the mutation is real.
        foreach ($collectionChanges as $entity) {
            \assert($entity instanceof AuditableInterface);
            $context = $entity instanceof AuditActionProviderInterface ? $entity->getAuditAction() : null;
            $records[] = [
                'entity' => $entity,
                'action' => $context['action'] ?? 'updated',
                'payload' => $collectionChanges[$entity],
                'note' => $context['note'] ?? null,
            ];
        }

        if ([] === $records) {
            return;
        }

        // Write the entries into the flush already in progress, so they
        // commit - or roll back - with the changes they describe. The
        // writer persists new entities without flushing; folding them
        // into the unit of work is the recorder's job: anything newly
        // scheduled by the writers gets its changeset computed (the
        // documented recipe for persisting inside onFlush). The guard
        // keeps the recorder from observing anything a misbehaving
        // writer might trigger.
        $before = $uow->getScheduledEntityInsertions();

        $this->writing = true;
        try {
            foreach ($records as $record) {
                $this->writer->write(
                    $record['entity'],
                    $record['action'],
                    $record['payload'],
                    $record['note'] ?? null,
                    $entityManager,
                );
            }
        } finally {
            $this->writing = false;
        }

        foreach ($uow->getScheduledEntityInsertions() as $oid => $entity) {
            if (!isset($before[$oid])) {
                $uow->computeChangeSet($entityManager->getClassMetadata($entity::class), $entity);
            }
        }
    }

    /**
     * Owning-side many-to-many diffs, keyed by owner. Inverse-side
     * collections never persist (Doctrine ignores them), and other
     * association kinds already surface through the element entities'
     * own field changes.
     *
     * @return \SplObjectStorage<object, array<string, array{added: list<mixed>, removed: list<mixed>}>>
     */
    private function collectCollectionChanges(UnitOfWork $uow): \SplObjectStorage
    {
        /** @var \SplObjectStorage<object, array<string, array{added: list<mixed>, removed: list<mixed>}>> $changes */
        $changes = new \SplObjectStorage();

        foreach ($uow->getScheduledCollectionUpdates() as $collection) {
            $this->recordCollectionDiff($changes, $collection, $collection->getInsertDiff(), $collection->getDeleteDiff());
        }

        foreach ($uow->getScheduledCollectionDeletions() as $collection) {
            // A replaced/cleared collection: everything in the snapshot
            // (the persisted state) goes away.
            $this->recordCollectionDiff($changes, $collection, [], $collection->getSnapshot());
        }

        return $changes;
    }

    /**
     * @param \SplObjectStorage<object, array<string, array{added: list<mixed>, removed: list<mixed>}>> $changes
     * @param PersistentCollection<array-key, object>                                                   $collection
     * @param array<mixed>                                                                              $added
     * @param array<mixed>                                                                              $removed
     */
    private function recordCollectionDiff(\SplObjectStorage $changes, PersistentCollection $collection, array $added, array $removed): void
    {
        $owner = $collection->getOwner();
        $mapping = $collection->getMapping();
        if (!$owner instanceof AuditableInterface || !$mapping->isManyToManyOwningSide()) {
            return;
        }
        if (\in_array($mapping->fieldName, $this->skipFields, true)) {
            return;
        }
        if ([] === $added && [] === $removed) {
            return;
        }
        $fields = $changes->contains($owner) ? $changes[$owner] : [];
        $fields[$mapping->fieldName] = [
            'added' => array_values(array_map($this->normalizeValue(...), $added)),
            'removed' => array_values(array_map($this->normalizeValue(...), $removed)),
        ];
        $changes[$owner] = $fields;
    }

    /**
     * @param array<string, mixed> $changeSet
     *
     * @return array<string, mixed>
     */
    private function normalizeChangeSet(array $changeSet, bool $newValuesOnly): array
    {
        $payload = [];
        foreach ($changeSet as $field => $change) {
            // Collection-valued changes appear as PersistentCollection, not
            // an [old, new] pair; they are recorded from the owning side.
            if (!\is_array($change) || !array_is_list($change) || 2 !== \count($change)) {
                continue;
            }
            if (\in_array($field, $this->skipFields, true)) {
                continue;
            }
            [$old, $new] = $change;
            $payload[$field] = $newValuesOnly
                ? $this->normalizeValue($new)
                : [$this->normalizeValue($old), $this->normalizeValue($new)];
        }

        return $payload;
    }

    private function normalizeValue(mixed $value): mixed
    {
        return match (true) {
            $value instanceof \BackedEnum => $value->value,
            $value instanceof \DateTimeInterface => $value->format(\DateTimeInterface::ATOM),
            $value instanceof AuditableInterface => $this->describer->describe($value),
            $value instanceof \Stringable => (string) $value,
            \is_object($value) => new \ReflectionClass($value)->getShortName().'#'.spl_object_id($value),
            default => $value,
        };
    }
}

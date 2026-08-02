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
use Doctrine\ORM\Event\PostFlushEventArgs;

/**
 * Writes an audit record for every create/update/delete of an
 * AuditableInterface entity. Runs on Doctrine flush, so mutations from
 * controllers, console commands and domain services are all recorded.
 *
 * Records are queued during onFlush (ids of new entities are not known
 * yet) and written in postFlush through the application's writer, with
 * one guarded second flush - the guard keeps the writer's own
 * persistence from re-triggering the recorder.
 *
 * Field names listed in $skipFields never land in payloads (credential
 * material, per-use bookkeeping like lastUsedAt); an update whose
 * entire changeset was skipped writes nothing - unless the entity
 * provided an action (AuditActionProviderInterface), which always
 * writes, replacing the generic "updated".
 */
final class AuditTrailRecorder
{
    /** @var list<array{entity: AuditableInterface, action: string, payload: array<string, mixed>, note?: ?string}> */
    private array $pending = [];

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

        $uow = $args->getObjectManager()->getUnitOfWork();

        foreach ($uow->getScheduledEntityInsertions() as $entity) {
            if ($entity instanceof AuditableInterface) {
                $this->pending[] = [
                    'entity' => $entity,
                    'action' => 'created',
                    'payload' => $this->normalizeChangeSet($uow->getEntityChangeSet($entity), newValuesOnly: true),
                ];
            }
        }

        foreach ($uow->getScheduledEntityUpdates() as $entity) {
            if ($entity instanceof AuditableInterface) {
                $payload = $this->normalizeChangeSet($uow->getEntityChangeSet($entity), newValuesOnly: false);
                $context = $entity instanceof AuditActionProviderInterface ? $entity->getAuditAction() : null;
                if ([] !== $payload || null !== $context) {
                    $this->pending[] = [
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
                $this->pending[] = [
                    'entity' => $entity,
                    // Deletions are rare in deactivate-not-delete domains,
                    // but when one happens it must be on record.
                    'action' => 'deleted',
                    'payload' => ['id' => $this->describer->describe($entity)['id']],
                ];
            }
        }
    }

    public function postFlush(PostFlushEventArgs $args): void
    {
        if ($this->writing || [] === $this->pending) {
            return;
        }

        $entityManager = $args->getObjectManager();

        $this->writing = true;
        try {
            foreach ($this->pending as $record) {
                $this->writer->write(
                    $record['entity'],
                    $record['action'],
                    $record['payload'],
                    $record['note'] ?? null,
                    $entityManager,
                );
            }

            $this->pending = [];
            $entityManager->flush();
        } finally {
            $this->writing = false;
        }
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

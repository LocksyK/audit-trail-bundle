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

use Doctrine\ORM\EntityManagerInterface;

/**
 * Application-supplied persistence of one audit record: build your
 * entry entity (actor, associations) and persist it into
 * the given manager. Do not flush - write() runs during the flush
 * already in progress, and the recorder folds whatever you persist
 * into it, so the entry commits (or rolls back) atomically with the
 * change it describes.
 *
 * Two consequences of running before the INSERTs execute:
 * - a created subject has no database-generated id yet; record ids
 *   only for subjects with application-assigned identifiers (UUIDs),
 *   or reference the subject by association and let Doctrine resolve
 *   the key;
 * - write() must only PERSIST NEW entities - mutating already-managed
 *   ones here is not picked up (their changesets are already
 *   computed).
 */
interface AuditEntryWriterInterface
{
    /**
     * @param 'created'|'updated'|'deleted'|string $action  provider-supplied
     *                                                      actions pass through verbatim
     * @param array<string, mixed>                 $payload normalized changeset: plain snapshot values for created,
     *                                                      [old, new] pairs for updates, the subject reference
     *                                                      ({id, type, parts}) for deleted
     */
    public function write(
        AuditableInterface $subject,
        string $action,
        array $payload,
        ?string $note,
        EntityManagerInterface $entityManager,
    ): void;
}

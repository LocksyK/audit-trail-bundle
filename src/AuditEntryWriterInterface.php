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
 * entry entity (actor, associations, verb naming) and persist it into
 * the given manager. Do not flush - the recorder flushes once, after
 * all pending records, inside a re-entrancy guard.
 */
interface AuditEntryWriterInterface
{
    /**
     * @param 'created'|'updated'|'deleted'|string $action  provider-supplied
     *                                                      actions pass through verbatim
     * @param array<string, mixed>                 $payload normalized changeset:
     *                                                      plain values for created/deleted, [old, new] pairs for updates
     */
    public function write(
        AuditableInterface $subject,
        string $action,
        array $payload,
        ?string $note,
        EntityManagerInterface $entityManager,
    ): void;
}

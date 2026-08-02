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

/**
 * Optionally implemented by auditable entities whose updates sometimes
 * mean more than "updated" - a workflow transition, say. When
 * getAuditAction() returns a value, it replaces the generic update
 * action for that flush (and the entry is written even with an empty
 * changeset, so pure transitions still land on the record).
 */
interface AuditActionProviderInterface
{
    /**
     * @return array{action: string, note: string|null}|null
     */
    public function getAuditAction(): ?array;
}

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
 * An auditable entity that can identify itself as data: an id plus the
 * leaf values a reader needs to know which subject this was. The parts
 * are snapshotted into entries and rendered by the consuming UI - the
 * record stores data, never constructed display strings.
 */
interface AuditSubjectInterface extends AuditableInterface
{
    /**
     * Application-assigned identifier (entries are written during the
     * flush, before INSERTs execute, so a database-generated id is not
     * available yet).
     */
    public function getAuditSubjectId(): string;

    /**
     * Leaf values identifying the subject (e.g. {"system": "Billing",
     * "name": "Reporting"}). Values are scalars, lists, or nested
     * parts maps; renderers must tolerate missing keys, so a subject
     * may add parts freely.
     *
     * @return array<string, mixed>
     */
    public function getAuditSubjectParts(): array;
}

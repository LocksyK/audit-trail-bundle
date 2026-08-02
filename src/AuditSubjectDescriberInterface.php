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
 * Application-supplied description of an auditable subject - used when
 * a subject appears as a *value* inside another entity's payload, and
 * for deletion payloads. One service for all entity types; no
 * per-entity method churn.
 */
interface AuditSubjectDescriberInterface
{
    /**
     * @return array{id: string, label: string}
     */
    public function describe(AuditableInterface $subject): array;
}

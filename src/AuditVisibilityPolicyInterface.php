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
 * Application-supplied policy deciding which audit subjects the CURRENT
 * request may read. The bundle stays security-agnostic: the
 * implementation resolves the current user itself (inject your
 * framework's Security service) and maps roles to visible subject-type
 * strings - the same strings the application stores on its entry
 * entity's subject-type column.
 *
 * Wired via `audit_trail.visibility.policy`; consumed by the optional
 * API Platform query extension, and autowirable into custom read
 * endpoints (reports, exports) so every read path applies one rule.
 */
interface AuditVisibilityPolicyInterface
{
    /**
     * Subject types the current request may read.
     *
     * @return list<string>|null null = unrestricted (see everything);
     *                           an empty list hides everything
     */
    public function visibleSubjectTypes(): ?array;
}

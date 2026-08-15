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
 * The do-nothing policy: every subject type is visible to everyone.
 * Matches the bundle's behaviour before visibility existed; useful as
 * an explicit default and in tests.
 */
final class UnrestrictedAuditVisibilityPolicy implements AuditVisibilityPolicyInterface
{
    public function visibleSubjectTypes(): ?array
    {
        return null;
    }
}

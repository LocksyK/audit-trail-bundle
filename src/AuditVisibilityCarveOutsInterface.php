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
 * Optional companion to AuditVisibilityPolicyInterface: in addition to
 * whole subject TYPES, the policy may carve out individual subjects the
 * current request can read even though their type is otherwise hidden -
 * the canonical case being a user's OWN credentials, whose type is
 * otherwise admin-only.
 *
 * The policy resolves the current user itself and may query for the
 * ids it owns; this runs per read request, so keep the lookup cheap
 * (a user's credential set is small and indexed).
 *
 * Ignored when visibleSubjectTypes() returns null (unrestricted).
 * With an empty visible-type list, the carve-outs alone are readable.
 */
interface AuditVisibilityCarveOutsInterface
{
    /**
     * Individual subjects readable in addition to the visible types.
     * A type mapped to an empty list is treated as no carve-out for
     * that type.
     *
     * @return array<string, list<string>> subject-type string => ids of
     *                                     that type the current request may read
     */
    public function carvedOutSubjects(): array;
}

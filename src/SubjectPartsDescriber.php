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
 * The default describer: subjects implement AuditSubjectInterface and
 * the reference is mechanical - id, derived type, snapshotted parts.
 * Configure `audit_trail.describer` only when references need
 * something this cannot say.
 *
 * `{id, type, parts}` is this class's shape, not the interface's -
 * the interface asks only for a payload fragment. It is stated here
 * because it is half of a matched pair: the frontend package's
 * default reader recognizes exactly this, so replacing one means
 * replacing the other. `id` is unused by the bundle and by the
 * renderer, and kept because an application linking from an embedded
 * reference to its subject needs one, and a deletion payload is all
 * that is left of a subject once its row is gone.
 */
final class SubjectPartsDescriber implements AuditSubjectDescriberInterface
{
    /**
     * @return array{id: string, type: string, parts: array<string, mixed>}
     */
    public function describe(AuditableInterface $subject): array
    {
        if (!$subject instanceof AuditSubjectInterface) {
            throw new \LogicException(\sprintf('%s is auditable but does not implement %s; the default describer needs an id and parts. Implement the interface, or configure a custom audit_trail.describer.', $subject::class, AuditSubjectInterface::class));
        }

        return [
            'id' => $subject->getAuditSubjectId(),
            'type' => new \ReflectionClass($subject)->getShortName(),
            'parts' => $subject->getAuditSubjectParts(),
        ];
    }
}

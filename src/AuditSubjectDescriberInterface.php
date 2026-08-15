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
 * Description of an auditable subject as data - used when a subject
 * appears as a *value* inside another entity's payload, and for
 * deletion payloads. One service for all entity types; the shipped
 * default (SubjectPartsDescriber) covers subjects implementing
 * AuditSubjectInterface, so most applications configure nothing.
 *
 * The reference carries no display string, whatever its shape: the
 * point of describing a subject as data is that the wording happens
 * at read time and stays current.
 *
 * **The shape is yours.** Nothing in this bundle reads a key back out
 * - a description is embedded in a payload and carried, nothing more
 * - so the return type says only what the recorder requires of it. It
 * has to be an `array<string, mixed>` because a deletion payload *is*
 * the description, and that is what a payload is.
 *
 * The shipped SubjectPartsDescriber returns `{id, type, parts}`, and
 * the frontend package's default reader recognizes exactly that. The
 * two are a matched pair you can take or replace: a describer that
 * returns something else needs a `readSubjectRef` on the view side
 * that knows how to read it.
 */
interface AuditSubjectDescriberInterface
{
    /**
     * @return array<string, mixed>
     */
    public function describe(AuditableInterface $subject): array;
}

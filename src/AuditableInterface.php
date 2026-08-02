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
 * Marker: entities implementing this have every create/update/delete
 * recorded by the AuditTrailRecorder. How a subject is described (id,
 * label) and how entries are written stay with the application - see
 * AuditSubjectDescriberInterface and AuditEntryWriterInterface.
 */
interface AuditableInterface
{
}

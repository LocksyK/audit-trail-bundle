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
 * What kind of thing acted. Three kinds, because two would lie:
 * insisting every bot has an email address papers over a real
 * difference, and without System the application's own automation
 * records a null actor - making absence-of-attribution ambiguous
 * instead of a finding.
 */
enum ActorType: string
{
    /** A person; the identifier is their email. */
    case Human = 'human';

    /**
     * A machine principal - a service-account API key, a bot; the
     * identifier is the account or key name.
     */
    case Service = 'service';

    /**
     * The application's own automation - schedulers, recurrence
     * engines; the identifier is the job or command name.
     */
    case System = 'system';
}

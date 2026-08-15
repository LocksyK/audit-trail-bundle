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
 * Implemented by principals (or context-supplied actor objects) that
 * can name their own attribution - a service-account key names itself
 * a service, a user names itself a human. Principals that do not
 * implement it are assumed human, identified by their user
 * identifier; machine principals sharing a firewall with humans are
 * exactly the ones that should implement it.
 */
interface AuditActorInterface
{
    public function getAuditActorRef(): ActorRef;
}

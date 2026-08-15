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
 * A typed attribution: what kind of thing acted, and the snapshot
 * identifier an entry stores (meaningful independent of any account
 * table). Pass one to AuditActorContext from actorless contexts, or
 * let AuditActorResolver derive one from the security token.
 */
final readonly class ActorRef
{
    public function __construct(
        public ActorType $type,
        public string $identifier,
    ) {
    }

    public static function human(string $identifier): self
    {
        return new self(ActorType::Human, $identifier);
    }

    public static function service(string $identifier): self
    {
        return new self(ActorType::Service, $identifier);
    }

    public static function system(string $identifier): self
    {
        return new self(ActorType::System, $identifier);
    }
}

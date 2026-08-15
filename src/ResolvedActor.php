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
 * What AuditActorResolver found. A null ref means no attribution was
 * captured - which is a finding to surface, never a design.
 */
final readonly class ResolvedActor
{
    public function __construct(
        /** Typed attribution for the entry's actor columns. */
        public ?ActorRef $ref,
        /**
         * The underlying actor object when there is one (the token
         * user, or whatever the application handed the context) - so
         * writers can narrow it to their own User for an association.
         */
        public mixed $actor,
        /** The human really driving, when the token is a switched one. */
        public ?string $impersonatorIdentifier,
    ) {
    }
}

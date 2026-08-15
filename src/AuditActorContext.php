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
 * An explicitly supplied actor for contexts that have no security
 * token - console commands, message consumers, cron. The bundle stays
 * actor-agnostic: writers own what an actor IS (an entity, an email
 * string, an ActorRef - `ActorRef::system('nightly-import')` is how
 * a scheduler names itself), so this is a hand-off point, not a
 * resolver.
 *
 * Writers consult it first and fall back to their usual source -
 * either directly, or via AuditActorResolver, which encodes exactly
 * that chain (and unwraps impersonation):
 *
 *     $actor = $this->actorContext->get() ?? $this->security->getUser();
 *
 * Without it, everything a command flushes is silently recorded with
 * no actor at all - the wrong default for an audit trail.
 */
final class AuditActorContext
{
    private mixed $actor = null;

    public function set(mixed $actor): void
    {
        $this->actor = $actor;
    }

    public function get(): mixed
    {
        return $this->actor;
    }

    public function clear(): void
    {
        $this->actor = null;
    }

    /**
     * Runs $fn with the actor set, restoring the previous actor
     * afterwards - exception-safe, so a failed import cannot leak its
     * actor into later work on the same process.
     *
     * @template T
     *
     * @param callable(): T $fn
     *
     * @return T
     */
    public function withActor(mixed $actor, callable $fn): mixed
    {
        $previous = $this->actor;
        $this->actor = $actor;
        try {
            return $fn();
        } finally {
            $this->actor = $previous;
        }
    }
}

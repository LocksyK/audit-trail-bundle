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

use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\SwitchUserToken;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * The attribution chain, in one place so writers stop hand-copying
 * it: the explicit AuditActorContext first, else the security token -
 * unwrapping SwitchUserToken into the impersonator, the attribution
 * an access record must not get wrong - else nothing, and a null ref
 * is the caller's signal that no attribution was captured.
 *
 * Registered only when symfony/security-core is installed; the token
 * storage reference degrades to null outside the security bundle, so
 * console kernels resolve from the context alone.
 *
 * An impersonator is always a legitimate human user - by invariant,
 * not observation. An original token holding a non-human principal is
 * a bug worth throwing on, not recording.
 */
final class AuditActorResolver
{
    public function __construct(
        private readonly AuditActorContext $context,
        private readonly ?TokenStorageInterface $tokenStorage = null,
    ) {
    }

    public function resolve(): ResolvedActor
    {
        $contextActor = $this->context->get();
        if (null !== $contextActor) {
            // Explicit contexts (imports, commands, workers) are never
            // switched sessions: no impersonator by construction.
            return new ResolvedActor(
                $this->refFor($contextActor),
                $contextActor instanceof ActorRef ? null : $contextActor,
                null,
            );
        }

        $token = $this->tokenStorage?->getToken();
        $user = $token?->getUser();
        if (null === $token || null === $user) {
            return new ResolvedActor(null, null, null);
        }

        return new ResolvedActor($this->refFor($user), $user, $this->impersonatorIdentifier($token));
    }

    /**
     * AuditActorInterface wins over UserInterface: a principal that
     * names its own attribution (a service-account key) is exactly the
     * one the human default would misname.
     */
    private function refFor(mixed $actor): ?ActorRef
    {
        return match (true) {
            $actor instanceof ActorRef => $actor,
            $actor instanceof AuditActorInterface => $actor->getAuditActorRef(),
            $actor instanceof UserInterface => ActorRef::human($actor->getUserIdentifier()),
            \is_string($actor) => ActorRef::human($actor),
            default => null,
        };
    }

    private function impersonatorIdentifier(TokenInterface $token): ?string
    {
        if (!$token instanceof SwitchUserToken) {
            return null;
        }

        $original = $token->getOriginalToken()->getUser();
        if (null === $original) {
            return null;
        }

        // A UserInterface always yields a ref (the human default at worst).
        $ref = $this->refFor($original);
        \assert($ref instanceof ActorRef);
        if (ActorType::Human !== $ref->type) {
            throw new \LogicException(\sprintf('Impersonation by non-human principal "%s" (%s): an impersonator is always a legitimate human user.', $ref->identifier, $ref->type->value));
        }

        return $ref->identifier;
    }
}

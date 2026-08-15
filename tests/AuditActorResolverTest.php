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

namespace LocksyK\AuditTrailBundle\Tests;

use LocksyK\AuditTrailBundle\ActorRef;
use LocksyK\AuditTrailBundle\ActorType;
use LocksyK\AuditTrailBundle\AuditActorContext;
use LocksyK\AuditTrailBundle\AuditActorInterface;
use LocksyK\AuditTrailBundle\AuditActorResolver;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\SwitchUserToken;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Component\Security\Core\User\UserInterface;

final class AuditActorResolverTest extends TestCase
{
    /**
     * A machine principal that names its own attribution.
     *
     * @param non-empty-string $name
     */
    private static function serviceAccount(string $name): UserInterface&AuditActorInterface
    {
        return new class($name) implements UserInterface, AuditActorInterface {
            /** @param non-empty-string $name */
            public function __construct(private readonly string $name)
            {
            }

            public function getRoles(): array
            {
                return ['ROLE_SERVICE'];
            }

            public function getUserIdentifier(): string
            {
                return $this->name;
            }

            public function getAuditActorRef(): ActorRef
            {
                return ActorRef::service($this->name);
            }
        };
    }

    public function testNoContextAndNoTokenResolvesToNothing(): void
    {
        $resolved = new AuditActorResolver(new AuditActorContext(), new TokenStorage())->resolve();

        self::assertNull($resolved->ref, 'a null ref is the finding: no attribution was captured');
        self::assertNull($resolved->actor);
        self::assertNull($resolved->impersonatorIdentifier);
    }

    public function testExplicitContextWinsOverTheToken(): void
    {
        $context = new AuditActorContext();
        $context->set(ActorRef::system('nightly-import'));
        $storage = new TokenStorage();
        $storage->setToken(new UsernamePasswordToken(new InMemoryUser('ada@example.com', null), 'main'));

        $resolved = new AuditActorResolver($context, $storage)->resolve();

        self::assertSame(ActorType::System, $resolved->ref?->type);
        self::assertSame('nightly-import', $resolved->ref->identifier);
        self::assertNull($resolved->actor, 'an ActorRef is attribution, not an underlying actor object');
        self::assertNull($resolved->impersonatorIdentifier, 'explicit contexts are never switched sessions');
    }

    public function testContextStringIsAHumanIdentifier(): void
    {
        $context = new AuditActorContext();
        $context->set('import@example.com');

        $resolved = new AuditActorResolver($context)->resolve();

        self::assertSame(ActorType::Human, $resolved->ref?->type);
        self::assertSame('import@example.com', $resolved->ref->identifier);
        self::assertSame('import@example.com', $resolved->actor, 'the raw context value stays available to the writer');
    }

    public function testTokenUserDefaultsToHuman(): void
    {
        $storage = new TokenStorage();
        $user = new InMemoryUser('ada@example.com', null);
        $storage->setToken(new UsernamePasswordToken($user, 'main'));

        $resolved = new AuditActorResolver(new AuditActorContext(), $storage)->resolve();

        self::assertSame(ActorType::Human, $resolved->ref?->type);
        self::assertSame('ada@example.com', $resolved->ref->identifier);
        self::assertSame($user, $resolved->actor, 'writers narrow the token user to their own entity for the association');
    }

    public function testPrincipalsNamingThemselvesWinOverTheHumanDefault(): void
    {
        $storage = new TokenStorage();
        $storage->setToken(new UsernamePasswordToken(self::serviceAccount('deploy-bot'), 'api'));

        $resolved = new AuditActorResolver(new AuditActorContext(), $storage)->resolve();

        self::assertSame(ActorType::Service, $resolved->ref?->type);
        self::assertSame('deploy-bot', $resolved->ref->identifier);
    }

    public function testSwitchedTokenYieldsTheImpersonator(): void
    {
        $admin = new InMemoryUser('admin@example.com', null);
        $target = new InMemoryUser('ada@example.com', null);
        $storage = new TokenStorage();
        $storage->setToken(new SwitchUserToken($target, 'main', ['ROLE_USER'], new UsernamePasswordToken($admin, 'main')));

        $resolved = new AuditActorResolver(new AuditActorContext(), $storage)->resolve();

        self::assertSame('ada@example.com', $resolved->ref?->identifier, 'the entry names who it was done as');
        self::assertSame('admin@example.com', $resolved->impersonatorIdentifier, 'and who was really driving');
    }

    public function testANonHumanImpersonatorIsABug(): void
    {
        $target = new InMemoryUser('ada@example.com', null);
        $storage = new TokenStorage();
        $storage->setToken(new SwitchUserToken($target, 'main', ['ROLE_USER'], new UsernamePasswordToken(self::serviceAccount('deploy-bot'), 'api')));

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessageMatches('/non-human/');
        new AuditActorResolver(new AuditActorContext(), $storage)->resolve();
    }
}

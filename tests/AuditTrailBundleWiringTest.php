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

use LocksyK\AuditTrailBundle\ApiPlatform\AuditVisibilityQueryExtension;
use LocksyK\AuditTrailBundle\AuditActorContext;
use LocksyK\AuditTrailBundle\AuditActorResolver;
use LocksyK\AuditTrailBundle\AuditTrailBundle;
use LocksyK\AuditTrailBundle\AuditTrailRecorder;
use LocksyK\AuditTrailBundle\AuditVisibilityPolicyInterface;
use LocksyK\AuditTrailBundle\SubjectPartsDescriber;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

final class AuditTrailBundleWiringTest extends TestCase
{
    /**
     * @param array<string, mixed> $config
     */
    private static function containerFor(array $config): ContainerBuilder
    {
        $bundle = new AuditTrailBundle();
        $extension = $bundle->getContainerExtension();
        self::assertNotNull($extension);

        $builder = new ContainerBuilder();
        $builder->registerExtension($extension);
        $extension->load([$config], $builder);

        return $builder;
    }

    public function testVisibilityIsOffWhenUnconfigured(): void
    {
        $builder = self::containerFor([
            'writer' => 'app.writer',
            'describer' => 'app.describer',
        ]);

        self::assertTrue($builder->hasDefinition(AuditTrailRecorder::class));
        self::assertFalse($builder->hasDefinition(AuditVisibilityQueryExtension::class));
        self::assertFalse($builder->hasAlias(AuditVisibilityPolicyInterface::class));
    }

    public function testRecorderListensToOnFlushOnly(): void
    {
        $builder = self::containerFor([
            'writer' => 'app.writer',
            'describer' => 'app.describer',
        ]);

        $tags = $builder->getDefinition(AuditTrailRecorder::class)->getTag('doctrine.event_listener');
        $events = array_column($tags, 'event');
        self::assertSame(['onFlush'], $events, 'entries ride the flush in progress - no postFlush phase');
    }

    public function testActorContextIsRegistered(): void
    {
        $builder = self::containerFor([
            'writer' => 'app.writer',
            'describer' => 'app.describer',
        ]);

        self::assertTrue($builder->hasDefinition(AuditActorContext::class));
    }

    public function testDescriberDefaultsToTheShippedPartsDescriber(): void
    {
        $builder = self::containerFor([
            'writer' => 'app.writer',
        ]);

        self::assertTrue($builder->hasDefinition(SubjectPartsDescriber::class));
        $describerReference = $builder->getDefinition(AuditTrailRecorder::class)->getArgument(1);
        self::assertInstanceOf(Reference::class, $describerReference);
        self::assertSame(SubjectPartsDescriber::class, (string) $describerReference);
    }

    public function testActorResolverIsRegisteredWhenSecurityCoreIsInstalled(): void
    {
        // security-core is a dev dependency of this suite, so the
        // conditional wiring must have taken the enabled branch.
        $builder = self::containerFor([
            'writer' => 'app.writer',
        ]);

        self::assertTrue($builder->hasDefinition(AuditActorResolver::class));
    }

    public function testConfiguredVisibilityWiresPolicyAliasAndExtension(): void
    {
        $builder = self::containerFor([
            'writer' => 'app.writer',
            'describer' => 'app.describer',
            'visibility' => [
                'entity' => 'App\Entity\AuditEntry',
                'policy' => 'app.audit_visibility_policy',
            ],
        ]);

        self::assertTrue($builder->hasAlias(AuditVisibilityPolicyInterface::class));
        self::assertSame('app.audit_visibility_policy', (string) $builder->getAlias(AuditVisibilityPolicyInterface::class));

        self::assertTrue($builder->hasDefinition(AuditVisibilityQueryExtension::class));
        $definition = $builder->getDefinition(AuditVisibilityQueryExtension::class);
        self::assertSame('App\Entity\AuditEntry', $definition->getArgument(1));
        // Both field names default to the conventional ones.
        self::assertSame('subjectType', $definition->getArgument(2));
        self::assertSame('subjectId', $definition->getArgument(3));
        self::assertArrayHasKey('api_platform.doctrine.orm.query_extension.collection', $definition->getTags());
        self::assertArrayHasKey('api_platform.doctrine.orm.query_extension.item', $definition->getTags());
    }
}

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

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Types\Type;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use LocksyK\AuditTrailBundle\ActorRef;
use LocksyK\AuditTrailBundle\ActorType;
use LocksyK\AuditTrailBundle\Tests\EntryFixtures\TrailEntry;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\UuidV7;

final class AuditEntryTraitTest extends TestCase
{
    private EntityManager $entityManager;

    protected function setUp(): void
    {
        if (!Type::hasType('uuid')) {
            Type::addType('uuid', UuidType::class);
        }

        $config = ORMSetup::createAttributeMetadataConfiguration([__DIR__.'/EntryFixtures'], true);
        $config->enableNativeLazyObjects(true);
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true], $config);
        $this->entityManager = new EntityManager($connection, $config);
        new SchemaTool($this->entityManager)->createSchema(
            $this->entityManager->getMetadataFactory()->getAllMetadata(),
        );
    }

    public function testAComposedEntityRoundTripsThroughTheOrm(): void
    {
        $entry = new TrailEntry(
            action: 'updated',
            subjectType: 'Gadget',
            subjectId: '42',
            subjectParts: ['name' => 'g1'],
            payload: ['name' => ['g1', 'g2']],
            actor: ActorRef::human('ada@example.com'),
            impersonatorIdentifier: 'admin@example.com',
            note: 'renamed on request',
        );
        $entry->anchor = 'employee-7';
        $id = $entry->getId();

        $this->entityManager->persist($entry);
        $this->entityManager->flush();
        $this->entityManager->clear();

        $reloaded = $this->entityManager->find(TrailEntry::class, $id);
        self::assertNotNull($reloaded);
        self::assertInstanceOf(UuidV7::class, $reloaded->getId(), 'ids are UUIDv7 - app-assigned, creation-ordered');
        self::assertSame('updated', $reloaded->getAction());
        self::assertSame('Gadget', $reloaded->getSubjectType());
        self::assertSame('42', $reloaded->getSubjectId());
        self::assertSame(['name' => 'g1'], $reloaded->getSubjectParts());
        self::assertSame(['name' => ['g1', 'g2']], $reloaded->getPayload());
        self::assertSame(ActorType::Human, $reloaded->getActorType());
        self::assertSame('ada@example.com', $reloaded->getActorIdentifier());
        self::assertSame('admin@example.com', $reloaded->getImpersonatorIdentifier());
        self::assertSame('renamed on request', $reloaded->getNote());
        self::assertSame('employee-7', $reloaded->anchor, 'app-specific columns compose alongside the trait');
    }

    public function testAttributionDefaultsToNotCaptured(): void
    {
        $entry = new TrailEntry('created', 'Gadget', '1', [], []);

        self::assertNull($entry->getActorType(), 'null attribution means "not captured" - a finding, never a design');
        self::assertNull($entry->getActorIdentifier());
        self::assertNull($entry->getImpersonatorIdentifier());
        self::assertNull($entry->getNote());
    }
}

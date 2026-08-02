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
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Events;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use LocksyK\AuditTrailBundle\AuditableInterface;
use LocksyK\AuditTrailBundle\AuditEntryWriterInterface;
use LocksyK\AuditTrailBundle\AuditSubjectDescriberInterface;
use LocksyK\AuditTrailBundle\AuditTrailRecorder;
use LocksyK\AuditTrailBundle\Tests\Fixtures\AuditLog;
use LocksyK\AuditTrailBundle\Tests\Fixtures\Gadget;
use LocksyK\AuditTrailBundle\Tests\Fixtures\Priority;
use LocksyK\AuditTrailBundle\Tests\Fixtures\Widget;
use PHPUnit\Framework\TestCase;
use Doctrine\ORM\EntityManagerInterface;

final class AuditTrailRecorderTest extends TestCase
{
    private EntityManager $entityManager;

    /** @var list<array{subject: AuditableInterface, action: string, payload: array<string, mixed>, note: ?string}> */
    private array $written = [];

    protected function setUp(): void
    {
        $this->written = [];

        $describer = new class implements AuditSubjectDescriberInterface {
            public function describe(AuditableInterface $subject): array
            {
                $id = property_exists($subject, 'id') ? (string) $subject->id : '?';
                $label = match (true) {
                    $subject instanceof Gadget => 'gadget '.$subject->name,
                    $subject instanceof Widget => 'widget '.$subject->label,
                    default => 'log',
                };

                return ['id' => $id, 'label' => $label];
            }
        };

        $written = &$this->written;
        $writer = new class($written, $describer) implements AuditEntryWriterInterface {
            /**
             * @param list<array{subject: AuditableInterface, action: string, payload: array<string, mixed>, note: ?string}> $written
             */
            public function __construct(
                private array &$written,
                private readonly AuditSubjectDescriberInterface $describer,
            ) {
            }

            public function write(AuditableInterface $subject, string $action, array $payload, ?string $note, EntityManagerInterface $entityManager): void
            {
                $this->written[] = ['subject' => $subject, 'action' => $action, 'payload' => $payload, 'note' => $note];

                // Persist a real entry entity - itself Auditable, so the
                // guard is what keeps this from recursing.
                $log = new AuditLog();
                $log->action = $action;
                $log->subjectLabel = $this->describer->describe($subject)['label'];
                $log->payload = $payload;
                $log->note = $note;
                $entityManager->persist($log);
            }
        };

        $config = ORMSetup::createAttributeMetadataConfiguration([__DIR__.'/Fixtures'], true);
        $config->enableNativeLazyObjects(true);
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true], $config);
        $this->entityManager = new EntityManager($connection, $config);
        new SchemaTool($this->entityManager)->createSchema(
            $this->entityManager->getMetadataFactory()->getAllMetadata(),
        );

        $recorder = new AuditTrailRecorder($writer, $describer, skipFields: ['secret']);
        $this->entityManager->getEventManager()->addEventListener(
            [Events::onFlush, Events::postFlush],
            $recorder,
        );
    }

    private function freshGadget(string $name = 'g1'): Gadget
    {
        $gadget = new Gadget();
        $gadget->name = $name;
        $gadget->secret = 'hunter2';
        $this->entityManager->persist($gadget);
        $this->entityManager->flush();

        return $gadget;
    }

    public function testCreationRecordsNormalizedValuesAndSkipsSensitiveFields(): void
    {
        $this->freshGadget();

        self::assertCount(1, $this->written);
        $record = $this->written[0];
        self::assertSame('created', $record['action']);
        self::assertSame('g1', $record['payload']['name']);
        self::assertSame('low', $record['payload']['priority'], 'enums normalize to their value');
        self::assertSame('2026-08-02T10:00:00+10:00', $record['payload']['builtAt'], 'dates normalize to ATOM');
        self::assertArrayNotHasKey('secret', $record['payload']);

        // The writer's own entity landed via the guarded flush.
        self::assertCount(1, $this->entityManager->getRepository(AuditLog::class)->findAll());
    }

    public function testEntryEntitiesAreNotThemselvesRecorded(): void
    {
        $this->freshGadget();
        self::assertCount(1, $this->written, 'writing the AuditLog must not record the AuditLog');
    }

    public function testUpdateRecordsOldNewPairs(): void
    {
        $gadget = $this->freshGadget();
        $this->written = [];

        $gadget->name = 'g2';
        $gadget->priority = Priority::High;
        $this->entityManager->flush();

        self::assertCount(1, $this->written);
        $record = $this->written[0];
        self::assertSame('updated', $record['action']);
        self::assertSame(['g1', 'g2'], $record['payload']['name']);
        self::assertSame(['low', 'high'], $record['payload']['priority']);
    }

    public function testSkipFieldOnlyUpdatesWriteNothing(): void
    {
        $gadget = $this->freshGadget();
        $this->written = [];

        $gadget->secret = 'rotated';
        $this->entityManager->flush();

        self::assertCount(0, $this->written, 'per-use bookkeeping must not flood the trail');
    }

    public function testActionProviderOverridesTheActionEvenWithASkippedChangeset(): void
    {
        $gadget = $this->freshGadget();
        $this->written = [];

        $gadget->secret = 'rotated';
        $gadget->auditAction = ['action' => 'approved', 'note' => 'looks fine'];
        $this->entityManager->flush();

        self::assertCount(1, $this->written);
        self::assertSame('approved', $this->written[0]['action']);
        self::assertSame('looks fine', $this->written[0]['note']);
        self::assertSame([], $this->written[0]['payload']);
    }

    public function testEntityValuesNormalizeThroughTheDescriber(): void
    {
        $widget = new Widget();
        $widget->label = 'w1';
        $this->entityManager->persist($widget);
        $this->entityManager->flush();
        $this->written = [];

        $gadget = new Gadget();
        $gadget->name = 'owned';
        $gadget->owner = $widget;
        $this->entityManager->persist($gadget);
        $this->entityManager->flush();

        $record = $this->written[0];
        self::assertSame(['id' => (string) $widget->id, 'label' => 'widget w1'], $record['payload']['owner']);
    }

    public function testDeletionRecordsTheSubjectId(): void
    {
        $gadget = $this->freshGadget();
        $id = (string) $gadget->id;
        $this->written = [];

        $this->entityManager->remove($gadget);
        $this->entityManager->flush();

        self::assertCount(1, $this->written);
        self::assertSame('deleted', $this->written[0]['action']);
        self::assertSame(['id' => $id], $this->written[0]['payload']);
    }
}

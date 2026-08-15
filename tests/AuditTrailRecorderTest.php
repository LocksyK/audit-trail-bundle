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
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Events;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use LocksyK\AuditTrailBundle\AuditableInterface;
use LocksyK\AuditTrailBundle\AuditEntryWriterInterface;
use LocksyK\AuditTrailBundle\AuditTrailRecorder;
use LocksyK\AuditTrailBundle\SubjectPartsDescriber;
use LocksyK\AuditTrailBundle\Tests\Fixtures\AuditLog;
use LocksyK\AuditTrailBundle\Tests\Fixtures\Gadget;
use LocksyK\AuditTrailBundle\Tests\Fixtures\Priority;
use LocksyK\AuditTrailBundle\Tests\Fixtures\Widget;
use PHPUnit\Framework\TestCase;

final class AuditTrailRecorderTest extends TestCase
{
    private EntityManager $entityManager;

    /** @var list<array{subject: AuditableInterface, action: string, payload: array<string, mixed>, note: ?string}> */
    private array $written = [];

    protected function setUp(): void
    {
        $this->written = [];

        // The shipped default: fixtures implement AuditSubjectInterface,
        // so the whole pipeline under test is the one applications get
        // without configuring a describer.
        $describer = new SubjectPartsDescriber();

        $writer = new class($this->recordWrite(...), $describer) implements AuditEntryWriterInterface {
            /**
             * @param \Closure(AuditableInterface, string, array<string, mixed>, ?string): void $record
             */
            public function __construct(
                private readonly \Closure $record,
                // Typed as the shipped describer, not the interface:
                // this writer destructures the reference, and
                // {id, type, parts} is what SubjectPartsDescriber
                // promises. The interface promises a payload fragment.
                private readonly SubjectPartsDescriber $describer,
            ) {
            }

            public function write(AuditableInterface $subject, string $action, array $payload, ?string $note, EntityManagerInterface $entityManager): void
            {
                ($this->record)($subject, $action, $payload, $note);

                // Persist a real entry entity - itself Auditable, so the
                // guard is what keeps this from recursing.
                $described = $this->describer->describe($subject);
                $log = new AuditLog();
                $log->action = $action;
                $log->subjectType = $described['type'];
                $log->subjectId = $described['id'];
                $log->subjectParts = $described['parts'];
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
        $this->entityManager->getEventManager()->addEventListener([Events::onFlush], $recorder);
    }

    /**
     * The write() callback the anonymous writer reports into. Passed as a
     * first-class callable; a by-ref array property on the anonymous class
     * would look write-only to PHPStan.
     *
     * @param array<string, mixed> $payload
     */
    private function recordWrite(AuditableInterface $subject, string $action, array $payload, ?string $note): void
    {
        $this->written[] = ['subject' => $subject, 'action' => $action, 'payload' => $payload, 'note' => $note];
    }

    /**
     * Reads a written record through the declared property type; direct
     * `$this->written[0]` reads after a mid-test `$this->written = []`
     * reset would keep PHPStan's array{} narrowing (it cannot see the
     * flush listener appending).
     *
     * @return array{subject: AuditableInterface, action: string, payload: array<string, mixed>, note: ?string}
     */
    private function record(int $index): array
    {
        self::assertArrayHasKey($index, $this->written);

        return $this->written[$index];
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
        $record = $this->record(0);
        self::assertSame('created', $record['action']);
        self::assertSame('g1', $record['payload']['name']);
        self::assertSame('low', $record['payload']['priority'], 'enums normalize to their value');
        self::assertSame('2026-08-02T10:00:00+10:00', $record['payload']['builtAt'], 'dates normalize to ATOM');
        self::assertArrayNotHasKey('secret', $record['payload']);

        // The writer's own entity rode the same flush.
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
        $record = $this->record(0);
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
        self::assertSame('approved', $this->record(0)['action']);
        self::assertSame('looks fine', $this->record(0)['note']);
        self::assertSame([], $this->record(0)['payload']);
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

        $record = $this->record(0);
        self::assertSame(
            ['id' => (string) $widget->id, 'type' => 'Widget', 'parts' => ['label' => 'w1']],
            $record['payload']['owner'],
            'an embedded subject is a reference - data, not a sentence',
        );
    }

    public function testDeletionRecordsTheFullSubjectReference(): void
    {
        $gadget = $this->freshGadget();
        $id = (string) $gadget->id;
        $this->written = [];

        $this->entityManager->remove($gadget);
        $this->entityManager->flush();

        self::assertCount(1, $this->written);
        self::assertSame('deleted', $this->record(0)['action']);
        self::assertSame(
            ['id' => $id, 'type' => 'Gadget', 'parts' => ['name' => 'g1']],
            $this->record(0)['payload'],
            'after the row is gone, the reference is all a reader has',
        );
    }

    /**
     * Narrows a payload entry to the recorder's collection-diff shape;
     * fails the test if it is anything else.
     *
     * @param array<string, mixed> $payload
     *
     * @return array{added: list<mixed>, removed: list<mixed>}
     */
    private function collectionDiff(array $payload, string $field): array
    {
        $value = $payload[$field] ?? null;
        if (!\is_array($value) || !\is_array($value['added'] ?? null) || !\is_array($value['removed'] ?? null)) {
            self::fail(\sprintf('payload[%s] is not a collection diff', $field));
        }

        return ['added' => array_values($value['added']), 'removed' => array_values($value['removed'])];
    }

    private function freshWidget(string $label): Widget
    {
        $widget = new Widget();
        $widget->label = $label;
        $this->entityManager->persist($widget);
        $this->entityManager->flush();

        return $widget;
    }

    public function testCollectionOnlyUpdateWritesAddedAndRemoved(): void
    {
        $w1 = $this->freshWidget('w1');
        $w2 = $this->freshWidget('w2');
        $gadget = $this->freshGadget();
        $gadget->widgets->add($w1);
        $this->entityManager->flush();
        $this->written = [];

        $gadget->widgets->removeElement($w1);
        $gadget->widgets->add($w2);
        $this->entityManager->flush();

        self::assertCount(1, $this->written, 'a collection-only change must still write an update');
        $record = $this->record(0);
        self::assertSame('updated', $record['action']);
        self::assertSame($gadget, $record['subject']);
        self::assertSame([
            'added' => [['id' => (string) $w2->id, 'type' => 'Widget', 'parts' => ['label' => 'w2']]],
            'removed' => [['id' => (string) $w1->id, 'type' => 'Widget', 'parts' => ['label' => 'w1']]],
        ], $this->collectionDiff($record['payload'], 'widgets'));
    }

    public function testCreationIncludesInitialCollectionContents(): void
    {
        $widget = $this->freshWidget('w1');
        $this->written = [];

        $gadget = new Gadget();
        $gadget->name = 'g1';
        $gadget->widgets->add($widget);
        $this->entityManager->persist($gadget);
        $this->entityManager->flush();

        $record = $this->record(0);
        self::assertSame('created', $record['action']);
        self::assertSame(
            [['id' => (string) $widget->id, 'type' => 'Widget', 'parts' => ['label' => 'w1']]],
            $record['payload']['widgets'],
            'a creation snapshot carries the initial contents as a plain list',
        );
    }

    public function testFieldAndCollectionChangesShareOneEntry(): void
    {
        $widget = $this->freshWidget('w1');
        $gadget = $this->freshGadget();
        $this->written = [];

        $gadget->name = 'renamed';
        $gadget->widgets->add($widget);
        $this->entityManager->flush();

        self::assertCount(1, $this->written);
        $payload = $this->record(0)['payload'];
        self::assertSame(['g1', 'renamed'], $payload['name']);
        $diff = $this->collectionDiff($payload, 'widgets');
        self::assertSame([], $diff['removed']);
        self::assertCount(1, $diff['added']);
    }

    public function testReplacedCollectionRecordsSnapshotAsRemoved(): void
    {
        $widget = $this->freshWidget('w1');
        $gadget = $this->freshGadget();
        $gadget->widgets->add($widget);
        $this->entityManager->flush();
        $this->written = [];

        $gadget->widgets = new \Doctrine\Common\Collections\ArrayCollection();
        $this->entityManager->flush();

        self::assertCount(1, $this->written);
        $record = $this->record(0);
        self::assertSame('updated', $record['action']);
        $diff = $this->collectionDiff($record['payload'], 'widgets');
        self::assertSame([], $diff['added']);
        self::assertSame(
            [['id' => (string) $widget->id, 'type' => 'Widget', 'parts' => ['label' => 'w1']]],
            $diff['removed'],
        );
    }

    public function testDeletedOwnerCollectionsAreNotEnumerated(): void
    {
        $widget = $this->freshWidget('w1');
        $gadget = $this->freshGadget();
        $gadget->widgets->add($widget);
        $this->entityManager->flush();
        $id = (string) $gadget->id;
        $this->written = [];

        $this->entityManager->remove($gadget);
        $this->entityManager->flush();

        self::assertCount(1, $this->written, 'the deletion entry already identifies the subject');
        self::assertSame('deleted', $this->record(0)['action']);
        self::assertSame(
            ['id' => $id, 'type' => 'Gadget', 'parts' => ['name' => 'g1']],
            $this->record(0)['payload'],
        );
    }

    public function testActionProviderAppliesToCollectionOnlyChanges(): void
    {
        $widget = $this->freshWidget('w1');
        $gadget = $this->freshGadget();
        $this->written = [];

        $gadget->widgets->add($widget);
        $gadget->auditAction = ['action' => 'retagged', 'note' => null];
        $this->entityManager->flush();

        self::assertCount(1, $this->written);
        self::assertSame('retagged', $this->record(0)['action']);
        self::assertCount(1, $this->collectionDiff($this->record(0)['payload'], 'widgets')['added']);
    }

    public function testEntriesRideTheSameFlushNotASecondOne(): void
    {
        $flushes = new class {
            public int $count = 0;

            public function postFlush(): void
            {
                ++$this->count;
            }
        };
        $this->entityManager->getEventManager()->addEventListener([Events::postFlush], $flushes);

        $this->freshGadget();

        self::assertSame(1, $flushes->count, 'the entry must not need a second flush');
        self::assertCount(1, $this->entityManager->getRepository(AuditLog::class)->findAll());
    }

    /**
     * The reason this bundle moved the write into the flush: a failed
     * entry INSERT must take the business change down with it. The
     * saboteur writer persists an entry whose payload cannot reach the
     * database (json with INF), which explodes while the INSERTs
     * execute - inside the transaction - so the flush throws and the
     * business row must be gone too. The old two-phase design left it
     * committed with no entry, silently.
     */
    public function testEntryWriteFailureRollsBackTheBusinessChange(): void
    {
        $describer = new SubjectPartsDescriber();
        $writer = new class implements AuditEntryWriterInterface {
            public function write(AuditableInterface $subject, string $action, array $payload, ?string $note, EntityManagerInterface $entityManager): void
            {
                $log = new AuditLog();
                $log->action = $action;
                $log->payload = ['boom' => \INF];
                $entityManager->persist($log);
            }
        };

        $config = ORMSetup::createAttributeMetadataConfiguration([__DIR__.'/Fixtures'], true);
        $config->enableNativeLazyObjects(true);
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true], $config);
        $entityManager = new EntityManager($connection, $config);
        new SchemaTool($entityManager)->createSchema(
            $entityManager->getMetadataFactory()->getAllMetadata(),
        );
        $entityManager->getEventManager()->addEventListener(
            [Events::onFlush],
            new AuditTrailRecorder($writer, $describer),
        );

        $gadget = new Gadget();
        $gadget->name = 'doomed';
        $entityManager->persist($gadget);

        $failed = false;
        try {
            $entityManager->flush();
        } catch (\Throwable) {
            $failed = true;
        }

        self::assertTrue($failed, 'the flush must fail loudly, not skip the entry');
        self::assertEquals(0, $connection->fetchOne('SELECT COUNT(*) FROM Gadget'), 'the business change must roll back with the failed entry');
        self::assertEquals(0, $connection->fetchOne('SELECT COUNT(*) FROM AuditLog'));
    }
}

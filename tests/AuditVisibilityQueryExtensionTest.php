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

use ApiPlatform\Doctrine\Orm\Util\QueryNameGenerator;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\SchemaTool;
use LocksyK\AuditTrailBundle\ApiPlatform\AuditVisibilityQueryExtension;
use LocksyK\AuditTrailBundle\AuditVisibilityCarveOutsInterface;
use LocksyK\AuditTrailBundle\AuditVisibilityPolicyInterface;
use LocksyK\AuditTrailBundle\Tests\Fixtures\AuditLog;
use LocksyK\AuditTrailBundle\Tests\Fixtures\Widget;
use LocksyK\AuditTrailBundle\UnrestrictedAuditVisibilityPolicy;
use PHPUnit\Framework\TestCase;

final class AuditVisibilityQueryExtensionTest extends TestCase
{
    private EntityManager $entityManager;

    protected function setUp(): void
    {
        $config = ORMSetup::createAttributeMetadataConfiguration([__DIR__.'/Fixtures'], true);
        $config->enableNativeLazyObjects(true);
        $connection = DriverManager::getConnection(['driver' => 'sqlite3', 'memory' => true], $config);
        $this->entityManager = new EntityManager($connection, $config);
    }

    /**
     * @param list<string>|null $visible
     */
    private static function policy(?array $visible): AuditVisibilityPolicyInterface
    {
        return new class($visible) implements AuditVisibilityPolicyInterface {
            /**
             * @param list<string>|null $visible
             */
            public function __construct(private readonly ?array $visible)
            {
            }

            public function visibleSubjectTypes(): ?array
            {
                return $this->visible;
            }
        };
    }

    /**
     * @param list<string>|null           $visible
     * @param array<string, list<string>> $carveOuts
     */
    private static function carveOutPolicy(?array $visible, array $carveOuts): AuditVisibilityPolicyInterface&AuditVisibilityCarveOutsInterface
    {
        return new class($visible, $carveOuts) implements AuditVisibilityPolicyInterface, AuditVisibilityCarveOutsInterface {
            /**
             * @param list<string>|null           $visible
             * @param array<string, list<string>> $carveOuts
             */
            public function __construct(
                private readonly ?array $visible,
                private readonly array $carveOuts,
            ) {
            }

            public function visibleSubjectTypes(): ?array
            {
                return $this->visible;
            }

            public function carvedOutSubjects(): array
            {
                return $this->carveOuts;
            }
        };
    }

    private function queryBuilder(): QueryBuilder
    {
        return $this->entityManager->createQueryBuilder()
            ->select('a')
            ->from(AuditLog::class, 'a');
    }

    private function logRow(string $subjectType, string $subjectId): AuditLog
    {
        $row = new AuditLog();
        $row->action = 'updated';
        $row->subjectType = $subjectType;
        $row->subjectId = $subjectId;
        $row->subjectParts = ['name' => $subjectType.' '.$subjectId];

        return $row;
    }

    public function testUnrestrictedPolicyLeavesQueriesUntouched(): void
    {
        $extension = new AuditVisibilityQueryExtension(new UnrestrictedAuditVisibilityPolicy(), AuditLog::class, 'subjectType');
        $queryBuilder = $this->queryBuilder();
        $before = $queryBuilder->getDQL();

        $extension->applyToCollection($queryBuilder, new QueryNameGenerator(), AuditLog::class);
        $extension->applyToItem($queryBuilder, new QueryNameGenerator(), AuditLog::class, ['id' => 1]);

        self::assertSame($before, $queryBuilder->getDQL());
        self::assertCount(0, $queryBuilder->getParameters());
    }

    public function testCollectionQueriesAreNarrowedToVisibleTypes(): void
    {
        $extension = new AuditVisibilityQueryExtension(self::policy(['asset', 'vlan_range']), AuditLog::class, 'subjectType');
        $queryBuilder = $this->queryBuilder();

        $extension->applyToCollection($queryBuilder, new QueryNameGenerator(), AuditLog::class);

        self::assertStringContainsString('a.subjectType IN (:', $queryBuilder->getDQL());
        $parameter = $queryBuilder->getParameters()->first();
        self::assertNotFalse($parameter);
        self::assertSame(['asset', 'vlan_range'], $parameter->getValue());
    }

    public function testItemQueriesAreNarrowedTheSameWay(): void
    {
        $extension = new AuditVisibilityQueryExtension(self::policy(['asset']), AuditLog::class, 'subjectType');
        $queryBuilder = $this->queryBuilder();

        $extension->applyToItem($queryBuilder, new QueryNameGenerator(), AuditLog::class, ['id' => 1]);

        // Narrowing the item query means an out-of-policy entry reads
        // as nonexistent (404), never as forbidden.
        self::assertStringContainsString('a.subjectType IN (:', $queryBuilder->getDQL());
    }

    public function testEmptyListHidesEverythingWithValidSql(): void
    {
        $extension = new AuditVisibilityQueryExtension(self::policy([]), AuditLog::class, 'subjectType');
        $queryBuilder = $this->queryBuilder();

        $extension->applyToCollection($queryBuilder, new QueryNameGenerator(), AuditLog::class);

        self::assertStringContainsString('1 = 0', $queryBuilder->getDQL());
        self::assertCount(0, $queryBuilder->getParameters());
        // The DQL must still parse - an IN () would not.
        self::assertNotEmpty($queryBuilder->getQuery()->getSQL());
    }

    public function testOtherResourceClassesAreUntouched(): void
    {
        $extension = new AuditVisibilityQueryExtension(self::policy([]), AuditLog::class, 'subjectType');
        $queryBuilder = $this->entityManager->createQueryBuilder()
            ->select('w')
            ->from(Widget::class, 'w');
        $before = $queryBuilder->getDQL();

        $extension->applyToCollection($queryBuilder, new QueryNameGenerator(), Widget::class);

        self::assertSame($before, $queryBuilder->getDQL());
    }

    public function testInvalidFieldNameIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new AuditVisibilityQueryExtension(self::policy(null), AuditLog::class, 'subject_type; DROP TABLE x');
    }

    public function testInvalidSubjectIdFieldNameIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new AuditVisibilityQueryExtension(self::policy(null), AuditLog::class, 'subjectType', 'subject_id; DROP TABLE x');
    }

    public function testCarveOutsComposeWithVisibleTypes(): void
    {
        $extension = new AuditVisibilityQueryExtension(
            self::carveOutPolicy(['asset'], ['Credential' => ['pk-1', 'pk-2']]),
            AuditLog::class,
            'subjectType',
            'subjectId',
        );
        $queryBuilder = $this->queryBuilder();

        $extension->applyToCollection($queryBuilder, new QueryNameGenerator(), AuditLog::class);

        $dql = $queryBuilder->getDQL();
        self::assertStringContainsString('a.subjectType IN (:', $dql);
        self::assertStringContainsString(' OR (a.subjectType = :', $dql);
        self::assertStringContainsString('a.subjectId IN (:', $dql);

        $values = [];
        foreach ($queryBuilder->getParameters() as $parameter) {
            $values[] = $parameter->getValue();
        }
        self::assertContains(['asset'], $values);
        self::assertContains('Credential', $values);
        self::assertContains(['pk-1', 'pk-2'], $values);
        // The DQL must parse as one AND-ed clause with inner ORs.
        self::assertNotEmpty($queryBuilder->getQuery()->getSQL());
    }

    public function testMultipleCarveOutTypesEachGetTheirOwnDisjunct(): void
    {
        $extension = new AuditVisibilityQueryExtension(
            self::carveOutPolicy([], ['Credential' => ['pk-1'], 'ApiKey' => ['key-1', 'key-2']]),
            AuditLog::class,
            'subjectType',
            'subjectId',
        );
        $queryBuilder = $this->queryBuilder();

        $extension->applyToCollection($queryBuilder, new QueryNameGenerator(), AuditLog::class);

        self::assertSame(2, substr_count($queryBuilder->getDQL(), 'a.subjectId IN (:'));
        self::assertStringNotContainsString('1 = 0', $queryBuilder->getDQL());
        self::assertNotEmpty($queryBuilder->getQuery()->getSQL());
    }

    public function testUnrestrictedPolicyIgnoresCarveOuts(): void
    {
        $extension = new AuditVisibilityQueryExtension(
            self::carveOutPolicy(null, ['Credential' => ['pk-1']]),
            AuditLog::class,
            'subjectType',
            'subjectId',
        );
        $queryBuilder = $this->queryBuilder();
        $before = $queryBuilder->getDQL();

        $extension->applyToCollection($queryBuilder, new QueryNameGenerator(), AuditLog::class);

        self::assertSame($before, $queryBuilder->getDQL());
        self::assertCount(0, $queryBuilder->getParameters());
    }

    public function testEmptyCarveOutIdListIsIgnored(): void
    {
        $extension = new AuditVisibilityQueryExtension(
            self::carveOutPolicy([], ['Credential' => []]),
            AuditLog::class,
            'subjectType',
            'subjectId',
        );
        $queryBuilder = $this->queryBuilder();

        $extension->applyToCollection($queryBuilder, new QueryNameGenerator(), AuditLog::class);

        // An empty id list would be invalid SQL; with nothing else
        // visible the query must fall back to hide-everything.
        self::assertStringContainsString('1 = 0', $queryBuilder->getDQL());
    }

    public function testCarvedOutRowsAreReadableAndForeignOnesAbsent(): void
    {
        $schemaTool = new SchemaTool($this->entityManager);
        $schemaTool->createSchema([
            $this->entityManager->getClassMetadata(AuditLog::class),
        ]);
        $this->entityManager->persist($this->logRow('asset', 'asset-1'));
        $this->entityManager->persist($this->logRow('Credential', 'mine'));
        $this->entityManager->persist($this->logRow('Credential', 'someone-elses'));
        $this->entityManager->flush();
        $this->entityManager->clear();

        $extension = new AuditVisibilityQueryExtension(
            self::carveOutPolicy(['asset'], ['Credential' => ['mine']]),
            AuditLog::class,
            'subjectType',
            'subjectId',
        );

        // Collection: the domain row and MY credential row, not the
        // foreign credential row.
        $queryBuilder = $this->queryBuilder();
        $extension->applyToCollection($queryBuilder, new QueryNameGenerator(), AuditLog::class);
        /** @var list<AuditLog> $rows */
        $rows = $queryBuilder->getQuery()->getResult();
        $subjects = array_map(static fn (AuditLog $row): string => $row->subjectId, $rows);
        sort($subjects);
        self::assertSame(['asset-1', 'mine'], $subjects);

        // Item-style narrowing: my own entry is found, the foreign one
        // reads as nonexistent.
        foreach (['mine' => 1, 'someone-elses' => 0] as $subjectId => $expected) {
            $queryBuilder = $this->queryBuilder()
                ->andWhere('a.subjectId = :subject')
                ->setParameter('subject', $subjectId);
            $extension->applyToItem($queryBuilder, new QueryNameGenerator(), AuditLog::class, ['id' => 1]);
            $result = $queryBuilder->getQuery()->getResult();
            self::assertIsArray($result);
            self::assertCount($expected, $result);
        }
    }
}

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

use LocksyK\AuditTrailBundle\AppendOnlyGuard;
use PHPUnit\Framework\TestCase;

final class AppendOnlyGuardTest extends TestCase
{
    public function testCreateSqlGuardsRowEditsAndTruncate(): void
    {
        $statements = AppendOnlyGuard::createSql('ledger_entry');

        self::assertCount(4, $statements);
        self::assertStringContainsString('CREATE FUNCTION ledger_entry_immutable()', $statements[0]);
        self::assertStringContainsString("RAISE EXCEPTION 'ledger_entry rows are immutable", $statements[0]);
        self::assertStringContainsString('BEFORE UPDATE OR DELETE ON ledger_entry FOR EACH ROW', $statements[1]);
        // A row trigger never sees a TRUNCATE; the statement trigger does.
        self::assertStringContainsString('CREATE FUNCTION ledger_entry_no_truncate()', $statements[2]);
        self::assertStringContainsString('BEFORE TRUNCATE ON ledger_entry FOR EACH STATEMENT', $statements[3]);
    }

    public function testDropSqlRemovesEverythingCreateSqlMade(): void
    {
        $created = implode("\n", AppendOnlyGuard::createSql('audit_entry'));

        foreach (['audit_entry_no_truncate', 'audit_entry_no_update_delete', 'audit_entry_immutable'] as $name) {
            self::assertStringContainsString($name, $created);
        }
        $dropped = implode("\n", AppendOnlyGuard::dropSql('audit_entry'));
        self::assertStringContainsString('DROP TRIGGER audit_entry_no_update_delete', $dropped);
        self::assertStringContainsString('DROP FUNCTION audit_entry_immutable()', $dropped);
        self::assertStringContainsString('DROP TRIGGER audit_entry_no_truncate', $dropped);
        self::assertStringContainsString('DROP FUNCTION audit_entry_no_truncate()', $dropped);
    }

    public function testRefusesNonIdentifierTableNames(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        AppendOnlyGuard::createSql('ledger_entry; DROP TABLE users');
    }
}

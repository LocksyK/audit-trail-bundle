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
 * Canonical PostgreSQL append-only triggers for an entry table, for
 * application migrations to execute. Two triggers, because a row
 * trigger never sees a TRUNCATE: BEFORE UPDATE OR DELETE ... FOR EACH
 * ROW refuses edits, and BEFORE TRUNCATE ... FOR EACH STATEMENT
 * refuses the wholesale version.
 *
 * Neither restrains a superuser or the table's owner, who can simply
 * drop them - restraining the application's own connection is what a
 * runtime/owner role split is for, and that posture stays with the
 * application.
 */
final class AppendOnlyGuard
{
    private function __construct()
    {
    }

    /** @return list<string> statements, in execution order */
    public static function createSql(string $table): array
    {
        self::assertIdentifier($table);

        return [
            <<<SQL
                CREATE FUNCTION {$table}_immutable() RETURNS trigger AS \$\$
                BEGIN
                    RAISE EXCEPTION '{$table} rows are immutable (append-only audit trail)';
                END;
                \$\$ LANGUAGE plpgsql
                SQL,
            "CREATE TRIGGER {$table}_no_update_delete BEFORE UPDATE OR DELETE ON {$table} FOR EACH ROW EXECUTE FUNCTION {$table}_immutable()",
            <<<SQL
                CREATE FUNCTION {$table}_no_truncate() RETURNS trigger AS \$\$
                BEGIN
                    RAISE EXCEPTION '{$table} cannot be truncated (append-only audit trail)';
                END;
                \$\$ LANGUAGE plpgsql
                SQL,
            "CREATE TRIGGER {$table}_no_truncate BEFORE TRUNCATE ON {$table} FOR EACH STATEMENT EXECUTE FUNCTION {$table}_no_truncate()",
        ];
    }

    /** @return list<string> statements, in execution order */
    public static function dropSql(string $table): array
    {
        self::assertIdentifier($table);

        return [
            "DROP TRIGGER {$table}_no_truncate ON {$table}",
            "DROP FUNCTION {$table}_no_truncate()",
            "DROP TRIGGER {$table}_no_update_delete ON {$table}",
            "DROP FUNCTION {$table}_immutable()",
        ];
    }

    /**
     * The table name lands in SQL: refuse anything but a plain
     * identifier so a misconfiguration cannot become injection.
     */
    private static function assertIdentifier(string $table): void
    {
        if (1 !== preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $table)) {
            throw new \InvalidArgumentException(\sprintf('"%s" is not a plain table identifier.', $table));
        }
    }
}

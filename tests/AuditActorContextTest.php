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

use LocksyK\AuditTrailBundle\AuditActorContext;
use PHPUnit\Framework\TestCase;

final class AuditActorContextTest extends TestCase
{
    public function testEmptyByDefaultAndSettable(): void
    {
        $context = new AuditActorContext();

        self::assertNull($context->get());

        $context->set('import@cli');
        self::assertSame('import@cli', $context->get());

        $context->clear();
        self::assertNull($context->get());
    }

    public function testWithActorScopesAndRestores(): void
    {
        $context = new AuditActorContext();
        $context->set('outer');

        $result = $context->withActor('inner', static fn (): mixed => $context->get());

        self::assertSame('inner', $result, 'the actor is visible inside the run');
        self::assertSame('outer', $context->get(), 'the previous actor must come back');
    }

    public function testWithActorRestoresOnFailure(): void
    {
        $context = new AuditActorContext();

        try {
            $context->withActor('doomed', static function (): void {
                throw new \RuntimeException('import blew up');
            });
        } catch (\RuntimeException) {
            // Propagation is the point; the assertion below is about
            // the state it leaves behind.
        }

        self::assertNull($context->get(), 'a failed run must not leak its actor');
    }
}

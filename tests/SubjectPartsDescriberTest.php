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

use LocksyK\AuditTrailBundle\AuditableInterface;
use LocksyK\AuditTrailBundle\SubjectPartsDescriber;
use LocksyK\AuditTrailBundle\Tests\Fixtures\Widget;
use PHPUnit\Framework\TestCase;

final class SubjectPartsDescriberTest extends TestCase
{
    public function testDescribesASubjectAsIdTypeAndParts(): void
    {
        $widget = new Widget();
        $widget->id = 7;
        $widget->label = 'w1';

        self::assertSame(
            ['id' => '7', 'type' => 'Widget', 'parts' => ['label' => 'w1']],
            new SubjectPartsDescriber()->describe($widget),
        );
    }

    public function testRefusesAuditablesWithoutTheSubjectInterface(): void
    {
        $bare = new class implements AuditableInterface {
        };

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessageMatches('/AuditSubjectInterface/');
        new SubjectPartsDescriber()->describe($bare);
    }
}

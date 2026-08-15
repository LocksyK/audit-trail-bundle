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

namespace LocksyK\AuditTrailBundle\Tests\Fixtures;

use Doctrine\ORM\Mapping as ORM;
use LocksyK\AuditTrailBundle\AuditableInterface;

/**
 * The entry entity the test writer persists. Deliberately Auditable
 * itself: without the recorder's re-entrancy guard, writing entries
 * would record the entries, forever.
 */
#[ORM\Entity]
class AuditLog implements AuditableInterface
{
    #[ORM\Id]
    #[ORM\Column]
    #[ORM\GeneratedValue]
    public ?int $id = null;

    #[ORM\Column]
    public string $action = '';

    /** @var array<string, mixed> */
    #[ORM\Column(type: 'json')]
    public array $subjectParts = [];

    /** The column the visibility extension filters on. */
    #[ORM\Column]
    public string $subjectType = '';

    /** The column carve-outs match individual subjects by. */
    #[ORM\Column]
    public string $subjectId = '';

    /** @var array<string, mixed> */
    #[ORM\Column(type: 'json')]
    public array $payload = [];

    #[ORM\Column(nullable: true)]
    public ?string $note = null;
}

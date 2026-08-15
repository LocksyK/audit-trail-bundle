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
use LocksyK\AuditTrailBundle\AuditSubjectInterface;

#[ORM\Entity]
class Widget implements AuditSubjectInterface
{
    #[ORM\Id]
    #[ORM\Column]
    #[ORM\GeneratedValue]
    public ?int $id = null;

    #[ORM\Column]
    public string $label = '';

    public function getAuditSubjectId(): string
    {
        return (string) $this->id;
    }

    public function getAuditSubjectParts(): array
    {
        return ['label' => $this->label];
    }
}

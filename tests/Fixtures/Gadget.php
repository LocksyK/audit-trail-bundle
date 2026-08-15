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

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use LocksyK\AuditTrailBundle\AuditActionProviderInterface;
use LocksyK\AuditTrailBundle\AuditSubjectInterface;

#[ORM\Entity]
class Gadget implements AuditSubjectInterface, AuditActionProviderInterface
{
    #[ORM\Id]
    #[ORM\Column]
    #[ORM\GeneratedValue]
    public ?int $id = null;

    #[ORM\Column]
    public string $name = '';

    /** Configured as a skip field in the tests. */
    #[ORM\Column]
    public string $secret = '';

    #[ORM\Column(enumType: Priority::class)]
    public Priority $priority = Priority::Low;

    #[ORM\Column]
    public \DateTimeImmutable $builtAt;

    #[ORM\ManyToOne]
    public ?Widget $owner = null;

    /**
     * Owning-side many-to-many, captured by the recorder.
     *
     * @var Collection<int, Widget>
     */
    #[ORM\ManyToMany(targetEntity: Widget::class)]
    public Collection $widgets;

    /** @var array{action: string, note: string|null}|null */
    public ?array $auditAction = null;

    public function __construct()
    {
        $this->builtAt = new \DateTimeImmutable('2026-08-02T10:00:00+10:00');
        $this->widgets = new ArrayCollection();
    }

    public function getAuditAction(): ?array
    {
        return $this->auditAction;
    }

    public function getAuditSubjectId(): string
    {
        return (string) $this->id;
    }

    public function getAuditSubjectParts(): array
    {
        return ['name' => $this->name];
    }
}

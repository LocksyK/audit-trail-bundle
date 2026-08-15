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

namespace LocksyK\AuditTrailBundle\Tests\EntryFixtures;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use LocksyK\AuditTrailBundle\ActorRef;
use LocksyK\AuditTrailBundle\AuditEntryInterface;
use LocksyK\AuditTrailBundle\AuditEntryTrait;

/**
 * What a consumer's entry entity looks like: the trait's columns plus
 * the application's own (here a stand-in anchor column), with a
 * constructor of the application's own design assigning the trait
 * properties directly - they are this class's own.
 *
 * In its own fixture directory (outside the recursively-scanned
 * Fixtures/) so the recorder tests' schema does not need the uuid
 * type.
 */
#[ORM\Entity]
class TrailEntry implements AuditEntryInterface
{
    use AuditEntryTrait;

    /**
     * The entity's own, because timestamp type/precision is app
     * policy and Doctrine cannot override an inherited column's type.
     */
    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, options: ['comment' => 'When the event happened'])]
    private \DateTimeImmutable $occurredAt;

    /** Stand-in for an app-typed association (timeline anchor). */
    #[ORM\Column(nullable: true)]
    public ?string $anchor = null;

    /**
     * @param array<string, mixed> $subjectParts
     * @param array<string, mixed> $payload
     */
    public function __construct(
        string $action,
        string $subjectType,
        string $subjectId,
        array $subjectParts,
        array $payload,
        ?ActorRef $actor = null,
        ?string $impersonatorIdentifier = null,
        ?string $note = null,
    ) {
        $this->stampAuditEntry();
        $this->occurredAt = new \DateTimeImmutable();
        $this->action = $action;
        $this->subjectType = $subjectType;
        $this->subjectId = $subjectId;
        $this->subjectParts = $subjectParts;
        $this->payload = $payload;
        $this->applyActorRef($actor);
        $this->impersonatorIdentifier = $impersonatorIdentifier;
        $this->note = $note;
    }

    public function getOccurredAt(): \DateTimeImmutable
    {
        return $this->occurredAt;
    }
}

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

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Uid\Uuid;

/**
 * The shared columns of an audit entry, as a trait so the composing
 * entity keeps its constructor (assign the properties directly - they
 * are the entity's own), its extends slot, and everything class-level:
 * table name and comment, indexes, API resource configuration, the
 * app-typed actor association and timeline anchors.
 *
 * Serialization: the shared properties carry the bundle-owned
 * `audit_trail:read` group; add it to the resource's
 * normalizationContext alongside the application's own group.
 *
 * The `occurredAt` column deliberately stays with the application:
 * Doctrine can override an inherited column's details but never its
 * *type*, and timestamp precision/zone policy is exactly where
 * applications legitimately differ (e.g. a custom `timestamptz(3)`
 * type). Declare the property and getter in the entity; the interface
 * still demands them. Other column mappings can be overridden per
 * entity with `#[ORM\AttributeOverrides]`. The `uuid` Doctrine type
 * is symfony/doctrine-bridge's.
 */
trait AuditEntryTrait
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', options: ['comment' => 'Identifier (UUIDv7, so it sorts by creation)'])]
    #[Groups(['audit_trail:read'])]
    private Uuid $id;

    #[ORM\Column(length: 80, options: ['comment' => 'What happened to the subject, e.g. created, updated, approved; the event identity is (subjectType, action)'])]
    #[Groups(['audit_trail:read'])]
    private string $action;

    #[ORM\Column(length: 80, options: ['comment' => 'Short entity name of what it happened to, e.g. Employee'])]
    #[Groups(['audit_trail:read'])]
    private string $subjectType;

    #[ORM\Column(length: 64, options: ['comment' => 'Identifier of that subject'])]
    #[Groups(['audit_trail:read'])]
    private string $subjectId;

    /** @var array<string, mixed> */
    #[ORM\Column(type: Types::JSONB, options: ['comment' => 'Denormalised leaf values identifying the subject at event time, so an entry still reads correctly after the subject is renamed'])]
    #[Groups(['audit_trail:read'])]
    private array $subjectParts;

    /** @var array<string, mixed> */
    #[ORM\Column(type: Types::JSONB, options: ['comment' => 'What changed: before and after values, a snapshot for a creation, or the subject reference for a deletion'])]
    #[Groups(['audit_trail:read'])]
    private array $payload;

    #[ORM\Column(type: Types::TEXT, nullable: true, options: ['comment' => 'Free-text note recorded with the event'])]
    #[Groups(['audit_trail:read'])]
    private ?string $note = null;

    #[ORM\Column(length: 20, nullable: true, enumType: ActorType::class, options: ['comment' => 'What kind of thing acted: human, service or system; null means attribution was not captured'])]
    #[Groups(['audit_trail:read'])]
    private ?ActorType $actorType = null;

    #[ORM\Column(length: 180, nullable: true, options: ['comment' => 'Snapshot identifying the actor (email, service-account or job name), meaningful independent of any account table'])]
    #[Groups(['audit_trail:read'])]
    private ?string $actorIdentifier = null;

    #[ORM\Column(length: 180, nullable: true, options: ['comment' => 'The human administrator behind an impersonated action; without it the record names only the person acted as'])]
    #[Groups(['audit_trail:read'])]
    private ?string $impersonatorIdentifier = null;

    /**
     * Mints the id (UUIDv7 - app-assigned, creation-ordered); call
     * first from the composing entity's constructor, then assign the
     * rest (including the entity's own occurredAt) directly.
     */
    protected function stampAuditEntry(): void
    {
        $this->id = Uuid::v7();
    }

    /** Applies a resolved attribution to the two actor columns. */
    protected function applyActorRef(?ActorRef $ref): void
    {
        $this->actorType = $ref?->type;
        $this->actorIdentifier = $ref?->identifier;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getAction(): string
    {
        return $this->action;
    }

    public function getSubjectType(): string
    {
        return $this->subjectType;
    }

    public function getSubjectId(): string
    {
        return $this->subjectId;
    }

    /** @return array<string, mixed> */
    public function getSubjectParts(): array
    {
        return $this->subjectParts;
    }

    /** @return array<string, mixed> */
    public function getPayload(): array
    {
        return $this->payload;
    }

    public function getNote(): ?string
    {
        return $this->note;
    }

    public function getActorType(): ?ActorType
    {
        return $this->actorType;
    }

    public function getActorIdentifier(): ?string
    {
        return $this->actorIdentifier;
    }

    public function getImpersonatorIdentifier(): ?string
    {
        return $this->impersonatorIdentifier;
    }
}

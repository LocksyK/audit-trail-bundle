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

use Symfony\Component\Uid\Uuid;

/**
 * The read contract of an audit entry: the shape every consumer's
 * entry entity shares, holding data and never constructed display
 * strings. AuditEntryTrait is the shipped implementation; the
 * application entity adds what is app-typed - the actor association,
 * timeline anchors, API resource configuration, table and indexes.
 */
interface AuditEntryInterface
{
    public function getId(): Uuid;

    public function getOccurredAt(): \DateTimeImmutable;

    /**
     * What happened to the subject: "created", "updated", "deleted",
     * or a provider-supplied workflow action ("approved"). The event's
     * identity is the (subjectType, action) pair - two columns, not a
     * composed string.
     */
    public function getAction(): string;

    /** Subject short entity name, e.g. "Employee". */
    public function getSubjectType(): string;

    public function getSubjectId(): string;

    /**
     * Leaf values identifying the subject at event time, so an entry
     * still reads correctly after the subject is renamed.
     *
     * @return array<string, mixed>
     */
    public function getSubjectParts(): array;

    /**
     * Field changes as {field: [old, new]} for updates, snapshot
     * values for creations, the subject reference for deletions.
     *
     * @return array<string, mixed>
     */
    public function getPayload(): array;

    public function getNote(): ?string;

    /** Null means attribution was not captured - a finding, not a design. */
    public function getActorType(): ?ActorType;

    public function getActorIdentifier(): ?string;

    /** The human really driving, when the action was impersonated. */
    public function getImpersonatorIdentifier(): ?string;
}

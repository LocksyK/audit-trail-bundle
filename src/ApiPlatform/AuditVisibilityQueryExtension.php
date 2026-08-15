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

namespace LocksyK\AuditTrailBundle\ApiPlatform;

use ApiPlatform\Doctrine\Orm\Extension\QueryCollectionExtensionInterface;
use ApiPlatform\Doctrine\Orm\Extension\QueryItemExtensionInterface;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\Operation;
use Doctrine\ORM\QueryBuilder;
use LocksyK\AuditTrailBundle\AuditVisibilityCarveOutsInterface;
use LocksyK\AuditTrailBundle\AuditVisibilityPolicyInterface;

/**
 * Narrows every API Platform read of the application's audit-entry
 * resource to the subject types the current request may see
 * (audit_trail.visibility config), plus any individually carved-out
 * subjects (AuditVisibilityCarveOutsInterface - e.g. a user's own
 * credentials whose types are otherwise admin-only). Applying to ITEM
 * queries too means an out-of-policy entry is indistinguishable from a
 * nonexistent one: the narrowed query finds nothing and API Platform
 * answers 404 - never a 403 that would confirm the entry exists.
 *
 * Registered only when `audit_trail.visibility` is configured AND
 * API Platform is installed; the class must not be autoloaded
 * otherwise (it implements API Platform interfaces).
 */
final class AuditVisibilityQueryExtension implements QueryCollectionExtensionInterface, QueryItemExtensionInterface
{
    /**
     * @param class-string $entityClass      the application's audit-entry entity
     * @param string       $subjectTypeField Doctrine field holding the subject-type string
     * @param string       $subjectIdField   Doctrine field holding the subject id string
     */
    public function __construct(
        private readonly AuditVisibilityPolicyInterface $policy,
        private readonly string $entityClass,
        private readonly string $subjectTypeField,
        private readonly string $subjectIdField = 'subjectId',
    ) {
        // The field names land in DQL: refuse anything but plain
        // identifiers so misconfiguration cannot become injection.
        foreach (['subject_type_field' => $subjectTypeField, 'subject_id_field' => $subjectIdField] as $option => $field) {
            if (1 !== preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $field)) {
                throw new \InvalidArgumentException(\sprintf('audit_trail.visibility.%s "%s" is not a valid field name.', $option, $field));
            }
        }
    }

    /**
     * @param array<string, mixed> $context
     */
    public function applyToCollection(QueryBuilder $queryBuilder, QueryNameGeneratorInterface $queryNameGenerator, string $resourceClass, ?Operation $operation = null, array $context = []): void
    {
        $this->apply($queryBuilder, $queryNameGenerator, $resourceClass);
    }

    /**
     * @param array<mixed>         $identifiers
     * @param array<string, mixed> $context
     */
    public function applyToItem(QueryBuilder $queryBuilder, QueryNameGeneratorInterface $queryNameGenerator, string $resourceClass, array $identifiers, ?Operation $operation = null, array $context = []): void
    {
        $this->apply($queryBuilder, $queryNameGenerator, $resourceClass);
    }

    private function apply(QueryBuilder $queryBuilder, QueryNameGeneratorInterface $queryNameGenerator, string $resourceClass): void
    {
        if ($resourceClass !== $this->entityClass) {
            return;
        }

        $visible = $this->policy->visibleSubjectTypes();
        if (null === $visible) {
            // Unrestricted; carve-outs are irrelevant.
            return;
        }

        $rootAlias = $queryBuilder->getRootAliases()[0] ?? null;
        if (null === $rootAlias) {
            return;
        }

        $carveOuts = [];
        if ($this->policy instanceof AuditVisibilityCarveOutsInterface) {
            // Defensive: an empty id list would render an invalid
            // IN (); treat it as no carve-out for that type.
            $carveOuts = array_filter($this->policy->carvedOutSubjects(), static fn (array $ids): bool => [] !== $ids);
        }

        if ([] === $visible && [] === $carveOuts) {
            // Policy hides everything: an always-false predicate, not
            // an IN () that would be invalid SQL.
            $queryBuilder->andWhere('1 = 0');

            return;
        }

        $disjuncts = [];
        if ([] !== $visible) {
            $parameter = $queryNameGenerator->generateParameterName('auditVisibleSubjectTypes');
            $disjuncts[] = \sprintf('%s.%s IN (:%s)', $rootAlias, $this->subjectTypeField, $parameter);
            $queryBuilder->setParameter($parameter, $visible);
        }

        foreach ($carveOuts as $subjectType => $subjectIds) {
            $typeParameter = $queryNameGenerator->generateParameterName('auditCarveOutType');
            $idsParameter = $queryNameGenerator->generateParameterName('auditCarveOutIds');
            $disjuncts[] = \sprintf(
                '(%1$s.%2$s = :%3$s AND %1$s.%4$s IN (:%5$s))',
                $rootAlias,
                $this->subjectTypeField,
                $typeParameter,
                $this->subjectIdField,
                $idsParameter,
            );
            $queryBuilder
                ->setParameter($typeParameter, (string) $subjectType)
                ->setParameter($idsParameter, $subjectIds);
        }

        // One AND-ed clause; the ORs inside need their own parentheses.
        $queryBuilder->andWhere('('.implode(' OR ', $disjuncts).')');
    }
}

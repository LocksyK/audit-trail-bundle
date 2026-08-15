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

use ApiPlatform\Doctrine\Orm\Extension\QueryCollectionExtensionInterface;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

/**
 * Append-only audit trails over Doctrine flushes. The bundle owns the
 * mechanics - changeset normalization, sensitive-field skipping, and
 * folding the entries into the same flush (and transaction) as the
 * changes they describe - and the application owns the semantics:
 * which entities (AuditableInterface), how subjects are described,
 * and what an entry looks like (AuditEntryWriterInterface: actor,
 * associations).
 *
 * Immutability of the written entries is the application's concern
 * (e.g. a database trigger rejecting UPDATE/DELETE).
 */
final class AuditTrailBundle extends AbstractBundle
{
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->scalarNode('writer')
                    ->isRequired()
                    ->info('Service id implementing AuditEntryWriterInterface.')
                ->end()
                ->scalarNode('describer')
                    ->cannotBeEmpty()
                    ->defaultValue(SubjectPartsDescriber::class)
                    ->info('Service id implementing AuditSubjectDescriberInterface; the default covers subjects implementing AuditSubjectInterface.')
                ->end()
                ->arrayNode('skip_fields')
                    ->scalarPrototype()->end()
                    ->defaultValue([])
                    ->info('Field names that never land in payloads (credential material, per-use bookkeeping).')
                ->end()
                ->arrayNode('visibility')
                    ->info('Filter audit READS by subject type. Off unless configured; writing is never filtered.')
                    ->children()
                        ->scalarNode('entity')
                            ->isRequired()
                            ->info('FQCN of the application audit-entry entity (the API Platform resource).')
                        ->end()
                        ->scalarNode('subject_type_field')
                            ->defaultValue('subjectType')
                            ->info('Doctrine field on the entry entity holding the subject-type string.')
                        ->end()
                        ->scalarNode('subject_id_field')
                            ->defaultValue('subjectId')
                            ->info('Doctrine field on the entry entity holding the subject id (used by carve-outs).')
                        ->end()
                        ->scalarNode('policy')
                            ->isRequired()
                            ->info('Service id implementing AuditVisibilityPolicyInterface.')
                        ->end()
                    ->end()
                ->end()
            ->end();
    }

    /**
     * @param array<string, mixed> $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $writer = $config['writer'];
        $describer = $config['describer'];
        // The config tree only guarantees scalars; service ids are strings.
        if (!\is_string($writer) || !\is_string($describer)) {
            throw new \InvalidArgumentException('audit_trail.writer and audit_trail.describer must be service ids (strings).');
        }

        // The default describer; inert unless it is the configured one.
        $container->services()->set(SubjectPartsDescriber::class);

        $container->services()
            ->set(AuditTrailRecorder::class)
            ->args([
                service($writer),
                service($describer),
                $config['skip_fields'],
            ])
            ->tag('doctrine.event_listener', ['event' => 'onFlush']);

        // The hand-off point for actorless contexts (console, workers):
        // commands set it, writers consult it. Autowirable by class.
        $container->services()->set(AuditActorContext::class);

        // The attribution chain (context -> token -> nothing), only
        // when security-core is installed; the token storage reference
        // degrades to null outside the security bundle (console
        // kernels), leaving context-only resolution.
        if (interface_exists(TokenStorageInterface::class)) {
            $container->services()
                ->set(AuditActorResolver::class)
                ->args([
                    service(AuditActorContext::class),
                    service('security.token_storage')->nullOnInvalid(),
                ]);
        }

        // Always available so apps can name it as their policy or use
        // it in tests; inert unless referenced.
        $container->services()->set(UnrestrictedAuditVisibilityPolicy::class);

        if (isset($config['visibility']) && \is_array($config['visibility'])) {
            $this->loadVisibility($config['visibility'], $container);
        }
    }

    /**
     * @param array<mixed> $visibility
     */
    private function loadVisibility(array $visibility, ContainerConfigurator $container): void
    {
        $entity = $visibility['entity'] ?? null;
        $field = $visibility['subject_type_field'] ?? null;
        $idField = $visibility['subject_id_field'] ?? null;
        $policy = $visibility['policy'] ?? null;
        if (!\is_string($entity) || !\is_string($field) || !\is_string($idField) || !\is_string($policy)) {
            throw new \InvalidArgumentException('audit_trail.visibility entity/subject_type_field/subject_id_field/policy must be strings.');
        }

        // The one rule for every read path: custom endpoints (reports,
        // exports) autowire the interface and get the app's policy.
        $container->services()->alias(AuditVisibilityPolicyInterface::class, $policy);

        // The API Platform integration is optional: the extension class
        // implements API Platform interfaces, so it must not even be
        // referenced when the package is absent.
        if (interface_exists(QueryCollectionExtensionInterface::class)) {
            $container->services()
                ->set(ApiPlatform\AuditVisibilityQueryExtension::class)
                ->args([
                    service($policy),
                    $entity,
                    $field,
                    $idField,
                ])
                ->tag('api_platform.doctrine.orm.query_extension.collection')
                ->tag('api_platform.doctrine.orm.query_extension.item');
        }
    }
}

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

use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

/**
 * Append-only audit trails over Doctrine flushes. The bundle owns the
 * mechanics - changeset normalization, sensitive-field skipping,
 * queueing across the flush, the guarded second flush - and the
 * application owns the semantics: which entities (AuditableInterface),
 * how subjects are described, and what an entry looks like
 * (AuditEntryWriterInterface: actor, verb naming, associations).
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
                    ->isRequired()
                    ->info('Service id implementing AuditSubjectDescriberInterface.')
                ->end()
                ->arrayNode('skip_fields')
                    ->scalarPrototype()->end()
                    ->defaultValue([])
                    ->info('Field names that never land in payloads (credential material, per-use bookkeeping).')
                ->end()
            ->end();
    }

    /**
     * @param array<string, mixed> $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $container->services()
            ->set(AuditTrailRecorder::class)
            ->args([
                service($config['writer']),
                service($config['describer']),
                $config['skip_fields'],
            ])
            ->tag('doctrine.event_listener', ['event' => 'onFlush'])
            ->tag('doctrine.event_listener', ['event' => 'postFlush']);
    }
}

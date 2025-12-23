<?php

namespace Webgiciel2\AppUploadsBundle\DependencyInjection;

use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;

class Configuration implements ConfigurationInterface
{
    public function getConfigTreeBuilder(): TreeBuilder
    {
        $treeBuilder = new TreeBuilder('app_uploads');

        $treeBuilder->getRootNode()
            ->children()
                ->scalarNode('public_dir')->defaultValue('public')->end()
                ->scalarNode('upload_base_path')->defaultValue('/docs/upload')->end()
                ->arrayNode('sizes')
                    ->children()
                        ->integerNode('ordi')->defaultValue(1920)->end()
                        ->integerNode('ipad')->defaultValue(1024)->end()
                        ->integerNode('tel')->defaultValue(640)->end()
                    ->end()
                ->end()
            ->end();

        return $treeBuilder;
    }
}
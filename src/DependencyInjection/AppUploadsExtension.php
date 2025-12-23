<?php

namespace Webgiciel2\AppUploadsBundle\DependencyInjection;

use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;

class AppUploadsExtension extends Extension
{
    public function load(array $configs, ContainerBuilder $container): void
    {
        $configuration = new Configuration();
        $config = $this->processConfiguration($configuration, $configs);

        $container->setParameter('app_uploads.public_dir', $config['public_dir']);
        $container->setParameter('app_uploads.upload_base_path', $config['upload_base_path']);
        $container->setParameter('app_uploads.sizes', $config['sizes']);

        $container->register('webgiciel2.app_uploads', \Webgiciel2\AppUploadsBundle\Service\AppUploads::class)
            ->setArguments([
                '%kernel.project_dir%',
                '%app_uploads.public_dir%',
                '%app_uploads.upload_base_path%',
                '%app_uploads.sizes%',
            ])
            ->setAutowired(true)
            ->setPublic(true);
    }
}
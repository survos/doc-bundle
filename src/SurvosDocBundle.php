<?php

declare(strict_types=1);

namespace Survos\DocBundle;

use Doctrine\ORM\EntityManagerInterface;
use Survos\DocBundle\Screenshot\DisableProfilerForScreenshots;
use Survos\DocBundle\Screenshot\ScreenshotCollector;
use Survos\DocBundle\Screenshot\ScreenshotManifest;
use Survos\DocBundle\Screenshot\Screenshotter;
use Survos\DocBundle\Service\EntityDocCollector;
use Survos\DocBundle\Twig\TwigExtension;
use Survos\FieldBundle\Registry\EntityMetaRegistry;
use Survos\Kit\AbstractSurvosBundle;
use Survos\Kit\Routing\ConfigurableRoutesInterface;
use Survos\Kit\Traits\HasConfigurableRoutes;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;

// Symfony\Component\HttpKernel\Bundle\Bundle <-- Flex auto-registration marker (see Survos\Kit\AbstractSurvosBundle)
class SurvosDocBundle extends AbstractSurvosBundle implements ConfigurableRoutesInterface
{
    use HasConfigurableRoutes;

    protected string $extensionAlias = 'survos_doc';

    public function configure(DefinitionConfigurator $definition): void
    {
        $children = $definition->rootNode()->children();
        $this->addRouteOptions($children, '/doc');
        $children
            ->scalarNode('user_provider')->defaultValue(null)->end()
            ->scalarNode('user_class')->defaultValue('App\\Entity\\User')->end()
            ->scalarNode('screenshot_dir')->defaultValue('%kernel.project_dir%/public/screenshots')
                ->info('Where doc:screenshots writes the images and screenshots.json; the gallery needs it under public/.')
            ->end()
            ->scalarNode('chrome_binary')->defaultValue('%env(default::CHROME_PATH)%')
                ->info('Chrome or Chromium for screenshots; empty finds the installed one.')
            ->end()
            // What to document. Each section names the namespaces (or exact command/workflow
            // names) to include; an empty include list means "all". More sections (workflow,
            // …) will be added here as doc-bundle grows.
            ->arrayNode('console')
                ->addDefaultsIfNotSet()
                ->children()
                    ->arrayNode('include')
                        ->scalarPrototype()->end()
                    ->end()
                ->end()
            ->end()
        ->end();
    }

    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        // AbstractSurvosBundle auto-registers src/Command/ and src/Controller/
        // (autowire + autoconfigure), so commands and controllers wire themselves
        // up — no per-class registration. They read config via #[Autowire] on the
        // parameters below.
        parent::loadExtension($config, $container, $builder);

        $builder->setParameter('survos_doc.console.include', $config['console']['include'] ?? []);

        // TwigExtension lives in src/Twig (outside the auto-scanned dirs), so it
        // still needs an explicit definition.
        $builder
            ->autowire('survos.doc_twig', TwigExtension::class)
            ->addTag('twig.extension')
            ->setArgument('$config', $config);

        // Screenshots (doc:screenshot, doc:screenshots and the gallery); src/Screenshot is not auto-scanned.
        $builder->autowire(Screenshotter::class)->setArgument('$chromeBinary', $config['chrome_binary']);
        $builder->autowire(ScreenshotCollector::class);
        $builder->autowire(ScreenshotManifest::class)
            ->setArgument('$dir', $config['screenshot_dir'])
            ->setArgument('$publicDir', '%kernel.project_dir%/public');
        $builder->register(DisableProfilerForScreenshots::class, DisableProfilerForScreenshots::class)
            ->setArgument('$profiler', new Reference('profiler', ContainerInterface::NULL_ON_INVALID_REFERENCE))
            ->addTag('kernel.event_listener', ['event' => 'kernel.request', 'priority' => 1024]);

        // Used by doc:entities / doc:readme. The EntityManager, field-bundle's registry and
        // PropertyInfo are optional (null when the app lacks them), so
        // the bundle never breaks an app that lacks them.
        $builder->autowire(EntityDocCollector::class)
            ->setArgument('$em', new Reference(EntityManagerInterface::class, ContainerInterface::NULL_ON_INVALID_REFERENCE))
            ->setArgument('$registry', new Reference(EntityMetaRegistry::class, ContainerInterface::NULL_ON_INVALID_REFERENCE))
            ->setArgument('$descriptions', new Reference('property_info', ContainerInterface::NULL_ON_INVALID_REFERENCE));
    }
}

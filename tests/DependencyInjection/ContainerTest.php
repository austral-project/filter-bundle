<?php

/*
 * This file is part of the Austral Filter Bundle package.
 *
 * (c) Austral <support@austral.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Austral\FilterBundle\Tests\Column;

namespace Austral\FilterBundle\Tests\DependencyInjection;

use Austral\FilterBundle\DependencyInjection\AustralFilterExtension;
use Austral\FilterBundle\Doctrine\DoctrineFilterApplier;
use Austral\FilterBundle\Form\FilterFormFactory;
use Austral\FilterBundle\Form\FilterFormType;
use Austral\FilterBundle\Handler\FilterHandler;
use Austral\FilterBundle\Mapper\FilterMapperFactory;
use Austral\FilterBundle\View\FilterViewBuilder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\Forms;

/**
 * The services are defined explicitly: a missing or misnamed argument only shows up when the container
 * is compiled or the service is created. This test loads the extension, compiles the container and
 * creates every service of the bundle.
 */
final class ContainerTest extends TestCase
{
  /**
   * Public aliases: the supported way to get a service from the container.
   */
  private const array PUBLIC_ALIASES = [
    'austral.filter.doctrine_applier' => DoctrineFilterApplier::class,
    'austral.filter.handler' => FilterHandler::class,
    'austral.filter.mapper_factory' => FilterMapperFactory::class,
    'austral.filter.view_builder' => FilterViewBuilder::class,
  ];

  /**
   * @return iterable<string, array{class-string}>
   */
  public static function serviceIds(): iterable
  {
    foreach (self::bundleServices() as $class)
    {
      yield $class => [$class];
    }
  }

  /**
   * @param class-string $class
   */
  #[DataProvider('serviceIds')]
  public function testEveryServiceCanBeCreated(string $class): void
  {
    self::assertInstanceOf($class, self::compiledContainer()->get($class));
  }

  public function testTheBundleDefinesNoOtherService(): void
  {
    $ids = [];
    foreach (self::loadExtension()->getDefinitions() as $id => $definition)
    {
      if (str_starts_with($id, 'Austral\\FilterBundle\\'))
      {
        $ids[] = $id;
      }
    }
    sort($ids);

    $expected = self::bundleServices();
    sort($expected);

    self::assertSame($expected, $ids);
  }

  public function testOnlyTheDocumentedAliasesArePublic(): void
  {
    $container = self::loadExtension();

    foreach ($container->getDefinitions() as $id => $definition)
    {
      if (str_starts_with($id, 'Austral\\FilterBundle\\'))
      {
        self::assertFalse($definition->isPublic(), \sprintf('The service "%s" must be private.', $id));
        self::assertFalse($definition->isAutowired(), \sprintf('The service "%s" must not be autowired.', $id));
        self::assertFalse($definition->isAutoconfigured(), \sprintf('The service "%s" must not be autoconfigured.', $id));
      }
    }

    $aliases = [];
    foreach ($container->getAliases() as $id => $alias)
    {
      if (str_starts_with($id, 'austral.filter'))
      {
        $aliases[$id] = (string) $alias;
        self::assertTrue($alias->isPublic(), \sprintf('The alias "%s" must be public.', $id));
      }
    }
    ksort($aliases);

    self::assertSame(self::PUBLIC_ALIASES, $aliases);
  }

  public function testTheFormTypeIsTagged(): void
  {
    self::assertSame([[]], self::loadExtension()->getDefinition(FilterFormType::class)->getTag('form.type'));
  }

  public function testTheHandlerUsesTheFormFactoryOfTheApplication(): void
  {
    $handler = self::compiledContainer()->get(FilterHandler::class);
    $formFactory = new \ReflectionProperty(FilterHandler::class, 'formFactory')->getValue($handler);

    self::assertInstanceOf(FilterFormFactory::class, $formFactory);
    self::assertInstanceOf(FormFactoryInterface::class, new \ReflectionProperty(FilterFormFactory::class, 'formFactory')->getValue($formFactory));
  }

  /**
   * @return list<class-string>
   */
  private static function bundleServices(): array
  {
    return [
      FilterMapperFactory::class,
      FilterFormType::class,
      FilterFormFactory::class,
      FilterHandler::class,
      DoctrineFilterApplier::class,
      FilterViewBuilder::class,
    ];
  }

  /**
   * The services that the bundle needs from the application are added as minimal definitions.
   *
   * @return ContainerBuilder
   */
  private static function loadExtension(): ContainerBuilder
  {
    $container = new ContainerBuilder();
    $container->setDefinition('event_dispatcher', new Definition(EventDispatcher::class));
    $container->setDefinition('form.factory', new Definition(FormFactoryInterface::class)->setFactory([Forms::class, 'createFormFactory']));
    new AustralFilterExtension()->load([], $container);

    return $container;
  }

  /**
   * @return ContainerBuilder
   */
  private static function compiledContainer(): ContainerBuilder
  {
    $container = self::loadExtension();
    self::makePublic($container);
    $container->compile();

    return $container;
  }

  /**
   * @param ContainerBuilder $container
   *
   * @return void
   */
  private static function makePublic(ContainerBuilder $container): void
  {
    foreach ($container->getDefinitions() as $id => $definition)
    {
      if (str_starts_with($id, 'Austral\\FilterBundle\\'))
      {
        $definition->setPublic(true);
      }
    }
  }
}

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

namespace Austral\FilterBundle\Tests\Mapper;

use Austral\FilterBundle\Event\FilterEvents;
use Austral\FilterBundle\Event\FilterMapperEvent;
use Austral\FilterBundle\Filter\TextFilter;
use Austral\FilterBundle\Mapper\FilterMapper;
use Austral\FilterBundle\Mapper\FilterMapperFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;

final class FilterMapperTest extends TestCase
{
  public function testTheDefaults(): void
  {
    $mapper = new FilterMapper('articles');

    self::assertSame('articles', $mapper->getName());
    self::assertSame(['parameter' => 'filters', 'translation_domain' => 'messages', 'reset_parameters' => ['page']], $mapper->getOptions());
    self::assertSame([], $mapper->getGroups());
  }

  public function testTheGroups(): void
  {
    $mapper = new FilterMapper('pages');
    $default = $mapper->filter()->add(new TextFilter('name'))->end()->filter('homepage', 'filters.homepage')->add(new TextFilter('name'))->end()->get('default');

    self::assertSame(['default', 'homepage'], array_keys($mapper->getGroups()));
    self::assertSame($default, $mapper->filter('default'));
    self::assertSame('filters.title', $default->getLabel());
    self::assertSame('filters.homepage', $mapper->get('homepage')->getLabel());
    self::assertSame('filters.other', $mapper->filter('default', 'filters.other')->getLabel());
    self::assertTrue($mapper->has('homepage'));
    $mapper->remove('homepage');
    self::assertFalse($mapper->has('homepage'));
  }

  public function testTheFilters(): void
  {
    $name = new TextFilter('name');
    $group = new FilterMapper('pages')->filter()->add($name)->add(new TextFilter('secret', ['visible' => false]));

    self::assertTrue($group->has('name'));
    self::assertSame($name, $group->get('name'));
    self::assertSame(['name', 'secret'], array_keys($group->getFilters()));
    self::assertSame(['name'], array_keys($group->getVisibleFilters()));
    $group->remove('name');
    self::assertFalse($group->has('name'));
  }

  public function testAFilterIsAddedOnce(): void
  {
    $this->expectException(\LogicException::class);
    $this->expectExceptionMessage('The filter group "default" already has a filter "name".');
    new FilterMapper('pages')->filter()->add(new TextFilter('name'))->add(new TextFilter('name'));
  }

  public function testGetAnUnknownFilter(): void
  {
    $this->expectException(\InvalidArgumentException::class);
    new FilterMapper('pages')->filter()->get('name');
  }

  public function testGetAnUnknownGroup(): void
  {
    $this->expectException(\InvalidArgumentException::class);
    new FilterMapper('pages')->get('default');
  }

  /**
   * @return iterable<string, array{string}>
   */
  public static function invalidGroupNames(): iterable
  {
    yield 'dash' => ['home-page'];
    yield 'bracket' => ['a[b]'];
    yield 'empty' => [''];
  }

  #[DataProvider('invalidGroupNames')]
  public function testTheGroupNameIsAParameterName(string $name): void
  {
    $this->expectException(\InvalidArgumentException::class);
    new FilterMapper('pages')->filter($name);
  }

  public function testTheNameIsADomIdPrefix(): void
  {
    $this->expectException(\InvalidArgumentException::class);
    new FilterMapper('my pages');
  }

  public function testTheParameterIsChecked(): void
  {
    $this->expectException(InvalidOptionsException::class);
    new FilterMapper('pages', ['parameter' => 'filters[]']);
  }

  public function testGetAnUnknownOption(): void
  {
    $this->expectException(\InvalidArgumentException::class);
    new FilterMapper('pages')->getOption('session');
  }

  public function testTheFactory(): void
  {
    $calls = [];
    $dispatcher = new EventDispatcher();
    $dispatcher->addListener(FilterEvents::CONFIGURE_BEFORE, static function (FilterMapperEvent $event) use (&$calls): void {
      $calls[] = 'before:'.implode(',', array_keys($event->getMapper()->getGroups()));
    });
    $dispatcher->addListener(FilterEvents::CONFIGURE_AFTER, static function (FilterMapperEvent $event) use (&$calls): void {
      $calls[] = 'after:'.implode(',', array_keys($event->getMapper()->filter()->getFilters()));
    });

    $mapper = new FilterMapperFactory($dispatcher)->create('pages', ['translation_domain' => 'austral'], static function (FilterMapper $mapper) use (&$calls): void {
      $calls[] = 'configure';
      $mapper->filter()->add(new TextFilter('name'));
    });

    self::assertSame(['before:', 'configure', 'after:name'], $calls);
    self::assertSame('austral', $mapper->getOption('translation_domain'));
    self::assertSame([], new FilterMapperFactory(new EventDispatcher())->create('pages')->getGroups());
  }
}

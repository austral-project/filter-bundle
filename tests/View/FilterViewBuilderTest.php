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

namespace Austral\FilterBundle\Tests\View;

use Austral\FilterBundle\Filter\BooleanFilter;
use Austral\FilterBundle\Filter\ChoiceFilter;
use Austral\FilterBundle\Filter\RangeFilter;
use Austral\FilterBundle\Filter\TextFilter;
use Austral\FilterBundle\Form\FilterFormFactory;
use Austral\FilterBundle\Handler\FilterHandler;
use Austral\FilterBundle\Mapper\FilterMapper;
use Austral\FilterBundle\Tests\Fixtures\FormFactory;
use Austral\FilterBundle\View\FilterViewBuilder;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Form\FormView;
use Symfony\Component\HttpFoundation\Request;

final class FilterViewBuilderTest extends TestCase
{
  public function testTheView(): void
  {
    $views = $this->build('/admin/pages?sort=name&page=3&filters[homepage][name]=home&filters[default][name]=hello&filters[default][enabled]=0&filters[default][created_from]=01/11/2026&filters[default][created_to]=30/11/2026&filters[default][status][]=draft&filters[default][status][]=published');

    self::assertSame(['default', 'homepage'], array_keys($views));
    $view = $views['default'];
    self::assertSame('default', $view['name']);
    self::assertSame('pages-filter-default', $view['id']);
    self::assertSame('filters.title', $view['label']);
    self::assertSame('austral', $view['translation_domain']);
    self::assertInstanceOf(FormView::class, $view['form']);
    self::assertSame('/admin/pages', $view['action']);
    self::assertTrue($view['has_values']);
    self::assertSame([['name' => 'sort', 'value' => 'name'], ['name' => 'filters[homepage][name]', 'value' => 'home']], $view['preserved']);
    self::assertSame('/admin/pages?'.http_build_query(['sort' => 'name', 'filters' => ['homepage' => ['name' => 'home']]]), $view['clear_url']);

    self::assertSame(['name', 'enabled', 'created', 'created', 'status'], array_column($view['active'], 'filter'));
    self::assertSame(['fields' => ['name'], 'label' => 'fields.name.entitled', 'value' => 'hello', 'translate_value' => false], array_intersect_key($view['active'][0], array_flip(['fields', 'label', 'value', 'translate_value'])));
    self::assertSame('filter.boolean.no', $view['active'][1]['value']);
    self::assertSame(['fields.created.from.entitled', 'fields.created.to.entitled'], [$view['active'][2]['label'], $view['active'][3]['label']]);
    self::assertSame(['Draft', 'Published'], $view['active'][4]['value']);

    parse_str((string) parse_url($view['active'][2]['remove_url'], \PHP_URL_QUERY), $query);
    self::assertSame(['name' => 'hello', 'enabled' => '0', 'created_to' => '30/11/2026', 'status' => ['draft', 'published']], $query['filters']['default']);
    self::assertSame('name', $query['sort']);
    self::assertArrayNotHasKey('page', $query);

    parse_str((string) parse_url($view['active'][0]['remove_url'], \PHP_URL_QUERY), $query);
    self::assertArrayNotHasKey('name', $query['filters']['default']);
    self::assertSame('home', $query['filters']['homepage']['name']);

    self::assertSame([['name' => 'sort', 'value' => 'name'], ['name' => 'filters[default][name]', 'value' => 'hello'], ['name' => 'filters[default][enabled]', 'value' => '0'], ['name' => 'filters[default][created_from]', 'value' => '01/11/2026'], ['name' => 'filters[default][created_to]', 'value' => '30/11/2026'], ['name' => 'filters[default][status][0]', 'value' => 'draft'], ['name' => 'filters[default][status][1]', 'value' => 'published']], $views['homepage']['preserved']);
  }

  public function testRemovingTheLastValueGivesTheBareUrl(): void
  {
    $views = $this->build('/admin/pages?filters[default][name]=hello');

    self::assertSame('/admin/pages', $views['default']['active'][0]['remove_url']);
    self::assertSame('/admin/pages', $views['default']['clear_url']);
    self::assertSame([], $views['default']['preserved']);
    self::assertSame([], $views['homepage']['active']);
    self::assertFalse($views['homepage']['has_values']);
  }

  public function testInvalidValuesAreNotShown(): void
  {
    $views = $this->build('/admin/pages?filters[default][enabled]=maybe');

    self::assertSame([], $views['default']['active']);
    self::assertFalse($views['default']['has_values']);
  }

  /**
   * @return array<string, array<string, mixed>>
   */
  private function build(string $uri): array
  {
    $mapper = new FilterMapper('pages', ['translation_domain' => 'austral']);
    $mapper->filter()
      ->add(new TextFilter('name'))
      ->add(new BooleanFilter('enabled'))
      ->add(new RangeFilter('created'))
      ->add(new ChoiceFilter('status', ['choices' => ['Draft' => 'draft', 'Published' => 'published'], 'multiple' => true]));
    $mapper->filter('homepage')->add(new TextFilter('name'));
    $request = Request::create($uri);
    $state = new FilterHandler(new FilterFormFactory(FormFactory::create()), new EventDispatcher())->handle($mapper, $request);

    return new FilterViewBuilder()->build($state, $request);
  }
}

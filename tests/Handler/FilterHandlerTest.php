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

namespace Austral\FilterBundle\Tests\Handler;

use Austral\FilterBundle\Criteria\Criterion;
use Austral\FilterBundle\Criteria\Operator;
use Austral\FilterBundle\Doctrine\DoctrineFilterApplier;
use Austral\FilterBundle\Event\CriteriaEvent;
use Austral\FilterBundle\Event\FilterEvents;
use Austral\FilterBundle\Filter\BooleanFilter;
use Austral\FilterBundle\Filter\ChoiceFilter;
use Austral\FilterBundle\Filter\DateFilter;
use Austral\FilterBundle\Filter\EntityFilter;
use Austral\FilterBundle\Filter\EnumFilter;
use Austral\FilterBundle\Filter\ExistsFilter;
use Austral\FilterBundle\Filter\NumberFilter;
use Austral\FilterBundle\Filter\PeriodFilter;
use Austral\FilterBundle\Filter\RangeFilter;
use Austral\FilterBundle\Filter\SearchFilter;
use Austral\FilterBundle\Filter\TextFilter;
use Austral\FilterBundle\Form\FilterFormFactory;
use Austral\FilterBundle\Handler\FilterHandler;
use Austral\FilterBundle\Handler\FilterState;
use Austral\FilterBundle\Mapper\FilterMapper;
use Austral\FilterBundle\Tests\Fixtures\ArticleStatus;
use Austral\FilterBundle\Tests\Fixtures\Entity\Article;
use Austral\FilterBundle\Tests\Fixtures\Entity\Category;
use Austral\FilterBundle\Tests\Fixtures\Entity\Tag;
use Austral\FilterBundle\Tests\Fixtures\EntityManagerFactory;
use Austral\FilterBundle\Tests\Fixtures\FormFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\Request;

/**
 * From the query parameters to the filtered items: forms, values, criteria and Doctrine.
 */
final class FilterHandlerTest extends TestCase
{
  private EntityManagerInterface $entityManager;

  private EventDispatcher $dispatcher;

  private FilterHandler $handler;

  private Category $sport;

  protected function setUp(): void
  {
    $this->entityManager = EntityManagerFactory::create();
    $this->dispatcher = new EventDispatcher();
    $this->handler = new FilterHandler(new FilterFormFactory(FormFactory::create($this->entityManager)), $this->dispatcher);
    $news = new Category('News');
    $this->sport = new Category('Sport');
    $this->entityManager->persist($news);
    $this->entityManager->persist($this->sport);
    foreach ([
      ['title' => 'Hello World', 'status' => 'published', 'enabled' => true, 'featured' => true, 'price' => 10, 'createdAt' => new \DateTimeImmutable('2026-11-25 14:30:00'), 'category' => $news],
      ['title' => 'Hello Sport', 'status' => 'draft', 'enabled' => false, 'featured' => false, 'price' => 20, 'createdAt' => new \DateTimeImmutable('2026-11-26 09:00:00'), 'category' => $this->sport],
      ['title' => 'Other', 'status' => 'draft', 'enabled' => false, 'featured' => null, 'price' => 30, 'createdAt' => new \DateTimeImmutable('2026-11-27 09:00:00')],
    ] as $index => $values)
    {
      $article = Article::create($values);
      if (2 === $index)
      {
        $tag = new Tag('symfony');
        $this->entityManager->persist($tag);
        $article->tags->add($tag);
      }
      $this->entityManager->persist($article);
    }
    $this->entityManager->flush();
    $this->entityManager->clear();
  }

  public function testNoParameter(): void
  {
    $state = $this->handle('/articles');

    self::assertSame([], $state->getValues());
    self::assertFalse($state->hasValues());
    self::assertSame([], $state->getCriteria());
    self::assertSame(['Hello World', 'Hello Sport', 'Other'], $this->titles($state));
  }

  public function testText(): void
  {
    $state = $this->handle('/articles?filters[default][title]=%20hello%20');

    self::assertSame(['title' => 'hello'], $state->getValues());
    self::assertSame(['Hello World', 'Hello Sport'], $this->titles($state));
  }

  public function testChoice(): void
  {
    self::assertSame(['Hello Sport', 'Other'], $this->titles($this->handle('/articles?filters[default][status]=draft')));
  }

  public function testAnUnknownChoiceIsIgnored(): void
  {
    $state = $this->handle('/articles?filters[default][status]=archived&filters[default][title]=hello');

    self::assertSame(['title' => 'hello'], $state->getValues());
    self::assertSame(['Hello World', 'Hello Sport'], $this->titles($state));
  }

  public function testBoolean(): void
  {
    self::assertSame(['Hello Sport', 'Other'], $this->titles($this->handle('/articles?filters[default][enabled]=0')));
    self::assertSame(['Hello World'], $this->titles($this->handle('/articles?filters[default][enabled]=1')));
    self::assertSame(['Other'], $this->titles($this->handle('/articles?filters[default][featured]=empty')));
    self::assertSame(['Hello Sport'], $this->titles($this->handle('/articles?filters[default][featured]=0')));
  }

  public function testDate(): void
  {
    $state = $this->handle('/articles?filters[default][createdAt]=25/11/2026');

    self::assertEquals(['createdAt' => new \DateTimeImmutable('2026-11-25 00:00:00')], $state->getValues());
    self::assertSame(['Hello World'], $this->titles($state));
  }

  public function testAMalformedDateIsIgnored(): void
  {
    $state = $this->handle('/articles?filters[default][createdAt]=2026-13-45');

    self::assertSame([], $state->getValues());
    self::assertCount(3, $this->titles($state));
  }

  public function testRanges(): void
  {
    $state = $this->handle('/articles?filters[default][price_from]=15&filters[default][created_from]=26/11/2026&filters[default][created_to]=27/11/2026');

    self::assertEquals([
      'created' => ['from' => new \DateTimeImmutable('2026-11-26'), 'to' => new \DateTimeImmutable('2026-11-27')],
      'price' => ['from' => 15, 'to' => null],
    ], $state->getValues());
    self::assertSame(['Hello Sport', 'Other'], $this->titles($state));
    self::assertSame(['Hello World', 'Hello Sport'], $this->titles($this->handle('/articles?filters[default][price_to]=20')));
  }

  public function testEntity(): void
  {
    $state = $this->handle('/articles?filters[default][category]='.$this->sport->id);

    self::assertInstanceOf(Category::class, $state->getValue('default', 'category'));
    self::assertSame(['Hello Sport'], $this->titles($state));
  }

  public function testAnUnknownEntityIsIgnored(): void
  {
    self::assertSame([], $this->handle('/articles?filters[default][category]=999')->getValues());
  }

  public function testInvalidParametersAreIgnored(): void
  {
    self::assertSame([], $this->handle('/articles?filters=abc')->getValues());
    self::assertSame([], $this->handle('/articles?filters[default]=abc')->getValues());
    self::assertSame([], $this->handle('/articles?filters[default][title][]=a')->getValues());
  }

  public function testAnUnknownFilterIsIgnored(): void
  {
    $state = $this->handle('/articles?filters[default][removed]=a&filters[default][old][]=b&filters[default][title]=hello&filters[default][status]=draft');

    self::assertSame(['title' => 'hello', 'status' => 'draft'], $state->getValues());
    self::assertSame(['Hello Sport'], $this->titles($state));
    self::assertTrue($state->getForm()->isValid());
    self::assertCount(0, $state->getForm()->getErrors(true));
  }

  public function testAnInvalidValueIsStillAnError(): void
  {
    $state = $this->handle('/articles?filters[default][removed]=a&filters[default][enabled]=maybe&filters[default][createdAt]=2026-13-45&filters[default][title]=hello');
    $form = $state->getForm();

    self::assertFalse($form->isValid());
    self::assertCount(1, $form->get('default')->get('enabled')->getErrors());
    self::assertCount(1, $form->get('default')->get('createdAt')->getErrors());
    self::assertCount(2, $form->getErrors(true), 'No error for the unknown filter.');
    self::assertSame(['title' => 'hello'], $state->getValues());
  }

  public function testATextOnANumber(): void
  {
    foreach (['Zero' => 0, 'Six' => 6, 'Sixteen' => 16] as $title => $price)
    {
      $this->entityManager->persist(Article::create(['title' => $title, 'price' => $price]));
    }
    $this->entityManager->flush();
    $mapper = new FilterMapper('articles');
    $mapper->filter()
      ->add(new TextFilter('price'))
      ->add(new TextFilter('strict', ['property_path' => 'price', 'operator' => TextFilter::EQUAL, 'case_sensitive' => true]))
      ->add(new SearchFilter('search', ['properties' => ['title', 'price']]));
    $titles = fn (string $query): array => $this->titles($this->handler->handle($mapper, Request::create("/articles?{$query}")));

    self::assertSame(['Six', 'Sixteen'], $titles('filters[default][price]=6'));
    self::assertSame(['Six'], $titles('filters[default][strict]=6'));
    self::assertSame([], $titles('filters[default][strict]=abc'));
    self::assertSame(['Six', 'Sixteen'], $titles('filters[default][search]=6'));
    self::assertSame(['Other'], $titles('filters[default][search]=other'), 'A text does not find the number 0.');
  }

  public function testTheActiveValuesAreShownAsInTheFields(): void
  {
    $mapper = new FilterMapper('articles');
    $mapper->filter()
      ->add(new EntityFilter('category', ['class' => Category::class, 'choice_label' => static fn (Category $category, int $key, string $value): string => "{$category->name} ({$value})"]))
      ->add(new DateFilter('createdAt'))
      ->add(new DateFilter('iso', ['property_path' => 'createdAt', 'field_options' => ['date_format' => 'yyyy-MM-dd']]));

    $state = $this->handler->handle($mapper, Request::create("/articles?filters[default][category]={$this->sport->id}&filters[default][createdAt]=26/11/2026&filters[default][iso]=2026-11-26"));
    $view = $state->getForm()->createView()['default'];
    $active = static fn (string $filter): mixed => $mapper->filter()->getVisibleFilters()[$filter]->display($state->getValue('default', $filter))[0]['value'];

    self::assertSame(['Hello Sport'], $this->titles($state));
    self::assertContains("Sport ({$this->sport->id})", array_column($view['category']->vars['choices'], 'label'));
    self::assertSame("Sport ({$this->sport->id})", $active('category'));
    self::assertSame('26/11/2026', $view['createdAt']->vars['value']);
    self::assertSame('26/11/2026', $active('createdAt'));
    self::assertSame('2026-11-26', $view['iso']->vars['value']);
    self::assertSame('2026-11-26', $active('iso'));
  }

  public function testHiddenFiltersAreNotRead(): void
  {
    $mapper = new FilterMapper('articles');
    $mapper->filter()->add(new TextFilter('title', ['visible' => false]));

    $state = $this->handler->handle($mapper, Request::create('/articles?filters[default][title]=hello'));

    self::assertSame([], $state->getValues());
    self::assertFalse($state->getForm()->get('default')->has('title'));
  }

  public function testTheGroupsAreIndependent(): void
  {
    $mapper = $this->mapper();
    $mapper->filter('homepage')->add(new TextFilter('title'));

    $state = $this->handler->handle($mapper, Request::create('/articles?filters[homepage][title]=world&filters[default][status]=draft'));

    self::assertSame(['status' => 'draft'], $state->getValues());
    self::assertSame(['title' => 'world'], $state->getValues('homepage'));
    self::assertCount(1, $state->getCriteria('homepage'));
  }

  public function testAnotherParameterName(): void
  {
    $mapper = new FilterMapper('articles', ['parameter' => 'search']);
    $mapper->filter()->add(new TextFilter('title'));

    $state = $this->handler->handle($mapper, Request::create('/articles?search[default][title]=world&filters[default][title]=sport'));

    self::assertSame(['title' => 'world'], $state->getValues());
    self::assertSame('search', $state->getForm()->getName());
  }

  public function testTheCriteriaEvent(): void
  {
    $this->dispatcher->addListener(FilterEvents::CRITERIA, static function (CriteriaEvent $event): void {
      self::assertSame('articles', $event->getMapper()->getName());
      self::assertSame('default', $event->getGroup()->getName());
      self::assertSame(['title' => 'hello'], $event->getValues());
      $event->addCriterion(new Criterion('enabled', Operator::EQUAL, true));
    });

    self::assertSame(['Hello World'], $this->titles($this->handle('/articles?filters[default][title]=hello')));
  }

  public function testTheOtherFilters(): void
  {
    $mapper = new FilterMapper('articles');
    $mapper->filter()
      ->add(new SearchFilter('search', ['properties' => ['title', 'tags.name']]))
      ->add(new EnumFilter('status', ['enum' => ArticleStatus::class]))
      ->add(new NumberFilter('price', ['operator' => '>=']))
      ->add(new ExistsFilter('featured'))
      ->add(new ExistsFilter('tags'))
      ->add(new PeriodFilter('created', ['property_path' => 'createdAt', 'now' => static fn (): \DateTimeImmutable => new \DateTimeImmutable('2026-11-26 18:00:00')]));
    $titles = fn (string $query): array => $this->titles($this->handler->handle($mapper, Request::create("/articles?{$query}")));

    self::assertSame(['Hello Sport'], $titles('filters[default][search]=SPORT'));
    self::assertSame(['Other'], $titles('filters[default][search]=symf'), 'found by its tag');
    self::assertSame(['Hello World', 'Hello Sport', 'Other'], $titles('filters[default][search]=o'), 'title or tag, each item once');
    self::assertSame(['Hello World'], $titles('filters[default][status]=published'));
    self::assertSame([], $titles('filters[default][status]=archived'));
    self::assertSame(['Hello Sport', 'Other'], $titles('filters[default][price]=20'));
    self::assertSame(['Other'], $titles('filters[default][featured]=0'));
    self::assertSame(['Hello World', 'Hello Sport'], $titles('filters[default][featured]=1'));
    self::assertSame(['Other'], $titles('filters[default][tags]=1'));
    self::assertSame(['Hello World', 'Hello Sport'], $titles('filters[default][tags]=0'));
    self::assertSame(['Hello Sport'], $titles('filters[default][created]=today'));
    self::assertSame(['Hello World', 'Hello Sport', 'Other'], $titles('filters[default][created]=this_month'));
    self::assertSame(['Hello World'], $titles('filters[default][created]=yesterday'));
  }

  public function testAnUnknownGroup(): void
  {
    $this->expectException(\InvalidArgumentException::class);
    $this->handle('/articles')->getValues('homepage');
  }

  private function mapper(): FilterMapper
  {
    $mapper = new FilterMapper('articles');
    $mapper->filter()
      ->add(new TextFilter('title'))
      ->add(new ChoiceFilter('status', ['choices' => ['choices.draft' => 'draft', 'choices.published' => 'published']]))
      ->add(new BooleanFilter('enabled'))
      ->add(new BooleanFilter('featured', ['empty' => true]))
      ->add(new DateFilter('createdAt'))
      ->add(new RangeFilter('created', ['property_path' => 'createdAt']))
      ->add(new RangeFilter('price', ['type' => RangeFilter::TYPE_NUMBER]))
      ->add(new EntityFilter('category', ['class' => Category::class]));

    return $mapper;
  }

  private function handle(string $uri): FilterState
  {
    return $this->handler->handle($this->mapper(), Request::create($uri));
  }

  /**
   * @return list<string>
   */
  private function titles(FilterState $state, string $group = 'default'): array
  {
    $queryBuilder = $this->entityManager->createQueryBuilder()->select('root')->from(Article::class, 'root')->orderBy('root.id');
    new DoctrineFilterApplier()->apply($queryBuilder, $state->getCriteria($group));

    return array_map(static fn (Article $article): string => $article->title, $queryBuilder->getQuery()->getResult());
  }
}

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

namespace Austral\FilterBundle\Tests\Doctrine;

use Austral\FilterBundle\Criteria\ConditionInterface;
use Austral\FilterBundle\Criteria\CriteriaGroup;
use Austral\FilterBundle\Criteria\Criterion;
use Austral\FilterBundle\Criteria\Operator;
use Austral\FilterBundle\Doctrine\DoctrineFilterApplier;
use Austral\FilterBundle\Tests\Fixtures\Entity\Article;
use Austral\FilterBundle\Tests\Fixtures\Entity\Category;
use Austral\FilterBundle\Tests\Fixtures\Entity\Comment;
use Austral\FilterBundle\Tests\Fixtures\Entity\Tag;
use Austral\FilterBundle\Tests\Fixtures\EntityManagerFactory;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The criteria applied to real queries on an in-memory SQLite database.
 */
final class DoctrineFilterApplierTest extends TestCase
{
  private EntityManagerInterface $entityManager;

  private DoctrineFilterApplier $applier;

  private Category $news;

  private Category $sport;

  private Tag $php;

  private Tag $symfony;

  protected function setUp(): void
  {
    $this->entityManager = EntityManagerFactory::create();
    $this->applier = new DoctrineFilterApplier();
    $root = new Category('Root');
    $this->news = new Category('News');
    $this->news->parent = $root;
    $this->sport = new Category('Sport');
    foreach ([$root, $this->news, $this->sport] as $category)
    {
      $this->entityManager->persist($category);
    }
    $articles = [
      ['title' => 'Hello World', 'status' => 'published', 'enabled' => true, 'featured' => true, 'price' => 10, 'createdAt' => new \DateTimeImmutable('2026-11-25 14:30:00'), 'publishedOn' => new \DateTime('2026-11-25'), 'category' => $this->news],
      ['title' => '100% pure', 'status' => 'draft', 'enabled' => false, 'featured' => false, 'price' => 20, 'createdAt' => new \DateTimeImmutable('2026-11-26 00:00:00'), 'publishedOn' => new \DateTime('2026-11-26'), 'category' => $this->sport],
      ['title' => 'snake_case', 'status' => 'draft', 'enabled' => false, 'featured' => null, 'price' => 30, 'createdAt' => new \DateTimeImmutable('2026-11-24 23:59:59'), 'publishedOn' => null, 'category' => null],
    ];
    $this->php = new Tag('php');
    $this->symfony = new Tag('symfony');
    $this->entityManager->persist($this->php);
    $this->entityManager->persist($this->symfony);
    $tags = [[$this->php, $this->symfony], [], [$this->php]];
    $comments = [['bob', 'bob'], ['alice'], []];
    foreach ($articles as $index => $values)
    {
      $article = Article::create($values);
      foreach ($tags[$index] as $tag)
      {
        $article->tags->add($tag);
      }
      foreach ($comments[$index] as $author)
      {
        new Comment($article, $author);
      }
      $this->entityManager->persist($article);
    }
    $this->entityManager->flush();
    $this->entityManager->clear();
  }

  /**
   * @return iterable<string, array{list<ConditionInterface>, list<string>}>
   */
  public static function criteria(): iterable
  {
    yield 'no criterion' => [[], ['Hello World', '100% pure', 'snake_case']];
    yield 'equal' => [[new Criterion('status', Operator::EQUAL, 'draft')], ['100% pure', 'snake_case']];
    yield 'not equal' => [[new Criterion('status', Operator::NOT_EQUAL, 'draft')], ['Hello World']];
    yield 'equal case insensitive' => [[new Criterion('title', Operator::EQUAL, 'HELLO world', true)], ['Hello World']];
    yield 'equal case sensitive' => [[new Criterion('title', Operator::EQUAL, 'HELLO world')], []];
    yield 'like' => [[new Criterion('title', Operator::LIKE, '%o%', true)], ['Hello World']];
    yield 'like escapes %' => [[new Criterion('title', Operator::LIKE, '%'.DoctrineFilterApplier::escapeLike('0%').'%')], ['100% pure']];
    yield 'like escapes _' => [[new Criterion('title', Operator::LIKE, '%'.DoctrineFilterApplier::escapeLike('_').'%')], ['snake_case']];
    yield 'in' => [[new Criterion('price', Operator::IN, [10, 30])], ['Hello World', 'snake_case']];
    yield 'false is a value' => [[new Criterion('enabled', Operator::EQUAL, false)], ['100% pure', 'snake_case']];
    yield 'true' => [[new Criterion('enabled', Operator::EQUAL, true)], ['Hello World']];
    yield 'zero is a value' => [[new Criterion('price', Operator::GREATER, 0), new Criterion('price', Operator::LESS, 20)], ['Hello World']];
    yield 'is null' => [[new Criterion('featured', Operator::IS_NULL)], ['snake_case']];
    yield 'is not null' => [[new Criterion('featured', Operator::IS_NOT_NULL)], ['Hello World', '100% pure']];
    yield 'range' => [[new Criterion('price', Operator::GREATER_OR_EQUAL, 20), new Criterion('price', Operator::LESS_OR_EQUAL, 30)], ['100% pure', 'snake_case']];
    yield 'datetime: whole day' => [[
      new Criterion('createdAt', Operator::GREATER_OR_EQUAL, new \DateTimeImmutable('2026-11-25')),
      new Criterion('createdAt', Operator::LESS, new \DateTimeImmutable('2026-11-26')),
    ], ['Hello World']];
    yield 'date column with an immutable date' => [[
      new Criterion('publishedOn', Operator::GREATER_OR_EQUAL, new \DateTimeImmutable('2026-11-25')),
      new Criterion('publishedOn', Operator::LESS, new \DateTimeImmutable('2026-11-26')),
    ], ['Hello World']];
    yield 'association' => [[new Criterion('category.name', Operator::EQUAL, 'Sport')], ['100% pure']];
    yield 'two associations' => [[new Criterion('category.parent.name', Operator::EQUAL, 'Root')], ['Hello World']];
    yield 'association is null' => [[new Criterion('category', Operator::IS_NULL)], ['snake_case']];
    yield 'many-to-many field: found once' => [[new Criterion('tags.name', Operator::LIKE, '%p%')], ['Hello World', 'snake_case']];
    yield 'one-to-many field: found once' => [[new Criterion('comments.author', Operator::EQUAL, 'bob')], ['Hello World']];
    yield 'collection then single-valued' => [[new Criterion('comments.article.title', Operator::EQUAL, '100% pure')], ['100% pure']];
    yield 'collection is empty' => [[new Criterion('tags', Operator::IS_NULL)], ['100% pure']];
    yield 'collection is not empty' => [[new Criterion('comments', Operator::IS_NOT_NULL)], ['Hello World', '100% pure']];
    yield 'two collections' => [[new Criterion('tags.name', Operator::EQUAL, 'php'), new Criterion('comments.author', Operator::EQUAL, 'bob')], ['Hello World']];
    yield 'or' => [[CriteriaGroup::or(new Criterion('title', Operator::LIKE, '%case%'), new Criterion('status', Operator::EQUAL, 'published'))], ['Hello World', 'snake_case']];
    yield 'or with a collection' => [[CriteriaGroup::or(new Criterion('title', Operator::LIKE, '%pure%'), new Criterion('tags.name', Operator::EQUAL, 'symfony'))], ['Hello World', '100% pure']];
    yield 'and inside or' => [[CriteriaGroup::or(CriteriaGroup::and(new Criterion('enabled', Operator::EQUAL, false), new Criterion('price', Operator::EQUAL, 30)), new Criterion('price', Operator::EQUAL, 10))], ['Hello World', 'snake_case']];
  }

  /**
   * @param list<ConditionInterface> $criteria
   * @param list<string>             $expected
   */
  #[DataProvider('criteria')]
  public function testTheCriteria(array $criteria, array $expected): void
  {
    self::assertSame($expected, $this->titles($this->applier->apply($this->queryBuilder(), $criteria)));
  }

  public function testAnEntity(): void
  {
    $sport = $this->entityManager->find(Category::class, $this->sport->id);
    $news = $this->entityManager->find(Category::class, $this->news->id);

    self::assertSame(['100% pure'], $this->titles($this->applier->apply($this->queryBuilder(), [new Criterion('category', Operator::EQUAL, $sport)])));
    self::assertSame(['Hello World', '100% pure'], $this->titles($this->applier->apply($this->queryBuilder(), [new Criterion('category', Operator::IN, [$news, $sport])])));
  }

  public function testACollectionEntity(): void
  {
    $php = $this->entityManager->find(Tag::class, $this->php->id);
    $symfony = $this->entityManager->find(Tag::class, $this->symfony->id);

    self::assertSame(['Hello World', 'snake_case'], $this->titles($this->applier->apply($this->queryBuilder(), [new Criterion('tags', Operator::EQUAL, $php)])));
    self::assertSame(['Hello World', 'snake_case'], $this->titles($this->applier->apply($this->queryBuilder(), [new Criterion('tags', Operator::IN, [$php, $symfony])])));
  }

  public function testTheCountOfAFilterOnACollection(): void
  {
    $queryBuilder = $this->entityManager->createQueryBuilder()->select('COUNT(root.id)')->from(Article::class, 'root');

    $this->applier->apply($queryBuilder, [new Criterion('tags.name', Operator::IN, ['php', 'symfony'])]);

    self::assertSame(2, (int) $queryBuilder->getQuery()->getSingleScalarResult());
  }

  public function testTheParametersAreUnique(): void
  {
    $queryBuilder = $this->queryBuilder()->andWhere('root.price >= :austral_filter_p0')->setParameter('austral_filter_p0', 0);

    $this->applier->apply($queryBuilder, [new Criterion('price', Operator::GREATER_OR_EQUAL, 20)]);
    $this->applier->apply($queryBuilder, [new Criterion('price', Operator::LESS_OR_EQUAL, 20)]);

    self::assertCount(3, $queryBuilder->getParameters());
    self::assertSame(['100% pure'], $this->titles($queryBuilder));
  }

  public function testAnExistingJoinIsReused(): void
  {
    $queryBuilder = $this->queryBuilder()->leftJoin('root.category', 'category')->addSelect('category');

    $this->applier->apply($queryBuilder, [new Criterion('category.name', Operator::EQUAL, 'News'), new Criterion('category.name', Operator::NOT_EQUAL, 'Sport')]);

    self::assertCount(1, $queryBuilder->getDQLPart('join')['root']);
    self::assertStringContainsString('category.name = :austral_filter_p0', $queryBuilder->getDQL());
    self::assertSame(['Hello World'], $this->titles($queryBuilder));
  }

  public function testAJoinIsAddedOnce(): void
  {
    $queryBuilder = $this->queryBuilder();

    $this->applier->apply($queryBuilder, [new Criterion('category.name', Operator::NOT_EQUAL, 'Sport'), new Criterion('category.parent.name', Operator::EQUAL, 'Root')]);

    self::assertSame(['austral_filter_category', 'austral_filter_category_parent'], array_map(static fn ($join): string => (string) $join->getAlias(), $queryBuilder->getDQLPart('join')['root']));
    self::assertSame(['Hello World'], $this->titles($queryBuilder));
  }

  public function testAnAliasInUseIsNotTaken(): void
  {
    $queryBuilder = $this->entityManager->createQueryBuilder()->select('austral_filter_category')->from(Article::class, 'austral_filter_category')->orderBy('austral_filter_category.id');

    $this->applier->apply($queryBuilder, [new Criterion('category.name', Operator::EQUAL, 'Sport')]);

    self::assertStringContainsString('austral_filter_category_2.name', $queryBuilder->getDQL());
    self::assertSame(['100% pure'], $this->titles($queryBuilder));
  }

  public function testAnUnknownField(): void
  {
    $this->expectException(\InvalidArgumentException::class);
    $this->expectExceptionMessage('The property path "unknown" is invalid: "unknown" is not a field of "'.Article::class.'".');
    $this->applier->apply($this->queryBuilder(), [new Criterion('unknown', Operator::EQUAL, 'a')]);
  }

  public function testAnUnknownAssociation(): void
  {
    $this->expectException(\InvalidArgumentException::class);
    $this->expectExceptionMessage('"title" is not an association of "'.Article::class.'"');
    $this->applier->apply($this->queryBuilder(), [new Criterion('title.name', Operator::EQUAL, 'a')]);
  }

  public function testAQueryWithoutRoot(): void
  {
    $this->expectException(\LogicException::class);
    $this->applier->apply($this->entityManager->createQueryBuilder(), [new Criterion('title', Operator::EQUAL, 'a')]);
  }

  public function testEscapeLike(): void
  {
    self::assertSame('100!% !_ !!', DoctrineFilterApplier::escapeLike('100% _ !'));
  }

  private function queryBuilder(): QueryBuilder
  {
    return $this->entityManager->createQueryBuilder()->select('root')->from(Article::class, 'root')->orderBy('root.id');
  }

  /**
   * @return list<string>
   */
  private function titles(QueryBuilder $queryBuilder): array
  {
    return array_map(static fn (Article $article): string => $article->title, $queryBuilder->getQuery()->getResult());
  }
}

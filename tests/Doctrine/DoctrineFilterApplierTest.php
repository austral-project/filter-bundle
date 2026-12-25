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
use Austral\FilterBundle\Tests\Fixtures\ArticleStatus;
use Austral\FilterBundle\Tests\Fixtures\Entity\Article;
use Austral\FilterBundle\Tests\Fixtures\Entity\Category;
use Austral\FilterBundle\Tests\Fixtures\Entity\Comment;
use Austral\FilterBundle\Tests\Fixtures\Entity\Tag;
use Austral\FilterBundle\Tests\Fixtures\EntityManagerFactory;
use Doctrine\DBAL\Types\Types;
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

  /**
   * @return iterable<string, array{Criterion, list<string>}>
   */
  public static function textsInOtherFields(): iterable
  {
    yield 'like on an integer' => [new Criterion('price', Operator::LIKE, '%6%'), ['six', 'sixteen']];
    yield 'like on an integer, case insensitive' => [new Criterion('price', Operator::LIKE, '%6%', true), ['six', 'sixteen']];
    yield 'like on an integer, starts with' => [new Criterion('price', Operator::LIKE, '6%'), ['six']];
    yield 'like on an integer finds zero by its text' => [new Criterion('price', Operator::LIKE, '0'), ['zero']];
    yield 'like on an integer, not a number' => [new Criterion('price', Operator::LIKE, '%abc%'), []];
    yield 'equal on an integer, case insensitive' => [new Criterion('price', Operator::EQUAL, '6', true), ['six']];
    yield 'equal on an integer, case insensitive, not a number' => [new Criterion('price', Operator::EQUAL, 'ABC', true), []];
    yield 'strict equal on an integer, not a number' => [new Criterion('price', Operator::EQUAL, 'abc'), []];
    yield 'strict equal on an integer, starting with a number' => [new Criterion('price', Operator::EQUAL, '6abc'), []];
    yield 'strict equal on an integer, numeric text' => [new Criterion('price', Operator::EQUAL, '6'), ['six']];
    yield 'like on a datetime' => [new Criterion('createdAt', Operator::LIKE, '2026-11-25%'), ['Hello World']];
    yield 'like on a nullable date: null is not a text' => [new Criterion('publishedOn', Operator::LIKE, '%'), ['Hello World', '100% pure']];
    yield 'like on an integer through a collection' => [new Criterion('comments.article.price', Operator::LIKE, '%2%'), ['100% pure']];
  }

  /**
   * @param list<string> $expected
   */
  #[DataProvider('textsInOtherFields')]
  public function testATextInAFieldThatIsNotAText(Criterion $criterion, array $expected): void
  {
    foreach (['zero' => 0, 'six' => 6, 'sixteen' => 16] as $title => $price)
    {
      $this->entityManager->persist(Article::create(['title' => $title, 'price' => $price]));
    }
    $this->entityManager->flush();
    $this->entityManager->clear();

    self::assertSame($expected, $this->titles($this->applier->apply($this->queryBuilder(), [$criterion])));
  }

  public function testATextInAFieldThatIsNotATextIsBoundAsAString(): void
  {
    $queryBuilder = $this->applier->apply($this->queryBuilder(), [new Criterion('price', Operator::LIKE, '%6A%', true)]);

    self::assertSame("LOWER(CONCAT(root.price, '')) LIKE :austral_filter_p0 ESCAPE '!'", (string) $queryBuilder->getDQLPart('where'));
    self::assertSame('%6a%', $queryBuilder->getParameter('austral_filter_p0')?->getValue());
    self::assertSame(Types::STRING, $queryBuilder->getParameter('austral_filter_p0')->getType());
  }

  /**
   * @return iterable<string, array{Criterion, string}>
   */
  public static function unchangedDql(): iterable
  {
    yield 'like on a text' => [new Criterion('title', Operator::LIKE, '%a%'), "root.title LIKE :austral_filter_p0 ESCAPE '!'"];
    yield 'like on a text, case insensitive' => [new Criterion('title', Operator::LIKE, '%a%', true), "LOWER(root.title) LIKE :austral_filter_p0 ESCAPE '!'"];
    yield 'equal on a text' => [new Criterion('title', Operator::EQUAL, 'a'), 'root.title = :austral_filter_p0'];
    yield 'equal on a text, case insensitive' => [new Criterion('title', Operator::EQUAL, 'a', true), 'LOWER(root.title) = :austral_filter_p0'];
    yield 'equal on an integer' => [new Criterion('price', Operator::EQUAL, 6), 'root.price = :austral_filter_p0'];
    yield 'equal on an integer, numeric text' => [new Criterion('price', Operator::EQUAL, '6'), 'root.price = :austral_filter_p0'];
    yield 'equal on an association' => [new Criterion('category', Operator::EQUAL, 'a'), 'root.category = :austral_filter_p0'];
    yield 'in with integers' => [new Criterion('price', Operator::IN, [10, 30]), 'root.price IN (:austral_filter_p0)'];
    yield 'in with strings' => [new Criterion('status', Operator::IN, ['draft', 'published']), 'root.status IN (:austral_filter_p0)'];
    yield 'in with backed enums' => [new Criterion('status', Operator::IN, [ArticleStatus::Draft]), 'root.status IN (:austral_filter_p0)'];
    yield 'in with entities' => [new Criterion('category', Operator::IN, [new Category('News')]), 'root.category IN (:austral_filter_p0)'];
  }

  #[DataProvider('unchangedDql')]
  public function testTheDqlWithoutConversion(Criterion $criterion, string $expected): void
  {
    $queryBuilder = $this->applier->apply($this->queryBuilder(), [$criterion]);

    self::assertSame($expected, (string) $queryBuilder->getDQLPart('where'));
    self::assertCount(1, $queryBuilder->getParameters());
  }

  /**
   * @return iterable<string, array{Criterion, list<string>}>
   */
  public static function inValues(): iterable
  {
    yield 'false' => [new Criterion('enabled', Operator::IN, [false]), ['100% pure', 'snake_case']];
    yield 'true' => [new Criterion('enabled', Operator::IN, [true]), ['Hello World']];
    yield 'true and false' => [new Criterion('enabled', Operator::IN, [true, false]), ['Hello World', '100% pure', 'snake_case']];
    yield 'true and false on a nullable field' => [new Criterion('featured', Operator::IN, [true, false]), ['Hello World', '100% pure']];
    yield 'mutable date column with immutable dates' => [new Criterion('publishedOn', Operator::IN, [new \DateTimeImmutable('2026-11-25'), new \DateTimeImmutable('2026-11-26')]), ['Hello World', '100% pure']];
    yield 'one date' => [new Criterion('publishedOn', Operator::IN, [new \DateTime('2026-11-26')]), ['100% pure']];
    yield 'immutable datetime column with mutable dates' => [new Criterion('createdAt', Operator::IN, [new \DateTime('2026-11-25 14:30:00'), new \DateTime('2026-11-24 23:59:59')]), ['Hello World', 'snake_case']];
    yield 'integers' => [new Criterion('price', Operator::IN, [10, 30]), ['Hello World', 'snake_case']];
    yield 'strings' => [new Criterion('status', Operator::IN, ['draft', 'archived']), ['100% pure', 'snake_case']];
    yield 'backed enums' => [new Criterion('status', Operator::IN, [ArticleStatus::Published]), ['Hello World']];
    yield 'booleans through a collection' => [new Criterion('comments.article.enabled', Operator::IN, [false]), ['100% pure']];
  }

  /**
   * @param list<string> $expected
   */
  #[DataProvider('inValues')]
  public function testIn(Criterion $criterion, array $expected): void
  {
    self::assertSame($expected, $this->titles($this->applier->apply($this->queryBuilder(), [$criterion])));
  }

  public function testInWithTypedValuesIsOneComparisonPerValue(): void
  {
    $queryBuilder = $this->applier->apply($this->queryBuilder(), [new Criterion('enabled', Operator::IN, [true, false]), new Criterion('price', Operator::EQUAL, 10)]);

    self::assertStringContainsString('(root.enabled = :austral_filter_p0 OR root.enabled = :austral_filter_p1)', $queryBuilder->getDQL());
    self::assertSame(Types::BOOLEAN, $queryBuilder->getParameter('austral_filter_p1')?->getType());
    self::assertSame(['Hello World'], $this->titles($queryBuilder), 'The other conditions stay applied.');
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

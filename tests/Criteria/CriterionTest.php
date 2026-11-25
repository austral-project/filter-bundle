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

namespace Austral\FilterBundle\Tests\Criteria;

use Austral\FilterBundle\Criteria\CriteriaGroup;
use Austral\FilterBundle\Criteria\Criterion;
use Austral\FilterBundle\Criteria\Operator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CriterionTest extends TestCase
{
  public function testACriterion(): void
  {
    $criterion = new Criterion('category.name', Operator::EQUAL, 'News', true);

    self::assertSame('category.name', $criterion->path);
    self::assertSame('=', $criterion->operator);
    self::assertSame('News', $criterion->value);
    self::assertTrue($criterion->caseInsensitive);
  }

  public function testAGroup(): void
  {
    $a = new Criterion('a', Operator::EQUAL, 1);
    $b = new Criterion('b', Operator::EQUAL, 2);

    $or = CriteriaGroup::or($a, CriteriaGroup::and($a, $b));
    self::assertSame(CriteriaGroup::OR, $or->type);
    self::assertSame($a, $or->conditions[0]);
    self::assertInstanceOf(CriteriaGroup::class, $or->conditions[1]);
    self::assertSame(CriteriaGroup::AND, $or->conditions[1]->type);
    self::assertSame([$a, $b], new CriteriaGroup(CriteriaGroup::AND, ['x' => $a, 'y' => $b])->conditions);
  }

  public function testAGroupType(): void
  {
    $this->expectException(\InvalidArgumentException::class);
    $this->expectExceptionMessage('The type of a criteria group must be "AND" or "OR", "XOR" given.');
    new CriteriaGroup('XOR', [new Criterion('a', Operator::EQUAL, 1)]);
  }

  public function testAnEmptyGroup(): void
  {
    $this->expectException(\InvalidArgumentException::class);
    CriteriaGroup::or();
  }

  /**
   * @return iterable<string, array{string, string, mixed, string}>
   */
  public static function invalid(): iterable
  {
    yield 'path with a space' => ['title name', Operator::EQUAL, 'a', 'The property path "title name" of a criterion is invalid.'];
    yield 'path with DQL' => ['title = 1 OR 1', Operator::EQUAL, 'a', 'is invalid'];
    yield 'empty path' => ['', Operator::EQUAL, 'a', 'is invalid'];
    yield 'trailing dot' => ['category.', Operator::EQUAL, 'a', 'is invalid'];
    yield 'unknown operator' => ['title', '==', 'a', 'Unknown operator "=="'];
    yield 'is null with a value' => ['title', Operator::IS_NULL, 'a', 'The operator "IS NULL" takes no value.'];
    yield 'in without array' => ['title', Operator::IN, 'a', 'The operator "IN" takes a non-empty array.'];
    yield 'in with an empty array' => ['title', Operator::IN, [], 'The operator "IN" takes a non-empty array.'];
    yield 'like without string' => ['title', Operator::LIKE, 1, 'The operator "LIKE" takes a string pattern.'];
  }

  #[DataProvider('invalid')]
  public function testInvalid(string $path, string $operator, mixed $value, string $message): void
  {
    $this->expectException(\InvalidArgumentException::class);
    $this->expectExceptionMessage($message);
    new Criterion($path, $operator, $value);
  }
}

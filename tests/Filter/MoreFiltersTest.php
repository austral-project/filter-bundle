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

namespace Austral\FilterBundle\Tests\Filter;

use Austral\FilterBundle\Criteria\CriteriaGroup;
use Austral\FilterBundle\Criteria\Criterion;
use Austral\FilterBundle\Criteria\Operator;
use Austral\FilterBundle\Filter\EnumFilter;
use Austral\FilterBundle\Filter\ExistsFilter;
use Austral\FilterBundle\Filter\NumberFilter;
use Austral\FilterBundle\Filter\PeriodFilter;
use Austral\FilterBundle\Filter\SearchFilter;
use Austral\FilterBundle\Tests\Fixtures\ArticleStatus;
use Austral\FormBundle\Field\NumberField;
use Austral\FormBundle\Field\SelectField;
use Austral\FormBundle\Field\TextField;
use Austral\FormBundle\Mapper\FormMapper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;
use Symfony\Component\OptionsResolver\Exception\MissingOptionsException;

final class MoreFiltersTest extends TestCase
{
  public function testSearch(): void
  {
    $filter = new SearchFilter('search', ['properties' => ['title', 'translates.title']]);

    self::assertSame('filter.search.entitled', $filter->getOption('label'));
    self::assertSame(['title', 'translates.title'], $filter->getProperties());
    self::assertSame('php', $filter->normalize(['search' => ' php ']));
    self::assertEquals([CriteriaGroup::or(
      new Criterion('title', Operator::LIKE, '%a!_b%', true),
      new Criterion('translates.title', Operator::LIKE, '%a!_b%', true),
    )], $filter->criteria('a_b'));
    self::assertEquals([CriteriaGroup::or(new Criterion('keyname', Operator::EQUAL, 'a', false))], new SearchFilter('search', ['properties' => ['keyname'], 'operator' => SearchFilter::EQUAL, 'case_sensitive' => true])->criteria('a'));

    $mapper = new FormMapper('default');
    $filter->buildForm($mapper);
    self::assertInstanceOf(TextField::class, $mapper->getField('search'));
  }

  public function testSearchNeedsProperties(): void
  {
    $this->expectException(MissingOptionsException::class);
    new SearchFilter('search');
  }

  public function testSearchNeedsAtLeastOneProperty(): void
  {
    $this->expectException(InvalidOptionsException::class);
    new SearchFilter('search', ['properties' => []]);
  }

  public function testEnum(): void
  {
    $filter = new EnumFilter('status', ['enum' => ArticleStatus::class, 'label_prefix' => 'choices.status.']);

    self::assertSame(['choices.status.draft' => 'draft', 'choices.status.published' => 'published', 'choices.status.archived' => 'archived'], $filter->getOption('choices'));
    self::assertSame('published', $filter->normalize(['status' => 'published']));
    self::assertEquals([new Criterion('status', Operator::EQUAL, 'published')], $filter->criteria('published'));
    self::assertSame('choices.status.published', $filter->display('published')[0]['value']);
    self::assertSame(['Draft' => 'draft', 'Published' => 'published'], new EnumFilter('status', ['enum' => ArticleStatus::class, 'cases' => [ArticleStatus::Draft, ArticleStatus::Published]])->getOption('choices'));

    $mapper = new FormMapper('default');
    $filter->buildForm($mapper);
    self::assertInstanceOf(SelectField::class, $mapper->getField('status'));
  }

  public function testEnumNeedsABackedEnum(): void
  {
    $this->expectException(InvalidOptionsException::class);
    new EnumFilter('status', ['enum' => \stdClass::class]);
  }

  public function testNumber(): void
  {
    $filter = new NumberFilter('price', ['operator' => Operator::GREATER_OR_EQUAL]);

    self::assertSame(0, $filter->normalize(['price' => 0]));
    self::assertSame(9.5, $filter->normalize(['price' => 9.5]));
    self::assertNull($filter->normalize(['price' => '10']));
    self::assertNull($filter->normalize(['price' => null]));
    self::assertEquals([new Criterion('price', Operator::GREATER_OR_EQUAL, 0)], $filter->criteria(0));
    self::assertEquals([new Criterion('price', Operator::EQUAL, 3)], new NumberFilter('price')->criteria(3));
    self::assertSame('0', $filter->display(0)[0]['value']);

    $mapper = new FormMapper('default');
    $filter->buildForm($mapper);
    self::assertInstanceOf(NumberField::class, $mapper->getField('price'));
  }

  public function testNumberOperatorIsChecked(): void
  {
    $this->expectException(InvalidOptionsException::class);
    new NumberFilter('price', ['operator' => Operator::LIKE]);
  }

  public function testExists(): void
  {
    $filter = new ExistsFilter('image');

    self::assertTrue($filter->normalize(['image' => '1']));
    self::assertFalse($filter->normalize(['image' => '0']));
    self::assertNull($filter->normalize(['image' => '']));
    self::assertEquals([new Criterion('image', Operator::IS_NOT_NULL)], $filter->criteria(true));
    self::assertEquals([new Criterion('image', Operator::IS_NULL)], $filter->criteria(false));
    self::assertSame('filter.exists.no', $filter->display(false)[0]['value']);
    self::assertTrue($filter->display(false)[0]['translate_value']);

    $mapper = new FormMapper('default');
    $filter->buildForm($mapper);
    self::assertSame(['filter.exists.yes' => '1', 'filter.exists.no' => '0'], $mapper->getField('image')->getSymfonyOptions()['choices']);
  }

  /**
   * @return iterable<string, array{string, string, string}>
   */
  public static function periods(): iterable
  {
    // Thursday 26 November 2026
    yield 'today' => [PeriodFilter::TODAY, '2026-11-26', '2026-11-27'];
    yield 'yesterday' => [PeriodFilter::YESTERDAY, '2026-11-25', '2026-11-26'];
    yield 'last 7 days' => [PeriodFilter::LAST_7_DAYS, '2026-11-20', '2026-11-27'];
    yield 'last 30 days' => [PeriodFilter::LAST_30_DAYS, '2026-10-28', '2026-11-27'];
    yield 'this week' => [PeriodFilter::THIS_WEEK, '2026-11-23', '2026-11-30'];
    yield 'last week' => [PeriodFilter::LAST_WEEK, '2026-11-16', '2026-11-23'];
    yield 'this month' => [PeriodFilter::THIS_MONTH, '2026-11-01', '2026-12-01'];
    yield 'last month' => [PeriodFilter::LAST_MONTH, '2026-10-01', '2026-11-01'];
    yield 'this year' => [PeriodFilter::THIS_YEAR, '2026-01-01', '2027-01-01'];
    yield 'last year' => [PeriodFilter::LAST_YEAR, '2025-01-01', '2026-01-01'];
  }

  #[DataProvider('periods')]
  public function testThePeriods(string $period, string $from, string $to): void
  {
    $filter = new PeriodFilter('updated', ['property_path' => 'updatedAt', 'now' => static fn (): \DateTimeImmutable => new \DateTimeImmutable('2026-11-26 15:45:00')]);

    self::assertEquals([
      new Criterion('updatedAt', Operator::GREATER_OR_EQUAL, new \DateTimeImmutable($from)),
      new Criterion('updatedAt', Operator::LESS, new \DateTimeImmutable($to)),
    ], $filter->criteria($period));
  }

  public function testTheWeekOfASunday(): void
  {
    $filter = new PeriodFilter('updated', ['now' => static fn (): \DateTimeImmutable => new \DateTimeImmutable('2026-11-29 10:00:00')]);

    self::assertEquals([new \DateTimeImmutable('2026-11-23'), new \DateTimeImmutable('2026-11-30')], $filter->bounds(PeriodFilter::THIS_WEEK));
  }

  public function testTheLastMonthOfMarch31(): void
  {
    $filter = new PeriodFilter('updated', ['now' => static fn (): \DateTimeImmutable => new \DateTimeImmutable('2027-03-31 10:00:00')]);

    self::assertEquals([new \DateTimeImmutable('2027-02-01'), new \DateTimeImmutable('2027-03-01')], $filter->bounds(PeriodFilter::LAST_MONTH));
  }

  public function testThePeriodChoices(): void
  {
    $filter = new PeriodFilter('updated', ['periods' => [PeriodFilter::TODAY, PeriodFilter::THIS_MONTH]]);

    self::assertSame(['filter.period.today' => 'today', 'filter.period.this_month' => 'this_month'], $filter->getChoices());
    self::assertSame('today', $filter->normalize(['updated' => 'today']));
    self::assertNull($filter->normalize(['updated' => 'last_year']));
    self::assertSame('filter.period.today', $filter->display('today')[0]['value']);
  }

  public function testAnUnknownPeriod(): void
  {
    $this->expectException(InvalidOptionsException::class);
    new PeriodFilter('updated', ['periods' => ['tomorrow']]);
  }
}

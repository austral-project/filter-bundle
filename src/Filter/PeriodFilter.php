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

namespace Austral\FilterBundle\Filter;

use Austral\FilterBundle\Criteria\Criterion;
use Austral\FilterBundle\Criteria\Operator;
use Austral\FormBundle\Field\SelectField;
use Austral\FormBundle\Mapper\FormMapper;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Austral Period Filter.
 *
 * A period relative to today (today, last 7 days, this month...): from its first day at 00:00 (included)
 * to the day after its last day at 00:00 (excluded). Weeks start on Monday.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class PeriodFilter extends Filter
{
  public const string TODAY = 'today';
  public const string YESTERDAY = 'yesterday';
  public const string LAST_7_DAYS = 'last_7_days';
  public const string LAST_30_DAYS = 'last_30_days';
  public const string THIS_WEEK = 'this_week';
  public const string LAST_WEEK = 'last_week';
  public const string THIS_MONTH = 'this_month';
  public const string LAST_MONTH = 'last_month';
  public const string THIS_YEAR = 'this_year';
  public const string LAST_YEAR = 'last_year';

  public const array PERIODS = [
    self::TODAY,
    self::YESTERDAY,
    self::LAST_7_DAYS,
    self::LAST_30_DAYS,
    self::THIS_WEEK,
    self::LAST_WEEK,
    self::THIS_MONTH,
    self::LAST_MONTH,
    self::THIS_YEAR,
    self::LAST_YEAR,
  ];

  /**
   * @param OptionsResolver $resolver
   *
   * @return void
   */
  protected function configureOptions(OptionsResolver $resolver): void
  {
    parent::configureOptions($resolver);
    $resolver->setDefaults([
      'periods' => self::PERIODS,
      'label_prefix' => 'filter.period.',
      'placeholder' => 'filter.all',
      'now' => null,
    ]);
    $resolver->setAllowedTypes('periods', 'string[]')
      ->setAllowedValues('periods', static fn (array $periods): bool => [] !== $periods && [] === array_diff($periods, self::PERIODS))
      ->setAllowedTypes('label_prefix', 'string')
      ->setAllowedTypes('placeholder', 'string')
      ->setAllowedTypes('now', ['null', \Closure::class]);
  }

  /**
   * @return array<string, string> label => period
   */
  public function getChoices(): array
  {
    $choices = [];
    foreach ($this->options['periods'] as $period)
    {
      $choices[$this->options['label_prefix'].$period] = $period;
    }

    return $choices;
  }

  /**
   * @param FormMapper $mapper
   *
   * @return void
   */
  public function buildForm(FormMapper $mapper): void
  {
    $mapper->add(SelectField::create($this->name, $this->getChoices(), $this->fieldOptions([
      'form_options' => ['placeholder' => $this->options['placeholder']],
    ])));
  }

  /**
   * @param array<string, mixed> $data
   *
   * @return string|null One of the periods
   */
  public function normalize(array $data): ?string
  {
    $value = $data[$this->name] ?? null;

    return \in_array($value, $this->options['periods'], true) ? $value : null;
  }

  /**
   * @param mixed $value
   *
   * @return list<Criterion>
   */
  public function criteria(mixed $value): array
  {
    [$from, $to] = $this->bounds((string) $value);

    return [
      new Criterion($this->getPropertyPath(), Operator::GREATER_OR_EQUAL, $from),
      new Criterion($this->getPropertyPath(), Operator::LESS, $to),
    ];
  }

  /**
   * First day at 00:00 (included) and day after the last day at 00:00 (excluded).
   *
   * @param string $period
   *
   * @return array{\DateTimeImmutable, \DateTimeImmutable}
   */
  public function bounds(string $period): array
  {
    $now = null !== $this->options['now'] ? ($this->options['now'])() : new \DateTimeImmutable();
    $today = \DateTimeImmutable::createFromInterface($now)->setTime(0, 0);
    $monday = $today->modify('monday this week');
    $firstOfMonth = $today->modify('first day of this month');
    $firstOfYear = $today->setDate((int) $today->format('Y'), 1, 1);

    return match ($period)
    {
      self::TODAY => [$today, $today->modify('+1 day')],
      self::YESTERDAY => [$today->modify('-1 day'), $today],
      self::LAST_7_DAYS => [$today->modify('-6 days'), $today->modify('+1 day')],
      self::LAST_30_DAYS => [$today->modify('-29 days'), $today->modify('+1 day')],
      self::THIS_WEEK => [$monday, $monday->modify('+7 days')],
      self::LAST_WEEK => [$monday->modify('-7 days'), $monday],
      self::THIS_MONTH => [$firstOfMonth, $firstOfMonth->modify('+1 month')],
      self::LAST_MONTH => [$firstOfMonth->modify('-1 month'), $firstOfMonth],
      self::THIS_YEAR => [$firstOfYear, $firstOfYear->modify('+1 year')],
      self::LAST_YEAR => [$firstOfYear->modify('-1 year'), $firstOfYear],
      default => throw new \InvalidArgumentException(\sprintf('Unknown period "%s".', $period)),
    };
  }

  /**
   * @param mixed $value
   *
   * @return list<array{fields: list<string>, label: string|false, label_parameters: array<string, mixed>, value: string|list<string>, translate_value: bool}>
   */
  public function display(mixed $value): array
  {
    if (null !== $this->options['format'])
    {
      return parent::display($value);
    }

    return [$this->chip($this->getFieldNames(), $this->options['label'], $this->options['label_prefix'].$value, true)];
  }
}

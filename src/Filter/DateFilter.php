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
use Austral\FormBundle\Field\DateField;
use Austral\FormBundle\Mapper\FormMapper;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Austral Date Filter.
 *
 * The whole day: from the day at 00:00 (included) to the next day at 00:00 (excluded), so a datetime
 * column matches as well as a date column.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class DateFilter extends Filter
{
  /**
   * @param OptionsResolver $resolver
   *
   * @return void
   */
  protected function configureOptions(OptionsResolver $resolver): void
  {
    parent::configureOptions($resolver);
    $resolver->setDefault('display_format', self::displayFormat(...))
      ->setAllowedTypes('display_format', 'string');
  }

  /**
   * @param FormMapper $mapper
   *
   * @return void
   */
  public function buildForm(FormMapper $mapper): void
  {
    $mapper->add(DateField::create($this->name, $this->fieldOptions()));
  }

  /**
   * @param array<string, mixed> $data
   *
   * @return \DateTimeImmutable|null The day at 00:00
   */
  public function normalize(array $data): ?\DateTimeImmutable
  {
    return self::day($data[$this->name] ?? null);
  }

  /**
   * @param mixed $value
   *
   * @return list<Criterion>
   */
  public function criteria(mixed $value): array
  {
    return [
      new Criterion($this->getPropertyPath(), Operator::GREATER_OR_EQUAL, $value),
      new Criterion($this->getPropertyPath(), Operator::LESS, $value->modify('+1 day')),
    ];
  }

  /**
   * @param mixed $value
   *
   * @return string
   */
  protected function formatValue(mixed $value): string
  {
    if (null === $this->options['format'] && $value instanceof \DateTimeInterface)
    {
      return $value->format($this->options['display_format']);
    }

    return parent::formatValue($value);
  }

  /**
   * @param mixed $value
   *
   * @return \DateTimeImmutable|null
   */
  public static function day(mixed $value): ?\DateTimeImmutable
  {
    if (!$value instanceof \DateTimeInterface)
    {
      return null;
    }

    return \DateTimeImmutable::createFromInterface($value)->setTime(0, 0);
  }

  /**
   * Default display_format: the PHP format of the date shown by the field (date_format of DateField, dd/MM/yyyy by
   * default).
   *
   * @param Options<array<string, mixed>> $options
   *
   * @return string
   */
  public static function displayFormat(Options $options): string
  {
    return 'yyyy-MM-dd' === ($options['field_options']['date_format'] ?? null) ? 'Y-m-d' : 'd/m/Y';
  }
}

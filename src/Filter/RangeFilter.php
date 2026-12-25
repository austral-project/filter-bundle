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
use Austral\FormBundle\Field\NumberField;
use Austral\FormBundle\Mapper\FormMapper;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Austral Range Filter.
 *
 * From (>=) and / or to (<=) a date or a number, in a group of two fields: {name}_from and {name}_to.
 * For dates, "to" includes the whole day.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class RangeFilter extends Filter
{
  public const string TYPE_DATE = 'date';
  public const string TYPE_NUMBER = 'number';

  /**
   * @param OptionsResolver $resolver
   *
   * @return void
   */
  protected function configureOptions(OptionsResolver $resolver): void
  {
    parent::configureOptions($resolver);
    $resolver->setDefaults([
      'type' => self::TYPE_DATE,
      'from_label' => "fields.{$this->name}.from.entitled",
      'to_label' => "fields.{$this->name}.to.entitled",
      'display_format' => DateFilter::displayFormat(...),
    ]);
    $resolver->setAllowedValues('type', [self::TYPE_DATE, self::TYPE_NUMBER])
      ->setAllowedTypes('from_label', ['string', 'bool'])
      ->setAllowedTypes('to_label', ['string', 'bool'])
      ->setAllowedTypes('display_format', 'string');
  }

  /**
   * @return list<string>
   */
  public function getFieldNames(): array
  {
    return [$this->fromName(), $this->toName()];
  }

  /**
   * @param FormMapper $mapper
   *
   * @return void
   */
  public function buildForm(FormMapper $mapper): void
  {
    $group = $mapper->addGroup($this->name, $this->options['label']);
    foreach ([$this->fromName() => 'from_label', $this->toName() => 'to_label'] as $fieldName => $label)
    {
      $options = $this->fieldOptions(['label' => $this->options[$label]]);
      $group->add(self::TYPE_NUMBER === $this->options['type'] ? NumberField::create($fieldName, $options) : DateField::create($fieldName, $options));
    }
    $group->end();
  }

  /**
   * @param array<string, mixed> $data
   *
   * @return array{from: mixed, to: mixed}|null
   */
  public function normalize(array $data): ?array
  {
    $value = [
      'from' => $this->bound($data[$this->fromName()] ?? null),
      'to' => $this->bound($data[$this->toName()] ?? null),
    ];

    return null === $value['from'] && null === $value['to'] ? null : $value;
  }

  /**
   * @param mixed $value
   *
   * @return list<Criterion>
   */
  public function criteria(mixed $value): array
  {
    $criteria = [];
    if (null !== $value['from'])
    {
      $criteria[] = new Criterion($this->getPropertyPath(), Operator::GREATER_OR_EQUAL, $value['from']);
    }
    if (null !== $value['to'])
    {
      $criteria[] = $value['to'] instanceof \DateTimeImmutable
        ? new Criterion($this->getPropertyPath(), Operator::LESS, $value['to']->modify('+1 day'))
        : new Criterion($this->getPropertyPath(), Operator::LESS_OR_EQUAL, $value['to']);
    }

    return $criteria;
  }

  /**
   * One active value per bound, removed separately.
   *
   * @param mixed $value
   *
   * @return list<array{fields: list<string>, label: string|false, label_parameters: array<string, mixed>, value: string|list<string>, translate_value: bool}>
   */
  public function display(mixed $value): array
  {
    $chips = [];
    foreach (['from' => $this->fromName(), 'to' => $this->toName()] as $bound => $fieldName)
    {
      if (null !== $value[$bound])
      {
        $chips[] = $this->chip([$fieldName], $this->options["{$bound}_label"], $this->formatValue($value[$bound]));
      }
    }

    return $chips;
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
   * @return \DateTimeImmutable|int|float|null
   */
  private function bound(mixed $value): \DateTimeImmutable|int|float|null
  {
    if (self::TYPE_DATE === $this->options['type'])
    {
      return DateFilter::day($value);
    }

    return \is_int($value) || \is_float($value) ? $value : null;
  }

  /**
   * @return string
   */
  private function fromName(): string
  {
    return "{$this->name}_from";
  }

  /**
   * @return string
   */
  private function toName(): string
  {
    return "{$this->name}_to";
  }
}

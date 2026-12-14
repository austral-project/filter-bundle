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
 * Austral Boolean Filter.
 *
 * All / yes / no, and "not set" (IS NULL) with the option empty.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class BooleanFilter extends Filter
{
  public const string YES = '1';
  public const string NO = '0';
  public const string EMPTY = 'empty';

  /**
   * @param OptionsResolver $resolver
   *
   * @return void
   */
  protected function configureOptions(OptionsResolver $resolver): void
  {
    parent::configureOptions($resolver);
    $resolver->setDefaults([
      'empty' => false,
      'yes_label' => 'filter.boolean.yes',
      'no_label' => 'filter.boolean.no',
      'empty_label' => 'filter.boolean.empty',
      'placeholder' => 'filter.all',
    ]);
    $resolver->setAllowedTypes('empty', 'bool')
      ->setAllowedTypes('yes_label', 'string')
      ->setAllowedTypes('no_label', 'string')
      ->setAllowedTypes('empty_label', 'string')
      ->setAllowedTypes('placeholder', 'string');
  }

  /**
   * @return array<string, string> label => value
   */
  public function getChoices(): array
  {
    $choices = [$this->options['yes_label'] => self::YES, $this->options['no_label'] => self::NO];
    if ($this->options['empty'])
    {
      $choices[$this->options['empty_label']] = self::EMPTY;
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
   * @return bool|string|null true, false or BooleanFilter::EMPTY
   */
  public function normalize(array $data): bool|string|null
  {
    return match ($data[$this->name] ?? null)
    {
      self::YES => true,
      self::NO => false,
      self::EMPTY => $this->options['empty'] ? self::EMPTY : null,
      default => null,
    };
  }

  /**
   * @param mixed $value
   *
   * @return list<Criterion>
   */
  public function criteria(mixed $value): array
  {
    if (self::EMPTY === $value)
    {
      return [new Criterion($this->getPropertyPath(), Operator::IS_NULL)];
    }

    return [new Criterion($this->getPropertyPath(), Operator::EQUAL, (bool) $value)];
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
    $label = match ($value)
    {
      true => $this->options['yes_label'],
      false => $this->options['no_label'],
      default => $this->options['empty_label'],
    };

    return [$this->chip($this->getFieldNames(), $this->options['label'], $label, true)];
  }
}

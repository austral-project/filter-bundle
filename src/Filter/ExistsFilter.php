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
 * Austral Exists Filter.
 *
 * All / set (IS NOT NULL) / not set (IS NULL), on a field or an association; on a collection: not empty /
 * empty.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class ExistsFilter extends Filter
{
  public const string YES = '1';
  public const string NO = '0';

  /**
   * @param OptionsResolver $resolver
   *
   * @return void
   */
  protected function configureOptions(OptionsResolver $resolver): void
  {
    parent::configureOptions($resolver);
    $resolver->setDefaults([
      'yes_label' => 'filter.exists.yes',
      'no_label' => 'filter.exists.no',
      'placeholder' => 'filter.all',
    ]);
    $resolver->setAllowedTypes('yes_label', 'string')
      ->setAllowedTypes('no_label', 'string')
      ->setAllowedTypes('placeholder', 'string');
  }

  /**
   * @param FormMapper $mapper
   *
   * @return void
   */
  public function buildForm(FormMapper $mapper): void
  {
    $mapper->add(SelectField::create($this->name, [$this->options['yes_label'] => self::YES, $this->options['no_label'] => self::NO], $this->fieldOptions([
      'form_options' => ['placeholder' => $this->options['placeholder']],
    ])));
  }

  /**
   * @param array<string, mixed> $data
   *
   * @return bool|null True: set, false: not set
   */
  public function normalize(array $data): ?bool
  {
    return match ($data[$this->name] ?? null)
    {
      self::YES => true,
      self::NO => false,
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
    return [new Criterion($this->getPropertyPath(), $value ? Operator::IS_NOT_NULL : Operator::IS_NULL)];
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

    return [$this->chip($this->getFieldNames(), $this->options['label'], $value ? $this->options['yes_label'] : $this->options['no_label'], true)];
  }
}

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
use Austral\FormBundle\Field\NumberField;
use Austral\FormBundle\Mapper\FormMapper;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Austral Number Filter.
 *
 * A number compared with the operator option (= by default). 0 is a value.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class NumberFilter extends Filter
{
  /**
   * @param OptionsResolver $resolver
   *
   * @return void
   */
  protected function configureOptions(OptionsResolver $resolver): void
  {
    parent::configureOptions($resolver);
    $resolver->setDefault('operator', Operator::EQUAL)
      ->setAllowedValues('operator', [Operator::EQUAL, Operator::NOT_EQUAL, Operator::GREATER, Operator::GREATER_OR_EQUAL, Operator::LESS, Operator::LESS_OR_EQUAL]);
  }

  /**
   * @param FormMapper $mapper
   *
   * @return void
   */
  public function buildForm(FormMapper $mapper): void
  {
    $mapper->add(NumberField::create($this->name, $this->fieldOptions()));
  }

  /**
   * @param array<string, mixed> $data
   *
   * @return int|float|null
   */
  public function normalize(array $data): int|float|null
  {
    $value = $data[$this->name] ?? null;

    return \is_int($value) || \is_float($value) ? $value : null;
  }

  /**
   * @param mixed $value
   *
   * @return list<Criterion>
   */
  public function criteria(mixed $value): array
  {
    return [new Criterion($this->getPropertyPath(), $this->options['operator'], $value)];
  }
}

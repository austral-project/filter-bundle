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

use Austral\FilterBundle\Criteria\CriteriaGroup;
use Austral\FilterBundle\Criteria\Criterion;
use Austral\FilterBundle\Criteria\Operator;
use Austral\FilterBundle\Doctrine\DoctrineFilterApplier;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Austral Search Filter.
 *
 * One text searched in several properties, matching when one of them matches (OR). The other options
 * are those of TextFilter.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class SearchFilter extends TextFilter
{
  /**
   * @param OptionsResolver $resolver
   *
   * @return void
   */
  protected function configureOptions(OptionsResolver $resolver): void
  {
    parent::configureOptions($resolver);
    $resolver->setRequired('properties')
      ->setDefault('label', 'filter.search.entitled')
      ->setAllowedTypes('properties', 'string[]')
      ->setAllowedValues('properties', static fn (array $properties): bool => [] !== $properties);
  }

  /**
   * @return list<string>
   */
  public function getProperties(): array
  {
    return array_values($this->options['properties']);
  }

  /**
   * @param mixed $value
   *
   * @return list<CriteriaGroup>
   */
  public function criteria(mixed $value): array
  {
    $caseInsensitive = !$this->options['case_sensitive'];
    $criteria = [];
    foreach ($this->getProperties() as $property)
    {
      if (self::EQUAL === $this->options['operator'])
      {
        $criteria[] = new Criterion($property, Operator::EQUAL, (string) $value, $caseInsensitive);
        continue;
      }
      $pattern = DoctrineFilterApplier::escapeLike((string) $value);
      $pattern = match ($this->options['operator'])
      {
        self::STARTS_WITH => "{$pattern}%",
        self::ENDS_WITH => "%{$pattern}",
        default => "%{$pattern}%",
      };
      $criteria[] = new Criterion($property, Operator::LIKE, $pattern, $caseInsensitive);
    }

    return [new CriteriaGroup(CriteriaGroup::OR, $criteria)];
  }
}

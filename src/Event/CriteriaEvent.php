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

namespace Austral\FilterBundle\Event;

use Austral\FilterBundle\Criteria\ConditionInterface;
use Austral\FilterBundle\Mapper\FilterGroup;
use Austral\FilterBundle\Mapper\FilterMapper;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Austral Criteria Event.
 *
 * Gives the criteria of a group, computed from its values, to add, change or remove some.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class CriteriaEvent extends Event
{
  /**
   * @param FilterMapper             $mapper
   * @param FilterGroup              $group
   * @param array<string, mixed>     $values   Values of the used filters, by filter name
   * @param list<ConditionInterface> $criteria
   */
  public function __construct(
    private readonly FilterMapper $mapper,
    private readonly FilterGroup $group,
    private readonly array $values,
    private array $criteria,
  ) {
  }

  /**
   * @return FilterMapper
   */
  public function getMapper(): FilterMapper
  {
    return $this->mapper;
  }

  /**
   * @return FilterGroup
   */
  public function getGroup(): FilterGroup
  {
    return $this->group;
  }

  /**
   * @return array<string, mixed>
   */
  public function getValues(): array
  {
    return $this->values;
  }

  /**
   * @return list<ConditionInterface>
   */
  public function getCriteria(): array
  {
    return $this->criteria;
  }

  /**
   * @param list<ConditionInterface> $criteria
   *
   * @return void
   */
  public function setCriteria(array $criteria): void
  {
    $this->criteria = $criteria;
  }

  /**
   * @param ConditionInterface $criterion A Criterion or a CriteriaGroup
   *
   * @return void
   */
  public function addCriterion(ConditionInterface $criterion): void
  {
    $this->criteria[] = $criterion;
  }
}

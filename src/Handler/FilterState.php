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

namespace Austral\FilterBundle\Handler;

use Austral\FilterBundle\Criteria\ConditionInterface;
use Austral\FilterBundle\Mapper\FilterMapper;
use Symfony\Component\Form\FormInterface;

/**
 * Austral Filter State.
 *
 * Result of FilterHandler::handle(): the values of the used filters, their criteria and the submitted
 * forms, by group, with the query parameters of the request.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class FilterState
{
  /**
   * @param FilterMapper                            $mapper
   * @param array<string, mixed>                    $query    Query parameters of the request
   * @param array<string, array<string, mixed>>     $values   By group, then by filter name
   * @param array<string, list<ConditionInterface>> $criteria By group
   * @param array<string, FormInterface<mixed>>     $forms    By group
   */
  public function __construct(
    private readonly FilterMapper $mapper,
    private readonly array $query,
    private readonly array $values,
    private readonly array $criteria,
    private readonly array $forms,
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
   * @return array<string, mixed>
   */
  public function getQuery(): array
  {
    return $this->query;
  }

  /**
   * Values of the used filters of a group, by filter name.
   *
   * @param string $group
   *
   * @return array<string, mixed>
   */
  public function getValues(string $group = FilterMapper::DEFAULT_GROUP): array
  {
    return $this->values[$this->group($group)] ?? [];
  }

  /**
   * @param string $group
   * @param string $filter
   *
   * @return mixed Null when the filter is not used
   */
  public function getValue(string $group, string $filter): mixed
  {
    return $this->getValues($group)[$filter] ?? null;
  }

  /**
   * @param string $group
   *
   * @return bool
   */
  public function hasValues(string $group = FilterMapper::DEFAULT_GROUP): bool
  {
    return [] !== $this->getValues($group);
  }

  /**
   * Criteria to apply to the query of a group (empty when no filter is used).
   *
   * @param string $group
   *
   * @return list<ConditionInterface>
   */
  public function getCriteria(string $group = FilterMapper::DEFAULT_GROUP): array
  {
    return $this->criteria[$this->group($group)] ?? [];
  }

  /**
   * @param string $group
   *
   * @return FormInterface<mixed>
   */
  public function getForm(string $group = FilterMapper::DEFAULT_GROUP): FormInterface
  {
    return $this->forms[$this->group($group)];
  }

  /**
   * @param string $group
   *
   * @return string
   */
  private function group(string $group): string
  {
    if (!isset($this->forms[$group]))
    {
      throw new \InvalidArgumentException(\sprintf('The filter mapper "%s" has no group "%s".', $this->mapper->getName(), $group));
    }

    return $group;
  }
}

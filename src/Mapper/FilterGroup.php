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

namespace Austral\FilterBundle\Mapper;

use Austral\FilterBundle\Filter\Filter;

/**
 * Austral Filter Group.
 *
 * Filters of one list (a section of the admin): one form, one set of URL parameters.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class FilterGroup
{
  /**
   * @var array<string, Filter>
   */
  private array $filters = [];

  /**
   * @param FilterMapper $mapper
   * @param string       $name
   * @param string|false $label  Title of the form, translation key
   */
  public function __construct(private readonly FilterMapper $mapper, private readonly string $name, private string|false $label)
  {
  }

  /**
   * @return string
   */
  public function getName(): string
  {
    return $this->name;
  }

  /**
   * @return string|false
   */
  public function getLabel(): string|false
  {
    return $this->label;
  }

  /**
   * @param string|false $label
   *
   * @return $this
   */
  public function setLabel(string|false $label): self
  {
    $this->label = $label;

    return $this;
  }

  /**
   * Adds a filter. A filter with the same name is an error: remove it first to replace it.
   *
   * @param Filter $filter
   *
   * @return $this
   */
  public function add(Filter $filter): self
  {
    if (isset($this->filters[$filter->getName()]))
    {
      throw new \LogicException(\sprintf('The filter group "%s" already has a filter "%s".', $this->name, $filter->getName()));
    }
    $this->filters[$filter->getName()] = $filter;

    return $this;
  }

  /**
   * @param string $name
   *
   * @return bool
   */
  public function has(string $name): bool
  {
    return isset($this->filters[$name]);
  }

  /**
   * @param string $name
   *
   * @return Filter
   */
  public function get(string $name): Filter
  {
    if (!isset($this->filters[$name]))
    {
      throw new \InvalidArgumentException(\sprintf('The filter group "%s" has no filter "%s".', $this->name, $name));
    }

    return $this->filters[$name];
  }

  /**
   * @param string $name
   *
   * @return $this
   */
  public function remove(string $name): self
  {
    unset($this->filters[$name]);

    return $this;
  }

  /**
   * @return array<string, Filter>
   */
  public function getFilters(): array
  {
    return $this->filters;
  }

  /**
   * @return array<string, Filter>
   */
  public function getVisibleFilters(): array
  {
    return array_filter($this->filters, static fn (Filter $filter): bool => $filter->isVisible());
  }

  /**
   * @return FilterMapper
   */
  public function end(): FilterMapper
  {
    return $this->mapper;
  }
}

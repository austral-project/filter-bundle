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

namespace Austral\FilterBundle\View;

use Austral\FilterBundle\Handler\FilterState;
use Symfony\Component\HttpFoundation\Request;

/**
 * Austral Filter View Builder.
 *
 * Builds the view contract of the filters from a FilterState, by group: the form, the query parameters
 * kept as hidden fields when the form is sent (other groups, sort... without the reset parameters), the
 * active values with the URL that removes each of them, and the URL that clears the group.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class FilterViewBuilder
{
  /**
   * @param FilterState $state
   * @param Request     $request URL of the page, without its query string, is the action of the forms
   *
   * @return array<string, array<string, mixed>> By group
   */
  public function build(FilterState $state, Request $request): array
  {
    $mapper = $state->getMapper();
    $parameter = $mapper->getOption('parameter');
    $action = $request->getBaseUrl().$request->getPathInfo();
    $query = $state->getQuery();
    foreach ($mapper->getOption('reset_parameters') as $reset)
    {
      unset($query[$reset]);
    }

    $views = [];
    foreach ($mapper->getGroups() as $name => $group)
    {
      $withoutGroup = self::clean(self::without($query, [$parameter, $name]));

      $active = [];
      $values = $state->getValues($name);
      foreach ($group->getVisibleFilters() as $filterName => $filter)
      {
        if (!\array_key_exists($filterName, $values))
        {
          continue;
        }
        foreach ($filter->display($values[$filterName]) as $chip)
        {
          $withoutChip = $query;
          foreach ($chip['fields'] as $field)
          {
            $withoutChip = self::without($withoutChip, [$parameter, $name, $field]);
          }
          $active[] = ['filter' => $filterName] + $chip + ['remove_url' => self::url($action, self::clean($withoutChip))];
        }
      }

      $views[$name] = [
        'name' => $name,
        'id' => "{$mapper->getName()}-filter-{$name}",
        'label' => $group->getLabel(),
        'translation_domain' => $mapper->getOption('translation_domain'),
        'form' => $state->getForm($name)->createView(),
        'action' => $action,
        'preserved' => self::flatten($withoutGroup),
        'active' => $active,
        'has_values' => $state->hasValues($name),
        'clear_url' => self::url($action, $withoutGroup),
      ];
    }

    return $views;
  }

  /**
   * @param string               $action
   * @param array<string, mixed> $query
   *
   * @return string
   */
  private static function url(string $action, array $query): string
  {
    return [] === $query ? $action : $action.'?'.http_build_query($query);
  }

  /**
   * The query without the value at this path of keys.
   *
   * @param array<array-key, mixed> $query
   * @param list<string>            $path
   *
   * @return array<array-key, mixed>
   */
  private static function without(array $query, array $path): array
  {
    if ([] === $path)
    {
      return $query;
    }
    $key = $path[0];
    $path = \array_slice($path, 1);
    if (!\array_key_exists($key, $query))
    {
      return $query;
    }
    if ([] === $path)
    {
      unset($query[$key]);
    }
    elseif (\is_array($query[$key]))
    {
      $query[$key] = self::without($query[$key], $path);
    }

    return $query;
  }

  /**
   * Removes the empty values and arrays, as http_build_query() would send them.
   *
   * @param array<array-key, mixed> $query
   *
   * @return array<array-key, mixed>
   */
  private static function clean(array $query): array
  {
    foreach ($query as $key => $value)
    {
      if (\is_array($value))
      {
        $value = self::clean($value);
      }
      if (null === $value || '' === $value || [] === $value)
      {
        unset($query[$key]);
      }
      else
      {
        $query[$key] = $value;
      }
    }

    return $query;
  }

  /**
   * Query parameters as hidden fields: list of [name, value], "a[b][c]" for a nested value.
   *
   * @param array<array-key, mixed> $query
   * @param string|null             $prefix
   *
   * @return list<array{name: string, value: string}>
   */
  private static function flatten(array $query, ?string $prefix = null): array
  {
    $fields = [];
    foreach ($query as $key => $value)
    {
      $name = null === $prefix ? (string) $key : "{$prefix}[{$key}]";
      if (\is_array($value))
      {
        array_push($fields, ...self::flatten($value, $name));
      }
      elseif (\is_scalar($value))
      {
        $fields[] = ['name' => $name, 'value' => (string) $value];
      }
    }

    return $fields;
  }
}

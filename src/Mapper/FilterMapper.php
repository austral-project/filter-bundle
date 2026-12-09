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

use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Austral Filter Mapper.
 *
 * Filters of a page, by group (one group per list). The mapper holds no value: the values are read from
 * the URL by the FilterHandler.
 *
 * Options:
 *  - parameter: name of the URL parameter, filters[group][field] (default "filters")
 *  - translation_domain: domain of the labels (default "messages")
 *  - reset_parameters: URL parameters removed when a filter changes (default ["page"])
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class FilterMapper
{
  public const string DEFAULT_GROUP = 'default';

  /**
   * @var array<string, mixed>
   */
  private array $options;

  /**
   * @var array<string, FilterGroup>
   */
  private array $groups = [];

  /**
   * @param string               $name    Name of the page (the module), prefix of the DOM ids
   * @param array<string, mixed> $options
   */
  public function __construct(private readonly string $name, array $options = [])
  {
    if (!preg_match('/^[A-Za-z][A-Za-z0-9_-]*$/', $name))
    {
      throw new \InvalidArgumentException(\sprintf('The filter mapper name "%s" must start with a letter and contain only letters, digits, "_" and "-": it prefixes the DOM ids.', $name));
    }
    $resolver = new OptionsResolver();
    $resolver->setDefaults([
      'parameter' => 'filters',
      'translation_domain' => 'messages',
      'reset_parameters' => ['page'],
    ]);
    $resolver->setAllowedTypes('parameter', 'string')
      ->setAllowedValues('parameter', static fn (string $value): bool => 1 === preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $value))
      ->setAllowedTypes('translation_domain', 'string')
      ->setAllowedTypes('reset_parameters', 'string[]');
    $this->options = $resolver->resolve($options);
  }

  /**
   * @return string
   */
  public function getName(): string
  {
    return $this->name;
  }

  /**
   * @param string $name
   *
   * @return mixed
   */
  public function getOption(string $name): mixed
  {
    if (!\array_key_exists($name, $this->options))
    {
      throw new \InvalidArgumentException(\sprintf('The filter mapper "%s" has no option "%s".', $this->name, $name));
    }

    return $this->options[$name];
  }

  /**
   * @return array<string, mixed>
   */
  public function getOptions(): array
  {
    return $this->options;
  }

  /**
   * The group of this name, created when it does not exist.
   *
   * @param string            $name
   * @param string|false|null $label Title of the form, "filter.title" when created without label
   *
   * @return FilterGroup
   */
  public function filter(string $name = self::DEFAULT_GROUP, string|false|null $label = null): FilterGroup
  {
    if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name))
    {
      throw new \InvalidArgumentException(\sprintf('The filter group name "%s" must contain only letters, digits and "_": it is a URL parameter.', $name));
    }
    if (!isset($this->groups[$name]))
    {
      $this->groups[$name] = new FilterGroup($this, $name, $label ?? 'filter.title');
    }
    elseif (null !== $label)
    {
      $this->groups[$name]->setLabel($label);
    }

    return $this->groups[$name];
  }

  /**
   * @param string $name
   *
   * @return bool
   */
  public function has(string $name): bool
  {
    return isset($this->groups[$name]);
  }

  /**
   * @param string $name
   *
   * @return FilterGroup
   */
  public function get(string $name): FilterGroup
  {
    if (!isset($this->groups[$name]))
    {
      throw new \InvalidArgumentException(\sprintf('The filter mapper "%s" has no group "%s".', $this->name, $name));
    }

    return $this->groups[$name];
  }

  /**
   * @param string $name
   *
   * @return $this
   */
  public function remove(string $name): self
  {
    unset($this->groups[$name]);

    return $this;
  }

  /**
   * @return array<string, FilterGroup>
   */
  public function getGroups(): array
  {
    return $this->groups;
  }
}

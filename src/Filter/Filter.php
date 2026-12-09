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

use Austral\FilterBundle\Criteria\ConditionInterface;
use Austral\FormBundle\Mapper\FormMapper;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Austral Filter.
 *
 * Definition of a filter: the fields it adds to the filter form, how the submitted data becomes its value
 * and the criteria of this value. A filter holds no value: the FilterHandler gives it the submitted data.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
abstract class Filter
{
  /**
   * @var array<string, mixed>
   */
  protected array $options;

  /**
   * @param string               $name    Name of the filter, of its field and of its URL parameter
   * @param array<string, mixed> $options
   */
  public function __construct(protected readonly string $name, array $options = [])
  {
    if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name))
    {
      throw new \InvalidArgumentException(\sprintf('The filter name "%s" must contain only letters, digits and "_": use the "property_path" option for a path.', $name));
    }
    $resolver = new OptionsResolver();
    $this->configureOptions($resolver);
    $this->options = $resolver->resolve($options);
  }

  /**
   * @param OptionsResolver $resolver
   *
   * @return void
   */
  protected function configureOptions(OptionsResolver $resolver): void
  {
    $resolver->setDefaults([
      'label' => "fields.{$this->name}.entitled",
      'property_path' => null,
      'field_options' => [],
      'visible' => true,
      'format' => null,
    ]);
    $resolver->setAllowedTypes('label', ['string', 'bool'])
      ->setAllowedValues('label', static fn (string|bool $value): bool => true !== $value)
      ->setAllowedTypes('property_path', ['null', 'string'])
      ->setAllowedTypes('field_options', 'array')
      ->setAllowedTypes('visible', 'bool')
      ->setAllowedTypes('format', ['null', \Closure::class]);
  }

  /**
   * @return string
   */
  public function getName(): string
  {
    return $this->name;
  }

  /**
   * @return array<string, mixed>
   */
  public function getOptions(): array
  {
    return $this->options;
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
      throw new \InvalidArgumentException(\sprintf('The filter "%s" has no option "%s".', $this->name, $name));
    }

    return $this->options[$name];
  }

  /**
   * @return bool
   */
  public function isVisible(): bool
  {
    return $this->options['visible'];
  }

  /**
   * @return string Property path of the criteria, the name of the filter by default
   */
  public function getPropertyPath(): string
  {
    return $this->options['property_path'] ?? $this->name;
  }

  /**
   * Names of the form fields of the filter: the name of the filter by default.
   *
   * @return list<string>
   */
  public function getFieldNames(): array
  {
    return [$this->name];
  }

  /**
   * Adds the fields of the filter to the filter form.
   *
   * @param FormMapper $mapper
   *
   * @return void
   */
  abstract public function buildForm(FormMapper $mapper): void;

  /**
   * Value of the filter from the submitted data, null when the filter is not used.
   *
   * @param array<string, mixed> $data Data of the valid fields of the filter, by field name
   *
   * @return mixed
   */
  abstract public function normalize(array $data): mixed;

  /**
   * @param mixed $value Value given by normalize(), never null
   *
   * @return list<ConditionInterface>
   */
  abstract public function criteria(mixed $value): array;

  /**
   * Active values for the theme (one entry per removable value):
   * fields (form fields cleared by its removal), label, label_parameters, value, translate_value.
   *
   * @param mixed $value Value given by normalize(), never null
   *
   * @return list<array{fields: list<string>, label: string|false, label_parameters: array<string, mixed>, value: string|list<string>, translate_value: bool}>
   */
  public function display(mixed $value): array
  {
    return [self::chip($this->getFieldNames(), $this->options['label'], $this->formatValue($value))];
  }

  /**
   * Options of the Austral field: label and required false, then the field_options.
   *
   * @param array<string, mixed> $options
   *
   * @return array<string, mixed>
   */
  protected function fieldOptions(array $options = []): array
  {
    return array_replace(['label' => $this->options['label'], 'required' => false], $options, $this->options['field_options']);
  }

  /**
   * @param mixed $value
   *
   * @return string
   */
  protected function formatValue(mixed $value): string
  {
    if (null !== $this->options['format'])
    {
      return (string) ($this->options['format'])($value);
    }

    return self::stringify($value);
  }

  /**
   * @param mixed $value
   *
   * @return string
   */
  protected static function stringify(mixed $value): string
  {
    return match (true)
    {
      $value instanceof \BackedEnum => (string) $value->value,
      $value instanceof \UnitEnum => $value->name,
      $value instanceof \DateTimeInterface => $value->format('Y-m-d'),
      \is_bool($value) => $value ? '1' : '0',
      \is_scalar($value), $value instanceof \Stringable => (string) $value,
      \is_array($value) => implode(', ', array_map(self::stringify(...), $value)),
      default => get_debug_type($value),
    };
  }

  /**
   * @param list<string>         $fields
   * @param string|false         $label
   * @param string|list<string>  $value
   * @param bool                 $translateValue
   * @param array<string, mixed> $labelParameters
   *
   * @return array{fields: list<string>, label: string|false, label_parameters: array<string, mixed>, value: string|list<string>, translate_value: bool}
   */
  protected static function chip(array $fields, string|false $label, string|array $value, bool $translateValue = false, array $labelParameters = []): array
  {
    return [
      'fields' => $fields,
      'label' => $label,
      'label_parameters' => $labelParameters,
      'value' => $value,
      'translate_value' => $translateValue,
    ];
  }
}

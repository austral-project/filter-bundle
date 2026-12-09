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
use Austral\FormBundle\Field\ChoiceField;
use Austral\FormBundle\Field\SelectField;
use Austral\FormBundle\Mapper\FormMapper;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Austral Choice Filter.
 *
 * One value (=) or several (IN) among the choices (label => value, as Symfony). The value 0 and the
 * value "0" are values like the others. The labels are translation keys, or shown as they are with
 * translate_choices false (values of the data: levels, codes...).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class ChoiceFilter extends Filter
{
  public const string WIDGET_SELECT = 'select';
  public const string WIDGET_CHOICE = 'choice';

  /**
   * @param OptionsResolver $resolver
   *
   * @return void
   */
  protected function configureOptions(OptionsResolver $resolver): void
  {
    parent::configureOptions($resolver);
    $resolver->setRequired('choices')
      ->setDefaults([
        'multiple' => false,
        'widget' => self::WIDGET_SELECT,
        'placeholder' => 'filter.all',
        'translate_choices' => true,
      ])
      ->setAllowedTypes('choices', 'array')
      ->setAllowedTypes('translate_choices', 'bool')
      ->setAllowedTypes('multiple', 'bool')
      ->setAllowedValues('widget', [self::WIDGET_SELECT, self::WIDGET_CHOICE])
      ->setAllowedTypes('placeholder', ['string', 'bool'])
      ->setAllowedValues('placeholder', static fn (string|bool $value): bool => true !== $value);
  }

  /**
   * @param FormMapper $mapper
   *
   * @return void
   */
  public function buildForm(FormMapper $mapper): void
  {
    $options = ['multiple' => $this->options['multiple']] + $this->placeholderOptions();
    if (!$this->options['translate_choices'])
    {
      $options['form_options'] = ($options['form_options'] ?? []) + ['choice_translation_domain' => false];
    }
    $options = $this->fieldOptions($options);
    $mapper->add(self::WIDGET_CHOICE === $this->options['widget']
      ? ChoiceField::create($this->name, $this->options['choices'], $options)
      : SelectField::create($this->name, $this->options['choices'], $options));
  }

  /**
   * @return array<string, mixed>
   */
  protected function placeholderOptions(): array
  {
    if ($this->options['multiple'])
    {
      return [];
    }

    return ['form_options' => ['placeholder' => $this->options['placeholder']]];
  }

  /**
   * @param array<string, mixed> $data
   *
   * @return mixed
   */
  public function normalize(array $data): mixed
  {
    $value = $data[$this->name] ?? null;
    if (\is_array($value))
    {
      $value = array_values(array_filter($value, static fn (mixed $one): bool => null !== $one && '' !== $one));

      return [] === $value ? null : $value;
    }

    return null === $value || '' === $value ? null : $value;
  }

  /**
   * @param mixed $value
   *
   * @return list<Criterion>
   */
  public function criteria(mixed $value): array
  {
    if (\is_array($value))
    {
      return [new Criterion($this->getPropertyPath(), Operator::IN, array_map(self::queryValue(...), $value))];
    }

    return [new Criterion($this->getPropertyPath(), Operator::EQUAL, self::queryValue($value))];
  }

  /**
   * @param mixed $value
   *
   * @return array<int, array{fields: list<string>, label: string|false, label_parameters: array<string, mixed>, value: string|list<string>, translate_value: bool}>
   */
  public function display(mixed $value): array
  {
    if (null !== $this->options['format'])
    {
      return parent::display($value);
    }
    $labels = [];
    foreach ((array) $value as $one)
    {
      $label = $this->choiceLabel($one);
      $labels[] = $label ?? self::stringify($one);
    }

    return [self::chip($this->getFieldNames(), $this->options['label'], \is_array($value) ? $labels : $labels[0], $this->options['translate_choices'])];
  }

  /**
   * Label of a value among the choices (groups of choices included).
   *
   * @param mixed $value
   *
   * @return string|null
   */
  protected function choiceLabel(mixed $value): ?string
  {
    $search = static function (array $choices) use (&$search, $value): ?string {
      foreach ($choices as $label => $choice)
      {
        if (\is_array($choice))
        {
          if (null !== ($found = $search($choice)))
          {
            return $found;
          }
        }
        elseif ($choice === $value || (\is_scalar($choice) && \is_scalar($value) && (string) $choice === (string) $value))
        {
          return (string) $label;
        }
      }

      return null;
    };

    return $search($this->options['choices']);
  }

  /**
   * An enum is compared by its backing value.
   *
   * @param mixed $value
   *
   * @return mixed
   */
  private static function queryValue(mixed $value): mixed
  {
    return $value instanceof \BackedEnum ? $value->value : $value;
  }
}

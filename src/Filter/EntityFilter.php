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
use Austral\FormBundle\Field\EntityField;
use Austral\FormBundle\Mapper\FormMapper;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\PropertyAccess\PropertyAccess;

/**
 * Austral Entity Filter.
 *
 * One entity (=) or several (IN) of an association. The URL holds the ids; the criterion compares the
 * association with the entities, so Doctrine compares their ids. The field never creates nor edits the entity
 * in a modal (allow.create and allow.edit are always false, even with field_options). The option choice_label gives
 * the label of an entity in the field and in the active filters.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class EntityFilter extends Filter
{
  /**
   * @param OptionsResolver $resolver
   *
   * @return void
   */
  protected function configureOptions(OptionsResolver $resolver): void
  {
    parent::configureOptions($resolver);
    $resolver->setRequired('class')
      ->setDefaults([
        'multiple' => false,
        'choice_label' => null,
        'query_builder' => null,
        'placeholder' => 'filter.all',
      ])
      ->setAllowedTypes('class', 'string')
      ->setAllowedTypes('multiple', 'bool')
      ->setAllowedTypes('choice_label', ['null', 'string', 'callable'])
      ->setAllowedTypes('query_builder', ['null', 'callable'])
      ->setAllowedTypes('placeholder', 'string');
  }

  /**
   * @param FormMapper $mapper
   *
   * @return void
   */
  public function buildForm(FormMapper $mapper): void
  {
    $options = [
      'multiple' => $this->options['multiple'],
      'choice_label' => $this->options['choice_label'],
      'query_builder' => $this->options['query_builder'],
    ];
    if (!$this->options['multiple'])
    {
      $options['form_options'] = ['placeholder' => $this->options['placeholder']];
    }
    $fieldOptions = $this->fieldOptions($options);
    $fieldOptions['allow'] = ['create' => false, 'edit' => false];
    $mapper->add(EntityField::create($this->name, $this->options['class'], $fieldOptions));
  }

  /**
   * @param array<string, mixed> $data
   *
   * @return object|list<object>|null
   */
  public function normalize(array $data): object|array|null
  {
    $value = $data[$this->name] ?? null;
    if (is_iterable($value))
    {
      $entities = [];
      foreach ($value as $entity)
      {
        if (\is_object($entity))
        {
          $entities[] = $entity;
        }
      }

      return [] === $entities ? null : $entities;
    }

    return \is_object($value) ? $value : null;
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
      return [new Criterion($this->getPropertyPath(), Operator::IN, $value)];
    }

    return [new Criterion($this->getPropertyPath(), Operator::EQUAL, $value)];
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

    if (!\is_array($value))
    {
      return [$this->chip($this->getFieldNames(), $this->options['label'], $this->entityLabel($value, 0))];
    }
    $labels = [];
    foreach (array_values($value) as $index => $entity)
    {
      $labels[] = $this->entityLabel($entity, $index);
    }

    return [$this->chip($this->getFieldNames(), $this->options['label'], $labels)];
  }

  /**
   * Label of an entity in the active filters: the option choice_label, read as Symfony does for the field (property
   * path, or callable with the entity, its key and its value), otherwise the text of the entity.
   *
   * @param mixed $entity
   * @param int   $index  Position among the values of the filter
   *
   * @return string
   */
  private function entityLabel(mixed $entity, int $index): string
  {
    $choiceLabel = $this->options['choice_label'];
    if (null === $choiceLabel || !\is_object($entity))
    {
      return $this->stringify($entity);
    }
    // A string is always a property path: "date" or "key" are also PHP functions.
    $label = \is_string($choiceLabel)
      ? PropertyAccess::createPropertyAccessor()->getValue($entity, $choiceLabel)
      : $choiceLabel($entity, $index, $this->entityValue($entity, $index));

    return \is_string($label) || \is_int($label) || \is_float($label) || $label instanceof \Stringable ? (string) $label : $this->stringify($entity);
  }

  /**
   * Value of an entity in the field: its property "id" when it is readable, otherwise its position.
   *
   * @param object $entity
   * @param int    $index
   *
   * @return string
   */
  private function entityValue(object $entity, int $index): string
  {
    $accessor = PropertyAccess::createPropertyAccessor();
    $id = $accessor->isReadable($entity, 'id') ? $accessor->getValue($entity, 'id') : null;

    return \is_int($id) || \is_string($id) || $id instanceof \Stringable ? (string) $id : (string) $index;
  }
}

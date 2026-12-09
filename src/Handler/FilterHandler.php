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

use Austral\FilterBundle\Event\CriteriaEvent;
use Austral\FilterBundle\Event\FilterEvents;
use Austral\FilterBundle\Form\FilterFormFactory;
use Austral\FilterBundle\Mapper\FilterMapper;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Austral Filter Handler.
 *
 * Reads the values of the filters from the query parameters {parameter}[{group}][{field}]: each group form
 * is submitted with its parameters, the valid fields give the values of the filters (an invalid value,
 * such as a malformed date or an unknown choice, is ignored), then the criteria are computed and given to
 * FilterEvents::CRITERIA.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class FilterHandler
{
  /**
   * @param FilterFormFactory        $formFactory
   * @param EventDispatcherInterface $dispatcher
   */
  public function __construct(
    private readonly FilterFormFactory $formFactory,
    private readonly EventDispatcherInterface $dispatcher,
  ) {
  }

  /**
   * @param FilterMapper $mapper
   * @param Request      $request
   *
   * @return FilterState
   */
  public function handle(FilterMapper $mapper, Request $request): FilterState
  {
    $query = $request->query->all();
    $submitted = $query[$mapper->getOption('parameter')] ?? [];
    $submitted = \is_array($submitted) ? $submitted : [];

    $values = [];
    $criteria = [];
    $forms = [];
    foreach ($mapper->getGroups() as $name => $group)
    {
      $form = $this->formFactory->create($mapper, $group);
      $groupData = \is_array($submitted[$name] ?? null) ? $submitted[$name] : [];
      $form->submit([$name => $groupData]);
      $groupForm = $form->get($name);

      $groupValues = [];
      $groupCriteria = [];
      foreach ($group->getVisibleFilters() as $filterName => $filter)
      {
        $value = $filter->normalize(self::validData($groupForm, $filter->getFieldNames()));
        if (null !== $value)
        {
          $groupValues[$filterName] = $value;
          array_push($groupCriteria, ...$filter->criteria($value));
        }
      }

      $event = new CriteriaEvent($mapper, $group, $groupValues, $groupCriteria);
      $this->dispatcher->dispatch($event, FilterEvents::CRITERIA);

      $values[$name] = $groupValues;
      $criteria[$name] = $event->getCriteria();
      $forms[$name] = $form;
    }

    return new FilterState($mapper, $query, $values, $criteria, $forms);
  }

  /**
   * @param FormInterface<mixed> $groupForm
   * @param list<string>         $fieldNames
   *
   * @return array<string, mixed>
   */
  private static function validData(FormInterface $groupForm, array $fieldNames): array
  {
    $data = [];
    foreach ($fieldNames as $fieldName)
    {
      if (!$groupForm->has($fieldName))
      {
        continue;
      }
      $field = $groupForm->get($fieldName);
      if ($field->isSynchronized() && $field->isValid())
      {
        $data[$fieldName] = $field->getData();
      }
    }

    return $data;
  }
}

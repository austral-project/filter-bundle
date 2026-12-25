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

namespace Austral\FilterBundle\Form;

use Austral\FilterBundle\Mapper\FilterGroup;
use Austral\FilterBundle\Mapper\FilterMapper;
use Austral\FormBundle\Form\Type\AustralFormType;
use Austral\FormBundle\Mapper\FormMapper;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;

/**
 * Austral Filter Form Factory.
 *
 * Builds the form of a group: a root FilterFormType named after the URL parameter, with one child named
 * after the group, an AustralFormType holding the fields of the visible filters. The HTML names are
 * {parameter}[{group}][{field}]. An unknown field is ignored: a saved URL can hold a filter that no longer exists.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class FilterFormFactory
{
  /**
   * @param FormFactoryInterface $formFactory
   */
  public function __construct(private readonly FormFactoryInterface $formFactory)
  {
  }

  /**
   * @param FilterMapper $mapper
   * @param FilterGroup  $group
   *
   * @return FormInterface<mixed>
   */
  public function create(FilterMapper $mapper, FilterGroup $group): FormInterface
  {
    $formMapper = new FormMapper($group->getName())->setTranslationDomain($mapper->getOption('translation_domain'));
    foreach ($group->getVisibleFilters() as $filter)
    {
      $filter->buildForm($formMapper);
    }

    return $this->formFactory->createNamedBuilder($mapper->getOption('parameter'), FilterFormType::class)
      ->add($group->getName(), AustralFormType::class, ['mapper' => $formMapper, 'label' => false, 'allow_extra_fields' => true])
      ->getForm();
  }
}

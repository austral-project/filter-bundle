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

use Symfony\Component\Form\AbstractType;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Austral Filter Form Type.
 *
 * Root of a filter form: sent with GET, without CSRF token (it changes nothing), extra parameters allowed.
 *
 * @extends AbstractType<mixed>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class FilterFormType extends AbstractType
{
  /**
   * @param OptionsResolver $resolver
   *
   * @return void
   */
  public function configureOptions(OptionsResolver $resolver): void
  {
    $resolver->setDefaults([
      'method' => 'GET',
      'required' => false,
      'allow_extra_fields' => true,
    ]);
    // "csrf_protection" comes from the CSRF extension of the form component, when it is enabled.
    if ($resolver->isDefined('csrf_protection'))
    {
      $resolver->setDefault('csrf_protection', false);
    }
  }

  /**
   * @return string
   */
  public function getBlockPrefix(): string
  {
    return 'austral_filter';
  }
}

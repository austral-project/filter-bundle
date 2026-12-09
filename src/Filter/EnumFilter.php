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

use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Austral Enum Filter.
 *
 * A ChoiceFilter whose choices are the cases of a backed enum: label "{label_prefix}{value}" (the name of
 * the case without prefix), value the backing value, compared with the column.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class EnumFilter extends ChoiceFilter
{
  /**
   * @param OptionsResolver $resolver
   *
   * @return void
   */
  protected function configureOptions(OptionsResolver $resolver): void
  {
    parent::configureOptions($resolver);
    $resolver->setRequired('enum')
      ->setDefaults([
        'label_prefix' => null,
        'cases' => null,
        'choices' => static function (Options $options): array {
          $choices = [];
          /** @var class-string<\BackedEnum> $enum */
          $enum = $options['enum'];
          foreach ($options['cases'] ?? $enum::cases() as $case)
          {
            $label = null !== $options['label_prefix'] ? $options['label_prefix'].$case->value : $case->name;
            $choices[$label] = $case->value;
          }

          return $choices;
        },
      ])
      ->setAllowedTypes('enum', 'string')
      ->setAllowedValues('enum', static fn (string $enum): bool => is_subclass_of($enum, \BackedEnum::class))
      ->setAllowedTypes('label_prefix', ['null', 'string'])
      ->setAllowedTypes('cases', ['null', \BackedEnum::class.'[]']);
  }
}

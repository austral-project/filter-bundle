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
use Austral\FilterBundle\Criteria\Criterion;
use Austral\FilterBundle\Criteria\Operator;
use Austral\FilterBundle\Doctrine\DoctrineFilterApplier;
use Austral\FormBundle\Field\TextField;
use Austral\FormBundle\Mapper\FormMapper;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Austral Text Filter.
 *
 * Searches a text: contains (default), equal, starts with or ends with the submitted text, case insensitive
 * by default. "%" and "_" typed by the user are searched as such.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class TextFilter extends Filter
{
  public const string CONTAINS = 'contains';
  public const string EQUAL = 'equal';
  public const string STARTS_WITH = 'starts_with';
  public const string ENDS_WITH = 'ends_with';

  /**
   * @param OptionsResolver $resolver
   *
   * @return void
   */
  protected function configureOptions(OptionsResolver $resolver): void
  {
    parent::configureOptions($resolver);
    $resolver->setDefaults([
      'operator' => self::CONTAINS,
      'case_sensitive' => false,
    ]);
    $resolver->setAllowedValues('operator', [self::CONTAINS, self::EQUAL, self::STARTS_WITH, self::ENDS_WITH])
      ->setAllowedTypes('case_sensitive', 'bool');
  }

  /**
   * @param FormMapper $mapper
   *
   * @return void
   */
  public function buildForm(FormMapper $mapper): void
  {
    $mapper->add(TextField::create($this->name, $this->fieldOptions()));
  }

  /**
   * @param array<string, mixed> $data
   *
   * @return string|null
   */
  public function normalize(array $data): ?string
  {
    $value = $data[$this->name] ?? null;
    if (!\is_scalar($value))
    {
      return null;
    }
    $value = trim((string) $value);

    return '' === $value ? null : $value;
  }

  /**
   * @param mixed $value
   *
   * @return list<ConditionInterface>
   */
  public function criteria(mixed $value): array
  {
    $caseInsensitive = !$this->options['case_sensitive'];
    if (self::EQUAL === $this->options['operator'])
    {
      return [new Criterion($this->getPropertyPath(), Operator::EQUAL, (string) $value, $caseInsensitive)];
    }
    $pattern = DoctrineFilterApplier::escapeLike((string) $value);
    $pattern = match ($this->options['operator'])
    {
      self::STARTS_WITH => "{$pattern}%",
      self::ENDS_WITH => "%{$pattern}",
      default => "%{$pattern}%",
    };

    return [new Criterion($this->getPropertyPath(), Operator::LIKE, $pattern, $caseInsensitive)];
  }
}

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

namespace Austral\FilterBundle\Criteria;

/**
 * Austral Filter Criterion.
 *
 * One condition on a property of the filtered items: property path, operator and value. A filter produces
 * criteria; an applier (DoctrineFilterApplier) turns them into a query. For LIKE, the value is the pattern,
 * with "%" and "_" escaped by "!" (see DoctrineFilterApplier::escapeLike()).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class Criterion implements ConditionInterface
{
  /**
   * @param string $path            Property path from the filtered entity: "title", "category.name"
   * @param string $operator        One of Operator::ALL
   * @param mixed  $value           Null for IS NULL / IS NOT NULL, a non-empty list for IN
   * @param bool   $caseInsensitive For EQUAL and LIKE on strings
   */
  public function __construct(
    public string $path,
    public string $operator,
    public mixed $value = null,
    public bool $caseInsensitive = false,
  ) {
    if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*(\.[A-Za-z_][A-Za-z0-9_]*)*$/', $path))
    {
      throw new \InvalidArgumentException(\sprintf('The property path "%s" of a criterion is invalid.', $path));
    }
    if (!\in_array($operator, Operator::ALL, true))
    {
      throw new \InvalidArgumentException(\sprintf('Unknown operator "%s": use one of the Operator constants.', $operator));
    }
    if (\in_array($operator, [Operator::IS_NULL, Operator::IS_NOT_NULL], true) && null !== $value)
    {
      throw new \InvalidArgumentException(\sprintf('The operator "%s" takes no value.', $operator));
    }
    if (Operator::IN === $operator && (!\is_array($value) || [] === $value))
    {
      throw new \InvalidArgumentException('The operator "IN" takes a non-empty array.');
    }
    if (Operator::LIKE === $operator && !\is_string($value))
    {
      throw new \InvalidArgumentException('The operator "LIKE" takes a string pattern.');
    }
  }
}

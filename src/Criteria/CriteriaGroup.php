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
 * Austral Criteria Group.
 *
 * Conditions combined with AND or OR, groups included: (a OR b OR (c AND d)).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class CriteriaGroup implements ConditionInterface
{
  public const string AND = 'AND';
  public const string OR = 'OR';

  /**
   * @var list<ConditionInterface>
   */
  public array $conditions;

  /**
   * @param string                    $type       CriteriaGroup::AND or CriteriaGroup::OR
   * @param array<ConditionInterface> $conditions At least one
   */
  public function __construct(public string $type, array $conditions)
  {
    if (!\in_array($type, [self::AND, self::OR], true))
    {
      throw new \InvalidArgumentException(\sprintf('The type of a criteria group must be "AND" or "OR", "%s" given.', $type));
    }
    if ([] === $conditions)
    {
      throw new \InvalidArgumentException('A criteria group needs at least one condition.');
    }
    $this->conditions = array_values($conditions);
  }

  /**
   * @param ConditionInterface ...$conditions
   *
   * @return self
   */
  public static function or(ConditionInterface ...$conditions): self
  {
    return new self(self::OR, array_values($conditions));
  }

  /**
   * @param ConditionInterface ...$conditions
   *
   * @return self
   */
  public static function and(ConditionInterface ...$conditions): self
  {
    return new self(self::AND, array_values($conditions));
  }
}

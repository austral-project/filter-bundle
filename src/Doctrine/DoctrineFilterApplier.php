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

namespace Austral\FilterBundle\Doctrine;

use Austral\FilterBundle\Criteria\ConditionInterface;
use Austral\FilterBundle\Criteria\CriteriaGroup;
use Austral\FilterBundle\Criteria\Criterion;
use Austral\FilterBundle\Criteria\Operator;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Query\Expr\Join;
use Doctrine\ORM\QueryBuilder;

/**
 * Austral Doctrine Filter Applier.
 *
 * Applies conditions to a Doctrine QueryBuilder (AND between the conditions, AND / OR inside a group):
 *  - the property path is checked against the mapping of the root entity;
 *  - each single-valued association of the path is left-joined once, an existing join on the same
 *    association is reused;
 *  - from a collection (one-to-many, many-to-many) on, the condition is an EXISTS subquery: an item
 *    matching through several elements of the collection is found once, and the count stays right;
 *    IS NULL / IS NOT NULL on a collection are IS EMPTY / IS NOT EMPTY;
 *  - every value is a parameter with a unique name, typed from the mapping of the field;
 *  - a text searched in a field that is not a text (number, date...) is compared with the text of the field;
 *  - IN takes an array, LIKE escapes with "!", a case insensitive criterion compares LOWER() of the field;
 *  - IN with booleans, dates... is one comparison per value, so that each one is typed from the mapping.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class DoctrineFilterApplier
{
  public const string ESCAPE_CHARACTER = '!';

  public const string ALIAS_PREFIX = 'austral_filter';

  /**
   * Doctrine types compared as they are with a text.
   *
   * @var list<string>
   */
  private const array TEXT_TYPES = [
    Types::STRING,
    Types::TEXT,
    Types::ASCII_STRING,
  ];

  /**
   * Doctrine types of the numbers ("number" and "smallfloat" have no constant in the first versions of DBAL 4).
   *
   * @var list<string>
   */
  private const array NUMERIC_TYPES = [
    Types::INTEGER,
    Types::SMALLINT,
    Types::BIGINT,
    Types::DECIMAL,
    'number',
    Types::FLOAT,
    'smallfloat',
  ];

  /**
   * Number of names (parameters and subquery aliases) given, by query builder.
   *
   * @var \WeakMap<QueryBuilder, int>
   */
  private \WeakMap $names;

  public function __construct()
  {
    $this->names = new \WeakMap();
  }

  /**
   * Escapes "%", "_" and the escape character of a text searched with LIKE.
   *
   * @param string $value
   *
   * @return string
   */
  public static function escapeLike(string $value): string
  {
    $escape = self::ESCAPE_CHARACTER;

    return str_replace([$escape, '%', '_'], ["{$escape}{$escape}", "{$escape}%", "{$escape}_"], $value);
  }

  /**
   * @param QueryBuilder                 $queryBuilder
   * @param iterable<ConditionInterface> $conditions
   *
   * @return QueryBuilder
   */
  public function apply(QueryBuilder $queryBuilder, iterable $conditions): QueryBuilder
  {
    foreach ($conditions as $condition)
    {
      $queryBuilder->andWhere($this->expression($queryBuilder, $condition));
    }

    return $queryBuilder;
  }

  /**
   * @param QueryBuilder       $queryBuilder
   * @param ConditionInterface $condition
   *
   * @return string
   */
  private function expression(QueryBuilder $queryBuilder, ConditionInterface $condition): string
  {
    if ($condition instanceof CriteriaGroup)
    {
      $expressions = array_map(fn (ConditionInterface $child): string => $this->expression($queryBuilder, $child), $condition->conditions);

      return '('.implode(" {$condition->type} ", $expressions).')';
    }
    if (!$condition instanceof Criterion)
    {
      throw new \InvalidArgumentException(\sprintf('Unsupported condition "%s".', get_debug_type($condition)));
    }

    return $this->criterionExpression($queryBuilder, $condition);
  }

  /**
   * @param QueryBuilder $queryBuilder
   * @param Criterion    $criterion
   *
   * @return string
   */
  private function criterionExpression(QueryBuilder $queryBuilder, Criterion $criterion): string
  {
    $rootAliases = $queryBuilder->getRootAliases();
    $rootEntities = $queryBuilder->getRootEntities();
    if (!$rootAliases || !$rootEntities)
    {
      throw new \LogicException('The query builder has no root entity: call select() and from() first.');
    }
    $alias = $rootAliases[0];
    /** @var class-string $class */
    $class = $rootEntities[0];
    $metadata = $this->metadata($queryBuilder, $class);

    $parts = explode('.', $criterion->path);
    $field = array_pop($parts);

    // Single-valued associations: joins of the query.
    $joined = [];
    while ($parts && !$this->isCollection($metadata, $criterion->path, $parts[0]))
    {
      $association = array_shift($parts);
      $joined[] = $association;
      $alias = $this->joinAlias($queryBuilder, "{$alias}.{$association}", self::ALIAS_PREFIX.'_'.implode('_', $joined));
      $metadata = $this->metadata($queryBuilder, $metadata->getAssociationTargetClass($association));
    }

    if (!$parts)
    {
      if ($metadata->hasField($field) || !$this->isCollection($metadata, $criterion->path, $field))
      {
        return $this->condition($queryBuilder, "{$alias}.{$field}", $criterion, $this->fieldType($metadata, $criterion->path, $field));
      }
      if (\in_array($criterion->operator, [Operator::IS_NULL, Operator::IS_NOT_NULL], true))
      {
        return "{$alias}.{$field} ".(Operator::IS_NULL === $criterion->operator ? 'IS EMPTY' : 'IS NOT EMPTY');
      }
    }

    // From the first collection on: EXISTS subquery anchored on the current alias.
    $identifier = $metadata->getSingleIdentifierFieldName();
    $subAlias = $this->name($queryBuilder, 'e');
    $dql = "SELECT {$subAlias}.{$identifier} FROM {$metadata->getName()} {$subAlias}";
    $current = $subAlias;
    foreach ($parts as $association)
    {
      if (!$metadata->hasAssociation($association))
      {
        throw new \InvalidArgumentException(\sprintf('The property path "%s" is invalid: "%s" is not an association of "%s".', $criterion->path, $association, $metadata->getName()));
      }
      $joinAlias = $this->name($queryBuilder, 'j');
      $dql .= " INNER JOIN {$current}.{$association} {$joinAlias}";
      $current = $joinAlias;
      $metadata = $this->metadata($queryBuilder, $metadata->getAssociationTargetClass($association));
    }
    if (!$metadata->hasField($field) && $this->isCollection($metadata, $criterion->path, $field))
    {
      if (\in_array($criterion->operator, [Operator::IS_NULL, Operator::IS_NOT_NULL], true))
      {
        $condition = "{$current}.{$field} ".(Operator::IS_NULL === $criterion->operator ? 'IS EMPTY' : 'IS NOT EMPTY');
      }
      else
      {
        $joinAlias = $this->name($queryBuilder, 'j');
        $dql .= " INNER JOIN {$current}.{$field} {$joinAlias}";
        $condition = $this->condition($queryBuilder, $joinAlias, $criterion, null);
      }
    }
    else
    {
      $condition = $this->condition($queryBuilder, "{$current}.{$field}", $criterion, $this->fieldType($metadata, $criterion->path, $field));
    }

    return "EXISTS ({$dql} WHERE {$subAlias}.{$identifier} = {$alias}.{$identifier} AND {$condition})";
  }

  /**
   * @param QueryBuilder $queryBuilder
   * @param string       $expression   DQL of the compared field or entity
   * @param Criterion    $criterion
   * @param string|null  $type         Doctrine type of the field, null for an association
   *
   * @return string
   */
  private function condition(QueryBuilder $queryBuilder, string $expression, Criterion $criterion, ?string $type): string
  {
    $operator = $criterion->operator;
    if (Operator::IS_NULL === $operator || Operator::IS_NOT_NULL === $operator)
    {
      return "{$expression} {$operator}";
    }

    $value = $criterion->value;
    if (null !== $type && Operator::IN === $operator && $this->hasTypedValue($value))
    {
      return $this->typedInExpression($queryBuilder, $expression, $value, $type);
    }
    if (null !== $type && $this->isComparedAsText($criterion, $type))
    {
      $expression = "CONCAT({$expression}, '')";
      $type = Types::STRING;
    }
    if ($criterion->caseInsensitive && \is_string($value))
    {
      $expression = "LOWER({$expression})";
      $value = mb_strtolower($value);
    }
    $parameter = $this->name($queryBuilder, 'p');
    if (null === $type || Operator::IN === $operator)
    {
      $queryBuilder->setParameter($parameter, $value);
    }
    else
    {
      $queryBuilder->setParameter($parameter, $this->dateForType($value, $type), $type);
    }

    return match ($operator)
    {
      Operator::IN => "{$expression} IN (:{$parameter})",
      Operator::LIKE => "{$expression} LIKE :{$parameter} ESCAPE '".self::ESCAPE_CHARACTER."'",
      default => "{$expression} {$operator} :{$parameter}",
    };
  }

  /**
   * A text searched in a field that is not a text: the value cannot be bound with the type of the field ("%6%" is
   * not an integer).
   *
   * @param Criterion $criterion
   * @param string    $type      Doctrine type of the field
   *
   * @return bool
   */
  private function isComparedAsText(Criterion $criterion, string $type): bool
  {
    if (!\is_string($criterion->value) || \in_array($type, self::TEXT_TYPES, true))
    {
      return false;
    }
    if (Operator::LIKE === $criterion->operator || $criterion->caseInsensitive)
    {
      return true;
    }

    return Operator::EQUAL === $criterion->operator && \in_array($type, self::NUMERIC_TYPES, true) && !is_numeric($criterion->value);
  }

  /**
   * The array of an IN is bound without the type of the field: right for integers, strings and backed enums
   * (Doctrine converts them) only.
   *
   * @param array<mixed> $values
   *
   * @return bool
   */
  private function hasTypedValue(array $values): bool
  {
    return array_any($values, static fn (mixed $value): bool => !\is_int($value) && !\is_string($value) && !$value instanceof \BackedEnum);
  }

  /**
   * IN as one comparison per value, each value bound with the type of the field.
   *
   * @param QueryBuilder $queryBuilder
   * @param string       $expression   DQL of the compared field
   * @param array<mixed> $values
   * @param string       $type         Doctrine type of the field
   *
   * @return string
   */
  private function typedInExpression(QueryBuilder $queryBuilder, string $expression, array $values, string $type): string
  {
    $comparisons = [];
    foreach ($values as $value)
    {
      $parameter = $this->name($queryBuilder, 'p');
      $queryBuilder->setParameter($parameter, $this->dateForType($value, $type), $type);
      $comparisons[] = "{$expression} = :{$parameter}";
    }

    return '('.implode(' OR ', $comparisons).')';
  }

  /**
   * @param QueryBuilder $queryBuilder
   * @param string       $class
   *
   * @return ClassMetadata<object>
   */
  private function metadata(QueryBuilder $queryBuilder, string $class): ClassMetadata
  {
    /* @var class-string $class */
    return $queryBuilder->getEntityManager()->getClassMetadata($class);
  }

  /**
   * @param ClassMetadata<object> $metadata
   * @param string                $path
   * @param string                $association
   *
   * @return bool
   */
  private function isCollection(ClassMetadata $metadata, string $path, string $association): bool
  {
    if (!$metadata->hasAssociation($association))
    {
      if ($metadata->hasField($association))
      {
        throw new \InvalidArgumentException(\sprintf('The property path "%s" is invalid: "%s" is not an association of "%s".', $path, $association, $metadata->getName()));
      }

      throw new \InvalidArgumentException(\sprintf('The property path "%s" is invalid: "%s" is not a field of "%s".', $path, $association, $metadata->getName()));
    }

    return $metadata->isCollectionValuedAssociation($association);
  }

  /**
   * A mutable Doctrine date type takes a DateTime, an immutable one a DateTimeImmutable.
   *
   * @param mixed  $value
   * @param string $type
   *
   * @return mixed
   */
  private function dateForType(mixed $value, string $type): mixed
  {
    if (!$value instanceof \DateTimeInterface)
    {
      return $value;
    }
    if (\in_array($type, [Types::DATE_MUTABLE, Types::DATETIME_MUTABLE, Types::DATETIMETZ_MUTABLE, Types::TIME_MUTABLE], true))
    {
      return \DateTime::createFromInterface($value);
    }

    return \DateTimeImmutable::createFromInterface($value);
  }

  /**
   * @param ClassMetadata<object> $metadata
   * @param string                $path
   * @param string                $field
   *
   * @return string|null
   */
  private function fieldType(ClassMetadata $metadata, string $path, string $field): ?string
  {
    if ($metadata->hasField($field))
    {
      return $metadata->getTypeOfField($field);
    }
    if ($metadata->hasAssociation($field))
    {
      return null;
    }

    throw new \InvalidArgumentException(\sprintf('The property path "%s" is invalid: "%s" is not a field of "%s".', $path, $field, $metadata->getName()));
  }

  /**
   * Alias of the join on this association: the existing one, or a new left join.
   *
   * @param QueryBuilder $queryBuilder
   * @param string       $join         "alias.association"
   * @param string       $newAlias
   *
   * @return string
   */
  private function joinAlias(QueryBuilder $queryBuilder, string $join, string $newAlias): string
  {
    /** @var array<string, list<Join>> $joinParts */
    $joinParts = $queryBuilder->getDQLPart('join');
    foreach ($joinParts as $joins)
    {
      foreach ($joins as $existing)
      {
        if ($existing->getJoin() === $join)
        {
          return (string) $existing->getAlias();
        }
      }
    }
    $alias = $newAlias;
    for ($index = 2; \in_array($alias, $queryBuilder->getAllAliases(), true); ++$index)
    {
      $alias = "{$newAlias}_{$index}";
    }
    $queryBuilder->leftJoin($join, $alias);

    return $alias;
  }

  /**
   * Unique name of a parameter (p) or of a subquery alias (e, j) for this query builder.
   *
   * @param QueryBuilder $queryBuilder
   * @param string       $kind
   *
   * @return string
   */
  private function name(QueryBuilder $queryBuilder, string $kind): string
  {
    $index = $this->names[$queryBuilder] ?? 0;
    do
    {
      $name = self::ALIAS_PREFIX."_{$kind}{$index}";
      ++$index;
    }
    while (null !== $queryBuilder->getParameter($name) || \in_array($name, $queryBuilder->getAllAliases(), true));
    $this->names[$queryBuilder] = $index;

    return $name;
  }
}

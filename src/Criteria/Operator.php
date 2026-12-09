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
 * Austral Filter Operators.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class Operator
{
  public const string EQUAL = '=';
  public const string NOT_EQUAL = '<>';
  public const string GREATER = '>';
  public const string GREATER_OR_EQUAL = '>=';
  public const string LESS = '<';
  public const string LESS_OR_EQUAL = '<=';
  public const string IN = 'IN';
  public const string LIKE = 'LIKE';
  public const string IS_NULL = 'IS NULL';
  public const string IS_NOT_NULL = 'IS NOT NULL';

  public const array ALL = [
    self::EQUAL,
    self::NOT_EQUAL,
    self::GREATER,
    self::GREATER_OR_EQUAL,
    self::LESS,
    self::LESS_OR_EQUAL,
    self::IN,
    self::LIKE,
    self::IS_NULL,
    self::IS_NOT_NULL,
  ];

  private function __construct()
  {
  }
}

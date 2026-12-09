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

namespace Austral\FilterBundle\Event;

/**
 * Austral Filter Events.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class FilterEvents
{
  /**
   * FilterMapperEvent: the mapper is created, before its configuration.
   */
  public const string CONFIGURE_BEFORE = 'austral.filter.configure_before';

  /**
   * FilterMapperEvent: the mapper is configured.
   */
  public const string CONFIGURE_AFTER = 'austral.filter.configure_after';

  /**
   * CriteriaEvent: the criteria of a group are computed from the values, before they are applied.
   */
  public const string CRITERIA = 'austral.filter.criteria';

  private function __construct()
  {
  }
}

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

use Austral\FilterBundle\Mapper\FilterMapper;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Austral Filter Mapper Event.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class FilterMapperEvent extends Event
{
  /**
   * @param FilterMapper $mapper
   */
  public function __construct(private readonly FilterMapper $mapper)
  {
  }

  /**
   * @return FilterMapper
   */
  public function getMapper(): FilterMapper
  {
    return $this->mapper;
  }
}

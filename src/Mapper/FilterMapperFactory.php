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

namespace Austral\FilterBundle\Mapper;

use Austral\FilterBundle\Event\FilterEvents;
use Austral\FilterBundle\Event\FilterMapperEvent;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Austral Filter Mapper Factory.
 *
 * Creates a filter mapper and dispatches FilterEvents::CONFIGURE_BEFORE, then calls the configure callable,
 * then dispatches FilterEvents::CONFIGURE_AFTER.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class FilterMapperFactory
{
  /**
   * @param EventDispatcherInterface $dispatcher
   */
  public function __construct(private readonly EventDispatcherInterface $dispatcher)
  {
  }

  /**
   * @param string                              $name
   * @param array<string, mixed>                $options   Options of the FilterMapper
   * @param (callable(FilterMapper): void)|null $configure
   *
   * @return FilterMapper
   */
  public function create(string $name, array $options = [], ?callable $configure = null): FilterMapper
  {
    $mapper = new FilterMapper($name, $options);
    $this->dispatcher->dispatch(new FilterMapperEvent($mapper), FilterEvents::CONFIGURE_BEFORE);
    if (null !== $configure)
    {
      $configure($mapper);
    }
    $this->dispatcher->dispatch(new FilterMapperEvent($mapper), FilterEvents::CONFIGURE_AFTER);

    return $mapper;
  }
}

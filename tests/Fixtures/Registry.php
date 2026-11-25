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

namespace Austral\FilterBundle\Tests\Fixtures;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\AbstractManagerRegistry;
use Doctrine\Persistence\ObjectManager;

/**
 * Manager registry with one entity manager, for the EntityType of the Doctrine bridge.
 */
final class Registry extends AbstractManagerRegistry
{
  public function __construct(private readonly EntityManagerInterface $entityManager)
  {
    parent::__construct('orm', ['default' => 'default'], ['default' => 'default'], 'default', 'default', 'Doctrine\Persistence\Proxy');
  }

  protected function getService(string $name): ObjectManager
  {
    return $this->entityManager;
  }

  protected function resetService(string $name): void
  {
  }
}

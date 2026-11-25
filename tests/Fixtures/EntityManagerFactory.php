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

use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\Configuration;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\Driver\AttributeDriver;
use Doctrine\ORM\Tools\SchemaTool;

/**
 * Entity manager on an in-memory SQLite database, schema created.
 */
final class EntityManagerFactory
{
  public static function create(): EntityManagerInterface
  {
    $config = new Configuration();
    $config->setMetadataDriverImpl(new AttributeDriver([__DIR__.'/Entity']));
    $config->enableNativeLazyObjects(true);
    $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true], $config);
    $entityManager = new EntityManager($connection, $config);
    new SchemaTool($entityManager)->createSchema($entityManager->getMetadataFactory()->getAllMetadata());

    return $entityManager;
  }
}

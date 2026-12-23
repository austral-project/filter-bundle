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

namespace Austral\FilterBundle;

use Symfony\Component\HttpKernel\Bundle\Bundle;

/**
 * Austral Filter Bundle.
 *
 * Its resources follow the structure recommended by Symfony, at the root of the package: config/.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class AustralFilterBundle extends Bundle
{
  /**
   * {@inheritDoc}
   */
  public function getPath(): string
  {
    // Modern structure: config/ is at the root of the bundle
    return \dirname(__DIR__);
  }
}

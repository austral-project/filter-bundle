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

namespace Austral\FilterBundle\Tests\Fixtures\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class Category implements \Stringable
{
  #[ORM\Id]
  #[ORM\GeneratedValue]
  #[ORM\Column]
  public ?int $id = null;

  #[ORM\ManyToOne(targetEntity: Category::class)]
  public ?Category $parent = null;

  public function __construct(
    #[ORM\Column(length: 255)] public string $name = '',
  ) {
  }

  public function __toString(): string
  {
    return $this->name;
  }
}

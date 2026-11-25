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

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class Article
{
  #[ORM\Id]
  #[ORM\GeneratedValue]
  #[ORM\Column]
  public ?int $id = null;

  #[ORM\Column(length: 255)]
  public string $title = '';

  #[ORM\Column(length: 20)]
  public string $status = 'draft';

  #[ORM\Column]
  public bool $enabled = false;

  #[ORM\Column(nullable: true)]
  public ?bool $featured = null;

  #[ORM\Column]
  public int $price = 0;

  #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
  public ?\DateTimeImmutable $createdAt = null;

  #[ORM\Column(type: Types::DATE_MUTABLE, nullable: true)]
  public ?\DateTime $publishedOn = null;

  #[ORM\ManyToOne(targetEntity: Category::class)]
  public ?Category $category = null;

  /**
   * @var Collection<int, Tag>
   */
  #[ORM\ManyToMany(targetEntity: Tag::class)]
  public Collection $tags;

  /**
   * @var Collection<int, Comment>
   */
  #[ORM\OneToMany(targetEntity: Comment::class, mappedBy: 'article', cascade: ['persist'])]
  public Collection $comments;

  public function __construct()
  {
    $this->tags = new ArrayCollection();
    $this->comments = new ArrayCollection();
  }

  /**
   * @param array<string, mixed> $values
   */
  public static function create(array $values): self
  {
    $article = new self();
    foreach ($values as $property => $value)
    {
      $article->{$property} = $value;
    }

    return $article;
  }
}

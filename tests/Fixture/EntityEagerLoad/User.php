<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Fixture\EntityEagerLoad;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Relation\HasMany;
use Cycle\Annotated\Annotation\Relation\ManyToMany;

/**
 * Relations with the `load: 'eager'` attribute option: the ORM must load
 * them automatically on every select of the parent, without an explicit
 * `Select::load()` call.
 */
#[Entity(table: 'users')]
class User
{
    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'string')]
    public string $name;

    /** @var array<Post> */
    #[HasMany(target: Post::class, load: 'eager')]
    public array $posts = [];

    /** @var array<Tag> */
    #[ManyToMany(target: Tag::class, through: UserTag::class, load: 'eager')]
    public array $tags = [];

    public function addPost(string $title): Post
    {
        $post = new Post();
        $post->title = $title;
        $post->user = $this;
        $this->posts[] = $post;

        return $post;
    }

    public function addTag(string $name): Tag
    {
        $tag = new Tag();
        $tag->name = $name;
        $this->tags[] = $tag;

        return $tag;
    }
}

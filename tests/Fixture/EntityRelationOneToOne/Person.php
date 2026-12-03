<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Fixture\EntityRelationOneToOne;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Relation\HasOne;
use Cycle\Annotated\Annotation\Relation\Inverse;

/**
 * Parent side of a cascade-persisted has-one pair.
 */
#[Entity(table: 'oo_persons')]
class Person
{
    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'string')]
    public string $name;

    #[HasOne(target: Passport::class, inverse: new Inverse(as: 'person', type: 'belongsTo'))]
    public ?Passport $passport = null;

    public function setPassport(string $number): Passport
    {
        $passport = new Passport();
        $passport->number = $number;
        $passport->person = $this;
        $this->passport = $passport;

        return $passport;
    }
}

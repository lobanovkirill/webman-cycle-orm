<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Functional\Mapper;

use KLobanov\CycleOrm\Tests\Fixture\EntityMapper\User;
use KLobanov\CycleOrm\Tests\Functional\Feature\FeatureTestCase;

/**
 * Custom mapper (the "Database Mapper" example of the Cycle ORM mapper
 * docs): an array-backed entity without typed properties, registered through
 * `#[Entity(mapper: …)]` in the annotated schema mode.
 *
 * @internal
 */
final class CustomMapperTest extends FeatureTestCase
{
    public function testCustomMapperRoundTrip(): void
    {
        $kernel = $this->kernel('EntityMapper');

        $user = new User(['name' => 'custom']);

        $kernel->ormFactory()->entityManager()->persist($user)->run();

        // The generated primary key is hydrated back into the carried data.
        self::assertSame(1, $user->id);
        self::assertSame('custom', $user->name);

        $found = $kernel->ormFactory()->orm()->getRepository(User::class)->findByPK(1);

        self::assertInstanceOf(User::class, $found);
        self::assertEqualsCanonicalizing(['id' => 1, 'name' => 'custom'], $found->getData());
        self::assertSame('custom', $found->name);

        // The update path extracts the fields through the custom mapper too.
        $found->setData(['name' => 'updated'] + $found->getData());
        $kernel->ormFactory()->entityManager()->persist($found)->run();

        self::assertSame(
            'updated',
            (string)$kernel->databaseManager()->database()->query('SELECT name FROM users WHERE id = 1')->fetchColumn(),
        );
    }
}

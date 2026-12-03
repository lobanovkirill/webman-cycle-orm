<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Functional\Feature;

use KLobanov\CycleOrm\Tests\Fixture\EntityEmbeddable\Address;
use KLobanov\CycleOrm\Tests\Fixture\EntityEmbeddable\Company;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * Cycle ORM feature: embeddable entities (#[Embeddable] + #[Embedded]).
 *
 * @internal
 */
#[CoversNothing]
final class EmbeddableTest extends FeatureTestCase
{
    public function testEmbeddedColumnsRoundTripThroughTheParentTable(): void
    {
        $kernel = $this->kernel('EntityEmbeddable');

        $address = new Address();
        $address->city = 'Yekaterinburg';
        $address->street = 'Lenina 1';

        $company = new Company();
        $company->name = 'Acme';
        $company->address = $address;

        $kernel->ormFactory()->entityManager()->persist($company)->run();

        self::assertGreaterThan(0, $company->id);

        // The embedded columns live in the parent table with the declared prefix.
        $row = $kernel->databaseManager()->database()
            ->query('SELECT addr_city, addr_street FROM companies WHERE id = ?', [$company->id])
            ->fetch();

        self::assertSame('Yekaterinburg', $row['addr_city']);
        self::assertSame('Lenina 1', $row['addr_street']);

        $found = $kernel->ormFactory()->orm()->getRepository(Company::class)->findByPK($company->id);

        self::assertInstanceOf(Company::class, $found);
        self::assertSame('Yekaterinburg', $found->address->city);
        self::assertSame('Lenina 1', $found->address->street);
    }
}

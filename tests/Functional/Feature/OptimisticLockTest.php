<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Functional\Feature;

use Cycle\ORM\Entity\Behavior\Exception\OptimisticLock\OptimisticLockException;
use KLobanov\CycleOrm\Tests\Fixture\BehaviorContainer;
use KLobanov\CycleOrm\Tests\Fixture\EntityOptimisticLock\LockedDocument;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * Cycle ORM feature: optimistic locking via the #[OptimisticLock] behavior.
 *
 * @internal
 */
#[CoversNothing]
final class OptimisticLockTest extends FeatureTestCase
{
    public function testStaleCopyUpdateIsRejected(): void
    {
        $kernel = $this->kernel('EntityOptimisticLock', new BehaviorContainer());
        $em = $kernel->ormFactory()->entityManager();

        $document = new LockedDocument();
        $document->title = 'v1';
        $em->persist($document)->run();

        $managed = $kernel->ormFactory()->orm()->getRepository(LockedDocument::class)->findByPK($document->id);
        self::assertInstanceOf(LockedDocument::class, $managed);

        // A concurrent writer bumps the version behind the ORM's back.
        $kernel->databaseManager()->database()->execute(
            'UPDATE locked_documents SET version = version + 1 WHERE id = ?',
            [$document->id]
        );

        // The managed copy is now stale: its UPDATE … WHERE version = <old>
        // matches zero rows and the lock listener aborts the transaction.
        $managed->title = 'stale write';

        $this->expectException(OptimisticLockException::class);

        $em->persist($managed)->run();
    }
}

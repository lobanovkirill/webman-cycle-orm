<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Contract;

use Cycle\ORM\EntityManagerInterface;
use Cycle\ORM\ORMInterface;

/**
 * Provides request-isolated ORM instances.
 *
 * Long-running workers must never share an ORM heap between requests, so
 * implementations are expected to return a fresh, isolated instance per call
 * (or per context) while reusing expensive underlying state internally.
 *
 * @api
 */
interface OrmFactoryInterface
{
    /**
     * Returns an ORM instance isolated for the current request/coroutine.
     */
    public function orm(): ORMInterface;

    /**
     * Returns an EntityManager bound to the isolated ORM instance.
     */
    public function entityManager(): EntityManagerInterface;
}

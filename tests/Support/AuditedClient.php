<?php

declare(strict_types=1);

namespace Antevemus\ASpecificationBr\Tests\Support;

use Antevemus\ASpecification\Entities\AbstractEntity;
use Antevemus\ASpecification\Repositories\Pdo\Mapping\Audited;
use Antevemus\ASpecification\Repositories\Pdo\Mapping\Column;
use Antevemus\ASpecification\Repositories\Pdo\Mapping\Id;
use Antevemus\ASpecification\Repositories\Pdo\Mapping\IdStrategy;
use Antevemus\ASpecification\Repositories\Pdo\Mapping\Table;

/**
 * An audited entity holding Brazilian documents (BrSensitiveDataPolicyTest).
 */
#[Table('client')]
#[Audited]
class AuditedClient extends AbstractEntity
{
    public function __construct(
        #[Id(strategy: IdStrategy::Assigned)] #[Column('id')] public int $id,
        #[Column('name')] public string $name,
        #[Column('cpf')] public ?string $cpf = null,
        #[Column('celular')] public ?string $mobile = null,
        #[Column('notes')] public ?string $notes = null,
    ) {
        parent::__construct();
    }

    public function getEntityId(): int
    {
        return $this->id;
    }
}

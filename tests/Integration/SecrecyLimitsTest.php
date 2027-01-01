<?php

declare(strict_types=1);

namespace Antevemus\ASpecificationBr\Tests\Integration;

use Antevemus\ASpecification\Attributes\AssertSpec;
use Antevemus\ASpecification\Attributes\AttributeValidator;
use Antevemus\ASpecification\Auditing\InMemoryAuditTrail;
use Antevemus\ASpecification\Auditing\RedactedValue;
use Antevemus\ASpecification\Auditing\StaticAuditActorProvider;
use Antevemus\ASpecification\Repositories\Pdo\PdoRepository;
use Antevemus\ASpecificationBr\Auditing\BrSensitiveDataPolicy;
use Antevemus\ASpecificationBr\BrSpec;
use Antevemus\ASpecificationBr\Specifications\CpfSpecification;
use Antevemus\ASpecificationBr\Tests\Support\AuditedClient;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * Where the pages say that a document still appears: the parts of a change record that are not columns, and the
 * failure of an attribute of the core.
 */
final class SecrecyLimitsTest extends TestCase
{
    public function testTheKeyTheActorAndTheContextOfARecordAreWrittenAsGiven(): void
    {
        $pdo = new PDO('sqlite::memory:', options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('CREATE TABLE client (id INTEGER PRIMARY KEY, name TEXT NOT NULL, cpf TEXT, celular TEXT, notes TEXT)');
        $trail = new InMemoryAuditTrail();
        PdoRepository::forEntity($pdo, AuditedClient::class)
            ->withAuditTrail($trail, new StaticAuditActorProvider('529.982.247-25', ['login' => '529.982.247-25']))
            ->withSensitiveData(new BrSensitiveDataPolicy())
            ->put(new AuditedClient(52998224725, 'Ana', '529.982.247-25'));

        $record = $trail->recordsOf(AuditedClient::class, '52998224725')[0];

        $this->assertInstanceOf(RedactedValue::class, $record->newValue('cpf'), 'the policy covers the column');
        $this->assertSame('52998224725', $record->entityId);
        $this->assertSame('529.982.247-25', $record->actor);
        $this->assertSame(['login' => '529.982.247-25'], $record->context);
    }

    public function testTheFailureOfAnAttributeOfTheCoreCarriesTheRefusedValue(): void
    {
        $client = new class ('529.982.247-26') {
            public function __construct(
                #[AssertSpec(CpfSpecification::class)]
                public string $cpf,
            ) {
            }
        };

        $byAttribute = json_encode(AttributeValidator::validate($client), JSON_THROW_ON_ERROR);
        $byLeaf = json_encode(BrSpec::cpf()->evaluate($client->cpf), JSON_THROW_ON_ERROR);

        $this->assertStringContainsString('"actual":"529.982.247-26"', $byAttribute);
        $this->assertStringNotContainsString('529.982.247-26', $byLeaf);
    }
}

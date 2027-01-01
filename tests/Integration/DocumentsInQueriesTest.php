<?php

declare(strict_types=1);

namespace Antevemus\ASpecificationBr\Tests\Integration;

use Antevemus\ASpecification\Repositories\Pdo\PdoRepository;
use Antevemus\ASpecification\Spec;
use Antevemus\ASpecification\Sql\Exceptions\NonTranslatableSpecificationException;
use Antevemus\ASpecificationBr\BrSpec;
use Antevemus\ASpecificationBr\Tests\Support\AuditedClient;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * What the page "Forms, Check Digits and Secrecy" says about a query to the database with a leaf of this package.
 */
final class DocumentsInQueriesTest extends TestCase
{
    private PdoRepository $clients;

    protected function setUp(): void
    {
        $pdo = new PDO('sqlite::memory:', options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('CREATE TABLE client (id INTEGER PRIMARY KEY, name TEXT NOT NULL, cpf TEXT, celular TEXT, notes TEXT)');
        $pdo->exec("INSERT INTO client VALUES (1, 'Ana', '529.982.247-25', NULL, NULL), (2, 'Bia', '529.982.247-26', NULL, NULL)");
        $this->clients = PdoRepository::forEntity($pdo, AuditedClient::class);
    }

    public function testTheRepositoryRefusesTheLeafAndFindsByTheStoredValue(): void
    {
        $valid = Spec::property('cpf', BrSpec::cpf());
        $refused = 0;
        foreach ([
            fn () => $this->clients->findAll($valid),
            fn () => $this->clients->findPage($valid, limit: 10, offset: 0, orderBy: ['id' => 'ASC']),
            fn () => $this->clients->count($valid),
        ] as $query) {
            try {
                $query();
            } catch (NonTranslatableSpecificationException) {
                $refused++;
            }
        }

        $this->assertSame(3, $refused);
        $this->assertSame(1, $this->clients->count(Spec::property('cpf', Spec::equalTo('529.982.247-25'))));
    }

    public function testTheFallbackEvaluatesTheLeafInMemory(): void
    {
        $wrong = $this->clients->withInMemoryFallback()->findAll(Spec::property('cpf', BrSpec::cpf()->not()));

        $this->assertSame([2], array_map(static fn (AuditedClient $client): ?int => $client->id, [...$wrong]));
    }
}

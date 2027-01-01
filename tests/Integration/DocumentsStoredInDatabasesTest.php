<?php

declare(strict_types=1);

namespace Antevemus\ASpecificationBr\Tests\Integration;

use Antevemus\ASpecification\Auditing\ChangeRecord;
use Antevemus\ASpecification\Auditing\InMemoryAuditTrail;
use Antevemus\ASpecification\Auditing\RedactedValue;
use Antevemus\ASpecification\Repositories\Pdo\PdoRepository;
use Antevemus\ASpecificationBr\Auditing\BrSensitiveDataPolicy;
use Antevemus\ASpecificationBr\Tests\Support\AuditedClient;
use Antevemus\ASpecificationBr\Tests\Support\DocumentGenerator;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A document in a column whose name says nothing, through the driver: what each database gives back for each
 * column type (padded, as an integer, with decimals) is what the policy reads. SQLite always runs; the other
 * databases run when their DSN is in the environment (ASPEC_PDO_PGSQL_DSN, ASPEC_PDO_MYSQL_DSN and
 * ASPEC_PDO_MARIADB_DSN, with _USER and _PASSWORD), the names of the suite of antevemus/aspecification.
 */
final class DocumentsStoredInDatabasesTest extends TestCase
{
    private const TYPES = [
        'sqlite' => ['TEXT', 'INTEGER', 'REAL', 'NUMERIC'],
        'pgsql' => ['TEXT', 'VARCHAR(80)', 'CHAR(80)', 'BIGINT', 'NUMERIC(11)', 'NUMERIC(14,2)', 'DOUBLE PRECISION', 'JSON', 'JSONB'],
        'mysql' => ['TEXT', 'VARCHAR(80)', 'CHAR(80)', 'BIGINT', 'DECIMAL(11)', 'DECIMAL(14,2)', 'DOUBLE', 'JSON'],
    ];

    /** @return array<string, array{string, string}> variable of the DSN, driver */
    public static function databases(): array
    {
        return [
            'SQLite' => ['', 'sqlite'],
            'PostgreSQL' => ['ASPEC_PDO_PGSQL', 'pgsql'],
            'MySQL' => ['ASPEC_PDO_MYSQL', 'mysql'],
            'MariaDB' => ['ASPEC_PDO_MARIADB', 'mysql'],
        ];
    }

    #[DataProvider('databases')]
    public function testNoColumnTypeShowsADocument(string $variable, string $driver): void
    {
        $dsn = $variable === '' ? 'sqlite::memory:' : (string) getenv("{$variable}_DSN");
        if ($dsn === '') {
            $this->markTestSkipped("Set {$variable}_DSN to run this case.");
        }
        $pdo = new PDO($dsn, getenv("{$variable}_USER") ?: null, getenv("{$variable}_PASSWORD") ?: null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        mt_srand(20261231);
        foreach (self::TYPES[$driver] as $type) {
            $isText = preg_match('/TEXT|CHAR/', $type) === 1;
            $pdo->exec("CREATE TEMPORARY TABLE client (id BIGINT PRIMARY KEY, name VARCHAR(80) NOT NULL, cpf VARCHAR(20), celular VARCHAR(20), notes $type)");
            $trail = new InMemoryAuditTrail();
            $clients = PdoRepository::forEntity($pdo, AuditedClient::class)->withAuditTrail($trail)->withSensitiveData(new BrSensitiveDataPolicy());
            for ($i = 1; $i <= 30; $i++) {
                $document = $i % 2 === 0 ? DocumentGenerator::cpf() : DocumentGenerator::cnh();
                if (str_starts_with($document, '000')) {
                    continue; // as a number, three leading zeros or more are not recognized: the page says so
                }
                $written = match (true) {
                    str_starts_with($type, 'JSON') => (string) json_encode(['obs' => "Nº\u{A0}" . preg_replace('/^(...)(...)(...)(..)$/', "$1.$2.$3\u{2013}$4", $i % 2 === 0 ? $document : DocumentGenerator::cpf())]),
                    $isText && $i % 3 === 0 => "Documento $document conferido",
                    default => $document,
                };
                $client = new AuditedClient($i, 'Ana', null, null, $written);
                $clients->put($client);
                $client->notes = '7';
                $clients->put($client);
                foreach ($trail->recordsOf(AuditedClient::class, (string) $i) as $record) {
                    $this->assertHidden($record, "$driver, $type, $document");
                }
            }
            $pdo->exec('DROP TABLE client');
        }
    }

    private function assertHidden(ChangeRecord $record, string $where): void
    {
        $this->assertArrayHasKey('notes', $record->changes, $where);
        foreach ($record->changes['notes'] as $side => $value) {
            $this->assertSame(RedactedValue::instance(), $value, "$where, $side");
        }
    }
}

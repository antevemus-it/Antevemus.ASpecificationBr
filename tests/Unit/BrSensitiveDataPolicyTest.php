<?php

declare(strict_types=1);

namespace Antevemus\ASpecificationBr\Tests\Unit;

use Antevemus\ASpecification\Auditing\ChangeOperation;
use Antevemus\ASpecification\Auditing\InMemoryAuditTrail;
use Antevemus\ASpecification\Auditing\PdoAuditTrail;
use Antevemus\ASpecification\Auditing\RedactedValue;
use Antevemus\ASpecification\Repositories\Pdo\PdoRepository;
use Antevemus\ASpecificationBr\Auditing\BrSensitiveDataPolicy;
use Antevemus\ASpecificationBr\SensitiveDocument;
use Antevemus\ASpecificationBr\Tests\Support\AuditedClient;
use Antevemus\ASpecificationBr\Tests\Support\DocumentGenerator;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * BrSensitiveDataPolicy: the Brazilian documents kept out of the change records of an audited entity, by
 * the name of the column or property and by the value (1.2.0).
 */
final class BrSensitiveDataPolicyTest extends TestCase
{
    /** @return array<string, array{string, bool}> */
    public static function names(): array
    {
        $cases = [];
        foreach (['cpf', 'CPF', 'cliente_cpf', 'cpfCnpj', 'cpf2', 'cnh', 'numeroCnh', 'pis', 'pis_pasep', 'nis', 'nit', 'titulo_eleitor', 'tituloEleitoral', 'tituloeleitor', 'voter_id', 'renavam', 'chave_pix', 'pixKey', 'telefone', 'celular', 'fone_comercial', 'phone', 'mobilePhone', 'whatsapp', 'tel'] as $name) {
            $cases["$name: sensitive"] = [$name, true];
        }
        foreach (['', 'name', 'titulo', 'eleitor', 'cnpj', 'cep', 'placa', 'zip_code', 'telemetry', 'pistao', 'pixel', 'nitro', 'mobility', 'notes', 'id'] as $name) {
            $cases["$name: not sensitive"] = [$name, false];
        }

        return $cases;
    }

    #[DataProvider('names')]
    public function testANameIsRecognizedByItsWords(string $name, bool $sensitive): void
    {
        $policy = new BrSensitiveDataPolicy();
        $this->assertSame($sensitive, $policy->isSensitiveName($name));
        $this->assertSame($sensitive, $policy->isSensitiveColumn(AuditedClient::class, $name, ''), 'as a column');
        $this->assertSame($sensitive, $policy->isSensitiveColumn(AuditedClient::class, 'x', $name), 'as a property');
    }

    public function testTheDocumentsAreChosen(): void
    {
        $this->assertSame(BrSensitiveDataPolicy::PERSONAL, (new BrSensitiveDataPolicy())->documents(), 'the personal ones by default');
        $company = new BrSensitiveDataPolicy(SensitiveDocument::Cnpj, SensitiveDocument::Cep, SensitiveDocument::VehiclePlate, SensitiveDocument::Cnpj);
        $this->assertSame([SensitiveDocument::Cnpj, SensitiveDocument::Cep, SensitiveDocument::VehiclePlate], $company->documents(), 'each once');
        foreach (['cnpj', 'cep', 'zip_code', 'postalCode', 'placa', 'license_plate'] as $name) {
            $this->assertTrue($company->isSensitiveName($name), $name);
        }
        $this->assertFalse($company->isSensitiveName('cpf'), 'only the documents asked for');
        $this->assertTrue($company->isSensitiveValue(DocumentGenerator::cnpj(false)), 'a CNPJ by its value, when asked for');
        $this->assertTrue($company->isSensitiveValue(DocumentGenerator::cnpj(true)), 'the alphanumeric CNPJ too');
        $this->assertFalse($company->isSensitiveValue(DocumentGenerator::cpf()), 'not a CPF');
        $this->assertFalse((new BrSensitiveDataPolicy())->isSensitiveValue(DocumentGenerator::cnpj(false)), 'a CNPJ is not personal');
        $voterId = str_pad(DocumentGenerator::voterId(), 12, '0', STR_PAD_LEFT);
        $this->assertFalse($company->isSensitiveValue($voterId), 'a voter registration number only when asked for');
        $this->assertTrue((new BrSensitiveDataPolicy(SensitiveDocument::VoterId))->isSensitiveValue($voterId), 'asked for alone');
        $this->assertFalse((new BrSensitiveDataPolicy(SensitiveDocument::Cpf))->isSensitiveValue($voterId), 'not with another document alone');
        $this->assertTrue((new BrSensitiveDataPolicy(SensitiveDocument::Cpf, SensitiveDocument::VoterId))->isSensitiveValue($voterId), 'asked for last');
    }

    public function testTheValuesWhoseCheckDigitsMakeAChanceMatchRare(): void
    {
        $policy = new BrSensitiveDataPolicy();
        for ($i = 0; $i < 50; $i++) {
            $cpf = DocumentGenerator::cpf();
            $this->assertTrue($policy->isSensitiveValue($cpf), "CPF $cpf");
            $this->assertTrue($policy->isSensitiveValue(DocumentGenerator::maskCpf($cpf)), 'CPF with the mask');
            $this->assertTrue($policy->isSensitiveValue(DocumentGenerator::cnh()), 'CNH');
            $voterId = DocumentGenerator::voterId();
            $this->assertSame(strlen($voterId) === 12, $policy->isSensitiveValue($voterId), "voter registration number $voterId: by its value with the twelve digits only");
            $this->assertTrue($policy->isSensitiveValue(str_pad($voterId, 12, '0', STR_PAD_LEFT)), 'the twelve digits, the leading zeros of the sequence written');
            $this->assertTrue($policy->isSensitiveValue(DocumentGenerator::maskPis(DocumentGenerator::pis())), 'PIS with the mask');
            $this->assertFalse($policy->isSensitiveValue(DocumentGenerator::pixRandomKey()), 'a random PIX key is any UUID: by name only');
            $this->assertFalse($policy->isSensitiveValue(DocumentGenerator::cep()), 'a CEP: not personal, and never taken for a short voter registration number');
        }
        // A phone number is recognized by the name only; eleven bare digits that happen to pass a CPF or CNH check are hidden (a false positive on the safe side)
        foreach (['hello', '', '123', 'ana@example.com', '000.000.000-00', '+5511987654321', '(11) 98765-4321'] as $value) {
            $this->assertFalse($policy->isSensitiveValue($value), "«{$value}»");
        }
        foreach ([52998224725, 5.0, true, null, ['52998224725']] as $value) {
            $this->assertFalse($policy->isSensitiveValue($value), 'only strings are inspected: ' . get_debug_type($value));
        }
    }

    public function testAnAuditedEntityNeverRecordsADocument(): void
    {
        $pdo = new PDO('sqlite::memory:', options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('CREATE TABLE client (id INTEGER PRIMARY KEY, name TEXT NOT NULL, cpf TEXT, celular TEXT, notes TEXT)');
        $pdo->exec((string) file_get_contents(dirname((string) (new \ReflectionClass(PdoAuditTrail::class))->getFileName(), 3) . '/resources/sql/audit_trail.ansi.sql'));
        $trail = new PdoAuditTrail($pdo);
        $clients = PdoRepository::forEntity($pdo, AuditedClient::class)
            ->withAuditTrail($trail)
            ->withSensitiveData(new BrSensitiveDataPolicy());
        $redacted = RedactedValue::instance();
        $cpf = DocumentGenerator::maskCpf(DocumentGenerator::cpf());
        $other = DocumentGenerator::cpf();
        $phone = DocumentGenerator::phone(true);

        $client = new AuditedClient(1, 'Ana', $cpf, $phone, 'first contact');
        $clients->put($client);
        $client->notes = "$other";
        $clients->put($client);
        $client->name = 'Ana Lima';
        $clients->put($client);

        $records = $trail->recordsOf(AuditedClient::class, '1');
        $this->assertCount(3, $records);
        $this->assertSame(ChangeOperation::Insert, $records[0]->operation);
        $this->assertSame(['id' => ['new' => 1], 'name' => ['new' => 'Ana'], 'cpf' => ['new' => $redacted], 'celular' => ['new' => $redacted], 'notes' => ['new' => 'first contact']], $records[0]->changes, 'by the name: cpf and celular');
        $this->assertSame(['notes' => ['old' => $redacted, 'new' => $redacted]], $records[1]->changes, 'by the value: a CPF written in the notes');
        $this->assertSame(['name' => ['old' => 'Ana', 'new' => 'Ana Lima']], $records[2]->changes, 'the rest stays readable');

        $stored = implode("\n", $pdo->query('SELECT changes FROM audit_trail')->fetchAll(PDO::FETCH_COLUMN));
        foreach ([$cpf, $other, $phone, preg_replace('/\D/', '', $cpf)] as $secret) {
            $this->assertStringNotContainsString($secret, $stored, 'never in the table');
        }

        // Without the policy, only the default names of the core apply: the documents are visible
        $plain = new InMemoryAuditTrail();
        PdoRepository::forEntity($pdo, AuditedClient::class)->withAuditTrail($plain)->put(new AuditedClient(2, 'Bia', $cpf));
        $this->assertSame($cpf, $plain->recordsOf(AuditedClient::class, '2')[0]->newValue('cpf'), 'the core knows no Brazilian document');
    }
}

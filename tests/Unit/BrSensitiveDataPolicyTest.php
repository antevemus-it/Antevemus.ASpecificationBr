<?php

declare(strict_types=1);

namespace Antevemus\ASpecificationBr\Tests\Unit;

use Antevemus\ASpecification\Auditing\ChangeOperation;
use Antevemus\ASpecification\Auditing\InMemoryAuditTrail;
use Antevemus\ASpecification\Auditing\PdoAuditTrail;
use Antevemus\ASpecification\Auditing\RedactedValue;
use Antevemus\ASpecification\Repositories\Pdo\Mapping\EntityMapping;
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
    /** The documents in the order of the table of the page. */
    private const TABLE = [
        SensitiveDocument::Cpf, SensitiveDocument::Cnh, SensitiveDocument::Pis, SensitiveDocument::VoterId, SensitiveDocument::Renavam,
        SensitiveDocument::PixKey, SensitiveDocument::Phone, SensitiveDocument::Cnpj, SensitiveDocument::Cep, SensitiveDocument::VehiclePlate,
    ];

    protected function setUp(): void
    {
        mt_srand(20261231); // some values below pass by chance the check digits of another document: always the same ones
    }

    /** @return array<string, array{string, bool}> */
    public static function names(): array
    {
        $hidden = [
            'cpf', 'CPF', 'cpfs', 'PISCliente', 'nrPISCliente', 'TELCliente', 'PIScliente', 'DDDtel', 'PIStatus', 'dttelefonema', 'cliente_cpf', 'cpfCnpj', 'cpfcnpj', 'cpf2', 'nrcpf', 'cpfcliente', 'CPFcliente', 'CPFdoCliente', 'CPFCliente',
            'cnh', 'numeroCnh', 'nrcnh', 'cnhs', 'CNHnumero', 'carteira_de_habilitacao', 'carteira_nacional_de_habilitacao', 'carteira_motorista', 'driver_license', 'driversLicense',
            'pis', 'PIS', 'pis_pasep', 'pispasep', 'pasep', 'nis', 'nit', 'nrpis', 'numero_pis', 'numpis', 'nunis', 'pisnis', 'nisnit',
            'titulo_eleitor', 'tituloEleitor', 'tituloEleitoral', 'tituloeleitor', 'titulo_de_eleitor', 'tituloDeEleitor', 'titulodeeleitor', 'título_eleitor', 'TÍTULO_DE_ELEITOR', 'tit_eleitor', 'titeleitor', 'inscricao_eleitoral', 'voter_id', 'voterRegistrationNumber',
            'renavam', 'renavams', 'renavan', 'codrenavam',
            'pix', 'chave_pix', 'chavepix', 'chave_do_pix', 'pixchave', 'pixKey', 'pixkey', 'nrpix',
            'telefone', 'telefones', 'telefone_do_cliente', 'nrtelefone', 'telefonefixo', 'telefonemae', 'telefonematriz', 'telefone_marido', 'TELEFONEMAE', 'telcelular', 'celular', 'celulares',
            'fone', 'fones', 'fone_comercial', 'nrfone', 'phone', 'phones', 'phonenumber', 'telephone', 'mobile', 'mobiles', 'mobilePhone', 'mobilephone', 'cellphone',
            'whatsapp', 'whatsApp', 'WhatsApp', 'whats_app', 'whats', 'zap', 'wpp', 'tel', 'tels', 'tel1', 'cel', 'cels', 'nrcel', 'numtel', 'fax', 'telres', 'telresidencial', 'telcom', 'telcomercial', 'foneres', 'fonecom', 'fonecel',
        ];
        $readable = [
            '', 'name', 'titulo', 'eleitor', 'titulo_do_livro', 'cnpj', 'cep', 'placa', 'zip_code', 'notes', 'id', 'doc_pf', 'habilitacao', 'hotelreserva',
            'telemetry', 'telefonema', 'telefonemas_dia', 'TELEFONEMA', 'codigo_cpfl', 'uc_cpfl', 'CPFL', 'VLUnit', 'PUnit', 'QTDUnit', 'IDUnits', 'VLUnitario', 'JUnitReport', 'unit', 'unidade', 'phonetic', 'pistao', 'pixel', 'nitro', 'mobility', 'celsius', 'hotel', 'excel', 'zapping', 'conceptual',
        ];
        $tax = [
            'aliquota_pis', 'aliquotaPis', 'aliq_pis', 'valor_pis', 'vlr_pis', 'vl_pis', 'pis_cofins', 'cst_pis', 'base_pis', 'base_de_pis', 'bc_pis', 'percentual_pis',
            'taxa_pis', 'pis_retido', 'retencao_pis', 'credito_pis', 'debito_pis', 'imposto_pis', 'tributo_pis', 'pis_tax', 'pis_rate', 'pis_amount', 'aliquota_pis_pasep', 'aliquota_pasep',
            'aliquotas_pis', 'valores_pis', 'creditos_pis', 'pis_retida', 'pis_retidos', 'percentuais_pis', 'perc_pis', 'total_pis', 'pis_a_recolher', 'pis_a_recuperar', 'icms_pis', 'csll_pis', 'PIScofins', 'PISCofins', 'aliquotaPISretido', 'BASEpis', 'pisBCValor', 'pisICMSBase', 'pisCOFINSRetido', 'PIS_CSTEntrada',
        ];
        $cases = [];
        foreach ($hidden as $name) {
            $cases["$name: sensitive"] = [$name, true];
        }
        foreach ($readable as $name) {
            $cases["$name: not sensitive"] = [$name, false];
        }
        foreach ($tax as $name) {
            $cases["$name: the tax, not the number of a person"] = [$name, false];
        }
        // The PIS of a person, whatever the other words are
        foreach (['numero_pis_base', 'credito_cliente_pis', 'base_clientes_pis', 'pis_tax_id', 'nr_pis_retido', 'valor_nrpis', 'pis_titular_valor', 'pisBCampanha', 'pisIPInicio', 'PISMiss', 'CLIpis', 'pis_base_IDCliente'] as $name) {
            $cases["$name: sensitive, the number of a person"] = [$name, true];
        }
        // A word of the tax does not open the other documents
        foreach (['valor_cpf', 'taxa_pix', 'valor_nis', 'base_telefone', 'aliquota_pis_cpf', 'valor_titulo_de_eleitor', 'valor_titulo_do_eleitor'] as $name) {
            $cases["$name: sensitive, the tax word is not about a PIS"] = [$name, true];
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
        foreach (['cnpj', 'cnpjs', 'nrcnpj', 'cep', 'ceps', 'nrcep', 'zip_code', 'zipcode', 'postalCode', 'postalcode', 'postcode', 'codigo_postal', 'placa', 'placas', 'placaveiculo', 'license_plate', 'licenseplate', 'vehicle_plate'] as $name) {
            $this->assertTrue($company->isSensitiveName($name), $name);
        }
        $this->assertFalse($company->isSensitiveName('cpf'), 'only the documents asked for');
        $this->assertTrue($company->isSensitiveValue(DocumentGenerator::cnpj(false)), 'a CNPJ by its value, when asked for');
        $this->assertTrue($company->isSensitiveValue(DocumentGenerator::cnpj(true)), 'the alphanumeric CNPJ too');
        $this->assertFalse($company->isSensitiveValue(DocumentGenerator::cpf()), 'not a CPF');
        $this->assertFalse((new BrSensitiveDataPolicy())->isSensitiveValue(DocumentGenerator::cnpj(false)), 'a CNPJ is not personal');
        $voterId = '847882780116';
        $this->assertFalse($company->isSensitiveValue($voterId), 'a voter registration number only when asked for');
        $this->assertTrue((new BrSensitiveDataPolicy(SensitiveDocument::VoterId))->isSensitiveValue($voterId), 'asked for alone');
        $this->assertFalse((new BrSensitiveDataPolicy(SensitiveDocument::Cpf))->isSensitiveValue($voterId), 'not with another document alone');
        $this->assertTrue((new BrSensitiveDataPolicy(SensitiveDocument::Cpf, SensitiveDocument::VoterId))->isSensitiveValue($voterId), 'asked for last');
    }

    /**
     * The table of the page, in both languages, has every name the policy looks for and no other, and each is
     * recognized as the page says: inside a word, as a whole word, in the plural, after a prefix, in capitals
     * glued to the next word.
     */
    public function testThePageListsEveryNameThePolicyRecognizes(): void
    {
        $constant = static fn (string $name): array => (array) (new \ReflectionClassConstant(BrSensitiveDataPolicy::class, $name))->getValue();
        [$stems, $words, $compounds] = [$constant('STEMS'), $constant('WORDS'), $constant('COMPOUNDS')];
        foreach (['en' => '## By the name', 'pt-BR' => '## Pelo nome'] as $language => $title) {
            $page = (string) file_get_contents(dirname(__DIR__, 2) . "/docs/{$language}/api/sensitive-data.md");
            $section = explode("\n## ", explode($title, $page, 2)[1] ?? '', 2)[0];
            preg_match_all('/^\| [^|`]+ \|([^|]*)\|([^|]*)\|([^|]*)\|$/m', $section, $rows, PREG_SET_ORDER);
            $this->assertCount(count(self::TABLE) + 2, $rows, "{$language}: the header, its rule and a row per document");
            foreach (self::TABLE as $i => $document) {
                $listed = array_map(self::quoted(...), array_slice($rows[$i + 2], 1));
                $this->assertSame([$stems[$document->value] ?? [], $words[$document->value] ?? [], $compounds[$document->value] ?? []], $listed, "{$language}: {$document->value}");
            }
            preg_match_all('/(?:`[^`]+`(?:, )?){10,}/', explode('- **PIS', $section, 2)[1] ?? '', $lists);
            $this->assertSame([$constant('TAX_WORDS'), $constant('PERSON_WORDS')], array_map(self::quoted(...), $lists[0]), "{$language}: the words of the tax and of a person");
            $this->assertSame([], array_diff($constant('OTHER_WORDS'), self::quoted($section)), "{$language}: the words that are no document");
        }
        $policy = new BrSensitiveDataPolicy();
        foreach ($constant('TAX_WORDS') as $word) {
            foreach (["pis_{$word}", "{$word}s_pasep", "{$word}es_pis"] as $name) {
                $this->assertFalse($policy->isSensitiveName($name), $name);
            }
            foreach ($constant('PERSON_WORDS') as $person) {
                $this->assertTrue($policy->isSensitiveName("pis_{$word}_{$person}"), "pis_{$word}_{$person}");
            }
        }
        foreach ($constant('PERSON_WORDS') as $person) {
            $this->assertTrue($policy->isSensitiveName("base_pis_{$person}s"), "base_pis_{$person}s");
        }
        foreach (self::TABLE as $document) {
            $policy = new BrSensitiveDataPolicy($document);
            foreach ($stems[$document->value] ?? [] as $stem) {
                foreach ([$stem, "nr{$stem}", "{$stem}s", "x{$stem}y", strtoupper($stem) . 'veiculo', 'nr' . strtoupper($stem) . 'veiculo'] as $name) {
                    $this->assertTrue($policy->isSensitiveName($name), $name);
                }
            }
            foreach ($words[$document->value] ?? [] as $word) {
                foreach ([$word, "{$word}s", strtoupper($word) . 'veiculo', "x_{$word}_y", "nr{$word}", "nro{$word}", "num{$word}", "numero{$word}", "nu{$word}", "cod{$word}", "codigo{$word}"] as $name) {
                    $this->assertTrue($policy->isSensitiveName($name), $name);
                }
                $this->assertFalse($policy->isSensitiveName("x{$word}y"), "x{$word}y: a whole word only");
            }
            foreach ($compounds[$document->value] ?? [] as $pair) {
                $this->assertTrue($policy->isSensitiveName(strtr($pair, ' ', '_')), $pair);
                foreach (['de', 'do', 'da', 'dos', 'das'] as $connector) {
                    $this->assertTrue($policy->isSensitiveName(strtr($pair, [' ' => "_{$connector}_"])), "{$pair}, with {$connector}");
                }
            }
        }
    }

    /** @return list<string> The names between backquotes. */
    private static function quoted(string $text): array
    {
        preg_match_all('/`([^`]+)`/', $text, $names);

        return $names[1];
    }

    public function testAnAccentDoesNotHideAName(): void
    {
        $policy = new BrSensitiveDataPolicy();
        foreach (['a' => 'áàâã', 'e' => 'éê', 'i' => 'í', 'o' => 'óôõ', 'u' => 'ú', 'c' => 'ç'] as $plain => $accented) {
            $name = ['a' => 'celular', 'e' => 'celular', 'i' => 'pix', 'o' => 'fone', 'u' => 'titulo_eleitor', 'c' => 'cpf'][$plain];
            preg_match_all('/./u', $accented, $letters);
            foreach ($letters[0] as $letter) {
                $written = str_replace($plain, $letter, $name);
                $this->assertTrue($policy->isSensitiveName($written), $written);
            }
        }
        foreach (['ÁÀÂÃ' => ['CELUL', 'R'], 'ÉÊ' => ['C', 'LULAR'], 'Í' => ['P', 'X'], 'ÓÔÕ' => ['F', 'NE'], 'Ú' => ['TIT', 'LO_ELEITOR'], 'Ç' => ['', 'PF']] as $accented => [$before, $after]) {
            preg_match_all('/./u', $accented, $letters);
            foreach ($letters[0] as $letter) {
                $this->assertTrue($policy->isSensitiveName($before . $letter . $after), $before . $letter . $after);
            }
        }
    }

    /** When an expression cannot be run, the column is hidden: the same answer as for a value. */
    public function testANameThatCannotBeReadIsHidden(): void
    {
        $limit = (string) ini_get('pcre.backtrack_limit');
        $jit = (string) ini_get('pcre.jit');
        ini_set('pcre.jit', '0');
        try {
            for ($low = 1; $low <= 400; $low++) {
                ini_set('pcre.backtrack_limit', (string) $low);
                $this->assertTrue((new BrSensitiveDataPolicy())->isSensitiveName('cadastro_do_cliente_nrcpf_atual'), "a document, with the limit at {$low}");
            }
            ini_set('pcre.backtrack_limit', '1');
            $this->assertTrue((new BrSensitiveDataPolicy())->isSensitiveName('data_nascimento'), 'not read: hidden');
        } finally {
            ini_set('pcre.backtrack_limit', $limit);
            ini_set('pcre.jit', $jit);
        }
        $this->assertFalse((new BrSensitiveDataPolicy())->isSensitiveName('data_nascimento'), 'read: no document');
    }

    public function testAnEmptyNameIsNotReleased(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new BrSensitiveDataPolicy())->withReadable('whatsapp_optin', '');
    }

    public function testAColumnIsReleasedByItsNameOrByTheNameOfItsProperty(): void
    {
        $policy = new BrSensitiveDataPolicy();
        $released = $policy->withReadable('whatsapp_optin', 'isMobile');
        $this->assertNotSame($policy, $released);
        $this->assertTrue($policy->isSensitiveColumn(AuditedClient::class, 'whatsapp_optin', 'whatsappOptin'), 'the policy it came from is not changed');
        $this->assertFalse($released->isSensitiveColumn(AuditedClient::class, 'whatsapp_optin', 'whatsappOptin'), 'by the column');
        $this->assertFalse($released->isSensitiveColumn(AuditedClient::class, 'is_mobile', 'isMobile'), 'by the property');
        $this->assertFalse($released->isSensitiveName('whatsapp_optin'));
        $this->assertTrue($released->isSensitiveColumn(AuditedClient::class, 'whatsapp', 'whatsapp'), 'the exact name only');
        $this->assertTrue($released->isSensitiveColumn(AuditedClient::class, 'WHATSAPP_OPTIN', 'x'), 'letter case included');
        $both = $released->withReadable('pix_ativo');
        $this->assertFalse($both->isSensitiveName('pix_ativo'));
        $this->assertFalse($both->isSensitiveName('whatsapp_optin'), 'a second call adds to the first');
        $this->assertSame($policy->documents(), $both->documents());
        $this->assertTrue($both->isSensitiveValue(DocumentGenerator::cpf()), 'a released column is still read by its value');
    }

    public function testTheHiddenColumnsAreToldBeforeAnythingIsWritten(): void
    {
        $mapping = EntityMapping::fromAttributes(AuditedClient::class);
        $this->assertSame(['cpf', 'celular'], (new BrSensitiveDataPolicy())->hiddenColumns($mapping));
        $this->assertSame(['cpf'], (new BrSensitiveDataPolicy())->withReadable('mobile')->hiddenColumns($mapping));
        $this->assertSame([], (new BrSensitiveDataPolicy(SensitiveDocument::Cnpj))->hiddenColumns($mapping));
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
            $this->assertTrue($policy->isSensitiveValue($voterId), "voter registration number $voterId, with its twelve digits");
            $this->assertTrue($policy->isSensitiveValue(DocumentGenerator::maskPis(DocumentGenerator::pis())), 'PIS with the mask');
            $this->assertFalse($policy->isSensitiveValue(DocumentGenerator::pixRandomKey()), 'a random PIX key is any UUID: by name only');
            $this->assertFalse($policy->isSensitiveValue(DocumentGenerator::cep()), 'a CEP: not personal, and never taken for a short voter registration number');
        }
        // A phone number is recognized by the name only; eleven bare digits that happen to pass a CPF or CNH check are hidden (a false positive on the safe side)
        $this->assertFalse($policy->isSensitiveValue('932305'), 'a voter registration number without the leading zeros of its sequence: by the name only');
        $this->assertFalse($policy->isSensitiveValue('82433543315'), 'a bare PIS: by the name only');
        foreach (['hello', '', '123', 'ana@example.com', '000.000.000-00', '+5511987654321', '(11) 98765-4321'] as $value) {
            $this->assertFalse($policy->isSensitiveValue($value), "«{$value}»");
        }
        foreach ([5, 5.0, 52998224725.5, NAN, INF, true, null, ['52998224725']] as $value) {
            $this->assertFalse($policy->isSensitiveValue($value), 'not a document: ' . get_debug_type($value));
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
        $client->notes = "Ligou em 31/12/2026 e pediu a troca do CPF $other no contrato.";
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

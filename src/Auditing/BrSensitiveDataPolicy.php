<?php

declare(strict_types=1);

namespace Antevemus\ASpecificationBr\Auditing;

use Antevemus\ASpecification\Auditing\ISensitiveDataPolicy;
use Antevemus\ASpecification\Repositories\Pdo\Mapping\EntityMapping;
use Antevemus\ASpecificationBr\Internal\DocumentFinder;
use Antevemus\ASpecificationBr\SensitiveDocument;
use InvalidArgumentException;

/**
 * BrSensitiveDataPolicy - Brazilian documents kept out of the change records of an audited entity.
 *
 * Given to `PdoRepository::withSensitiveData()` (antevemus/aspecification 2.20.0 or later), it hides, in
 * every change record, the columns that hold a Brazilian document: the trail tells that the column changed,
 * never the document. A column is recognized two ways:
 *
 * - **By its name** (column or property, cut into words at underscores, hyphens, dots, digits and camelCase
 *   humps, without accents and without "de", "do", "da"). A name rare in other words is found inside a word
 *   (`nrtelefone`, `cpfcnpj`, `chavepix`); a common one (`pis`, `pix`, `tel`, `cel`) is a whole word, with
 *   or without a plural or a prefix of number (`nrpis`). A PIS beside a word of the tax (`aliquota_pis`,
 *   `pis_cofins`) is the tax, unless the name also has a word of a person or of a number (`numero_pis_base`).
 *   The page of this class lists every name. withReadable() releases a column by its name, and hiddenColumns()
 *   tells, before anything is written, what an entity has hidden.
 * - **By its value**, whatever the column is called and wherever the document stands in the text, for the
 *   documents whose check digits make a chance match rare: CPF, CNH, voter registration number with its twelve
 *   digits, PIS/PASEP written with separators, and CNPJ when asked for; also a CPF, a CNH or a CNPJ stored in a
 *   numeric column. See Internal\DocumentFinder for the writings. A bare PIS (one check digit), a RENAVAM, a
 *   PIX key (a random key is any UUID), a phone number, a CEP and a plate are recognized by the name only: by
 *   the value they would hide ordinary numbers and identifiers.
 *
 * The core of the library knows no Brazilian document; this policy is how the satellite adds them.
 *
 * @version    1.3.0
 * @package    Antevemus\ASpecificationBr
 * @author     Heliton Junior (CTO) - <contato@antevemus.com.br>
 * @copyright  Copyright (c) 2026 Antevemus Soluções Inovadoras em TI Ltda.
 * @license    MIT
 */
final class BrSensitiveDataPolicy implements ISensitiveDataPolicy
{
    /** The documents that identify a natural person: the default. */
    public const PERSONAL = [
        SensitiveDocument::Cpf,
        SensitiveDocument::Cnh,
        SensitiveDocument::Pis,
        SensitiveDocument::VoterId,
        SensitiveDocument::Renavam,
        SensitiveDocument::PixKey,
        SensitiveDocument::Phone,
    ];

    /** Per document, the short names: a whole word of the name. */
    private const WORDS = [
        'pis' => ['pis', 'nis', 'nit', 'pisnis', 'nisnit'],
        'pixKey' => ['pix'],
        'phone' => [
            'fone', 'phone', 'mobile', 'whats', 'zap', 'wpp', 'fax', 'tel', 'cel',
            'telres', 'telresidencial', 'telcom', 'telcomercial', 'foneres', 'fonecom', 'fonecel',
        ],
        'cep' => ['cep', 'postcode'],
        'vehiclePlate' => ['placa'],
    ];

    /** Per document, the names found even inside a word. */
    private const STEMS = [
        'cpf' => ['cpf'],
        'cnh' => ['cnh'],
        'pis' => ['pasep'],
        'voterId' => ['tituloeleitor', 'titulodeeleitor', 'titeleitor'],
        'renavam' => ['renavam', 'renavan'],
        'pixKey' => ['chavepix', 'pixchave', 'pixkey'],
        'phone' => ['telefone', 'celular', 'whatsapp', 'telephone', 'phonenumber', 'mobilephone', 'cellphone'],
        'cnpj' => ['cnpj'],
        'cep' => ['zipcode', 'postalcode'],
        'vehiclePlate' => ['placaveiculo', 'licenseplate'],
    ];

    /** Words with one of the names above inside that are no document: a phone call and an energy company. */
    private const OTHER_WORDS = ['telefonema', 'telefonemas', 'cpfl'];

    /** Per document, two adjacent words of a name. */
    private const COMPOUNDS = [
        'cnh' => ['carteira habilitacao', 'nacional habilitacao', 'carteira motorista', 'driver license', 'drivers license'],
        'voterId' => ['titulo eleitor', 'titulo eleitoral', 'tit eleitor', 'inscricao eleitoral', 'voter id', 'voter registration'],
        'cep' => ['zip code', 'postal code', 'codigo postal'],
        'vehiclePlate' => ['license plate', 'vehicle plate'],
    ];

    private const PIS = ['pis', 'pasep'];

    /** Words that make the PIS of a name the tax, and not the number of a person; in the plural too. */
    private const TAX_WORDS = [
        'aliquota', 'aliq', 'valor', 'vlr', 'vl', 'base', 'bc', 'cst', 'percentual', 'percentuais', 'perc', 'taxa', 'total', 'totais',
        'retido', 'retida', 'retencao', 'retencoes', 'recolher', 'recuperar', 'credito', 'debito', 'imposto', 'tributo',
        'cofins', 'icms', 'ipi', 'iss', 'csll', 'irpj', 'irrf', 'tax', 'rate', 'amount',
    ];

    /** Words that keep it the number of a person, whatever the others say; in the plural too. */
    private const PERSON_WORDS = [
        'numero', 'num', 'nro', 'nr', 'id', 'inscricao', 'number', 'pessoa', 'cliente', 'titular', 'trabalhador', 'funcionario',
        'colaborador', 'empregado', 'segurado', 'beneficiario', 'contribuinte', 'prestador', 'responsavel', 'socio', 'dependente',
        'usuario', 'paciente', 'aluno', 'person', 'client', 'customer', 'user', 'worker', 'employee',
    ];

    private const CONNECTORS = ['de', 'do', 'da', 'dos', 'das'];

    /**
     * Where the humps of a name are cut: "CPFCliente" and "CPFcliente" ask for two readings, and one is enough.
     * "Unit" is cut first: "VLUnit" would be read as "VLU nit".
     */
    private const HUMPS = [
        ['/(?=Units?(?![a-z]))/', '/(?<=[a-z])(?=[A-Z])|(?<=[A-Z])(?=[A-Z][a-z])/'],
        ['/(?=Units?(?![a-z]))/', '/(?<=[a-z])(?=[A-Z])|(?<=[A-Z]{2})(?=[a-z])/'],
    ];

    private const ACCENTS = [
        'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'é' => 'e', 'ê' => 'e', 'í' => 'i', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ú' => 'u', 'ç' => 'c',
        'Á' => 'A', 'À' => 'A', 'Â' => 'A', 'Ã' => 'A', 'É' => 'E', 'Ê' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ô' => 'O', 'Õ' => 'O', 'Ú' => 'U', 'Ç' => 'C',
    ];

    /** @var list<SensitiveDocument> */
    private array $documents;

    /** Expression that recognizes one word, or two adjacent words with a space between them */
    private string $names;

    private DocumentFinder $finder;

    /** @var array<string, true> Names released by withReadable() */
    private array $readable = [];

    /**
     * @param SensitiveDocument ...$documents The documents to hide (none: PERSONAL)
     */
    public function __construct(SensitiveDocument ...$documents)
    {
        $chosen = [];
        foreach ($documents === [] ? self::PERSONAL : $documents as $document) {
            $chosen[$document->value] = $document;
        }
        $this->documents = array_values($chosen);
        $this->finder = new DocumentFinder(...$this->documents);

        $words = array_merge(...array_values(array_intersect_key(self::WORDS, $chosen)));
        $stems = array_merge(...array_values(array_intersect_key(self::STEMS, $chosen)));
        $compounds = array_merge(...array_values(array_intersect_key(self::COMPOUNDS, $chosen)));
        $whole = [...$compounds, ...array_map(static fn (string $word): string => '(?:nr|nro|num|numero|nu|cod|codigo)?' . $word . 's?', $words)];
        $this->names = '/^(?!(?:' . implode('|', self::OTHER_WORDS) . ')$)(?:' . implode('|', [...$whole, '[a-z]*(?:' . implode('|', $stems) . ')[a-z]*']) . ')$/D';
    }

    /**
     * A policy that does not hide these columns by their name: `whatsapp_optin` holds a consent, not a phone
     * number. The name is exact, of the column or of its property, in every entity this policy is given to. A
     * released column is still hidden when its value is, or holds, a document recognized by the value.
     *
     * @throws InvalidArgumentException When a name is empty: it would release every column without a property
     */
    public function withReadable(string ...$names): self
    {
        $policy = clone $this;
        foreach ($names as $name) {
            if ($name === '') {
                throw new InvalidArgumentException('withReadable() takes the names of columns or properties; an empty name was given.');
            }
            $policy->readable[$name] = true;
        }

        return $policy;
    }

    /**
     * The columns of an entity this policy hides by their name, whatever they hold: ask before the first record
     * is written, for a value left out of the trail cannot be put back, nor a document taken out of it.
     *
     * @return list<string>
     */
    public function hiddenColumns(EntityMapping $mapping): array
    {
        $hidden = [];
        foreach ($mapping->getColumns() as $column) {
            if ($this->isSensitiveColumn($mapping->getEntityClass(), $column->column, $column->property)) {
                $hidden[] = $column->column;
            }
        }

        return $hidden;
    }

    /**
     * The documents this policy hides.
     *
     * @return list<SensitiveDocument>
     */
    public function documents(): array
    {
        return $this->documents;
    }

    public function isSensitiveColumn(string $entityClass, string $column, string $property): bool
    {
        if (isset($this->readable[$column]) || isset($this->readable[$property])) {
            return false;
        }

        return $this->isSensitiveName($column) || $this->isSensitiveName($property);
    }

    /** True when the value is a document recognized by the value, or a text that holds one. */
    public function isSensitiveValue(mixed $value): bool
    {
        return $this->finder->isIn($value);
    }

    /** True when the name, cut into words, names one of the documents and was not released. */
    public function isSensitiveName(string $name): bool
    {
        if (isset($this->readable[$name])) {
            return false;
        }
        [$first, $second] = [self::words($name, self::HUMPS[0]), self::words($name, self::HUMPS[1])];
        if ($first === null || $second === null) {
            return true; // the name could not be read, and its column is not shown
        }
        if (!self::hasOneOf([...$first, ...$second], self::PERSON_WORDS)) {
            // The first reading is the usual one: a tax there is a tax in the second, which may cut its words
            // ("pisBCValor" is "pis BCV alor"); a tax only in the second ("pisBCampanha", "pis BC ampanha") is not one in the first.
            $isTax = array_intersect($first, self::PIS) !== [] && self::hasOneOf($first, self::TAX_WORDS);
            $first = $isTax ? array_diff($first, self::PIS) : $first;
            $second = $isTax || self::hasOneOf($second, self::TAX_WORDS) ? array_diff($second, self::PIS) : $second;
        }

        return $this->nameADocument($first) || ($second !== $first && $this->nameADocument($second));
    }

    /** @param array<int, string> $words By their place in the name */
    private function nameADocument(array $words): bool
    {
        foreach ($words as $i => $word) {
            if (preg_match($this->names, $word) !== 0 || (isset($words[$i + 1]) && preg_match($this->names, $word . ' ' . $words[$i + 1]) !== 0)) {
                return true; // not zero: found, or the expression failed
            }
        }

        return false;
    }

    /**
     * The words of a name, in small letters, without accents and connectors.
     *
     * @param list<string> $humps
     * @return list<string>|null Null when an expression failed
     */
    private static function words(string $name, array $humps): ?array
    {
        $spaced = preg_replace($humps, ' ', strtr($name, self::ACCENTS));
        $words = $spaced === null ? false : preg_split('/[^a-z]+/', strtolower($spaced), -1, PREG_SPLIT_NO_EMPTY);

        return $words === false ? null : array_values(array_diff($words, self::CONNECTORS));
    }

    /**
     * @param list<string> $words
     * @param list<string> $known In the singular; the plural in "s" or "es" counts too
     */
    private static function hasOneOf(array $words, array $known): bool
    {
        return preg_grep('/^(?:' . implode('|', $known) . ')(?:e?s)?$/D', $words) !== [];
    }
}

<?php

declare(strict_types=1);

namespace Antevemus\ASpecificationBr\Auditing;

use Antevemus\ASpecification\Auditing\ISensitiveDataPolicy;
use Antevemus\ASpecification\Contracts\ISpecification;
use Antevemus\ASpecificationBr\BrSpec;
use Antevemus\ASpecificationBr\DocumentFormat;
use Antevemus\ASpecificationBr\SensitiveDocument;

/**
 * BrSensitiveDataPolicy - Brazilian documents kept out of the change records of an audited entity.
 *
 * Given to `PdoRepository::withSensitiveData()` (antevemus/aspecification 2.20.0 or later), it hides, in
 * every change record, the columns that hold a Brazilian document: the trail tells that the column changed,
 * never the document. A column is recognized two ways:
 *
 * - **By its name** (column or property, cut into words at underscores, hyphens, dots, digits and camelCase
 *   humps): `cpf`, `cliente_cpf`, `cpfCnpj`, `cnh`, `pis`, `nis`, `titulo_eleitor`, `renavam`, `chave_pix`,
 *   `telefone`, `celular`, `whatsapp`...
 * - **By its value**, whatever the column is called, for the documents whose check digits make a chance
 *   match rare: a CPF (written with or without the mask), a CNH, a voter registration number written with
 *   its twelve digits (two check digits and the code of the state; a shorter one, without the leading zeros
 *   of its sequence, would match about 3 in 1 000 ordinary short numbers, a CEP among them) and a PIS/PASEP
 *   written with its mask; a CNPJ too when it is asked for. A bare PIS (one check digit), a RENAVAM, a PIX key (a random key is any UUID), a phone number, a
 *   CEP and a plate are recognized by the name only: by the value they would hide ordinary numbers and
 *   identifiers. Only strings are inspected, as the forms are written.
 *
 * The core of the library knows no Brazilian document; this policy is how the satellite adds them.
 *
 * @version    1.2.0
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

    /** Words of a name, per document. */
    private const WORDS = [
        'cpf' => ['cpf'],
        'cnh' => ['cnh'],
        'pis' => ['pis', 'pasep', 'nis', 'nit'],
        'voterId' => ['tituloeleitor'],
        'renavam' => ['renavam'],
        'pixKey' => ['pix'],
        'phone' => ['telefone', 'telefones', 'celular', 'celulares', 'fone', 'phone', 'phones', 'mobile', 'whatsapp', 'tel'],
        'cnpj' => ['cnpj'],
        'cep' => ['cep', 'zipcode'],
        'vehiclePlate' => ['placa'],
    ];

    /** Two adjacent words of a name, per document. */
    private const COMPOUNDS = [
        'voterId' => ['titulo eleitor', 'titulo eleitoral', 'voter id', 'voter registration'],
        'cep' => ['zip code', 'postal code'],
        'vehiclePlate' => ['license plate', 'vehicle plate'],
    ];

    /** @var array<string, true> */
    private array $words = [];

    /** @var array<string, true> */
    private array $compounds = [];

    /** @var list<ISpecification> */
    private array $values = [];

    /** @var list<SensitiveDocument> */
    private array $documents;

    /** True when voter registration numbers are hidden by their value (twelve digits only) */
    private bool $voterIds = false;

    /**
     * @param SensitiveDocument ...$documents The documents to hide (none: PERSONAL)
     */
    public function __construct(SensitiveDocument ...$documents)
    {
        $documents = $documents === [] ? self::PERSONAL : $documents;
        $chosen = [];
        foreach ($documents as $document) {
            $chosen[$document->value] = $document;
            foreach (self::WORDS[$document->value] as $word) {
                $this->words[$word] = true;
            }
            foreach (self::COMPOUNDS[$document->value] ?? [] as $compound) {
                $this->compounds[$compound] = true;
            }
            $value = match ($document) {
                SensitiveDocument::Cpf => BrSpec::cpf(),
                SensitiveDocument::Cnh => BrSpec::cnh(),
                SensitiveDocument::Pis => BrSpec::pis(DocumentFormat::Masked),
                SensitiveDocument::Cnpj => BrSpec::cnpj(),
                default => null,
            };
            if ($value !== null) {
                $this->values[] = $value;
            }
        }
        $this->documents = array_values($chosen);
        $this->voterIds = isset($chosen[SensitiveDocument::VoterId->value]);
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
        return $this->isSensitiveName($column) || $this->isSensitiveName($property);
    }

    public function isSensitiveValue(mixed $value): bool
    {
        // The specifications accept only strings: an integer, a float or a boolean is never a document here
        foreach ($this->values as $specification) {
            if ($specification->isSatisfiedBy($value)) {
                return true;
            }
        }

        return $this->voterIds && is_string($value) && strlen($value) === 12 && BrSpec::voterId()->isSatisfiedBy($value);
    }

    /** True when the name, cut into words, names one of the documents. */
    public function isSensitiveName(string $name): bool
    {
        $spaced = (string) preg_replace(['/([a-z])([A-Z])/', '/([A-Z]+)([A-Z][a-z])/'], '$1 $2', $name);
        $words = preg_split('/[^a-z]+/', strtolower($spaced), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        foreach ($words as $i => $word) {
            if (isset($this->words[$word]) || (isset($words[$i + 1]) && isset($this->compounds[$word . ' ' . $words[$i + 1]]))) {
                return true;
            }
        }

        return false;
    }
}

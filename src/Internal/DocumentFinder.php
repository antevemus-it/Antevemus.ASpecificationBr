<?php

declare(strict_types=1);

namespace Antevemus\ASpecificationBr\Internal;

use Antevemus\ASpecificationBr\SensitiveDocument;

/**
 * DocumentFinder - Tells whether a text holds a Brazilian document, wherever it stands in the text.
 *
 * Only the documents whose check digits make a chance match rare are looked for: CPF, CNH, voter registration
 * number, PIS/PASEP written with separators and CNPJ. The specifications accept a document written exactly in
 * one form; here the question is another, "could someone read a document in this text?", so the groups of the
 * mask may be apart by up to three spaces, dots, hyphens, slashes, underscores or dashes, or by nothing. The
 * group sizes are always those of the mask, and a document is never found inside a longer run of digits. A text
 * with backslashes is read a second time without the escapes of json_encode(), which writes a slash as `\/`.
 *
 * @internal Not part of the public API; BrSensitiveDataPolicy is.
 *
 * @version    1.3.0
 * @package    Antevemus\ASpecificationBr
 * @subpackage Internal
 * @author     Heliton Junior (CTO) - <contato@antevemus.com.br>
 * @copyright  Copyright (c) 2026 Antevemus Soluções Inovadoras em TI Ltda.
 * @license    MIT
 */
final class DocumentFinder
{
    /** One separator, in bytes: ASCII, and in UTF-8 no-break and typographic spaces, dashes and the minus sign. A text in another encoding is read too, with its ASCII separators. */
    private const SEPARATOR = '(?:[ \t.\-\/_]|\xC2[\xA0\xAD]|\xE2\x80[\x80-\x95\xAF]|\xE2\x88\x92)';

    /** Groups of digits of each document; the lookahead lets a match start inside a failed one. */
    private const PATTERNS = [
        'cpf' => '/(?<![0-9])(?=([0-9]{3}~{0,3}[0-9]{3}~{0,3}[0-9]{3}~{0,3}[0-9]{2})(?![0-9]))/',
        'cnh' => '/(?<![0-9])(?=([0-9]{11})(?![0-9]))/',
        'voterId' => '/(?<![0-9])(?=([0-9]{4}~{0,3}[0-9]{4}~{0,3}[0-9]{4})(?![0-9]))/',
        'pis' => '/(?<![0-9])(?=([0-9]{3}~{1,3}[0-9]{5}~{1,3}[0-9]{2}~{1,3}[0-9])(?![0-9]))/',
        'cnpj' => '/(?<![0-9])(?=([0-9]{2}~{0,3}[0-9]{3}~{0,3}[0-9]{3}~{0,3}[0-9]{4}~{0,3}[0-9]{2})(?![0-9]))/',
    ];

    /** The CNPJ with letters, only as its mask or bare: with free separators, ordinary words would be read. */
    private const ALPHANUMERIC_CNPJ = '/(?<![0-9A-Za-z])([0-9A-Za-z]{12}[0-9]{2}|[0-9A-Za-z]{2}\.[0-9A-Za-z]{3}\.[0-9A-Za-z]{3}\/[0-9A-Za-z]{4}-[0-9]{2})(?![0-9A-Za-z])/';

    /**
     * What json_encode() escapes, once or more (a JSON inside another): a slash, the separators above, and any
     * other character, which only ends a number. The lookbehind keeps the time linear in a run of backslashes when there is no JIT.
     */
    private const ESCAPES = [
        '/(?<!\\\\)\\\\++\//' => '/',
        '/(?<!\\\\)\\\\++(?:t|u(?i:00a[0d]|200[0-9a-f]|201[0-5]|202f|2212))/' => ' ',
        '/(?<!\\\\)\\\\++(?:[bfnr"]|u[0-9a-fA-F]{4})/' => "\n",
    ];

    /** @var array<string, string> Expression per document looked for */
    private array $patterns = [];

    /**
     * @param SensitiveDocument ...$documents The documents to look for; the ones without an expression are left out
     */
    public function __construct(SensitiveDocument ...$documents)
    {
        foreach ($documents as $document) {
            if (isset(self::PATTERNS[$document->value])) {
                $this->patterns[$document->value] = str_replace('~', self::SEPARATOR, self::PATTERNS[$document->value]);
            }
        }
    }

    /** True when the value is, or its text holds, one of the documents. */
    public function isIn(mixed $value): bool
    {
        if (is_float($value)) {
            $value = floor($value) === $value ? sprintf('%.0F', $value) : ''; // INF and NAN give no digits
        }
        if (is_int($value)) {
            $value = (string) $value;
        }
        if (!is_string($value) || strlen($value) < 9) {
            return false;
        }

        return $this->isStoredNumber($value) || $this->isInText($value) || (str_contains($value, '\\') && $this->isInEscapedText($value));
    }

    private function isInEscapedText(string $text): bool
    {
        $plain = preg_replace(array_keys(self::ESCAPES), array_values(self::ESCAPES), $text);

        return $plain === null || $this->isInText($plain); // null: the text could not be read, and it is not shown
    }

    private function isInText(string $text): bool
    {
        foreach ($this->patterns as $document => $pattern) {
            if ($this->anyIs($document, $pattern, $text)) {
                return true;
            }
        }

        return isset($this->patterns['cnpj']) && $this->anyIs('cnpj', self::ALPHANUMERIC_CNPJ, $text);
    }

    private function anyIs(string $document, string $pattern, string $text): bool
    {
        $offset = 0; // one candidate at a time: all of them together would take many times the memory of the text
        while (($found = preg_match($pattern, $text, $match, PREG_OFFSET_CAPTURE, $offset)) === 1) {
            [$written, $position] = $match[1];
            if (self::is($document, strtoupper((string) preg_replace('/[^0-9A-Za-z]/', '', $written)))) {
                return true;
            }
            $offset = $position + 1;
        }

        return $found === false; // the text could not be read: it is not shown
    }

    /**
     * A document stored in a numeric column comes back without its leading zeros, and from a column with
     * decimals with zeros after the point. Up to two leading zeros are put back; a shorter number is too
     * common to be taken for a document.
     */
    private function isStoredNumber(string $text): bool
    {
        if (preg_match('/^\s*([0-9]{9,14})(?:[.,]0+)?\s*$/D', $text, $match) !== 1) {
            return false;
        }
        $digits = $match[1];
        if (strlen($digits) > 11) {
            return isset($this->patterns['cnpj']) && self::is('cnpj', str_pad($digits, 14, '0', STR_PAD_LEFT));
        }
        $digits = str_pad($digits, 11, '0', STR_PAD_LEFT);

        return (isset($this->patterns['cpf']) && self::is('cpf', $digits)) || (isset($this->patterns['cnh']) && self::is('cnh', $digits));
    }

    private static function is(string $document, string $characters): bool
    {
        return match ($document) {
            'cpf' => CheckDigits::isCpf($characters),
            'cnh' => CheckDigits::isCnh($characters),
            'voterId' => CheckDigits::isVoterId($characters),
            'pis' => CheckDigits::isPis($characters),
            'cnpj' => CheckDigits::isCnpj($characters),
        };
    }
}

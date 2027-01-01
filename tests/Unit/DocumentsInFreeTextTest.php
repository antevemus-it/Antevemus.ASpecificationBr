<?php

declare(strict_types=1);

namespace Antevemus\ASpecificationBr\Tests\Unit;

use Antevemus\ASpecificationBr\Auditing\BrSensitiveDataPolicy;
use Antevemus\ASpecificationBr\SensitiveDocument;
use Antevemus\ASpecificationBr\Tests\Support\DocumentGenerator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * BrSensitiveDataPolicy, by the value: a document is recognized wherever it stands in a text, in the ways
 * people write it, and in the forms a database gives a number back (1.3.0). Every document is generated.
 */
final class DocumentsInFreeTextTest extends TestCase
{
    private const SEED = 20261231;

    /** Where a document stands in a text: the whole value, the start, the middle, the end, between symbols. */
    private const PLACES = [
        'alone' => '%s',
        'padded by CHAR(n)' => '%s   ',
        'at the start' => '%s pediu a segunda via',
        'in the middle' => 'O cliente %s ligou em 31/12/2026 às 10:27.',
        'at the end' => 'Conferido com o documento %s',
        'before a full stop' => 'Documento: %s.',
        'glued to a label' => 'CPF%s',
        'after a colon' => 'cpf:%s;tel:(11) 98765-4321',
        'between parentheses' => 'Ana (%s) e Bia',
        'in JSON, not escaped' => '{"doc":"%s","ok":true}',
        'after a line break of a JSON' => '{"obs":"linha 1\\n%s"}',
        'in HTML' => '<b>%s</b>',
        'on a line of its own' => "linha 1\n%s\nlinha 3",
        'after another number' => 'Pedido 4471 %s',
        'before another number' => '%s 4471',
        'after three digits' => '123 %s',
        'after an amount' => 'R$ 1.250,00 %s',
        'after a number that looks like the start of one' => '111.222.%s',
        'in a text that is not UTF-8' => "Jo\xE3o %s",
    ];

    /**
     * The ways of writing each document recognized by its value, from its bare digits.
     *
     * @return array<string, array{SensitiveDocument, callable(): string, callable(string): string}>
     */
    public static function writings(): array
    {
        $cut = static fn (int ...$sizes): callable => static function (string ...$gaps) use ($sizes): callable {
            return static function (string $digits) use ($sizes, $gaps): string {
                $out = '';
                foreach ($sizes as $i => $size) {
                    $out .= substr($digits, 0, $size) . ($gaps[$i] ?? '');
                    $digits = substr($digits, $size);
                }

                return $out;
            };
        };
        $cpf = $cut(3, 3, 3, 2);
        $voterId = $cut(4, 4, 4);
        $pis = $cut(3, 5, 2, 1);
        $cnpj = $cut(2, 3, 3, 4, 2);
        $writings = [
            'CPF' => [SensitiveDocument::Cpf, DocumentGenerator::cpf(...), [
                'bare' => $cpf(), 'mask' => $cpf('.', '.', '-'), 'hyphen only' => $cpf('', '', '-'), 'no hyphen' => $cpf('.', '.', ''),
                'spaces' => $cpf(' ', ' ', ' '), 'spaces and hyphen' => $cpf(' ', ' ', '-'), 'hyphens' => $cpf('-', '-', '-'), 'slash' => $cpf('.', '.', '/'),
                'spaced hyphen' => $cpf('.', '.', ' - '), 'spaced dots' => $cpf('. ', '. ', '-'), 'en dash' => $cpf('.', '.', "\u{2013}"), 'em dash' => $cpf(' ', ' ', " \u{2014} "), 'thin spaces' => $cpf("\u{2009}", "\u{2009}", "\u{2009}"), 'soft hyphens' => $cpf("\u{AD}", "\u{AD}", "\u{AD}"), 'minus sign' => $cpf('.', '.', "\u{2212}"),
                'no-break spaces' => $cpf("\u{A0}", "\u{A0}", "\u{A0}"), 'narrow no-break space' => $cpf('.', '.', "\u{202F}"), 'tabs' => $cpf("\t", "\t", "\t"), 'underscores' => $cpf('_', '_', '_'),
            ]],
            'CNH' => [SensitiveDocument::Cnh, DocumentGenerator::cnh(...), ['bare' => $cpf()]],
            'voter registration number' => [SensitiveDocument::VoterId, DocumentGenerator::voterId(...), [
                'bare' => $voterId(), 'as printed' => $voterId(' ', ' '), 'dots' => $voterId('.', '.'), 'hyphens' => $voterId('-', '-'),
            ]],
            'PIS' => [SensitiveDocument::Pis, DocumentGenerator::pis(...), [
                'mask' => $pis('.', '.', '-'), 'spaces' => $pis(' ', ' ', ' '), 'spaces and hyphen' => $pis(' ', ' ', '-'), 'en dash' => $pis('.', '.', "\u{2013}"),
            ]],
            'CNPJ' => [SensitiveDocument::Cnpj, static fn (): string => DocumentGenerator::cnpj(false), [
                'bare' => $cnpj(), 'mask' => $cnpj('.', '.', '/', '-'), 'spaces' => $cnpj(' ', ' ', ' ', ' '), 'no dots' => $cnpj('', '', '/', '-'), 'hyphens' => $cnpj('-', '-', '-', '-'),
            ]],
        ];
        $cases = [];
        foreach ($writings as $name => [$document, $generate, $forms]) {
            foreach ($forms as $form => $write) {
                $cases["$name, $form"] = [$document, $generate, $write];
            }
        }

        return $cases;
    }

    #[DataProvider('writings')]
    public function testADocumentIsFoundInEveryWritingAndEveryPlace(SensitiveDocument $document, callable $generate, callable $write): void
    {
        mt_srand(self::SEED);
        $policy = new BrSensitiveDataPolicy($document);
        foreach (self::PLACES as $place => $text) {
            for ($i = 0; $i < 20; $i++) {
                $value = sprintf($text, $write($generate()));
                $this->assertTrue($policy->isSensitiveValue($value), "$place: «{$value}»");
            }
        }
    }

    /** json_encode() writes a slash, a tab and every character outside ASCII with a backslash; a JSON may hold another. */
    #[DataProvider('writings')]
    public function testADocumentIsFoundInAJson(SensitiveDocument $document, callable $generate, callable $write): void
    {
        mt_srand(self::SEED);
        $policy = new BrSensitiveDataPolicy($document);
        foreach (['%s', "Observação:\n%s", "está\u{A0}%s\u{A0}aqui", "\t%s\t", 'C:\\temp\\%s', '"%s"', 'Ligação de %s às 10:27'] as $text) {
            for ($i = 0; $i < 10; $i++) {
                $json = json_encode(['id' => $i, 'doc' => sprintf($text, $write($generate()))], JSON_THROW_ON_ERROR);
                $this->assertTrue($policy->isSensitiveValue($json), $json);
                $twice = json_encode(['payload' => $json], JSON_THROW_ON_ERROR);
                $this->assertTrue($policy->isSensitiveValue($twice), $twice);
            }
        }
    }

    /**
     * Three separators between two groups are still one document, four are not. The page says "up to three".
     *
     * @return array<string, array{SensitiveDocument, callable(): string, list<int>}>
     */
    public static function maskedDocuments(): array
    {
        return [
            'CPF' => [SensitiveDocument::Cpf, DocumentGenerator::cpf(...), [3, 3, 3, 2]],
            'voter registration number' => [SensitiveDocument::VoterId, DocumentGenerator::voterId(...), [4, 4, 4]],
            'PIS' => [SensitiveDocument::Pis, DocumentGenerator::pis(...), [3, 5, 2, 1]],
            'CNPJ' => [SensitiveDocument::Cnpj, static fn (): string => DocumentGenerator::cnpj(false), [2, 3, 3, 4, 2]],
        ];
    }

    /** @param list<int> $sizes */
    #[DataProvider('maskedDocuments')]
    public function testTheGroupsAreApartByUpToThreeSeparators(SensitiveDocument $document, callable $generate, array $sizes): void
    {
        mt_srand(self::SEED);
        $policy = new BrSensitiveDataPolicy($document);
        for ($i = 0; $i < 20; $i++) {
            $digits = $generate();
            $parts = [];
            foreach ($sizes as $size) {
                $parts[] = substr($digits, 0, $size);
                $digits = substr($digits, $size);
            }
            $this->assertTrue($policy->isSensitiveValue(implode(' - ', $parts)));
            foreach (array_keys(array_slice($parts, 1)) as $gap) {
                foreach (['   ' => true, '    ' => false, ',' => false, "\n" => false, '&nbsp;' => false] as $between => $found) {
                    $written = implode('.', array_slice($parts, 0, $gap + 1)) . $between . implode('.', array_slice($parts, $gap + 1));
                    $this->assertSame($found, $policy->isSensitiveValue($written), $written);
                }
            }
        }
    }

    /** The whole text is read, one candidate at a time: the memory does not follow the size of the text. */
    public function testADocumentIsFoundAtTheEndOfALongText(): void
    {
        mt_srand(self::SEED);
        $policy = new BrSensitiveDataPolicy(...SensitiveDocument::cases());
        foreach (['prose' => 'Cliente pediu a segunda via do boleto. ', 'numbers that are no document' => '1234 5678 9012 11111111111 '] as $kind => $piece) {
            $text = str_repeat($piece, intdiv(1048576, strlen($piece)));
            memory_reset_peak_usage();
            $before = memory_get_usage();
            $this->assertFalse($policy->isSensitiveValue($text), $kind);
            $this->assertLessThan(262144, memory_get_peak_usage() - $before, "$kind: 1 MB of text, less than 256 KB of memory");
            $this->assertTrue($policy->isSensitiveValue($text . DocumentGenerator::maskCpf(DocumentGenerator::cpf())), $kind);
        }
    }

    public function testAnAlphanumericCnpjIsFoundWithItsMaskOrBare(): void
    {
        mt_srand(self::SEED);
        $policy = new BrSensitiveDataPolicy(SensitiveDocument::Cnpj);
        for ($i = 0; $i < 50; $i++) {
            $cnpj = DocumentGenerator::cnpj(true);
            foreach ([$cnpj, strtolower($cnpj), DocumentGenerator::maskCnpj($cnpj), strtolower(DocumentGenerator::maskCnpj($cnpj))] as $written) {
                $this->assertTrue($policy->isSensitiveValue($written), $written);
                $this->assertTrue($policy->isSensitiveValue("Fornecedor $written, matriz"), $written);
                $this->assertTrue($policy->isSensitiveValue((string) json_encode(['obs' => "Fornecedor:\n$written"])), "$written, in a JSON");
            }
        }
        $this->assertFalse($policy->isSensitiveValue('X12ABC34501DE35'), 'the end of a longer code');
        $this->assertFalse($policy->isSensitiveValue('12ABC34501DE35X'), 'the start of a longer code');
    }

    /**
     * What a driver gives back for a document written in a column that is not a text (or that pads it).
     *
     * @return array<string, array{callable(string): mixed}>
     */
    public static function storedForms(): array
    {
        return [
            'BIGINT' => [static fn (string $digits): int => (int) $digits],
            'BIGINT as text' => [static fn (string $digits): string => (string) (int) $digits],
            'NUMERIC(14,2)' => [static fn (string $digits): string => (int) $digits . '.00'],
            'DOUBLE' => [static fn (string $digits): float => (float) $digits],
            'CHAR(20)' => [static fn (string $digits): string => str_pad($digits, 20)],
            'a number padded on both sides' => [static fn (string $digits): string => str_pad((string) (int) $digits, 20, ' ', STR_PAD_BOTH)],
            'a number with a decimal comma' => [static fn (string $digits): string => (int) $digits . ',00'],
        ];
    }

    #[DataProvider('storedForms')]
    public function testADocumentStoredAsANumberIsFoundWithoutItsLeadingZeros(callable $store): void
    {
        mt_srand(self::SEED);
        $seen = [];
        foreach ([[SensitiveDocument::Cpf, DocumentGenerator::cpf(...), 11], [SensitiveDocument::Cnh, DocumentGenerator::cnh(...), 11], [SensitiveDocument::Cnpj, static fn (): string => DocumentGenerator::cnpj(false), 14]] as [$document, $generate, $length]) {
            $policy = new BrSensitiveDataPolicy($document);
            for ($i = 0; $i < 3000; $i++) {
                $digits = $generate();
                $zeros = $length - strlen(ltrim($digits, '0'));
                if ($zeros > 2) {
                    continue; // three leading zeros or more: the page says they are not recognized as a number
                }
                $seen[$zeros] = true;
                $value = $store($digits);
                $this->assertTrue($policy->isSensitiveValue($value), get_debug_type($value) . " of $digits");
            }
        }
        ksort($seen);
        $this->assertSame([0, 1, 2], array_keys($seen), 'documents with no, one and two leading zeros were drawn');
    }

    /** The zeros are put back only when the number is the whole value: in a text, ten digits are ten digits. */
    public function testANumberWithoutItsLeadingZerosIsNotFoundInsideAText(): void
    {
        mt_srand(self::SEED);
        $policy = new BrSensitiveDataPolicy(SensitiveDocument::Cpf);
        $tried = 0;
        while ($tried < 50) {
            $cpf = DocumentGenerator::cpf();
            if ($cpf[0] !== '0' || $cpf[1] === '0') {
                continue;
            }
            $tried++;
            $number = substr($cpf, 1);
            $this->assertTrue($policy->isSensitiveValue($number), $number);
            $this->assertFalse($policy->isSensitiveValue("Pedido $number"), "Pedido $number");
            $this->assertFalse($policy->isSensitiveValue("$number unidades"), "$number unidades");
        }
    }

    public function testANumberIsNotFoundInsideALongerOne(): void
    {
        mt_srand(self::SEED);
        $policy = new BrSensitiveDataPolicy();
        for ($i = 0; $i < 50; $i++) {
            $cpf = DocumentGenerator::cpf();
            foreach (["7$cpf", "{$cpf}7", "Barras 789$cpf" . '4471 do boleto'] as $value) {
                $this->assertFalse($policy->isSensitiveValue($value), $value);
            }
        }
    }

    /**
     * Ordinary texts, none with a document: how many are hidden by chance. The limits are the ones the page
     * gives, in both languages; the seed is fixed.
     *
     * @return array<string, array{callable(): (int|string), float, float}> text, at least, at most (percent)
     */
    public static function ordinary(): array
    {
        $n = static fn (int $from, int $to): string => (string) mt_rand($from, $to);

        return [
            'eleven digits' => [static fn (): string => DocumentGenerator::digits(11), 1.6, 2.2],
            'an integer of ten digits (an instant in seconds)' => [static fn (): int => mt_rand(1_700_000_000, 1_900_000_000), 1.6, 2.2],
            'an integer of up to eight digits' => [static fn (): int => mt_rand(0, 99_999_999), 0.0, 0.0],
            'a date and time' => [static fn (): string => date('Y-m-d H:i:s', mt_rand(1_700_000_000, 1_900_000_000)), 0.0, 0.0],
            'a note with date, amount, order and postal code' => [static fn (): string => sprintf('Ligou em %02d/%02d/%d às %02d:%02d. Pedido %s, R$ %s.%03d,%02d, CEP %05d-%03d.', mt_rand(1, 28), mt_rand(1, 12), mt_rand(2020, 2027), mt_rand(8, 18), mt_rand(0, 59), $n(1000, 999999), $n(1, 99), mt_rand(0, 999), mt_rand(0, 99), mt_rand(1000, 99999), mt_rand(0, 999)), 0.0, 0.0],
            'a masked mobile number' => [static fn (): string => preg_replace('/^(\d{2})(\d{5})/', '($1) $2-', DocumentGenerator::phone(true)) ?? '', 0.0, 0.0],
            'a list of numbers' => [static fn (): string => implode(', ', array_map(static fn (): int => mt_rand(1, 9999), range(1, 30))), 0.0, 0.0],
            'a UUID' => [DocumentGenerator::pixRandomKey(...), 0.0, 0.1],
            'an amount below a hundred million, with a decimal point' => [static fn (): string => sprintf('%d.%02d', mt_rand(0, 99_999_999), mt_rand(0, 99)), 0.0, 0.0],
            'the same with three decimals' => [static fn (): string => sprintf('%d.%03d', mt_rand(0, 99_999_999), mt_rand(0, 999)), 0.0, 0.0],
            'a quantity with five decimals' => [static fn (): string => sprintf('%d.%05d', mt_rand(100_000, 999_999), mt_rand(0, 99_999)), 0.7, 1.4],
            'an amount of hundreds of millions, as written in Brazil' => [static fn (): string => sprintf('R$ %d.%03d.%03d,%02d', mt_rand(100, 999), mt_rand(0, 999), mt_rand(0, 999), mt_rand(0, 99)), 0.0, 0.0],
            'an amount of hundreds of millions, with a decimal point' => [static fn (): string => sprintf('%d.%02d', mt_rand(100_000_000, 999_999_999), mt_rand(1, 99)), 0.7, 1.4],
            'an amount of hundreds of millions ending in .00' => [static fn (): string => mt_rand(100_000_000, 999_999_999) . '.00', 3.7, 4.7],
            'a date and time without separators' => [static fn (): string => date('YmdHi', mt_rand(1_700_000_000, 1_900_000_000)), 0.7, 1.3],
            'two numbers side by side that add up to eleven digits' => [static fn (): string => mt_rand(100_000, 999_999) . ' ' . mt_rand(10_000, 99_999), 0.7, 1.4],
            'a JSON with five mobile numbers' => [static fn (): string => (string) json_encode(array_map(static fn (): string => DocumentGenerator::phone(true), range(1, 5))), 8.0, 10.0],
            'a pasted sheet, fifty lines of a number of six digits and one of five' => [static fn (): string => implode("\n", array_map(static fn (): string => mt_rand(100_000, 999_999) . "\t" . mt_rand(10_000, 99_999), range(1, 50))), 37.0, 43.0],
            'a JSON with accents, dates and slashes' => [static fn (): string => (string) json_encode(['obs' => "Ligação\nàs " . date('d/m/Y H:i', mt_rand(1_700_000_000, 1_900_000_000)), 'pedido' => mt_rand(1000, 999_999), 'arquivo' => 'C:\\temp\\nota']), 0.0, 0.0],
            'a JSON with twenty mobile numbers' => [static fn (): string => (string) json_encode(array_map(static fn (): string => DocumentGenerator::phone(true), range(1, 20))), 30.0, 35.0],
        ];
    }

    #[DataProvider('ordinary')]
    public function testHowManyOrdinaryTextsAreHiddenByChance(callable $draw, float $least, float $most): void
    {
        mt_srand(self::SEED);
        $policy = new BrSensitiveDataPolicy();
        $hidden = 0;
        for ($i = 0; $i < 20000; $i++) {
            $hidden += (int) $policy->isSensitiveValue($draw());
        }
        $percent = $hidden / 200;
        $this->assertGreaterThanOrEqual($least, $percent);
        $this->assertLessThanOrEqual($most, $percent);
    }

    public function testHowManyOrdinaryNumbersAreHiddenWhenACnpjIsAskedFor(): void
    {
        mt_srand(self::SEED);
        $policy = new BrSensitiveDataPolicy(SensitiveDocument::Cnpj);
        foreach ([12, 13, 14] as $length) {
            $hidden = 0;
            for ($i = 0; $i < 20000; $i++) {
                $hidden += (int) $policy->isSensitiveValue(mt_rand(1, 9) . DocumentGenerator::digits($length - 1));
            }
            $this->assertGreaterThanOrEqual(0.7, $hidden / 200, "$length digits");
            $this->assertLessThanOrEqual(1.4, $hidden / 200, "$length digits");
        }
    }

    /** A run of backslashes before a slash is read once, not once per backslash (seconds, without the lookbehind of ESCAPES, where PCRE runs without JIT). */
    public function testALongRunOfBackslashesIsReadOnce(): void
    {
        $text = str_repeat('\\', 200_000) . 'x/ y';
        $start = hrtime(true);
        $this->assertFalse((new BrSensitiveDataPolicy())->isSensitiveValue($text));
        $this->assertLessThan(3.0, (hrtime(true) - $start) / 1e9, 'seconds');
    }

    /** When the expression cannot be run, the text is hidden: a document is never shown because a search failed. */
    public function testATextThatCannotBeReadIsHidden(): void
    {
        $limit = (string) ini_get('pcre.backtrack_limit');
        $jit = (string) ini_get('pcre.jit');
        ini_set('pcre.jit', '0');
        ini_set('pcre.backtrack_limit', '1');
        try {
            $hidden = (new BrSensitiveDataPolicy())->isSensitiveValue('first contact, 529.982.247-26 and nothing else');
        } finally {
            ini_set('pcre.backtrack_limit', $limit);
            ini_set('pcre.jit', $jit);
        }
        $this->assertTrue($hidden);
        $this->assertFalse((new BrSensitiveDataPolicy())->isSensitiveValue('first contact, 529.982.247-26 and nothing else'), 'read, it holds no document');
    }
}

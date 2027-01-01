# Sensitive Data in an Audit Trail

## `new BrSensitiveDataPolicy(SensitiveDocument ...$documents)`

Since 1.2.0, with `antevemus/aspecification` 2.20.0 or later. An entity marked `#[Audited]` records every write to a trail: the operation and each column before and after. The core already keeps passwords, secrets and tokens out of it by their names; it knows no Brazilian document. This policy adds them: a column that holds a document is recorded as changed, with `RedactedValue` in place of its values, so the trail tells who changed the CPF of a client and when, without the CPF.

Give it to the repository of the audited entity: `PdoRepository::forEntity($pdo, Client::class)->withAuditTrail($trail)->withSensitiveData(new BrSensitiveDataPolicy())`. The same records reach the `onChange()` listeners.

**The policy covers the columns, and three things stay out of it:**

- **The key of the row** is in every record: do not use the document as the key of an audited entity.
- **Who wrote** comes from the `actor()` of your `IAuditActorProvider`: when the login is the CPF, answer the id of the user.
- **The context** (`context()`) is written as you give it: put no document in it.

<!-- tested: sensitive-data -->
```php
<?php

declare(strict_types=1);

use Antevemus\ASpecificationBr\Auditing\BrSensitiveDataPolicy;
use Antevemus\ASpecificationBr\SensitiveDocument;

$policy = new BrSensitiveDataPolicy();
$policy->isSensitiveColumn('App\Client', 'cliente_cpf', 'clientCpf'); // true (by its name)
$policy->isSensitiveColumn('App\Client', 'celular', 'mobile'); // true (a phone number, by its name)
$policy->isSensitiveColumn('App\Client', 'notes', 'notes'); // false
$policy->isSensitiveValue('529.982.247-25'); // true (a CPF, whatever the column)
$policy->isSensitiveValue('52998224725'); // true (without the mask)
$policy->isSensitiveValue('Called on 31/12, CPF 529 982 247 25, asked for a copy'); // true (wherever it stands in the text)
$policy->isSensitiveValue(52998224725); // true (stored in a numeric column)
$policy->isSensitiveValue('first contact'); // false
$policy->isSensitiveColumn('App\Invoice', 'aliquota_pis', 'pisRate'); // false (the tax, not the number of a person)
$policy->isSensitiveColumn('App\Client', 'cnpj', 'cnpj'); // false (a CNPJ is not personal)
(new BrSensitiveDataPolicy(SensitiveDocument::Cnpj))->isSensitiveColumn('App\Client', 'cnpj', 'cnpj'); // true (when asked for)
```

- **Which documents.** Without arguments, the personal ones (`BrSensitiveDataPolicy::PERSONAL`): CPF, CNH, PIS/PASEP, voter registration number, RENAVAM, PIX key and phone number. CNPJ, CEP and vehicle plate identify a company or a place and are hidden only when passed (`SensitiveDocument::Cnpj`, `Cep`, `VehiclePlate`). Passing documents replaces the default: `new BrSensitiveDataPolicy(SensitiveDocument::Cpf, SensitiveDocument::Cnpj)` hides those two only.
- A column is hidden when its name or one of its values, the old or the new, is recognized.

## By the name

The column and the property are cut into words (underscores, hyphens, dots, digits, camelCase), without accents and without `de`, `do`, `da`, `dos` and `das`. These are all the names:

| Document | Even inside a word | As a whole word | Two words in a row |
| :--- | :--- | :--- | :--- |
| CPF | `cpf` | | |
| CNH | `cnh` | | `carteira habilitacao`, `nacional habilitacao`, `carteira motorista`, `driver license`, `drivers license` |
| PIS/PASEP | `pasep` | `pis`, `nis`, `nit`, `pisnis`, `nisnit` | |
| Voter registration number | `tituloeleitor`, `titulodeeleitor`, `titeleitor` | | `titulo eleitor`, `titulo eleitoral`, `tit eleitor`, `inscricao eleitoral`, `voter id`, `voter registration` |
| RENAVAM | `renavam`, `renavan` | | |
| PIX key | `chavepix`, `pixchave`, `pixkey` | `pix` | |
| Phone number | `telefone`, `celular`, `whatsapp`, `telephone`, `phonenumber`, `mobilephone`, `cellphone` | `fone`, `phone`, `mobile`, `whats`, `zap`, `wpp`, `fax`, `tel`, `cel`, `telres`, `telresidencial`, `telcom`, `telcomercial`, `foneres`, `fonecom`, `fonecel` | |
| CNPJ, when asked for | `cnpj` | | |
| CEP, when asked for | `zipcode`, `postalcode` | `cep`, `postcode` | `zip code`, `postal code`, `codigo postal` |
| Vehicle plate, when asked for | `placaveiculo`, `licenseplate` | `placa` | `license plate`, `vehicle plate` |

- **A whole word** also counts in the plural and after `nr`, `nro`, `num`, `numero`, `nu`, `cod` or `codigo`. So `cliente_cpf`, `cpfcnpj`, `nrpis`, `titulo_de_eleitor` and `chave_pix` are hidden, and `pistao`, `pixel` and `telemetry` are not.
- **Not documents**, as a whole word: `telefonema` and `telefonemas` (a phone call) and `cpfl` (an energy company). Glued to another word (`dttelefonema`, `CPFLInstalacao`) they are hidden.
- **Capitals glued to small letters** are read two ways, and one is enough: `PIScliente` is `PIS cliente`, and so `PIStatus` is `PIS tatus`, and hidden too. `Unit` is always a word: `VLUnit` is readable.
- **PIS is also a tax.** Beside one of these words, in the singular or in the plural, `pis` and `pasep` are the tax, and the column stays readable: `aliquota`, `aliq`, `valor`, `vlr`, `vl`, `base`, `bc`, `cst`, `percentual`, `percentuais`, `perc`, `taxa`, `total`, `totais`, `retido`, `retida`, `retencao`, `retencoes`, `recolher`, `recuperar`, `credito`, `debito`, `imposto`, `tributo`, `cofins`, `icms`, `ipi`, `iss`, `csll`, `irpj`, `irrf`, `tax`, `rate`, `amount`. Unless the name also has a word of a person or of a number: `numero`, `num`, `nro`, `nr`, `id`, `inscricao`, `number`, `pessoa`, `cliente`, `titular`, `trabalhador`, `funcionario`, `colaborador`, `empregado`, `segurado`, `beneficiario`, `contribuinte`, `prestador`, `responsavel`, `socio`, `dependente`, `usuario`, `paciente`, `aluno`, `person`, `client`, `customer`, `user`, `worker`, `employee`. So `aliquota_pis` is readable and `numero_pis_base` is hidden. A column with the PIS of a person under a name of the tax (`valor_pis`) is not recognized: declare it with `#[Audited(sensitive: [...])]`.

The name does not tell a phone number from a consent to call it: `whatsapp_optin`, `pix_ativo`, `is_mobile`, `cnh_validade`, `whats_new` and `vPIS` are hidden too, and the trail keeps neither their old value nor the new one. Ask with `hiddenColumns()` before the first record is written, and release with `withReadable()` the columns that hold no document, by the exact name of the column or of the property (both since 1.3.0):

<!-- tested: hidden-columns -->
```php
<?php

declare(strict_types=1);

use Antevemus\ASpecification\Entities\AbstractEntity;
use Antevemus\ASpecification\Repositories\Pdo\Mapping\Column;
use Antevemus\ASpecification\Repositories\Pdo\Mapping\EntityMapping;
use Antevemus\ASpecification\Repositories\Pdo\Mapping\Id;
use Antevemus\ASpecification\Repositories\Pdo\Mapping\Table;
use Antevemus\ASpecificationBr\Auditing\BrSensitiveDataPolicy;

#[Table('contact')]
final class Contact extends AbstractEntity
{
    public function __construct(
        #[Id] #[Column('id')] public ?int $id,
        #[Column('celular')] public string $mobile,
        #[Column('whatsapp_optin')] public bool $optIn,
    ) {
        parent::__construct();
    }

    public function getEntityId(): ?int
    {
        return $this->id;
    }
}

$mapping = EntityMapping::fromAttributes(Contact::class);
$policy = new BrSensitiveDataPolicy();
$policy->hiddenColumns($mapping); // ['celular', 'whatsapp_optin']
$policy->withReadable('whatsapp_optin')->hiddenColumns($mapping); // ['celular']
```

- The names are released in every entity this policy is given to, and the policy it came from is not changed.
- A name no column has is accepted without a warning: ask `hiddenColumns()` again.
- A released column is still hidden when its value is recognized, and nothing releases a column from that: the core asks about a value without telling its column.

## By the value

Whatever the column is called, and wherever the document stands in the text, for the documents whose check digits make a chance match rare:

| Document | Recognized |
| :--- | :--- |
| CPF | The groups 3, 3, 3 and 2, together or apart. |
| CNH | The eleven digits together. |
| Voter registration number | The twelve digits, together or in groups of four. |
| PIS/PASEP | The groups 3, 5, 2 and 1, apart. |
| CNPJ, when asked for | The groups 2, 3, 3, 4 and 2, together or apart; with letters, only with its mask or together. |

Apart means up to three spaces, tabs, dots, hyphens, slashes, underscores or dashes between two groups. A text written by `json_encode()` is read without its escapes. A CPF, a CNH and a CNPJ are also recognized as a number, an integer or a text, that lost up to two leading zeros in a numeric column, when the number is the whole value.

Not recognized by the value, so give these columns a name of the list, or declare them with `#[Audited(sensitive: [...])]`:

- a bare PIS, a RENAVAM, a PIX key, a phone number, a CEP, a plate and a voter registration number with fewer than twelve digits: by the value they would hide ordinary numbers and identifiers;
- a document with a wrong digit, cut in groups of other sizes, or with its groups apart by a line break, a comma, an HTML entity (`&nbsp;`) or more than three separators;
- a CPF or a CNH that lost three leading zeros or more, or any leading zero when it stands inside a text or a JSON;
- a CNPJ with letters glued to another word;
- in a text that is not UTF-8, a document written with dashes or no-break spaces; and any document in UTF-16;
- an RG, a passport and any other document this package does not know: add `new SensitiveNamePolicy(['rg', 'passaporte'])`, of the core, with a second `withSensitiveData()`.

**Ordinary numbers hidden by chance.** Some numbers pass the check of a document. It is a false positive on the safe side, but the trail keeps neither value:

| Value | Hidden, about |
| :--- | :--- |
| A number of nine to eleven digits: an order number, an instant in seconds | 2 in 100 |
| An amount of hundreds of millions with a decimal point (`123456789.25`) | 1 in 100; 4 in 100 when it ends in `.00` |
| A quantity with five decimal places (`123456.12345`) | 1 in 100 |
| A date and time without separators (`202612311027`), two numbers side by side that add up to eleven digits | 1 in 100 |
| A text with five numbers of eleven digits; with twenty | 9 in 100; 33 in 100 |
| A pasted sheet with fifty lines of two numbers, of six and of five digits | 40 in 100 |
| When a CNPJ is asked for, a number of twelve to fourteen digits: a bar code | 1 in 100 |

A date with separators, an amount below a hundred million with up to three decimal places or written as in Brazil (`R$ 123.456.789,25`), a CEP and a masked phone number are not hidden.

**Cost.** A short text takes a few microseconds. The time follows the size of the text: 1 MB takes from 40 ms (prose) to half a second (nothing but numbers). The memory does not follow it. A text with backslashes is read twice: up to two seconds for 1 MB, and up to three times its size in memory.

**Records written before** the policy was given, or by an earlier version, keep what they have: the policy acts when a record is written. To find them, read the trail and pass the name of each column to `isSensitiveName()` and each old and new value to `isSensitiveValue()`: a phone number, a PIX key and a bare PIS are recognized by the name only.

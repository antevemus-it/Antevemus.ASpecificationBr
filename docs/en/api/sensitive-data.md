# Sensitive Data in an Audit Trail

## `new BrSensitiveDataPolicy(SensitiveDocument ...$documents)`

Since 1.2.0, with `antevemus/aspecification` 2.20.0 or later. An entity marked `#[Audited]` records every write to a trail: the operation and each column before and after. The core already keeps passwords, secrets and tokens out of it by their names; it knows no Brazilian document. This policy adds them: a column that holds a document is recorded as changed, with `RedactedValue` in place of its values, so the trail tells who changed the CPF of a client and when, never the CPF.

Give it to the repository of the audited entity: `PdoRepository::forEntity($pdo, Client::class)->withAuditTrail($trail)->withSensitiveData(new BrSensitiveDataPolicy())`. The same records reach the `onChange()` listeners.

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
$policy->isSensitiveValue('first contact'); // false
$policy->isSensitiveColumn('App\Client', 'cnpj', 'cnpj'); // false (a CNPJ is not personal)
(new BrSensitiveDataPolicy(SensitiveDocument::Cnpj))->isSensitiveColumn('App\Client', 'cnpj', 'cnpj'); // true (when asked for)
```

- **By the name.** The column and the property are cut into words (underscores, hyphens, dots, digits, camelCase): `cpf`, `cliente_cpf`, `cpfCnpj`, `cnh`, `pis`, `pasep`, `nis`, `nit`, `titulo_eleitor`, `renavam`, `chave_pix`, `telefone`, `celular`, `fone`, `whatsapp`, `phone`, `mobile`. A word must be whole: `pistao`, `pixel` and `telemetry` are not documents.
- **By the value**, whatever the column is called, for the documents whose check digits make a chance match rare: a CPF with or without the mask, a CNH, a voter registration number written with its twelve digits and a PIS/PASEP written with its mask (a CNPJ too, when asked for). The column is hidden when its old or its new value is one, so a CPF written in the notes is hidden too. Only strings are inspected.
- **By the name only:** a voter registration number without the leading zeros of its sequence (shorter than twelve digits, it would match about 3 in 1 000 ordinary short numbers), a bare PIS (one check digit), a RENAVAM, a PIX key (a random key is any UUID), a phone number, a CEP and a plate. By the value they would hide ordinary numbers and identifiers. Eleven digits that happen to pass the check of a CPF or a CNH are hidden: a false positive, on the safe side.
- **Which documents.** Without arguments, the personal ones (`BrSensitiveDataPolicy::PERSONAL`): CPF, CNH, PIS/PASEP, voter registration number, RENAVAM, PIX key and phone number. CNPJ, CEP and vehicle plate identify a company or a place and are hidden only when passed (`SensitiveDocument::Cnpj`, `Cep`, `VehiclePlate`). Passing documents replaces the default: `new BrSensitiveDataPolicy(SensitiveDocument::Cpf, SensitiveDocument::Cnpj)` hides those two only.

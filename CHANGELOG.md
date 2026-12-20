# Changelog

All notable changes to this package are recorded here. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the package follows [Semantic Versioning](https://semver.org/).

## [Unreleased]

## [1.2.1] - 2026-12-20

A PATCH release for the CI only. No change in `src/` nor in the tests.

### Changed

- **CI**: the test matrix runs PHP 8.2, 8.3, 8.4, 8.5 and 8.6 (8.5 and 8.6 added; the suite passes on PHP 8.5.14 and 8.6.1 with no change). The Quality workflow (mutation testing) runs on every push to `main` instead of every Monday: the code only changes with a push. The page Tests and `infection.json5` say so.

### Quality

- Suite: 586 tests, the same as in 1.2.0, on PHP 8.2.37, 8.3.37, 8.4.28, 8.5.14 and 8.6.1.

## [1.2.0] - 2026-12-10

### Added

- `BrSensitiveDataPolicy` (`Auditing\`) and `SensitiveDocument`: the Brazilian documents kept out of the change records of an audited entity of the core. It implements `ISensitiveDataPolicy` of `antevemus/aspecification` 2.20.0 and is given to `PdoRepository::withSensitiveData()`: a column that holds a document is recorded as changed, with `RedactedValue` in place of its values. A column is recognized by its name (column or property, cut into words: `cpf`, `cliente_cpf`, `cnh`, `pis`, `nis`, `titulo_eleitor`, `renavam`, `chave_pix`, `telefone`, `celular`, `whatsapp`...) and, for the documents whose check digits make a chance match rare, by the whole value, old or new: a CPF with or without the mask, a CNH, a voter registration number with its twelve digits (shorter, it would match about 3 in 1 000 ordinary short numbers, a CEP among them) and a PIS/PASEP with its mask (a CNPJ too, when asked for). A bare PIS, a RENAVAM, a PIX key, a phone number, a CEP and a plate are recognized by the name only. By default the personal documents (`BrSensitiveDataPolicy::PERSONAL`: CPF, CNH, PIS/PASEP, voter registration number, RENAVAM, PIX key, phone number); CNPJ, CEP and vehicle plate when passed.
- The page "Sensitive data in an audit trail" (`api/sensitive-data`), both languages, its block run by the suite.

### Changed

- Requires `antevemus/aspecification` `^2.20` (before: `^2.13`), the first version with the audited entities and the port of sensitive data.

### Quality

- Suite: 586 tests. Mutation testing over the whole `src/`: 653 mutants, 636 killed, 17 escaped, all equivalent; MSI 97.40%.

## [1.1.0] - 2026-11-12

### Added

- `CnhSpecification` (`BrSpec::cnh()`, codec name `brCnh`): the national registration number of a driver's license, eleven digits, not a repetition, both check digits by the modulo 11 routine attributed to Denatran and used by the public validators, followed literally: a first remainder of 10 writes 0 and lowers the second digit by 2, a second remainder of 10 writes 0, and a base whose second digit would be negative (first remainder 10, second 0 or 1) has no valid completion. No mask: only the eleven digits.
- `PisSpecification` (`BrSpec::pis()`, codec name `brPis`): a PIS/PASEP number (also NIS or NIT), masked `###.#####.##-#` or unmasked as `DocumentFormat` allows, the check digit by the weights 3, 2, 9, 8, 7, 6, 5, 4, 3, 2 modulo 11; the zeros are refused.
- `VoterIdSpecification` (`BrSpec::voterId()`, codec name `brVoterId`): a voter registration number (título de eleitor) as TSE Resolution 23.659/2021, art. 36 sets it: up to twelve digits, the leading zeros of the eight-digit sequence dropped at issuance (a string of 5 to 12 digits is read left-padded to twelve, so the number is accepted with or without them; a sequence of zeros is refused), the state code 01 to 28, both check digits by "Módulo 11", a remainder of 0 giving 1 for SP and MG. No mask: digits only.
- `RenavamSpecification` (`BrSpec::renavam()`, codec name `brRenavam`): the national registry code of a vehicle, eleven digits (a nine-digit one with two leading zeros), the check digit modulo 11; the zeros are refused.
- `PixKeySpecification` (`BrSpec::pixKey()`, codec name `brPixKey`) and `PixKeyKind` (`Any`, `Cpf`, `Cnpj`, `Phone`, `Email`, `Random`): a PIX key as the DICT of the Banco Central stores it. A CPF or a CNPJ without punctuation, with their checks (the alphanumeric CNPJ included, in capital letters, as the DICT adopted it from 2026-07-01); a mobile number `+55` + area code + `9` + eight digits; an e-mail in small letters of at most 77 characters (`PixKeySpecification::EMAIL_MAX_LENGTH`), by a conservative subset of the DICT pattern; a random key as a UUID of RFC 4122 in small letters (version 1 to 5, variant 8, 9, a or b; the example of the DICT API specification 2.13.0 is a version 1 UUID, accepted).
- `BrSpec::TYPES` gains `brCnh`, `brPis`, `brVoterId`, `brRenavam` and `brPixKey`; `BrSpec::register()` registers them.
- Documentation pages "CNH, PIS/PASEP, voter registration and RENAVAM" and "PIX keys", in `docs/en` and `docs/pt-BR`, every PHP block run by the test suite.

### Changed

- The `composer.json` description is shorter than 255 characters, the length Packagist shows, and names the new documents.
- `DocumentFormat` is also used by `PisSpecification`. Nothing of 1.0.0 changes: the classes, the signatures, the enum cases, the codec names and the serialized forms are the same.

### Notes

- The check-digit routines follow the public descriptions named in `src/Internal/CheckDigits.php`; where no official text with the algorithm was found (the CNH routine, which Contran Resolution 886/2021 does not publish, the PIS/PASEP and RENAVAM weights, the voter registration weights and the rule of SP and MG, which TSE Resolution 23.659/2021 does not give although it sets the structure, the state table and what each check digit is computed over), the docblock says so. The PIX key forms follow section 1 of the DICT operational manual (version 8.5) and the patterns of the DICT API specification.
- The PIS/PASEP and the RENAVAM have the same check digit: Denatran's writing (weights 2..9, 2, 3 from the right, ten times the sum modulo 11) is the PIS rule read from the other end.
- The test generator computes every new check digit by a route of its own (complementary weights for the CNH, with the discount read from the first remainder, and for the PIS/PASEP and the voter registration number, Denatran's reversed writing for the RENAVAM); before the tests were written it was cross-checked against `src/` over 50 000 generated values of each routine (each one the only accepted completion of its base) and 250 000 generated PIX keys; for the CNH also over 200 000 random bases (3 315 without a completion, 196 685 with exactly one, none with more) and against the routine written out literally as a separate oracle. For the voter registration number, 50 000 generated values (sequences of 1 to 8 significant digits) had exactly one accepted completion both with and without the leading zeros of the sequence.
- Suite: 541 tests (Unit and Property). Mutation testing over the whole `src/`: 592 mutants, 578 killed, 14 escaped, all equivalent (listed in `infection.json5`); MSI 97.64%.

## [1.0.0] - 2026-11-12

### Added

- `CpfSpecification`: eleven digits, masked `###.###.###-##` or unmasked, not a repetition, both check digits (modulo 11).
- `CnpjSpecification`: fourteen characters, masked `##.###.###/####-##` or unmasked; the alphanumeric CNPJ of the Receita Federal (letters in the twelve leading characters, each worth its ASCII code minus 48; small letters read as capitals), or digits only with `alphanumeric: false`; not a numeric repetition; both check digits.
- `CepSpecification`: eight digits, masked `#####-###` or unmasked, from `01000-000` to `99999-999`.
- `PhoneSpecification`: a Brazilian phone number with spaces, parentheses, hyphens, dots and one leading `+` allowed; 10 digits (landline, `2` to `5`) or 11 (mobile, `9`), optionally preceded by the country code `55`; one of the 67 area codes of the numbering plan (`PhoneSpecification::AREA_CODES`).
- `VehiclePlateSpecification`: legacy `AAA9999`/`AAA-9999` or Mercosur `AAA9A99`, small letters accepted.
- `CnjProcessNumberSpecification`: twenty digits, masked `NNNNNNN-DD.AAAA.J.TR.OOOO` or unmasked; segment 1 to 9; check digits 02 to 98 and ISO 7064 MOD 97-10.
- `DocumentFormat` (`Any`, `Masked`, `Unmasked`), `PhoneKind` (`Any`, `Mobile`, `Landline`) and `PlateKind` (`Any`, `Legacy`, `Mercosur`).
- `BrSpec`: the facade (`cpf()`, `cnpj()`, `cep()`, `phone()`, `vehiclePlate()`, `cnjProcessNumber()`), the codec names (`BrSpec::TYPES`: `brCpf`, `brCnpj`, `brCep`, `brPhone`, `brVehiclePlate`, `brCnjProcessNumber`) and `BrSpec::register()` for a `SpecificationCodec`.
- Only strings are candidates (an integer would lose a leading zero) and nothing is trimmed; no failure message, failure code or serialized form repeats the candidate.
- Documentation in `docs/en` and `docs/pt-BR` (Docs Kit format), every PHP block run by the test suite.

### Notes

- Requires `antevemus/aspecification` `^2.13`; uses only its public API (`AbstractSpecification`, `ISerializableSpecification`, `SpecificationCodec::register()`), and the core is not changed.
- The CPF and CNPJ check-digit routines are first-party code of the copyright holder, relicensed under MIT (see NOTICE.md).
- Suite: 250 tests (Unit and Property). Mutation testing over the whole `src/`: 328 mutants, 321 killed, 7 escaped, all equivalent; MSI 97.87%.

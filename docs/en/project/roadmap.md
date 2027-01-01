# Roadmap

## Shipped

- **1.0.0:** CPF, CNPJ (numeric and alphanumeric), CEP, phone number, vehicle plate (legacy and Mercosur) and CNJ process number, with `DocumentFormat`, `PhoneKind` and `PlateKind`, the `BrSpec` facade and the codec names.
- **1.1.0:** CNH (driver's license number), PIS/PASEP (NIS/NIT), voter registration number (título de eleitor) and RENAVAM, with their check digits; PIX keys as the DICT stores them (a CPF, a CNPJ, a mobile number, an e-mail or the random key), with `PixKeyKind`.
- **1.2.0:** `BrSensitiveDataPolicy` and `SensitiveDocument`: the Brazilian documents kept out of the change records of an audited entity (ASpecification 2.20.0), by the name of the column and, for a CPF, a CNH, a twelve-digit voter registration number and a masked PIS/PASEP, by the value; see [Sensitive data in an audit trail](../api/sensitive-data.md).
- **1.2.1:** the CI also runs PHP 8.5 and 8.6; the suite passes on both with no change.
- **1.3.0:** the check digits of the CNH go around the modulo 11: about 1.7% of the numbers were refused whatever their digits. `BrSensitiveDataPolicy` recognizes a document inside a text and more names of columns, releases a column by its exact name (`withReadable()`) and tells which ones it hides (`hiddenColumns()`); see [Sensitive data in an audit trail](../api/sensitive-data.md).
- **1.3.1:** documentation only: what the policy and the secrecy of the failures do not cover, and the query with a leaf of this package, which the core refuses.

## On demand

Not planned; each one comes when a consumer needs it:

- [ ] A reading of a document's parts (the root and the branch of a CNPJ, the court of a process number) for the consumers that store them apart.

The milestone view is in [ROADMAP.md](https://github.com/antevemus-it/Antevemus.ASpecificationBr/blob/main/ROADMAP.md).

# Roadmap

The Brazilian documents satellite of ASpecification. The core stays free of anything specific to a country; this package carries the Brazilian documents as leaf specifications.

## Milestones

- [x] **1.0.0:** CPF, CNPJ (numeric and alphanumeric), CEP, phone number, vehicle plate (legacy and Mercosur), CNJ process number; `DocumentFormat`, `PhoneKind`, `PlateKind`; the `BrSpec` facade and the codec names.
- [x] **1.1.0:** CNH, PIS/PASEP (NIS/NIT), voter registration number (título de eleitor) and RENAVAM, with their check digits; PIX keys as the DICT stores them (`PixKeyKind`).
- [x] **1.2.0:** `BrSensitiveDataPolicy` and `SensitiveDocument`: the Brazilian documents kept out of the change records of an audited entity of the core (2.20.0), by the name of the column and, for the documents whose check digits make a chance match rare, by the whole value.
- [x] **1.2.1:** the CI also runs PHP 8.5 and 8.6; the suite passes on both with no change.

## On demand

Not planned; each one comes when a consumer needs it:

- [ ] A reading of a document's parts (the root and the branch of a CNPJ, the court of a process number).

Recognizing a whole value as a document, for an audit trail, is in this package since 1.2.0. Finding these documents inside free text, masking them and recording what was masked is a different job, for a package that would depend on this one.

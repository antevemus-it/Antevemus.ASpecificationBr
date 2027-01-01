# Tests

```bash
composer install
vendor/bin/phpunit
```

| Folder | What |
| :--- | :--- |
| `Unit/` | Fixed cases of each specification (`TaxpayerIdSpecificationsTest`, `AddressAndContactSpecificationsTest`, `VehicleAndCourtSpecificationsTest`, `RegistrationNumberSpecificationsTest`, `PixKeySpecificationTest`), the check-digit routines on their own (`CheckDigitsTest`), the facade, the codec and the secrecy of the failures over a pool of every specification (`BrSpecAndCodecTest`), the policy that keeps the documents out of an audit trail (`BrSensitiveDataPolicyTest`, and `DocumentsInFreeTextTest` for a document inside a text), and the documentation (`DocumentationTreeTest`, `DocumentationBlocksTest`). |
| `Property/` | Properties over generated documents, with fixed seeds (`DocumentPropertyTest`, `RegistrationAndPixPropertyTest`). |
| `Integration/` | Documents written to each column type and read through the driver (`DocumentsStoredInDatabasesTest`): SQLite always, the others by DSN. What the repository of the core answers to a query with a leaf of this package (`DocumentsInQueriesTest`), and where a document still appears (`SecrecyLimitsTest`): SQLite. |
| `Support/` | `DocumentGenerator`: fictitious documents whose check digits are computed by a route of its own, apart from `src/`. `AuditedClient`: the entity of the tests of the audit trail and of the queries. |

1.0.0: 250 tests. 1.1.0: 541. 1.2.0: 586. 1.3.0: 887. 1.3.1: 891. Mutation testing: see `infection.json5`.

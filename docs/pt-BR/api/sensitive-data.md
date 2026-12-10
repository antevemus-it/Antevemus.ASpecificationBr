# Dado Sensível na Trilha de Auditoria

## `new BrSensitiveDataPolicy(SensitiveDocument ...$documents)`

Desde a 1.2.0, com `antevemus/aspecification` 2.20.0 ou posterior. Uma entidade marcada com `#[Audited]` registra cada escrita numa trilha: a operação e cada coluna antes e depois. O núcleo já deixa senhas, segredos e tokens de fora pelo nome; ele não conhece documento brasileiro. Esta política acrescenta os documentos: uma coluna que guarda um documento é registrada como alterada, com `RedactedValue` no lugar dos valores, então a trilha diz quem trocou o CPF de um cliente e quando, nunca o CPF.

Dê a política ao repositório da entidade auditada: `PdoRepository::forEntity($pdo, Client::class)->withAuditTrail($trail)->withSensitiveData(new BrSensitiveDataPolicy())`. Os mesmos registros chegam aos ouvintes do `onChange()`.

<!-- tested: sensitive-data -->
```php
<?php

declare(strict_types=1);

use Antevemus\ASpecificationBr\Auditing\BrSensitiveDataPolicy;
use Antevemus\ASpecificationBr\SensitiveDocument;

$policy = new BrSensitiveDataPolicy();
$policy->isSensitiveColumn('App\Client', 'cliente_cpf', 'clientCpf'); // true (pelo nome)
$policy->isSensitiveColumn('App\Client', 'celular', 'mobile'); // true (um telefone, pelo nome)
$policy->isSensitiveColumn('App\Client', 'notes', 'notes'); // false
$policy->isSensitiveValue('529.982.247-25'); // true (um CPF, qualquer que seja a coluna)
$policy->isSensitiveValue('52998224725'); // true (sem a máscara)
$policy->isSensitiveValue('first contact'); // false
$policy->isSensitiveColumn('App\Client', 'cnpj', 'cnpj'); // false (CNPJ não é dado pessoal)
(new BrSensitiveDataPolicy(SensitiveDocument::Cnpj))->isSensitiveColumn('App\Client', 'cnpj', 'cnpj'); // true (quando pedido)
```

- **Pelo nome.** A coluna e a propriedade são cortadas em palavras (sublinhado, hífen, ponto, dígito, camelCase): `cpf`, `cliente_cpf`, `cpfCnpj`, `cnh`, `pis`, `pasep`, `nis`, `nit`, `titulo_eleitor`, `renavam`, `chave_pix`, `telefone`, `celular`, `fone`, `whatsapp`, `phone`, `mobile`. A palavra tem de ser inteira: `pistao`, `pixel` e `telemetry` não são documentos.
- **Pelo valor**, qualquer que seja o nome da coluna, para os documentos cujos dígitos verificadores tornam rara uma coincidência: CPF com ou sem máscara, CNH, título de eleitor escrito com os doze dígitos e PIS/PASEP escrito com a máscara (e o CNPJ, quando pedido). A coluna fica escondida quando o valor antigo ou o novo é um deles, então um CPF escrito nas observações também fica escondido. Só textos são inspecionados.
- **Só pelo nome:** título de eleitor sem os zeros à esquerda da sequência (com menos de doze dígitos, ele casaria com cerca de 3 em cada 1 000 números curtos comuns), PIS sem máscara (um dígito verificador), RENAVAM, chave PIX (a chave aleatória é qualquer UUID), telefone, CEP e placa. Pelo valor eles esconderiam números e identificadores comuns. Onze dígitos que por acaso passam na conferência de um CPF ou de uma CNH ficam escondidos: um falso positivo, do lado seguro.
- **Quais documentos.** Sem argumentos, os pessoais (`BrSensitiveDataPolicy::PERSONAL`): CPF, CNH, PIS/PASEP, título de eleitor, RENAVAM, chave PIX e telefone. CNPJ, CEP e placa identificam uma empresa ou um lugar e só ficam escondidos quando passados (`SensitiveDocument::Cnpj`, `Cep`, `VehiclePlate`). Passar documentos substitui o padrão: `new BrSensitiveDataPolicy(SensitiveDocument::Cpf, SensitiveDocument::Cnpj)` esconde só esses dois.

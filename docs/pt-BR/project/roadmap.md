# Roadmap

## Entregue

- **1.0.0:** CPF, CNPJ (numérico e alfanumérico), CEP, telefone, placa de veículo (antiga e Mercosul) e número de processo do CNJ, com `DocumentFormat`, `PhoneKind` e `PlateKind`, a fachada `BrSpec` e os nomes no codec.
- **1.1.0:** CNH, PIS/PASEP (NIS/NIT), título de eleitor e RENAVAM, com os dígitos verificadores; chaves PIX como o DICT as guarda (um CPF, um CNPJ, um celular, um e-mail ou a chave aleatória), com o `PixKeyKind`.
- **1.2.0:** `BrSensitiveDataPolicy` e `SensitiveDocument`: os documentos brasileiros que ficam fora dos registros de alteração de uma entidade auditada (ASpecification 2.20.0), pelo nome da coluna e, para CPF, CNH, título de eleitor com doze dígitos e PIS/PASEP com máscara, pelo valor; veja [Dado sensível na trilha de auditoria](../api/sensitive-data.md).
- **1.2.1:** a CI também roda o PHP 8.5 e o 8.6; a suíte passa nos dois sem mudança.
- **1.3.0:** os dígitos verificadores da CNH dão a volta no módulo 11: cerca de 1,7% dos números eram recusados com quaisquer dígitos. A `BrSensitiveDataPolicy` reconhece um documento dentro de um texto e mais nomes de coluna, libera uma coluna pelo nome exato (`withReadable()`) e diz quais ela esconde (`hiddenColumns()`); veja [Dado sensível na trilha de auditoria](../api/sensitive-data.md).
- **1.3.1:** só documentação: o que a política e o sigilo das falhas não cobrem, e a consulta com uma folha deste pacote, que o núcleo recusa.

## Sob demanda

Não planejados; cada um vem quando um consumidor precisar:

- [ ] Uma leitura das partes do documento (a raiz e a filial do CNPJ, o tribunal do número de processo) para os consumidores que as guardam separadas.

A visão por marcos está no [ROADMAP.md](https://github.com/antevemus-it/Antevemus.ASpecificationBr/blob/main/ROADMAP.md).

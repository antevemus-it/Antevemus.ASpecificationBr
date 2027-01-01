# Dado Sensível na Trilha de Auditoria

## `new BrSensitiveDataPolicy(SensitiveDocument ...$documents)`

Desde a 1.2.0, com `antevemus/aspecification` 2.20.0 ou posterior. Uma entidade marcada com `#[Audited]` registra cada escrita numa trilha: a operação e cada coluna antes e depois. O núcleo já deixa senhas, segredos e tokens de fora pelo nome; ele não conhece documento brasileiro. Esta política acrescenta os documentos: uma coluna que guarda um documento é registrada como alterada, com `RedactedValue` no lugar dos valores, então a trilha diz quem trocou o CPF de um cliente e quando, sem o CPF.

Dê a política ao repositório da entidade auditada: `PdoRepository::forEntity($pdo, Client::class)->withAuditTrail($trail)->withSensitiveData(new BrSensitiveDataPolicy())`. Os mesmos registros chegam aos ouvintes do `onChange()`.

**A política cobre as colunas, e três coisas ficam fora dela:**

- **A chave da linha** está em todo registro: não use o documento como chave de uma entidade auditada.
- **Quem escreveu** vem do `actor()` do seu `IAuditActorProvider`: quando o login é o CPF, responda o id do usuário.
- **O contexto** (`context()`) é gravado como você o devolve: não ponha um documento nele.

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
$policy->isSensitiveValue('Called on 31/12, CPF 529 982 247 25, asked for a copy'); // true (em qualquer ponto do texto)
$policy->isSensitiveValue(52998224725); // true (gravado numa coluna numérica)
$policy->isSensitiveValue('first contact'); // false
$policy->isSensitiveColumn('App\Invoice', 'aliquota_pis', 'pisRate'); // false (o tributo, e não o número de uma pessoa)
$policy->isSensitiveColumn('App\Client', 'cnpj', 'cnpj'); // false (CNPJ não é dado pessoal)
(new BrSensitiveDataPolicy(SensitiveDocument::Cnpj))->isSensitiveColumn('App\Client', 'cnpj', 'cnpj'); // true (quando pedido)
```

- **Quais documentos.** Sem argumentos, os pessoais (`BrSensitiveDataPolicy::PERSONAL`): CPF, CNH, PIS/PASEP, título de eleitor, RENAVAM, chave PIX e telefone. CNPJ, CEP e placa identificam uma empresa ou um lugar e só ficam escondidos quando passados (`SensitiveDocument::Cnpj`, `Cep`, `VehiclePlate`). Passar documentos substitui o padrão: `new BrSensitiveDataPolicy(SensitiveDocument::Cpf, SensitiveDocument::Cnpj)` esconde só esses dois.
- A coluna fica escondida quando o nome dela ou um dos valores, o antigo ou o novo, é reconhecido.

## Pelo nome

A coluna e a propriedade são cortadas em palavras (sublinhado, hífen, ponto, dígito, camelCase), sem acento e sem `de`, `do`, `da`, `dos` e `das`. Estes são todos os nomes:

| Documento | Mesmo dentro de uma palavra | Como palavra inteira | Duas palavras seguidas |
| :--- | :--- | :--- | :--- |
| CPF | `cpf` | | |
| CNH | `cnh` | | `carteira habilitacao`, `nacional habilitacao`, `carteira motorista`, `driver license`, `drivers license` |
| PIS/PASEP | `pasep` | `pis`, `nis`, `nit`, `pisnis`, `nisnit` | |
| Título de eleitor | `tituloeleitor`, `titulodeeleitor`, `titeleitor` | | `titulo eleitor`, `titulo eleitoral`, `tit eleitor`, `inscricao eleitoral`, `voter id`, `voter registration` |
| RENAVAM | `renavam`, `renavan` | | |
| Chave PIX | `chavepix`, `pixchave`, `pixkey` | `pix` | |
| Telefone | `telefone`, `celular`, `whatsapp`, `telephone`, `phonenumber`, `mobilephone`, `cellphone` | `fone`, `phone`, `mobile`, `whats`, `zap`, `wpp`, `fax`, `tel`, `cel`, `telres`, `telresidencial`, `telcom`, `telcomercial`, `foneres`, `fonecom`, `fonecel` | |
| CNPJ, quando pedido | `cnpj` | | |
| CEP, quando pedido | `zipcode`, `postalcode` | `cep`, `postcode` | `zip code`, `postal code`, `codigo postal` |
| Placa, quando pedida | `placaveiculo`, `licenseplate` | `placa` | `license plate`, `vehicle plate` |

- **A palavra inteira** também vale no plural e depois de `nr`, `nro`, `num`, `numero`, `nu`, `cod` ou `codigo`. Assim, `cliente_cpf`, `cpfcnpj`, `nrpis`, `titulo_de_eleitor` e `chave_pix` ficam escondidas, e `pistao`, `pixel` e `telemetry` não.
- **Não são documentos**, como palavra inteira: `telefonema` e `telefonemas` (uma ligação) e `cpfl` (uma companhia de energia). Colados a outra palavra (`dttelefonema`, `CPFLInstalacao`), ficam escondidos.
- **Maiúsculas coladas a minúsculas** são lidas de dois jeitos, e um basta: `PIScliente` é `PIS cliente`, e por isso `PIStatus` é `PIS tatus`, e também fica escondida. `Unit` é sempre uma palavra: `VLUnit` é legível.
- **PIS também é um tributo.** Ao lado de uma destas palavras, no singular ou no plural, `pis` e `pasep` são o tributo, e a coluna continua legível: `aliquota`, `aliq`, `valor`, `vlr`, `vl`, `base`, `bc`, `cst`, `percentual`, `percentuais`, `perc`, `taxa`, `total`, `totais`, `retido`, `retida`, `retencao`, `retencoes`, `recolher`, `recuperar`, `credito`, `debito`, `imposto`, `tributo`, `cofins`, `icms`, `ipi`, `iss`, `csll`, `irpj`, `irrf`, `tax`, `rate`, `amount`. A não ser que o nome também tenha uma palavra de pessoa ou de número: `numero`, `num`, `nro`, `nr`, `id`, `inscricao`, `number`, `pessoa`, `cliente`, `titular`, `trabalhador`, `funcionario`, `colaborador`, `empregado`, `segurado`, `beneficiario`, `contribuinte`, `prestador`, `responsavel`, `socio`, `dependente`, `usuario`, `paciente`, `aluno`, `person`, `client`, `customer`, `user`, `worker`, `employee`. Assim, `aliquota_pis` é legível e `numero_pis_base` fica escondida. Uma coluna com o PIS de uma pessoa sob um nome do tributo (`valor_pis`) não é reconhecida: declare-a com `#[Audited(sensitive: [...])]`.

O nome não separa um telefone do consentimento para usá-lo: `whatsapp_optin`, `pix_ativo`, `is_mobile`, `cnh_validade`, `whats_new` e `vPIS` também ficam escondidas, e a trilha não guarda nem o valor antigo nem o novo. Pergunte com `hiddenColumns()` antes de gravar o primeiro registro, e libere com `withReadable()` as colunas que não guardam documento, pelo nome exato da coluna ou da propriedade (os dois desde a 1.3.0):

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

- Os nomes são liberados em toda entidade que recebe esta política, e a política de origem não muda.
- Um nome que nenhuma coluna tem é aceito sem aviso: pergunte de novo ao `hiddenColumns()`.
- A coluna liberada ainda fica escondida quando o valor é reconhecido, e nada a libera disso: o núcleo pergunta pelo valor sem dizer a coluna.

## Pelo valor

Qualquer que seja o nome da coluna, e em qualquer ponto do texto, para os documentos cujos dígitos verificadores tornam rara uma coincidência:

| Documento | Reconhecido |
| :--- | :--- |
| CPF | Os grupos de 3, 3, 3 e 2, juntos ou separados. |
| CNH | Os onze dígitos juntos. |
| Título de eleitor | Os doze dígitos, juntos ou em grupos de quatro. |
| PIS/PASEP | Os grupos de 3, 5, 2 e 1, separados. |
| CNPJ, quando pedido | Os grupos de 2, 3, 3, 4 e 2, juntos ou separados; com letras, só com a máscara ou juntos. |

Separados quer dizer com até três espaços, tabulações, pontos, hífens, barras, sublinhados ou travessões entre dois grupos. Um texto escrito pelo `json_encode()` é lido sem os escapes dele. CPF, CNH e CNPJ também são reconhecidos como número, inteiro ou em texto, que perdeu até dois zeros à esquerda numa coluna numérica, quando o número é o valor inteiro.

O que não é reconhecido pelo valor; dê a essas colunas um nome da lista, ou declare-as com `#[Audited(sensitive: [...])]`:

- PIS sem separação, RENAVAM, chave PIX, telefone, CEP, placa e título de eleitor com menos de doze dígitos: pelo valor, eles esconderiam números e identificadores comuns;
- documento com um dígito errado, cortado em grupos de outros tamanhos, ou com os grupos separados por quebra de linha, vírgula, entidade HTML (`&nbsp;`) ou mais de três separadores;
- CPF ou CNH que perdeu três zeros à esquerda ou mais, ou qualquer zero à esquerda quando está dentro de um texto ou de um JSON;
- CNPJ com letras colado a outra palavra;
- num texto que não é UTF-8, documento escrito com travessão ou espaço rígido; e qualquer documento em UTF-16;
- RG, passaporte e qualquer outro documento que este pacote não conhece: acrescente `new SensitiveNamePolicy(['rg', 'passaporte'])`, do núcleo, com um segundo `withSensitiveData()`.

**Números comuns escondidos por acaso.** Alguns números passam na conferência de um documento. É um falso positivo, do lado seguro, mas a trilha não guarda nem o valor antigo nem o novo:

| Valor | Escondido, cerca de |
| :--- | :--- |
| Um número de nove a onze dígitos: número de pedido, instante em segundos | 2 em 100 |
| Um valor de centenas de milhões com ponto decimal (`123456789.25`) | 1 em 100; 4 em 100 quando termina em `.00` |
| Uma quantidade com cinco casas decimais (`123456.12345`) | 1 em 100 |
| Data e hora sem separadores (`202612311027`), dois números lado a lado que somam onze dígitos | 1 em 100 |
| Um texto com cinco números de onze dígitos; com vinte | 9 em 100; 33 em 100 |
| Uma planilha colada com cinquenta linhas de dois números, de seis e de cinco dígitos | 40 em 100 |
| Quando o CNPJ é pedido, um número de doze a catorze dígitos: código de barras | 1 em 100 |

Data com separadores, valor abaixo de cem milhões com até três casas decimais ou escrito como no Brasil (`R$ 123.456.789,25`), CEP e telefone com máscara não ficam escondidos.

**Custo.** Um texto curto leva alguns microssegundos. O tempo acompanha o tamanho do texto: 1 MB leva de 40 ms (prosa) a meio segundo (só números). A memória não acompanha. Um texto com contrabarras é lido duas vezes: até dois segundos para 1 MB, e até três vezes o tamanho dele em memória.

**Registros gravados antes** de a política ser ligada, ou por uma versão anterior, continuam com o que têm: a política age na gravação. Para achá-los, leia a trilha e passe o nome de cada coluna ao `isSensitiveName()` e cada valor antigo e novo ao `isSensitiveValue()`: telefone, chave PIX e PIS sem separação só são reconhecidos pelo nome.

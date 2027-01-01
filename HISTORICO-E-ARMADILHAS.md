# Histórico da migração — armadilhas e itens em aberto

Extraído de `MIGRACAO-BANCO-PRODUCAO.md` (runbook removido em 2026-09-28, com a
migração já concluída e validada). O runbook em si foi apagado de propósito: ele
continuava com um "Rollback" contendo `DROP TABLE` e um passo 9 destrutivo, e
reexecutá-lo agora zeraria campos de 81.852 produtos — as chaves legadas que ele
precisa já foram apagadas.

Ficaram aqui as duas coisas que **não** se reconstroem sozinhas:

1. as armadilhas que quebraram o projeto durante o desenvolvimento;
2. os itens do checklist final que continuam abertos.

Backup do runbook completo: `.local-excluidos/docs-2026-09-28/MIGRACAO-BANCO-PRODUCAO.md`.

Os dois relatórios da migração (`conflitos-migracao-producao.md` e
`produtos-para-revisar-pos-migracao.md`) saíram do repo em 2026-10-22 e ficam em
`relatorios/` (fora do git). As conclusões que importam estão resumidas neste
arquivo (§1.5 e §1.1/§1.2) e em `PENDENCIAS.md`.

Números de referência da migração: **81.852** MIDIs, **13.625** artistas,
**25** gêneros, **13.662** termos em `product_cat`.

---

# 1. Armadilhas

> Estas 13 coisas quebraram de verdade durante o desenvolvimento. Estão aqui para
> ninguém reintroduzir o mesmo bug.

## 1.1 "Artista" NÃO é "termo com pai" — é "termo com produto"

O código original filtrava `tt.parent <> 0`, assumindo que toda raiz de
`product_cat` é uma letra do A-Z. **Isso está errado.**

As 29 raízes de agrupamento (A-Z, 0-9, SEM-CATEGORIA) têm **0 produtos
diretos** — são nós puros. Já 118 artistas reais estavam gravados como raiz
(herança de dados velhos), e o filtro os descartava silenciosamente:
**159 produtos ficavam sem artista e 118 artistas sumiam do site inteiro.**

Regra correta, em qualquer query que liste artistas de `product_cat`:

```sql
SELECT tt.term_id, t.name,
       (SELECT COUNT(*) FROM wp_term_relationships tr
         WHERE tr.term_taxonomy_id = tt.term_taxonomy_id) AS qtd_produtos
FROM wp_term_taxonomy tt
JOIN wp_terms t ON t.term_id = tt.term_id
WHERE tt.taxonomy = 'product_cat'
  AND EXISTS (SELECT 1 FROM wp_term_relationships tr
               WHERE tr.term_taxonomy_id = tt.term_taxonomy_id)
ORDER BY t.name;
```

Essa query devolve **13.631** linhas: 13.513 filhos com produto + 118
raízes-artista. Conferido em 2026-09-28 sobre 13.662 termos, dos quais 29 são
letras sem produto e 2 são filhos sem produto. Os números que indicam filtro
errado: **13.515** (contou todos os filhos, incluindo os 2 vazios), **13.513**
(filtro `parent <> 0`, que joga fora as 118 raízes-artista) ou **147**
(somou as 29 letras).

> `A` tem 980 filhos e 0 produtos diretos: é agregado, não artista. Por isso ele
> **não** deve aparecer na listagem (no site legado aparecia como
> "A — 5.340 MIDIs", o que é enganoso).

## 1.2 Artista duplicado: vence o termo mais usado

O produto 1146331 ("Andre Leono/Laura") está ligado a dois termos:
`ANDRE LEONO` (canônico, 2 produtos) e `ANDRE LEONNO` (typo, 1 produto).
Desempate por menor `term_id` premiava o typo e roubava um MIDI do artista
certo. A ordenação correta, na query que resolve o artista de cada produto:

```sql
SELECT tr.object_id, t.term_id, t.name,
       (SELECT COUNT(*) FROM wp_term_relationships tr2
         WHERE tr2.term_taxonomy_id = tt.term_taxonomy_id) AS qtd
FROM wp_term_relationships tr
JOIN wp_term_taxonomy tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
JOIN wp_terms        t  ON t.term_id = tt.term_id
WHERE tt.taxonomy = 'product_cat'
ORDER BY tr.object_id, qtd DESC, t.term_id;
```

Só existe **1** produto assim em 81.852, mas o sintoma (contagem errada na letra
correspondente) aparece em qualquer catálogo com typo.

## 1.3 Bucket `#` (artistas que começam com dígito)

`/artistas/outros/` (o `#` do A-Z) tem que receber tudo que **não** começa com
A-Z — incluindo `3 DOORS DOWN`, `50 CENT`, `10 CC`. São 33 artistas.

O erro clássico é filtrar `^[A-Z]` **antes** de tratar o caso `#`, o que joga
esses 33 fora e deixa a página permanentemente vazia. O `#` precisa de lógica
invertida:

```php
if ($letra_filtro === '#') {
    if (preg_match('/^[A-Z]$/', $pl)) continue;   // é letra, não é "outros"
} else {
    if (!preg_match('/^[A-Z]$/', $pl)) continue;
    if ($pl !== $letra_filtro) continue;
}
```

## 1.4 Nome de termo com entidade HTML

`wp_terms.name` tem `PORGY &amp; BESS` — **com a entidade gravada no dado**, não
escapada na saída. São 2 casos (`PORGY & BESS`, `R. & R. SHERMAN`).

Consequência: montar a URL de busca com `rawurlencode($nome)` gera
`?s=PORGY%20%26amp%3B%20BESS`, e a busca procura literalmente por `&amp;` e não
acha o MIDI. Descriptografe antes de codificar:

```php
$search = html_entity_decode($nome, ENT_QUOTES, 'UTF-8');
$url = add_query_arg('s', rawurlencode($search), home_url('/'));
```

Não "conserte" o dado em `wp_terms` — a migração é aditiva por desenho.

## 1.5 707 produtos sem gênero é o resultado correto

`genero_id = 0` em 707 produtos porque **a fonte não tem gênero**: nem a postmeta
`_centralmidi_genero`, nem termo em `genero_musical`. Não é bug, não é perda.
A lista de gêneros com contagem (inclusive as 7 categorias vazias) precisa apenas
bater com o legado.

## 1.6 Ordem de `information_schema`

Para ler a collation de uma tabela, o join tem que ser em `COLUMNS`:

```sql
-- ERRADO: CHARACTER_SET_NAME não existe em TABLES.
-- ERROR 1054 (42S22): Unknown column 'CHARACTER_SET_NAME' in 'SELECT'
SELECT CHARACTER_SET_NAME FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wp_posts';

-- CERTO: a charset mora em COLUMNS; o join usa a collation como ponte.
SELECT c.CHARACTER_SET_NAME, t.TABLE_COLLATION
FROM information_schema.TABLES t
JOIN information_schema.COLUMNS c
  ON c.TABLE_SCHEMA = t.TABLE_SCHEMA AND c.TABLE_NAME = t.TABLE_NAME
 AND c.COLLATION_NAME = t.TABLE_COLLATION
WHERE t.TABLE_SCHEMA = DATABASE() AND t.TABLE_NAME = 'wp_posts';
```

**Por que isso quase passou despercebido:** a query dá erro, mas no PHP
`$wpdb->get_row()` devolve `null` em vez de lançar exceção. A primeira versão do
`align_collations()` fazia `if (!$reference) return;` sem registrar nada em log,
e o `maybe_upgrade()` carimbava `centralmidi_db_version` assim mesmo. Resultado:
a collation ficava errada para sempre, sem erro visível, e só explodia semanas
depois em `ERROR 1267` dentro de uma query que ninguém suspeitava.

Por isso a versão atual faz `error_log()` nesse caminho. Se você ver
`CentralMidi: align_collations() could not read the reference collation` no
`debug.log`, **não ignore** — a conversão não rodou.

## 1.7 Prioridade no `template_redirect`

`inc/cmidi-artistas.php` NÃO é um template comum. Ele sequestra a requisição:

```php
add_action('template_redirect', 'cmidi_child_template_redirect_stable', 5);
function cmidi_child_template_redirect_stable() {
    // ...
    include($template);   // page-artistas.php
    exit;                 // <-- encerra TUDO
}
```

Como ele roda na **prioridade 5 e chama `exit`**, qualquer callback de 404
registrado na prioridade padrão (10) **nunca executa** nas URLs `/artistas/...` e
`/midis/...`. Do lado de fora parece que o guard "não funciona"; na verdade ele nem
chega a ser chamado. Por isso o guard de 404 é registrado com
`add_action('template_redirect', 'cmidi_legacy_tax_404', 1)`.

Sintoma de diagnóstico: o 404 funciona em `/genero_musical/x/` e `/tipo/midi/`,
mas `/artistas/<slug>/` continua 200 — e o `is_tax()` está correto. É a
assinatura desse problema.

## 1.8 "Destaques" da home é uma seleção arbitrária (e isso é esperado)

`query_music_featured()` pega 30 MIDIs de cada um dos 3 últimos meses com
`get_midis_by_month($mes, $ano, 30)`, que ordena por `created_at DESC,
product_id DESC`. Os 30 saem de uma vez, e o critério é arbitrário:

- todos os 81.852 produtos têm `post_date` **igual** (`2026-01-16`, a data da
  importação em lote), então `ORDER BY post_date` não distingue nada;
- `menu_order` é `0` em todos;
- `created_at` é o timestamp da **migração** — toda vez que a migração roda de
  novo, todos os valores mudam e a seleção muda.

Ou seja: rodar a migração de novo troca os 30 produtos exibidos em cada mês
**sem que nada tenha mudado no site**. Não é bug, e não dá para reproduzir o
resultado do baseline byte a byte. Se isso incomodar, troque o critério por algo
semântico (`product_id ASC` para ser estável, ou um meta de destaque) — mas saiba
que o comportamento antigo era igualmente arbitrário.

Pelo mesmo motivo, **nunca compare "produtos relacionados" contra baseline**: o
WooCommerce usa `orderby => 'rand'`, e 3 requisições seguidas já devolvem 3
conjuntos diferentes.

## 1.9 NUNCA reimporte um `mysqldump` para "validar" o backup

Esta é a armadilha que destruiu o staging em 2026-09-26. O `mysqldump` escreve
no topo do arquivo:

```sql
DROP TABLE IF EXISTS `wp_posts`;
CREATE TABLE `wp_posts` ( ... );
INSERT INTO `wp_posts` VALUES ...
```

Então "testar se o backup é válido" importando o arquivo **não é um teste: é uma
execução**. Com um `--where` restrito, o dump recria as tabelas contendo só as
linhas do filtro. Foi o que aconteceu: o backup de validação do ACF levava
`DROP TABLE` + `CREATE TABLE` de `wp_posts` e `wp_postmeta`, a reimportação
destruiu as duas tabelas (2,2 milhões de linhas de postmeta, incluindo as
736.668 `_centralmidi_*`), e a home/produto/carrinho caíram para 404.

Para validar um dump com segurança:

```bash
# 1. confira se o arquivo tem DROP/CREATE (se tiver, NUNCA importe na base real)
grep -cE '^(DROP TABLE|CREATE TABLE)' backup.sql

# 2. importe num banco descartável, de preferência com usuario sem privilégio
#    na base real, e CONTEE antes de confiar:
mysql -uuser -p outro_banco < backup.sql
SELECT COUNT(*) FROM wp_posts;      # tem que bater com o esperado
```

Se precisar validar dentro da mesma base (sem permissão de `CREATE DATABASE`),
importe em tabelas de **nome diferente** e confira as contagens:

```bash
sed 's/`wp_posts`/`zz_posts_test`/g' restore_wp_posts.sql > /tmp/t.sql
mysql -uuser -p base < /tmp/t.sql      # crie zz_posts_test, não toca em wp_posts
```

E para backups que você pretende **reimportar depois**, gere sem DDL:

```bash
mysqldump ... --no-create-info --skip-triggers --complete-insert
# => so INSERT, sem DROP/CREATE: reimportavel sem risco
```

## 1.10 Restaurar `wp_posts` ressuscita registros apagados depois do dump

O dump de referência é de **2026-09-21**. As remoções da Fase 3 (templates,
opções do ACF) e qualquer `DELETE` feito entre 21/09 e o dia do restore **não
existem no dump**. Ao restaurar `wp_posts`/`wp_postmeta`, tudo que foi apagado
nesse intervalo volta.

Consequência real observada: os 3 posts do ACF (`acf-field` ×2,
`acf-field-group` ×1) foram apagados, e reapareceram quando `wp_posts` foi
restaurada. As 2 options (`acf_version`, `acf_site_health`) **não** voltaram,
porque o dump de options não foi reimportado — ou seja, um estado ficou
parcialmente revertido sem ninguém perceber.

**Regra:** depois de qualquer restore, refaça a lista de "já removido" e
confirme item por item. Trate o restore como um *rollback* do banco, não como uma
restauração pontual.

## 1.11 Nunca edite opção serializada com `REPLACE` no SQL

Para desativar um plugin, o `REPLACE` parece inofensivo e não é:

```sql
-- ERRADO: remove o elemento mas deixa a chave e o cabecalho como estavam
UPDATE wp_options SET option_value = REPLACE(option_value,
       's:30:"advanced-custom-fields/acf.php";', '')
 WHERE option_name='active_plugins';
-- resultado: a:12:{ ... 11 elementos ... }
-- o header continua "a:12" e sobrou a chave "i:0;" orfa.
```

`unserialize()` falha, o WordPress trata como `false` e **desativa todos os
plugins de uma vez** — sem erro visível. Foi o que aconteceu com o
`active_plugins` aqui.

Faça assim:

- **preferível:** tela admin (`/wp-admin/plugins.php`) ou `wp plugin deactivate`;
- **se precisar de SQL:** deserializar, filtrar, reserializar com PHP — nunca
  editar a string. E conferindo o resultado:

```php
$a = unserialize( $option_value );
var_dump( $a === false ? unserialize_last_error_msg() : count($a) );
```

Confira sempre o header: `substr($serialized, 0, 6)` tem que bater com a contagem
real de elementos.

## 1.12 O que é "dado do ACF" e o que não é

Ao remover o ACF, a distinção importa — apagar a coisa errada aqui quebra o admin
sem quebrar o front, que é o pior tipo de bug.

| | O que é | Situação |
|---|---|---|
| **Dado do ACF** | `wp_posts` com `post_type` `acf-field` / `acf-field-group`; options `acf_*` | Removido |
| **Postmeta `_rlm` / `_url_demo`** | 117.029 linhas com valor `field_5e778eac382e1` e `field_5ec01cc14737a` | **Removido em 2026-09-27** |
| **Postmeta `rlm` / `url_demo`** | 116.988 linhas com dado real (`Letra \| Melodia`, `/demos/…mp3`) | **Removido em 2026-09-27** |

**O que mudou em 2026-09-27.** As 4 chaves foram apagadas (234.017 linhas). A
decisão partiu de "preservar", mudou para "remover", e a auditoria anterior à
remoção mostrou que a preocupação original estava mal formulada.

O `_` na frente **não** indica que a linha seja dado do ACF. `_rlm` e `_url_demo`
guardavam `field_5e778eac382e1` e `field_5ec01cc14737a` — **ponteiros para campos
do ACF que não existem mais**, lidos por zero linhas de código. Eram lixo, não
dado. O dado real estava sempre nas duas chaves sem `_`.

As definições de campo estavam **sem `name` e sem `key`** (só `type`,
`instructions`, `required`, …). Sem `key` o ACF não sabe qual postmeta escreve,
e o valor `field_5e…` confirma: o ACF guardou a referência a si mesmo, nunca
chegou a ser lido.

Nada de valor válido foi perdido:

- `url_demo` (81.896) estava integralmente copiado em `_centralmidi_demo_audio`
  (81.852, todos preenchidos, **0 produtos** com demo no legado e vazio na nova);
- `rlm` (35.092) perdeu só 2 valores fora da whitelist de `map_classificacao`
  (`Lendas`, e `Lertra`, que é erro de digitação) — os dois já estavam registrados
  como conflito `rlm_desconhecido`.

O site público nunca leu essas chaves: o player usa
`CentralMidi_DB::get_product_demo_url()`, que lia `_centralmidi_demo_audio`.

**O que sobrou disso** (`PENDENCIAS.md` item 1):

1. `class-centralmidi-migration.php` só lê `rlm` e `url_demo` para popular
   `classificacao` e `demo_audio`. **Reexecutar a migração agora zera os dois
   campos em 81.852 produtos.** Isto tirou a rede de segurança do staging.
   *(Mitigado: a classe não registra nenhum hook, por decisão documentada no
   próprio código — `class-centralmidi-migration.php:64-73`.)*
2. `functions.php` chamava `update_field()`, que deixou de existir junto com o
   ACF. Salvar RLM em `/ferramentas-admin/` dava **erro fatal** — bug anterior a
   esta remoção. *(Corrigido: não há mais nenhuma chamada a
   `get_field`/`update_field` no tema ou no plugin, e os cinco endpoints
   `pa_admin_*` foram reescritos para `wp_centralmidi_*`.)*

**Antes de recriar qualquer campo:** procurar `get_field` / `update_field` no
template e nos plugins. Se aparecer, o ACF ainda é dependência viva.

```bash
docker exec local_wp sh -c \
  "grep -rnE 'get_field|update_field|the_field|has_field|acf_' \
   /var/www/html/wp-content/themes/flatsome-child/ \
   /var/www/html/wp-content/plugins/centralmidi/ 2>/dev/null | grep -v '\.min\.'"
```

Item de prevenção, não de correção: usar `get_post_meta()` antes de criar campo
novo, em vez de reintroduzir o ACF.

## 1.13 A árvore `product_cat` legada é "letra → artista", e o WooCommerce sobe ela

Os termos de letra (A, B, C... e o bucket) são `product_cat` reais, com `count=0`
desde que a migração esvaziou as taxonomias. Cada artista é filho da sua letra.
O WooCommerce monta o breadcrumb subindo essa árvore e, como a base de
`product_cat` é `/artistas/`, saíam URLs com a letra no meio:

```
Início / P / PANDA E MARIANA FAGUNDES
               -> /artistas/p/                          (200, mas é a página da letra do A-Z)
               -> /artistas/p/panda-e-mariana-fagundes/ (404)
```

Note a ambiguidade: `/artistas/p/` responde 200 **por acaso**, porque colide com
a página da letra do A-Z. Parecia funcionar e não era o link do artista.

Hoje `cmidi_breadcrumb_artista_busca()` reescreve para `Início / Artistas /
ARTISTA`, com o artista apontando para `/?s=ARTISTA` — o mesmo destino do
diretório A-Z. O bloco "Categoria:" do `single-product/meta.php` tem o mesmo
defeito e é tratado por `cmidi_term_links_artista_busca()`.

Quatro detalhes que custaram tempo aqui:

**1. `WC_Breadcrumb` guarda pares numéricos, não associative.**
`add_crumb( $name, $link )` grava `array( $name, $link )`, e o template do
Flatsome lê `$crumb[0]`/`$crumb[1]`. Código que espera `$crumb['label']` e
`$crumb['URL']` recebe string vazia em silêncio — sem erro, sem log, e o filtro
"não funciona" sem explicar por quê.

**2. O gancho é `term_links-{$taxonomy}`, não `get_the_term_list`.**
`get_the_term_list()` monta os `<a>` num **array** e filtra com
`term_links-product_cat`, passando só o array. Ele já vem escopado na taxonomia,
o que é mais seguro do que checar o slug dentro de um HTML montado.

**3. Identifique o termo pela URL, nunca pelo nome.**
Existe um artista chamado **"V"** (termo `208222`) dentro da letra **"V"**
(`208219`). Os nomes são idênticos; as URLs não (`/artistas/v/` contra
`/artistas/v/v-v/`). Comparando rótulo, o crumb do artista não era reconhecido, o
guard de segurança caía para "devolve a trilha intacta" e o link morto ficava na
tela. Ache comparando com `get_term_link()`.

**4. `woocommerce_breadcrumb` não é chamado onde você imagina.**
O Flatsome reengancha em `flatsome_breadcrumb`
(`inc/woocommerce/structure-wc-global.php:142`) em vez do gancho padrão do
WooCommerce, e as integrações de SEO (SEOPress, Yoast, Rank Math, AIOSEO)
**removem** esse callback e colocam o seu no lugar
(`inc/integrations/wp-seopress/class-wp-seopress.php:42`). Se o breadcrumb não
passa pelo seu filtro, verifique `get_theme_mod('wpseopress_breadcrumb')` antes
de culpar o seu código.

Para depurar um filtro de breadcrumb: `error_log()` do PHP **não** respeita
`WP_DEBUG_LOG` — ele vai para o log do php-fpm. Grave em arquivo
(`file_put_contents('/tmp/x.txt', ..., FILE_APPEND)`) e limpe depois.

E cuidado com o teste em linha de comando: `is_singular('product')` é `false` no
CLI, então um filtro que começa com esse guard parece não funcionar mesmo quando
está correto.

---

# 2. Itens do checklist final que continuam abertos

Conferidos em 2026-09-28 contra o estado atual do ambiente.

## 1.14 Home: seções inferiores migradas para o child (2026-09-28)

Migradas as 4 seções da home que vinham **depois** da lista de lançamentos
(`get_featured`): **Bem-vindos a Central MIDI!**, **Sobre os nossos serviços**,
**Nossa equipe está preparada para lhe atender!** e **Leis de Copyright**.

**O que era:** blocos de shortcode do UX Builder no `post_content` da home
(page 14) — `[section]`, `[row]`, `[col]`, `[title]`, `[button]`, `[scroll_to]`,
`[ux_image]`, `[contact-form-7]`. O Flatsome renderiza esses shortcodes com
classes de tema (`section`, `row/col`, `section-title`, `img has-hover`,
`bullet-checkmark`, `button`) e IDs aleatórios a cada request
(`section_*`, `banner-*`, `text-box-*`).

**O que virou:** HTML estático próprio no próprio `post_content`, com classes
`cm-home-*` (`cm-home-about`, `cm-home-services`, `cm-home-team`,
`cm-home-legal`) e CSS novo no fim de `style.css` (bloco "HOME - SECOES PROPIAS").
Sem nenhuma classe de tema no corpo dessas seções — `bullet-checkmark` agora é 0
na página.

**Armadilha nova (difícil de notar):** `mariadb -N -e "SELECT post_content"`
por padrão **escapa** newlines (`\n` vira `\n` literal) e aspas ao imprimir —
o dump fica maior que o valor real e o MD5 não bate com o banco. Para editar
conteúdo de post é obrigatório usar `--raw --batch -N` (conferir MD5 depois;
o dump "com literal \n" da primeira tentativa tinha até 232 escapes a mais).
Aguardas de integridade via `AND MD5(post_content)='...'` funcionaram; o
`FROM_BASE64()` do MariaDB roda normal, mas o `<` na stdin do `docker exec`
não entregou o SQL (rodou via `docker cp` + leitura dentro do container).

**Verificações:**
- `LENGTH` da coluna: 10 937 → 10 924 bytes; MD5 `225c2b4ed...` → `23c18c52a...`.
- Texto preservado: 22 blocos de texto idênticos entre o render antigo (sec04-07)
  e o novo; única diferença é o par de chaves PIX reunido numa linha
  ("contato@centralmidi.com.br ou pix@centralmidi.net").
- Formulário: mantido `[contact-form-7 id="150924"]` — o child registra esse
  shortcode (`cmidi_cf7_compat_shortcode`) e renderiza o form nativo
  `cm-native-contact-form`; input branco (#fff) e botão submit #00d284.
- `#contato` preservado (âncora `cm-home-anchor`; o rodapé linka `/#contato`).
- Hero (`[ux_slider]` com 9 `[ux_banner]`) e wrapper `[section][get_featured]`
  **não** foram migrados (fora do escopo) — ver PENDENCIAS §2 passo 4.
- Medições (playwright): seções-full 1440px; "Sobre" mantém altura fixa 300px
  (desktop e mobile); card de contato #e3e3e3 raio 5px; QR 29% (~186px); mobile
  empilha na ordem esperada (texto → card; foto → info).

Backup do estado anterior: `backup/home_migracao_secoes/wp_posts_id14_*.sql`.

**Refator de tema (mesmo dia):** as cores do bloco `HOME - SECOES PROPIAS` foram
tokenizadas em `--cm-home-*`, definidas nos dois escopos do sistema de tema
(`:root/[data-theme=dark]` e `[data-theme=light]/body.theme-light`) — nada de hex
solto nas regras. Por decisão de design, lajes `#333b40`, card `#e3e3e3` e o
"Sobre" (overlay branco) são contraste FIXO: valores idênticos nos dois temas
(medição: dark==light em todos os 22 itens). Para variar o claro basta editar o
bloco `[data-theme="light"]`. Achado ao medir: `custom-style.css:11` trava
`html,body { background-color: #080c13 !important }`, então hoje o toggle light
não troca o fundo da página — as seções transparentes continuam sobre fundo
escuro nos dois temas. Melhoria moral embutida: os e-mails PIX saíram do
`#4a4a4a` herdado (quase invisível no escuro) para `--cm-home-pix-emails`
`#e5e9ef` legível.
**Bugfix ligado ao light:** `.cm-track-card` usa `background: var(--cm-bg-card)` → no light o
card fica branco, mas `.cm-btn-buy` (custom-style.css:2939) tinha `color:#f8fafc` + borda
`rgba(255,255,255,.15)` fixas → botão "Comprar" sumia no branco. Corrigido com override só no
light: `[data-theme="light"] .cm-track-card .cm-btn-buy` → `color: var(--cm-text-secondary)`,
`border-color: var(--cm-border-color)` (dark intocado). Player (`#cm-global-player`) continua
escuro fixo e o botão dele (`#00dfa0`) é válido nos dois temas.

## 2.1 Resolvido — `/midis/`: catálogo de MIDIs (decidido 2026-10-21)

O checklist original dizia: *"trocar o tema para `central-midi` e criar a página
`[centralmidi_catalogo]`"*.

**Estado anterior (até 2026-10-21):** `/midis/` **não era vazia**, mas mostrava a
coisa errada. `class-centralmidi-artistas.php` registrava **duas** regras de
rewrite — `^artistas/?$` **e** `^midis/?$` — e as duas jogavam o catálogo A-Z de
artistas. Ou seja: `/midis/` (que o próprio menu do site chama de "Todos os
Midis — Catálogo completo e lançamentos") abria a lista de artistas, e o catálogo
de produtos não existia em URL nenhuma.

**Decisão (usuário, 2026-10-21):** `/midis/` = **todos os MIDIs**;
`/artistas/` = catálogo A-Z de artistas.

**O que foi feito:**

1. **Plugin** (`includes/class-centralmidi-artistas.php`): removidas as regras
   `^midis/?$` e `^midis/([^/]+)/?$`; `is_artistas_page()` e `render_page()`
   pararam de casar o caminho `midis`; `assets/js/artistas.js` (popstate) idem.
   O A-Z continua só em `/artistas/` e `/artistas/<letra>/`.
2. **Flush das regras** (não há `wp-cli` no container): `DELETE FROM wp_options
   WHERE option_name='rewrite_rules'` — o WordPress regenera no request seguinte.
3. **Tema**: `/midis/` é a página da loja WooCommerce ("Midis", id 9) e passou a
   renderizar o catálogo nativo em `catalogo-midis.php` (novo), incluído por
   `woocommerce/archive-product.php` quando `is_shop()`.
   - hero + toolbar + `.cm-tracks-grid` + `card-midi.php` + paginação — o mesmo
     componente das páginas de artista/gênero/mês;
   - ordenação: `?ordem=nome` (A–Z, default), `nome-desc` (Z–A) e `data`
     (mais recentes), aplicada em `pre_get_posts` (prioridade 20, **depois** do
     WooCommerce, que vem na 10 e impõe `menu_order`);
   - 20 por página (`pre_get_posts`, mesma página do item 3).
4. **Shortcode `[centralmidi_catalogo]`** (plugin): continua registrado e
   **sem página publicada** — é o código legado (CSS dark fixo, cards próprios,
   `post__in` com 81 mil IDs). A implementação nova é `catalogo-midis.php`.

**Armadilha:** a página 9 é a `woocommerce_shop_page_id`.while `category_base`
das taxonomias é `/artistas` — as duas coisas se cruzam: o plugin sequestrava
`/midis/` e o WooCommerce usava `/artistas/<letra>/<artista>/` para as
categorias. Depois da mudança cada URL tem um dono só.

## 2.2 Aberto — remover os templates de taxonomia legados

Os quatro continuam no tema:

- `taxonomy-product_cat.php`
- `taxonomy-mes_de_lancamento.php`
- `taxonomy-genero_musical.php`
- `page-ferramentas-admin.php`

## 2.3 Aberto — rotacionar a senha administrativa do WordPress

Item que o checklist final deixou pendente e que segue valendo. Era o item de
maior risco aberto depois da migração.

## 2.5 Concluído desde então (mantido como registro)

- **Desacoplar telas de Minha Conta do Flatsome (PENDENCIAS §2, passo 2)** — feito em 2026-10-22.
  Criados templates próprios em `flatsome-child/woocommerce/myaccount/`:
  - `header.php`: cabeçalho moderno da área do cliente, badge, título, subtítulo contextual e botão de logout em vermelho suave.
  - `navigation.php`: menu vertical estilo card com ícones Remix Icon, indicador de ativo e suporte a tabs.
  - `dashboard.php`: boas-vindas com avatar do usuário, dados cadastrais, banner de acesso rápido ao Painel Admin para administradores e grid de atalhos rápidos (Pedidos, Catálogo, Endereços, Dados).
  - `form-login.php`: tela de autenticação e cadastro em grid moderno de 2 colunas, campos com ícones, labels limpos e botões primários/secundários modernos.
  - `my-account.php`: estrutura de 2 colunas (sidebar fixa + conteúdo) desacoplada do tema pai.
  - Estilização completa em `style.css` com tokens de tema Claro e Escuro, bordas suaves, tabelas e botões consistentes.
- **Remover o plugin ACF do disco** — feito. `wp-content/plugins/advanced-custom-fields` não existe mais.
- **`wp-content/object-cache.php` órfão do LiteSpeed** — feito. O arquivo não existe mais.
- **Corrigir o `update_field()`** — feito. Nenhuma chamada a `get_field`/`update_field`/`the_field`/`has_field`
  restou no tema ou no plugin.
- **Desacoplar o rodapé do tema pai (PENDENCIAS §2, passo 2)** — feito em 2026-09-28.
  `flatsome-child/footer.php` passou a existir (antes o WordPress caía em `flatsome/footer.php`, que abria a
  casca de 12 linhas e disparava `do_action('flatsome_footer')`). O child era o único consumidor desse hook;
  agora zera o uso de hooks do Flatsome por parte do child. O `cmidi_render_modern_footer` foi removido de
  `functions.php` (o `remove_action` defensivo do `flatsome_page_footer` ficou).
  Botão back-to-top reimplementado sem `flatsome_go_to_top()`/`flatsome_html_atts()`/`get_flatsome_icon()`:
  mesmo marcado `#top-link.back-to-top` e mesmas classes (6 regras de CSS do child miram esse seleto: style.css:442,
  :452 e player.css:653, :655, :874, :876), ícone trocado de `fl-icons`/`icon-angle-up` para Remix Icon
  `ri-arrow-up-line` (medida por tinta no canvas: antigo 13x8 a 22px; novo ~13x12 a 18px), e clique virou handler
  nativo em `custom-script.js` (`cmBttBound`, scroll suave respeitando `prefers-reduced-motion`).
  Verificação: HTML do footer idêntico em 8 páginas (5.134 → 5.140 bytes, único diff = aria-label em pt + classe
  do ícone); `/checkout/` sem footer; botão 39x39, right=27, z=9997; clique 3000 → 0. Nenhum plugin usa
  `flatsome_footer`.
  Resíduo intencional: o botão reutiliza classes utilitárias de CSS do Flatsome (`button icon invert plain fixed
  bottom z-1 is-outline circle`), então o visual continua vindo da stylesheet do pai até o passo 5 (remover o tema);
  nesse momento portar o estilo para o style.css do child. A fonte `fl-icons` ainda é carregada (outros ícones de
  UI do Flatsome a usam), mas o rodapé não depende mais dela.
- **Desacoplar o template da página home do tema (PENDENCIAS §2, itens de home)** — feito em 2026-09-28.
  A home (page 14) e `servicos` (page 91) usavam o template `page-blank.php` do tema, que chamava
  `do_action('flatsome_before_page')` e `do_action('flatsome_after_page')`. O child passou a ter `page-blank.php`
  próprio sem esses hooks (mantém `get_header` + `#content`/`the_content` + `get_footer`). Como as duas páginas não
  têm excerpt, senha, paginação nem comentários abertos, nenhum listener dos hooks emitia nada — HTML renderizado
  idêntico (diferenças no diff são só os IDs aleatórios `banner-*`/`section_*`/`text-box-*` que o builder regenera
  a cada request, e espaço em branco).
  **Ainda dependente do tema nessa página:** o corpo da home é conteúdo misto: as 4 seções
  inferiores (Bem-vindos, Sobre os serviços, Nossa equipe, Leis de Copyright) viraram `cm-home-*`
  próprios do child em 2026-09-28 (ver §1.14); o **hero** continua como shortcode `[ux_slider]`
  com classes de tema (`slider-wrapper`+flickity/parallax) cujo visual vem do `flatsome.css`;
  e o cabeçalho (PENDENCIAS §2 passo 1).
- **Logo do rodapé maior (2026-09-28):** `.cm-footer-logo-img` passou de `max-width:180px` para
  `width:240px; max-width:100%`. Armadilha: só `max-width` não cresce — o `<img>` tem atributo
  `width="180"` no HTML; é preciso `width:240px` explícito (medição 240×62, sem overflow em
  1440 e 390).
- **Itens 1–3 de `PENDENCIAS.md` removidos por decisão (2026-09-28):** os 118 termos `product_cat`
  órfãos, o "Sem categoria" (10 produtos) e o typo `ANDRE LEONNO` (id=1729) serão arrumados
  **manualmente** no cadastro do catálogo — saíram da lista de pendências como itens abertos.
  Conferência ao vivo antes da remoção: "Sem categoria" ainda aparecia em `/artistas/s/` e
  `ANDRE LEONNO` ainda existia na tabela.
- **Bucket de dígito do A-Z (antigo item 4) — verificado e removido de `PENDENCIAS.md`:**
  `/artistas/outros/` listava os 33 esperados, incluindo os 4 artistas que o item mandava
  conferir (`10 CC`, `100 %`, `14 BIS`, `10000 MANIACS`).
- **Reindex do WooCommerce (antigo §2.4) removido:** a tabela `wp_wc_product_lookup` não existe
  no banco; as contagens vêm de taxonomia de um site em operação — o item não se aplica mais.
- **Ambiente `new_centralmidi` descontinuado e repo GitHub limpo (2026-09-29):** o diretório
  `new_centralmidi/` era um ambiente WordPress separado (docker stack 8080/8081, banco
  `centralmidi_db`) com um tema rascunho standalone `central-midi/` e o plugin num commit antigo.
  A stack estava parada (~6 semanas) e o código de lá era a linha **pré-migração** (plugin 1.2.3
  sem `class-centralmidi-artistas.php`/`artistas.js`, A-Z ainda no tema). O desenvolvimento real
  acontece em `atual/` (espelho de produção, stack 8090, plugin **1.2.4**). Ação tomada:
  - Commit de limpeza no GitHub `lucascampos42/centralmidi` (`fdabeb6`, push em 2026-09-29):
    a árvore do `main` passou a conter **somente** `wp-content/plugins/centralmidi/` 1.2.4 +
    `CENTRALMIDI-PLUGIN.md` + `.gitignore`. Removidos da árvore: `docker/`, `docker-compose.yml`,
    `AGENTS.md` (dev creds), tema `central-midi/` e o plugin antigo. O bump 1.2.3→1.2.4 (que nunca
    tinha sido commitado) entrou junto.
  - **Armadilha mantida por escolha:** o histórico do GitHub preserva os commits antigos — as
    senhas de dev (docker) continuam nos commits passados do default branch, só somem da árvore
    atual. Se um dia quiser apagá-las de vez, é preciso reescrever o histórico (force-push) — ver
    passo 5 abaixo.
  - O diretório local **foi mantido** em `new_centralmidi/` (clone com o `.git`, já sincronizado
    com o remote). O GitHub reporta 198 vulnerabilidades de dependências no
    default branch — são de commits passados (tree atual só tem 2 vendored do Tabulator); revisar
    se quiser zerar o alerta.

---

# 3. Polish do tema child (2026-10-21)

Lote de ajustes visuais e de espaçamento no `flatsome-child`, todos verificados
por pixel (Playwright + PIL) nos dois temas, em 390/600/768/900/1024/1280/1440 px.

## 3.1 Tema claro mais "cinza" (e não branco)

Tokens novos no `style.css` (commit `5c314c9` + ajustes):

| Token | Claro | Escuro |
|---|---|---|
| `--cm-bg-body` | `#eef1f5` | `#080c13` |
| `--cm-bg-surface` | `#f7f9fb` | `#0b1120` |
| `--cm-bg-card` | `#ffffff` | `#111827` |

O tema pai deixa `#main, #wrapper { background-color: #fff }` no `flatsome.css`:
neutralizado no child com `html #main, html #wrapper { background-color:
var(--cm-bg-body) !important; }`.

**O header fica escuro nos dois temas** (`.cm-top-bar` `#080c13` e `.cm-main-header`
`#0b1120`, com `!important` no bloco `[data-theme="light"]`). Isso é de propósito:
é a faixa de marca do site. Consequência prática: **no tema claro a transição
header → conteúdo é sempre escuro → claro**, então qualquer tarja intermediária
(mesma cor do conteúdo, mas com o header escuro em cima) lê como "erro".

## 3.2 A "faixa de cor errada" entre o header e o conteúdo

**Causa raiz (medida com `git stash` comparando HEAD × working tree):** a regra

```css
body:not(.home):not(.woocommerce-cart):not(.woocommerce-checkout) #main { padding-top: 28px !important; }
```

criava uma faixa de 28 px (18 px no mobile) na cor do `--cm-bg-body` entre o
header e o conteúdo de **todas** as páginas internas. No `/servicos/` era pior: a
faixa cinza aparecia entre o header e a foto escura do hero.

**Correção:** o `#main` ficou sem `padding-top` global e o respiro foi para
**dentro** do bloco de conteúdo, que assim herda a própria cor (a lista de
artistas continua `#f7f9fb`, o conteúdo `#eef1f5`) — o topo encosta no header
sem tarja. Regra que faz isso (em `style.css`):

```css
body:not(.home):not(.woocommerce-cart):not(.woocommerce-checkout):not(.woocommerce-account) #main > .cmidi-artistas-page-wrapper,
body:not(.home):not(.woocommerce-cart):not(.woocommerce-checkout):not(.woocommerce-account) #main > #content { padding-top: 28px !important; }
@media (max-width: 600px) { ... padding-top: 18px !important; }

/* hero full-bleed (/servicos/): encosta no header */
body:not(.home) #main > #content:has(> .section:first-child .page-title) { padding-top: 0 !important; }
```

**Armadilha:** o `:has()` só funciona em navegador moderno — o fallback é o
padding de 28 px, que é o que o CSS faz de qualquer forma.

**Armadilha de medição:** a regra antiga era `!important` no `#main`; ao
"corrigir" aumenta-se o espaçamento e o usuário vê a tarja como se fosse um
erro novo. Antes de mexer, compare HEAD × working tree com `git stash` e meça
por pixel — foi assim que a origem ficou provada.

## 3.3 Hero de perfil do artista (`taxonomy-product_cat.php`)

O hero da página de artista (ex.: `/artistas/m/mariana-fagundes/`) foi refeito
no layout do hero de busca: foto (ou iniciais, ou ícone) de 112 px à esquerda,
`h1` = nome do artista, badge "Artista / Banda", contagem de MIDIs e descrição
do termo, alinhados à esquerda, empilhando no mobile. O avatar usa a foto do
plugin (`CentralMidi_DB::get_artista_by_nome()` → `foto_id`) e só cai para o
`thumbnail_id` do termo quando não há foto no plugin — antes essa ordem estava
invertida e a foto do plugin era ignorada.

O padding dos heroes (`.cm-search-hero`, `.cm-archive-hero`) caiu de 155 px para
44 px (32 px ≤ 959 px, 24 px ≤ 549 px) e as cores foram tokenizadas em
`assets/css/custom-style.css`.

## 3.4 Catálogo de MIDIs em `/midis/`

Ver §2.1 (decisão, implementação e armadilhas).

## 3.5 Painel, avisos de letra/melodia e player contínuo (2026-12-23)

- **Ferramentas Admin** refeito como tela de aplicativo (sem cabeçalho/rodapé da
  loja, só nessa página), com edição na linha, troca de demos com backup e fotos
  de artistas. `CentralMidi_DB::swap_demo()` põe a demo nova no caminho da antiga
  e move a antiga para `backup-demos/`, ao lado da raiz do site; o banco não muda.
- **`[DRM]` virou `[PREMIUM]`** em títulos e demos. Os slugs antigos ficaram.
- **MIDI sem classificação** agora mostra "Sem letra/melodia" no cartão e na
  página do produto. 16 produtos com `#L/#M/#RLM` no título estavam vazios na
  tabela e foram preenchidos.
- **Player:** a faixa e a fila passam de uma página para outra por
  `sessionStorage` (`cm-player-state`). Na página do produto vale a demo dela.
- **`/midis/`** tem rolagem contínua lendo o HTML da página seguinte; se falhar,
  volta a paginação comum.

**Armadilha:** `.parallax-active` com `z-index: 2` punha a imagem do slide por
cima do texto no UX Builder, e o clique não chegava ao texto. O fundo do banner
precisa ficar fora da regra (`:not(.banner-bg)`).

**Armadilha:** `1fr` em grid não encolhe abaixo do conteúdo. Na página do produto
isso cortava a tela no celular; use `minmax(0, 1fr)`.

## 3.6 Largura única das telas (2026-12-23)

A home é a régua: conteúdo de até 1820 px, margem de 5% da
tela, entre 40 e 96 px (24 px fixos até 849 px).
Menu, rodapé, player, produto, catálogos, páginas e Minha Conta usam
`--cm-largura` e `--cm-margem`, no fim de `assets/css/custom-style.css`.
Não crie `max-width` próprio em container de página. Exceções: tela de login,
texto corrido (95ch) e player flutuante no celular.

## 3.7 Cartão de música refeito (2026-12-23)

`template-parts/card-midi.php` usa classes próprias (`cm-musica-*`), com o CSS e
as cores (`--cm-acao`, `--cm-tipo-*`) num bloco só, no fim de `custom-style.css`.
A raiz mantém `cm-track-card` e o botão `cm-play-trigger` porque o JS do player
depende deles. As regras antigas de `.cm-card-*`, `.cm-btn-demo` e afins ficaram
sem uso no cartão e podem sair numa limpeza; `cm-track-card` ainda é usada
também pelo player da página do produto.

**Armadilha:** a seção de lançamentos é `.section.dark` do Flatsome, que pinta
títulos de branco: no tema claro o nome da música some se a regra for fraca.

## 3.8 `style.css` carregado duas vezes, com cópia velha no Cloudflare (2026-12-23)

O Flatsome já carrega o `style.css` do child (handle `flatsome-style`), com a
versão fixa do cabeçalho do tema. O child carregava o mesmo arquivo de novo, com
`filemtime`. O link do Flatsome vem por último e ficava em cache: a correção do
celular na página do produto estava no servidor, mas uma cópia de 23/10 a anulava.
Agora só há o link do Flatsome, e o child troca a versão dele por `filemtime`
(hook `wp_enqueue_scripts`, prioridade 101).

**Armadilha:** depois de publicar CSS, confira em produção a página que tinha o
defeito, não uma parecida, e veja se a URL do arquivo mudou de versão.

## 3.9 Pasta `demos/` organizada e edição do MIDI corrigida (2026-12-23, em produção)

- `demos/A/`…`Z/` e `0-9/`: acervo antigo (09/2025), pela primeira letra do arquivo.
- `demos/MMAAAA/`: lançados por mês. `demos/sem_cadastro/`: ainda não lançados; é a
  única pasta que alimenta a lista "Sem produto" do painel (os novos sobem nela).
- `CentralMidi_DB::arquivar_demo()` leva a demo lançada (raiz ou `sem_cadastro/`,
  com subpastas) para a pasta do mês e devolve o caminho a gravar.
- `demos/.htaccess` (só no servidor) leva o endereço antigo da raiz à pasta da letra.
- Repetidos (mesmo título e áudio, endereço com número sobrando) saíram: 2.117
  apagados e 19 com venda em rascunho. `v-2` é segunda versão e não é repetido.
- "Editar MIDI" na página do produto, só para `manage_options`. No metabox, o campo
  da demo era `type="url"` (recusava `/demos/...`), o formulário não tinha
  `enctype` para enviar MP3 e a falta de Letra/Melodia era gravada como `M`.
- A lista de lançamentos da home ignora produto que não está publicado.
- Lixeira na lista "Sem produto": `CentralMidi_DB::excluir_demo_sem_cadastro()` apaga
  o mp3 de vez, sem cópia; só dentro de `sem_cadastro/` e se nenhum produto o usa.
- 1.272 produtos tinham o endereço de outra música e foram corrigidos; o antigo
  redireciona (`_wp_old_slug`), mas 70 deles já eram de mais de um produto.

**Armadilha:** o servidor diferencia maiúsculas e o MariaDB não. Para saber se uma
demo está em uso, comparar com `BINARY demo_audio`.
- Lista "Sem produto": o Mês já vem com o mês atual. Antes vinha vazio e, criado assim,
  o produto ficava com o mês só na tabela própria, sem o termo `mes_de_lancamento`;
  agora o servidor marca o termo também (2026-12-24).
- Revisão do painel (2026-12-24):
  - `add_artista($nome)` sem foto apagava a foto de quem já existia (cadastro de artista,
    `upsert` e telas do plugin). Agora só mexe na foto se ela for informada; `0` remove.
  - "Upload MP3" da auditoria aceitava caminho com `..` e MIDI: só MP3 de verdade, dentro
    de `/demos/`, sem substituir arquivo existente.
  - `GET_LOCK` sem sucesso agora interrompe; falha ao gravar o MIDI desfaz o produto.
  - `demo_livre()` recusa quando a lista de uso vem vazia **de propósito**: é sinal de
    consulta com erro, e liberar permitiria apagar demo em uso.
  - `demos_em_uso()` leva ~0,12 s em produção; sem cache de propósito (cache velho = risco
    de apagar demo em uso). `LM`/`RL` viram `RLM` de propósito.
  - `backup-demos/` fica ao lado de `public_html`: não mover para `wp-content` (é público).
  - Contato e newsletter: até 10 envios por hora por IP (`cmidi_muitas_tentativas`).

## 3.10 JS do tema reescrito (2026-12-24)

- `custom-script.js`, `cart-manager.js` e `howler.min.js` saíram. Em `assets/js/`, um
  arquivo por assunto: `player`, `carrinho`, `busca`, `lista`, `interface`, `contato`
  (só onde há formulário) e `painel` (só em `/ferramentas-admin/`). Só `carrinho.js` usa
  jQuery, porque os eventos do WooCommerce (`added_to_cart`) não chegam ao
  `addEventListener`.
- Corrigido: botão "No carrinho" sem clique, contador do topo parado após a compra
  (agora vem por `woocommerce_add_to_cart_fragments`), erro de JS no ESC, gaveta do
  player que reabria só no segundo clique e nomes inseridos como HTML na busca e na fila.
- A rolagem infinita lê a próxima página comum; o AJAX com nonce foi removido.
- O cache da home nunca funcionou (gravava `_v21` e lia `_v24`) e foi retirado: a
  montagem leva cerca de 80 ms e lançamento novo aparece na hora.
- O PHP do painel saiu do `functions.php` para `inc/cmidi-painel.php`.
- Música contínua: com a demo tocando, `navegacao.js` troca só o `<main>` e dispara
  `cmidi:pagina`. Carrinho, checkout, conta e painel sempre recarregam.
- `onda.js` desenha o volume na linha do tempo (player e painel); no celular só baixa a
  demo para isso na tela cheia.
- **Armadilha ao publicar:** o PHP antigo fica alguns segundos no opcache. Subir o PHP
  antes, esperar e só então subir o JS que depende do HTML novo.
- Player refeito: barra no computador; até 960px, barra pequena que abre em
  tela cheia (`.is-cheio`). O volume some no celular porque o iPhone não deixa o
  site controlar. Botão de compra só com ícone usa `data-com-icone`.

- Cores da logo no lugar do verde: `--cm-accent-primary` é detalhe (ouro) e `--cm-acao` é
  botão (ouro no escuro, grafite no claro). Topo e rodapé são sempre escuros. Só o WhatsApp
  e os avisos de sucesso seguem verdes.

**Armadilha:** JS que depende do conteúdo do `<main>` precisa se religar em
`cmidi:pagina` (ou ouvir no `document`); só o `DOMContentLoaded` não basta.

- **Carrinho, finalização e pedido recebido (2026-12-24):** o visual fica só em
  `assets/css/carrinho.css`, carregado apenas nessas telas. Saíram ~1.400 linhas de
  regras antigas de `style.css` e `custom-style.css` que brigavam entre si: não voltar
  a estilizar essas telas nesses dois arquivos. O CPF é exigido pelo plugin de campos
  do Brasil mesmo com `required=false`; por isso o tema tira o "(opcional)" do rótulo.
- **InfinitePay:** `includes/class-centralmidi-infinitepay.php` no plugin. O aviso não é
  assinado: o pedido só é pago depois de o `/payment_check` confirmar. A chave da API
  fica só no painel do WooCommerce, nunca no repo.
- **InfinitePay, itens e avisos (2026-12-25):** vai uma linha por música; se a soma não der o total, uma
  linha só com os nomes. O pedido nasce "pendente", estado em que o WooCommerce não manda e-mail nem
  aviso no aplicativo: o gateway dispara o "Pedido recebido" (com botão de pagar), o "aguardando
  pagamento" da loja e o aviso, uma vez.
  Na confirmação apaga `_wc_push_notification_sent` e a marca do "novo pedido", senão os avisos do pagamento não saem. O aviso usa
  classes internas do WooCommerce (`Internal\PushNotifications`): conferir ao atualizar.
  Pedido não pago é cancelado após 4320 min (`woocommerce_hold_stock_minutes`, no banco), como o link.
- **Ordem do pagamento (2026-12-24):** a ordem geral (InfinitePay primeiro) e os nomes das
  opções ficam no banco, no painel do WooCommerce. Para país fora do Brasil, `functions.php`
  põe o PayPal na frente e `carrinho.js` marca a primeira opção ao trocar de país. O
  WooCommerce lembra a última escolha na sessão: mudar a ordem não muda quem já visitou.
  Google Pay pelo PayPal não existe para conta do Brasil (lista no próprio plugin).
- **Fundo da home:** a pauta usa `position: sticky`, não `fixed`: dentro da seção do Flatsome
  o `fixed` não acompanha a rolagem.
- **Versões Central MIDI (2026-12-24):** `cmidi_da_casa()` reconhece pelo `[CM]` no título ou
  pelo gênero VERSAO CENTRAL MIDI e liga o destaque dourado (cartões e sugestões da busca).
  A busca põe na frente só quem tem `[CM]` no título (`cmidi_casa_primeiro`).
- **Finalização sem endereço (2026-12-24):** produto é digital e nada no site usa o endereço;
  o PayPal aceita só o país. O país fica porque muda a ordem do pagamento. Transferência
  bancária foi desligada no painel. As colunas dos campos são definidas em `carrinho.css`
  por id, não pelas classes `form-row-*`.
- **QR code do Pix:** as mídias 970608 (home) e 970610 (Serviços) apontam para o mesmo
  arquivo em `uploads/2026/12/`; trocar a imagem ali não exige editar as páginas.
- **Parte de baixo da home (2026-12-24):** as seções `.cm-inst` ficam no conteúdo da página 14
  (UX Builder, blocos `ux_html`); o CSS está no fim de `custom-style.css`.
- **Newsletter (2026-12-24):** `inc/cmidi-newsletter.php`. Só guarda o e-mail (painel → Mensagens →
  Newsletter, com download em CSV); não envia nada. Aparece em duas faixas da home, por
  `[cmidi_newsletter]`, e na janela do topo no computador. Sem nonce de propósito (página em cache).
- **SEO (2026-12-24):** canonical, robots e sitemap são do SEOPress; o tema não imprime mais os
  seus (o antigo apontava artista e catálogo para uma música). `inc/cmidi-seo.php` só completa
  descrições: o texto das músicas é um código antigo ("77018") e não serve de descrição.
  Carrinho, finalização, conta, favoritos e ferramentas têm noindex no campo do SEOPress.
  O `robots.txt` é um arquivo na raiz do servidor, fora do git, e o Cloudflare o guarda por 4 h.
- **Lançamentos no painel (2026-12-24):** aba que recebe os MP3 arrastados, grava em
  `demos/MMAAAA/` (cria a pasta) e lista os que nenhum produto usa, para ajustar um a um.
  Só MP3: a pasta é pública e um MIDI ali ficaria de graça. Excluir manda para `backup-demos/`.
  Criar produto passa por `demo_livre()` e por uma trava (`GET_LOCK`): clique duplo criava dois.
  Cada ajuste fica numa opção `cmidi_lanc_<md5 do caminho>` (uma por arquivo, só os campos mudados),
  para dois computadores prepararem o mês juntos; a tela se atualiza a cada 15 s. Só o que está
  "Pronta" vai à loja, no botão de publicar o mês. O que já está na loja aparece na mesma aba.
- **Check "Publicada" (2026-12-24):** muda `post_status` e a coluna `publicado` juntos. A lista do
  painel passou a incluir rascunhos (havia 19 invisíveis); o CSV segue só com as publicadas, salvo no filtro.
- **Tipo sempre MIDI (2026-12-24):** saiu do painel; `cmidi_tipo_midi()` grava em todo produto salvo
  (o painel criava produtos sem tipo). O CSV mantém a coluna.
- **Pedidos no painel (2026-12-24):** só leitura, 20 por página. "Pago" = status concluído/processando
  ou data de pagamento; no Pix da chave, quem marca é a pessoa, não o banco.
  Cancelado sem nunca ter tido pagamento aparece como "Não pago" (2026-12-25).
- **Painel instalável (2026-12-24):** `assets/painel-app.json`, ligado só na página do painel. Sem
  service worker de propósito. `scope` é `/` para o login do WordPress abrir dentro do aplicativo.
- **Endereço do painel (2026-12-24):** guia, mês, filtros e página ficam na URL (`rota` em `painel.js`).
  O `popstate` de `navegacao.js` ignora o painel; sem isso cada "voltar" recarregava a página.
- **Telas de entrada (2026-12-24):** `login.css` (wp-login) e `entrar.css` (Minha Conta sem login).
  O rodapé encosta no fim da janela pelo flex de `#wrapper:has(> #footer)`, em `style.css`.
- **E-mails da loja (2026-12-24):** molde em `woocommerce/emails/`, estilo em `inc/cmidi-emails.php`.
  Logo, rodapé, assunto, título e mensagem final ficam no banco (WooCommerce → Configurações → E-mails).
  Os MIDIs são enviados à mão, por outro e-mail: nenhum produto tem arquivo para baixar, então não
  prometer download. Ao atualizar o WooCommerce, conferir se os três moldes ficaram desatualizados.
- **Aba E-mails no painel (2026-12-25):** grava nas opções do próprio WooCommerce; só as duas cores são
  nossas (`cmidi_email_cor_topo` e `cmidi_email_cor_destaque`). A frase de abertura fica no código, em
  `inc/cmidi-emails.php`. O quadro da prévia tem `:key` para cada atualização não entrar no "voltar".
- **Código no nome (2026-12-25):** `cmidi_clean_song_title()` tira o código do nome e `cmidi_codigo_html()`
  o devolve ao lado (#RLM, [CM], [PRO]) nos cartões, na música, na busca e no carrinho. Ele vem do título;
  a etiqueta colorida vem da tabela, e em 46 músicas as duas não batem.
- **Preço em lote no painel (2026-12-28):** aba Produtos, só no computador; usa os filtros da lista
  (`cmidi_filtro_da_lista()`). Os preços antigos das 5 últimas trocas ficam em `cmidi_preco_lote_<hora>`
  (banco), para desfazer. Preço mora em três lugares: `_price`, `_regular_price` e a cópia
  `wp_wc_product_meta_lookup`, usada para ordenar e filtrar. Gravar só o postmeta deixa a cópia errada:
  havia 979 músicas assim, acertadas nesta data.
- **Marcar prontas em Lançamentos (2026-12-31):** "Publicar" só conta música marcada como pronta; ajustar não
  marca. O botão "Marcar ajustadas" marca as que alguém já mexeu (`por` preenchido) e que têm artista e música.
  Quem cadastra costuma digitar `#M` no nome: a publicação troca o código existente em vez de somar outro.
- **Ordem e buscas no painel (2026-12-31):** Produtos por nome; Pedidos com `wc_order_search()` (número, nome,
  e-mail ou música); Lançamentos em ordem alfabética, com busca só na tela: os botões de marcar e publicar
  continuam valendo para o mês inteiro.
- **Carrossel da home (2026-12-31):** os slides ficam no conteúdo da página 14 (UX Builder), fora do repo; o
  visual está em `custom-style.css`, bloco "Carrossel da home". O shortcode `[cmidi_destaque]`, no slide 1,
  sorteia a cada visita uma música [CM] publicada e com demo. Com cache de página inteira, a música ficaria fixa.
- **Vue e RemixIcon locais (2027-01-01):** saíram do jsDelivr para `assets/vendor/` do tema; arquivos iguais aos do
  pacote npm. Versão no nome do arquivo: ao atualizar, trocar o nome. Do RemixIcon ficou só o `.woff2`.
- **Migração fora do plugin (2027-01-01):** um novo run apagaria classificação e demo de todo o catálogo, porque
  `rlm` e `url_demo` não existem mais na postmeta. O código está no git (até `8161096`) e em
  `atual/.local-excluidos/migracao-2027-01-01/`. Antes de qualquer reuso, restaurar as duas chaves de
  `backup/2026-09-27/metas-acf-dos-produtos.sql`, filtrando (nunca o arquivo inteiro).
- **Painel em Vue 3 (2027-01-01):** `assets/vendor/vue-3.5.49.prod.js`. O `whitespace: 'preserve'` no fim de
  `painel.js` mantém os espaços entre botões; sem ele o visual muda. Objeto só vira reativo depois de entrar em
  `this`: alterar a variável original não atualiza a tela. No console, a instância é
  `document.querySelector('#app')._vnode.component.proxy` (não existe mais `__vue__`).
- **E-mail da InfinitePay (2027-01-01):** a loja recebe o "Novo pedido" só quando o pagamento é confirmado (pedido
  do cliente: chegavam três). O cliente continua recebendo o "Pedido recebido" com o botão de pagar.
- **Ordem e filtros das listas (2027-01-01):** tudo em `inc/cmidi-listas.php`, pela URL (`ordem`, `genero`, `mes`).
  Vale para catálogo, busca, gênero, mês e artista; na home a barra só leva ao catálogo. Gênero e mês do filtro
  vêm das tabelas do plugin, não das taxonomias.
- **Cópia de preço (2027-01-01):** `cmidi_copiar_preco()` é o único ponto que grava `wp_wc_product_meta_lookup`, e cria
  a linha quando falta. Música lançada pelo painel nascia sem ela (163 acertadas) e caía no fim da ordem por preço.
- **[CM] primeiro na home (2027-01-01):** `get_midis_by_month()` traz até 12 versões [CM] e depois as outras, 24 por
  mês. O limite existe porque um mês com 24 [CM] ou mais mostraria só elas.
- **Nomes padronizados (2027-01-01):** intérprete em maiúsculo e `#RLM/#L/#M` em 77.347 títulos, direto em `wp_posts`;
  links e datas não mudaram. Os nomes antigos estão no servidor, em
  `~/backup-centralmidi/nomes-antes-maiusculas-2027-01-01.json` (ID => nome). 39 títulos não têm a barra.
- **Nome final em Lançamentos (2027-01-01):** `cmidi_lanc_titulo()` monta o nome da loja, na tela e ao publicar.
- **Gênero em lote por artista (2027-01-01):** aba Produtos, só no computador. O gênero mora em dois lugares, a
  taxonomia e `genero_id` na tabela do plugin: `cmidi_gravar_genero()` grava os dois. Um gênero novo precisa existir
  nos dois (MUSICA JAPONESA só estava na taxonomia). As 5 últimas trocas ficam em `cmidi_genero_lote_<hora>`.
- **Home nova (2027-01-01):** `[get_featured]` agora mora em `inc/cmidi-home.php` (estilos, faixa Central MIDI, meses em
  abas, artistas com foto), com `assets/css/home.css` e `assets/js/home.js`, que só carregam na home. A seção do
  construtor é `dark` e força texto branco: as cores do miolo precisam de `!important`. A faixa sorteia entre 300 [CM]
  guardadas por 6 h no transient `cmidi_home_casa`. A segunda newsletter saiu do conteúdo da página 14. Para voltar:
  `~/backup-centralmidi/codigo-antes-2027-01-01-home-nova/` no servidor (código e `home-14-conteudo.txt`).
  Ajustes no mesmo dia: 28 músicas por mês (27 com 3 por linha, 14 no celular), 4 estilos sorteados no celular, filtros na
  linha do título a partir de 1280px e newsletter em faixa escura com a pauta animada (`custom-style.css`). O `.cm-btn` do
  `style.css` usa `!important` em tudo: para mudar tamanho ou recuo dentro de `.nh`, só com `!important` também.

- **Aviso de cookies (2027-01-01):** `inc/cmidi-cookies.php` entrega Analytics, AdSense e estatísticas do Jetpack com
  `data-cm-src` no lugar do `src`; `assets/js/cookies.js` liga tudo no "Aceitar". Script novo de estatística ou anúncio
  precisa entrar na lista `$alvos`. O Analytics só conta quem aceita: não comparar com os meses anteriores.
  Cache de página inteira (hoje não há) quebraria isso, porque o HTML muda conforme o cookie `cm_cookies`.

- **Serviços, Contato e Analytics (2027-01-01):** a página Serviços (91) usa as faixas `.cm-inst` da home; o texto fica no
  banco. A âncora `#contato` fica dentro do quadro de contato (página 14) e o desconto do menu fixo está no CSS
  (`.scroll-to a[name]`), não no JavaScript. O Site Kit ignora só a equipe (`contentCreators`): com a opção padrão,
  que ignora logados, nenhuma compra chegava ao Analytics. `inc/cmidi-analise.php` envia `view_item` e `begin_checkout`.

- **Capas (2027-01-01):** a imagem "EXCLUSIVO" (anexo 1048115) saiu de 6.175 músicas; a lista está no servidor, em
  `backup-centralmidi/capa-exclusivo-2027-01-01.json`. A capa é a foto da música, depois a do artista, depois o ícone.
  `--cm-accent-secondary` era azul e agora aponta para o dourado.

- **Nome em lote (2027-01-01):** aba Produtos do painel, `cm_admin_nomes` em `inc/cmidi-painel.php`. Troca um trecho do
  `post_title` nas músicas do filtro, com prévia, até 5.000 por vez. Os nomes antigos ficam em `cmidi_nome_lote_<hora>`
  (as 5 últimas trocas). Grava direto no banco, sem `save_post`; endereço, artista vinculado e demo não mudam.

- **Link da busca e dos filtros (2027-01-01):** o celular copia e compartilha o `canonical`/`og:url`, não a barra. Com
  música tocando, `navegacao.js` trocava só o `<main>` e esses endereços ficavam os da página anterior; agora vão juntos.
  Busca e listas filtradas têm endereço oficial próprio (`cmidi_seo_link_lista()`), e as filtradas saem do Google
  (`noindex`). A busca de artistas usa `?busca=`. Quem trocar o endereço por JS precisa atualizar os dois também.

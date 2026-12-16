# DOT-ON · Design system v3 (dez/2026)

Ponto eletrônico brasileiro (Portaria MTP 671/2021) para trabalho **presencial e home office**: o funcionário bate ponto pelo portal web (`/app/me`) ou pelo agente Windows; o gestor acompanha, ajusta, aprova e exporta (espelho, AFD/AEJ). Plano único R$ 49,90/mês, 30 dias grátis sem cartão.

## Direção

Visual de SaaS de RH atual, no padrão do mercado: **cartões brancos sobre cinza muito claro, bordas finas de 1px, quase sem sombra, cor só onde tem significado**. Nada de conceito visual, metáfora ou "mundo" próprio. Quem abre o DOT-ON deve reconhecer uma ferramenta de trabalho séria.

Regras que valem para qualquer tela nova:

1. **Sem itens ilustrativos.** Não criar mock de tela, pessoa fictícia, comprovante de exemplo, selo, carimbo, ilustração ou imagem decorativa sem o dono do produto pedir. Se uma página precisar de imagem, usar captura real do sistema, e só com aprovação.
2. **Só dados reais.** Gráfico, indicador e lista mostram o que existe no banco. Sem número inventado.
3. **Sem enfeite.** Nada de gradiente, brilho, elemento girado, fundo pautado, borda tracejada como divisória, emoji ou texto em caixa alta espaçada como decoração. (Borda tracejada só em área de envio de arquivo.)
4. **Cor com função.** Azul = ação principal e item ativo. Verde, âmbar, vermelho e violeta = situação (ok, atenção, erro, pendente). O resto é neutro.

## Tipografia

- **Geist** (variável, local em `app/assets/fonts/geist.woff2`) para tudo: interface, títulos e números.
- **Geist Mono** (`geist-mono.woff2`) só para código e hash (`--font-code`).
- Números e horários usam a própria Geist com `font-variant-numeric: tabular-nums`. `--font-mono` é apelido de `--font-sans`, mantido por compatibilidade.
- Pesos: 400 texto, 500 rótulos e botões, 600 títulos e números de destaque. Não usar 700+.
- Escala do app: 12 / 12.5 / 13 / 14 (base) / 15 / 22 (h1) / 28 (indicador). Site: 16 base, h2 até 40, h1 até 62.

## Cores (tokens em `app/assets/css/style.css`)

| Token | Claro | Uso |
|---|---|---|
| `--bg` | `#f6f7f9` | fundo da página |
| `--card` | `#ffffff` | cartões, painéis, campos |
| `--subtle` / `--hover` | `#f4f5f7` / `#eef0f3` | fundo de apoio, hover |
| `--border` / `--border-strong` | `#e6e8ec` / `#d5d9e0` | divisórias / contorno de campo e botão secundário |
| `--heading` / `--text` | `#0c111d` / `#1d2433` | títulos / texto |
| `--muted` / `--faint` | `#5b6472` / `#6c7483` | texto secundário (ambos ≥ 4.5:1 sobre branco) |
| `--primary` (+`-dark`, `-soft`) | `#2457f5` | ação principal, link, item ativo |
| `--success` / `--warn` / `--danger` / `--violet` (+`-soft`) | verde / âmbar / vermelho / violeta | situação; a versão `-soft` é o fundo da pílula |
| `--brand-green` | `#19b36b` | só o ponto da marca |

O modo escuro (`:root[data-theme="dark"]`) redefine os mesmos tokens em neutros frios. Nunca escrever cor fixa em página: usar token.

## Formas

- Raio: 6 (controles pequenos), 8 (botões e campos), 12 (cartões), 16 (caixa de login, modal), pílula para tags.
- Sombra: `--shadow` (1px, quase invisível) em cartões; `--shadow-lg` só em modal e menu sobreposto.
- Borda de 1px em tudo. Divisórias de lista e tabela são linhas sólidas `--border`.

## Componentes (classes existentes, não renomear)

- **Layout do painel**: `.admin-body` > `.sidebar` (clara, grupos com rótulo pequeno, item ativo = pílula branca com borda) + `.content` com `.page-head`.
- **Indicadores**: `.cards` > `.card` (rótulo com ícone em cima, número grande embaixo).
- **Painel**: `.panel` com `h2` de 15px e `.panel-head`.
- **Tabela**: `.tbl` dentro de `.tbl-wrap`; cabeçalho cinza pequeno, linhas com divisória.
- **Tags**: `.tag` + `.tag-entrada`, `.tag-saida`, `.tag-pendente`, `.tag-aprovada`... Pílula de fundo suave, sem contorno.
- **Botões**: `.btn` + `.btn-primary` (azul), `.btn-secondary` (branco com borda), `.btn-ghost`, `.btn-danger`; tamanhos `.btn-sm`, `.btn-lg`.
- **Avisos**: `.alert-*` (dentro do conteúdo) e `.notice.*` (faixa no topo).
- **Formulários**: `.field`, `.form-grid`, `.form-inline`, `.cfg-row`.
- **Outros**: `.steps`, `.empty-state`, `dialog.whatsnew`, `.login-page` / `.login-box`.

## Site (`index.html` + `assets/css/landing.css`)

Página única de texto, listas e capturas reais do sistema: cabeçalho fixo, hero centrado com a captura do painel e uma faixa de 4 fatos, como funciona (passos), escritório e home office (dois cartões), recursos (tabela por grupo), conformidade, preço (plano único), perguntas e chamada final. As perguntas visíveis são geradas do mesmo texto do JSON-LD `FAQPage`; ao mudar uma, mudar a outra.

Capturas (`assets/img/telas/*.webp`, autorizadas pelo dono em 16/12/2026): painel no hero, portal e comprovante em "Escritório e home office", espelho em "Recursos". São telas reais do sistema rodando com a empresa de demonstração do ambiente local; nada é desenhado nem retocado. Toda captura leva legenda dizendo que é ambiente de demonstração. Desktop em 1280 e 2560 de largura; no celular (até 760px) o `<picture>` troca pela mesma tela capturada em 390px (`*-m-*.webp`). Borda de 1px e `--shadow`, sem moldura de aparelho. Ao mudar a interface, refazer as capturas.

## Avisos aos usuários

`app/includes/novidades.php` (`NOVIDADES_VERSAO`) mostra o aviso uma vez por usuário; `app/admin/novidades.php` lista as mudanças; `app/cron/comunicado_novidades.php` envia o e-mail (simulação por padrão, `--enviar` para valer).

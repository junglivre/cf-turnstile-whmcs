# Cloudflare Turnstile for WHMCS

[![CI](https://github.com/junglivre/cf-turnstile-whmcs/actions/workflows/ci.yml/badge.svg)](https://github.com/junglivre/cf-turnstile-whmcs/actions/workflows/ci.yml)
[![Última versão](https://img.shields.io/github/v/release/junglivre/cf-turnstile-whmcs?label=release)](https://github.com/junglivre/cf-turnstile-whmcs/releases/latest)
![WHMCS 8.x e 9.x](https://img.shields.io/badge/WHMCS-8.x%20%7C%209.x-1f6feb)
![PHP 7.4+](https://img.shields.io/badge/PHP-7.4%2B-777bb4)
[![Licença MIT](https://img.shields.io/badge/licen%C3%A7a-MIT-2ea44f)](LICENSE)

[English](README.md) · **Português**

Cloudflare Turnstile na área do cliente do WHMCS. Barra cadastro feito por robô, tentativa de adivinhar senha e spam nos formulários, e a maioria dos clientes de verdade nem vê desafio.

<p align="center">
  <img src="docs/login-pt-br.png" width="380" alt="Formulário de login da área do cliente do WHMCS, tema Lagom 2, com o widget do Cloudflare Turnstile acima do botão Entrar">
</p>

## Recursos

- **Seis formulários, cada um com sua chave:** login, cadastro, recuperação de senha, contato, novo ticket e finalização do pedido.
- **Conferido no servidor antes de o WHMCS agir.** Um robô que posta direto em `/login` ou `/register.php` não ganha conta, e-mail nem pedido. Esconder o widget não muda nada.
- **Funciona com qualquer tema da área do cliente.** Os formulários são achados pelos campos, não por CSS de um tema. Feito em cima do Lagom 2 no WHMCS 9.1.1. Num layout diferente, coloque `<div data-cf-turnstile></div>` onde o widget deve ficar.
- **Não atrapalha a equipe nem integrações.** A área administrativa, a API (`AddClient`, `OpenTicket`…) e o cron nunca são conferidos.
- **Mensagens claras no idioma do visitante** (português do Brasil e inglês). No cadastro, no ticket e no pedido, o WHMCS mantém o que foi digitado.
- **Uma página do módulo** com a situação da configuração, um botão que testa a secret key na Cloudflare e os últimos envios bloqueados.
- **Sem dependências:** uma classe PHP e um arquivo pequeno de JavaScript puro. A secret key nunca chega ao navegador.

## Requisitos

- WHMCS 8.x ou 9.x, com PHP 7.4 ou mais novo.
- HTTPS de saída do servidor do WHMCS para `challenges.cloudflare.com`.
- Uma conta gratuita na Cloudflare. O site não precisa passar pelo proxy da Cloudflare.

## Instalação

1. **Crie o widget.** No painel da Cloudflare, abra **Turnstile › Add widget**, informe o domínio do seu WHMCS (por exemplo `cliente.exemplo.com.br`), escolha **Managed** e copie a **Site Key** e a **Secret Key**.
2. **Envie o módulo.** Baixe o `cf-turnstile-whmcs-<versão>.zip` em [Releases](https://github.com/junglivre/cf-turnstile-whmcs/releases/latest) e extraia na raiz do WHMCS. Tem que ficar `modules/addons/cf_turnstile/`.
3. **Ative.** No WHMCS, vá em **Configuração › Configurações do Sistema › Módulos Addon**, ative o **CF Turnstile** e clique em **Configurar**. Cole as duas chaves, marque os formulários que quer proteger e dê acesso ao módulo para o seu grupo de administradores.
4. **Teste a chave.** Abra **Addons › CF Turnstile** e clique em **Testar secret key**.
5. **Desligue o captcha nativo** em **Configuração › Configurações do Sistema › Configurações Gerais › Segurança**, para o visitante não receber dois desafios.

Depois saia da conta e teste cada formulário que você ligou.

> [!NOTE]
> Mantenha o nome da pasta `cf_turnstile`, com sublinhado. O WHMCS usa esse nome como prefixo das funções PHP do módulo.

## Configurações

| Configuração | O que faz |
| --- | --- |
| **Site Key** / **Secret Key** | Do seu widget Turnstile. Enquanto as duas não estiverem salvas, o módulo não faz nada. |
| **Protect …** | Uma chave por formulário. |
| **Theme** | `auto` segue a preferência clara ou escura do visitante. `light` e `dark` forçam uma. |
| **Size** | `flexible` ocupa a largura do formulário. `normal` tem 300 px e `compact` 150 px. |
| **Language** | `auto` segue o idioma do cliente no WHMCS. `en` e `pt-br` forçam um. |
| **If Cloudflare is unreachable** | Desmarcada, o padrão: os envios são bloqueados enquanto a Cloudflare não responde ou recusa a secret key. Marcada: eles passam, e o Log de atividades registra. |
| **Log blocked submissions** | Registra cada bloqueio no Log de atividades, por exemplo `Cloudflare Turnstile: blocked login (missing token)`. |

As opções aparecem em inglês na tela de configuração do WHMCS. A página do módulo e as mensagens para o cliente estão em português.

## Como cada formulário é conferido

| Formulário | Requisição | Quando é conferido | Se falhar |
| --- | --- | --- | --- |
| Login | POST em `/login`, `index.php?rp=/login` ou `dologin.php` | Enquanto o WHMCS carrega os hooks, antes de conferir a senha | Volta à página de login, com a mensagem |
| Recuperação de senha | POST em `/password/reset` ou `pwreset.php` (o passo do e-mail) | Igual | Volta à página de recuperação |
| Contato | POST em `contact.php` | Igual, antes de enviar a mensagem | Volta à página de contato |
| Cadastro | `register.php` | Hook `ClientDetailsValidation` | O WHMCS mostra o erro e mantém o formulário preenchido |
| Novo ticket | `submitticket.php` | Hook `TicketOpenValidation` | Igual |
| Finalização do pedido | `cart.php` | Hook `ShoppingCartValidateCheckout`, antes de existir pedido e fatura | Igual |

Cada widget manda o nome do formulário como *action* do Turnstile, e o servidor recusa um token resolvido em outro formulário. Um token vale para um envio. Se o WHMCS validar o mesmo envio de novo na mesma sessão, o token é aceito mais duas vezes dentro de cinco minutos.

## Escolhendo onde o widget fica

O widget vai logo acima do botão de envio, fora de qualquer bloco que só tenha botões. Para escolher o lugar, coloque um elemento vazio com `data-cf-turnstile` dentro do formulário, no template do seu tema:

```html
<div data-cf-turnstile></div>
```

Se um formulário aparecer depois que a página carregou (num modal, por exemplo), chame `window.CfTurnstile.scan()` quando ele estiver na tela. Cada formulário recebe no máximo um widget.

## Problemas comuns

- **Um formulário ficou sem widget.** Confira se o formulário está ligado e se as duas chaves estão salvas. Se o tema monta o formulário por JavaScript, chame `CfTurnstile.scan()` depois, ou coloque um `data-cf-turnstile`.
- **"A verificação de segurança falhou" sempre.** O widget Turnstile na Cloudflare precisa ter o domínio do seu WHMCS cadastrado.
- **"A verificação de segurança está indisponível agora."** Ou o servidor não consegue falar com a Cloudflare (geralmente firewall bloqueando HTTPS de saída), ou a secret key está errada. O **Testar secret key** diz qual dos dois. O Log de módulos (**Configuração › Logs do Sistema › Log de Módulos**, depois de ligado) mostra cada chamada, com as chaves mascaradas.
- **Dois captchas no mesmo formulário.** Desligue o captcha nativo do WHMCS.
- **WHMCS como provedor OAuth.** A página "Log in with WHMCS" para aplicativos de terceiros posta em `dologin.php` a partir de uma página onde o módulo não consegue colocar o widget. Se você usa isso, deixe a proteção do login desligada.

## Atualizando

Troque a pasta `modules/addons/cf_turnstile` pela nova. As configurações ficam guardadas no banco.

## Desenvolvimento

```bash
tests/run.sh
```

Isso roda os testes de integração: o módulo roda dentro de um WHMCS simplificado no servidor embutido do PHP e fala com um siteverify falso. Precisa de PHP 7.4 ou mais novo com a extensão curl. Use `PHP=/caminho/do/php` para escolher a versão.

Para ver o widget, suba o WHMCS simplificado e abra <http://127.0.0.1:8080/login>. Ele usa as [chaves de teste](https://developers.cloudflare.com/turnstile/troubleshooting/testing/) da Cloudflare que estão em `tests/harness/demo-settings.json`, então não precisa de conta:

```bash
php -S 127.0.0.1:8080 tests/harness/router.php
```

Esse ambiente cobre a lógica e o HTML do próprio módulo. Ele não é o WHMCS, então teste uma versão nova num WHMCS de homologação antes de pôr em produção.

## Licença

[MIT](LICENSE) © Jung

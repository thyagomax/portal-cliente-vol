# Instruções para Transformar `portal-cliente` em App Android e Publicar na Google Play

## Objetivo

Transformar **somente** o portal do cliente (`https://monitormk.com/portal-cliente/`) em um aplicativo Android publicado na Google Play.

- Cliente: acessa pelo app no celular
- Atendentes: continuam usando o sistema web normal no computador

## Resumo da varredura feita no `portal-cliente`

O projeto já está em um bom ponto para virar app WebView:

- Tem telas com `viewport` (layout mobile)
- Tem login e painel do cliente
- Tem funcionalidades úteis para app (faturas, chat, chamados, dados, liberação de sinal)
- O portal já roda em URL HTTPS (`https://monitormk.com/portal-cliente/`)

Pontos importantes identificados:

- **Não encontrei PWA** (`manifest.json` e `service worker`)
- Há links `target="_blank"` (boletos/anexos), então o app precisará tratar abertura externa
- Há upload de arquivo/imagem no chat do cliente, então o app precisa suportar seletor de arquivos no `WebView`

## Melhor caminho para o seu caso (rápido e compatível com Play Store)

Como você quer um "app web dentro de um app", o caminho mais direto é:

1. Criar um app Android nativo simples (Android Studio)
2. Colocar um `WebView` apontando para `https://monitormk.com/portal-cliente/`
3. Ajustar navegação, upload de arquivos, links externos e tela de erro
4. Gerar `AAB` (Android App Bundle)
5. Publicar na Google Play Console

## O que você precisa (checklist)

## 1) Conta e documentos

- Conta de desenvolvedor Google Play Console (taxa única)
- E-mail de suporte (ex.: `suporte@monitormk.com`)
- Site/URL oficial (pode ser `https://monitormk.com`)
- **Política de privacidade publicada em URL pública**
- Termos de uso (recomendado)

## 2) Itens gráficos da Play Store

- Ícone do app (512x512 PNG)
- Feature Graphic (1024x500 PNG)
- Capturas de tela do app (celular)
- Nome do app (ex.: `MonitorMK Cliente`)
- Descrição curta e descrição completa

## 3) Ambiente de desenvolvimento

- Android Studio instalado
- JDK (normalmente vem com Android Studio)
- Celular Android para testes (ou emulador)

## 4) Requisitos do portal (servidor)

- HTTPS válido e estável
- Login funcionando no mobile
- Sem bloqueios por firewall/WAF para tráfego do app
- Se usar Cloudflare/Turnstile, testar fluxo dentro do WebView

## Ajustes recomendados no portal antes de empacotar

Não é obrigatório refazer o sistema. Mas estes pontos ajudam a evitar reprovação e problemas:

1. Criar uma página de **Política de Privacidade** em URL pública.
2. Garantir que o portal funcione bem em celular em todas as telas principais.
3. Testar:
   - login
   - abrir boleto
   - chat
   - envio de imagem no chat
   - abrir chamado
4. Confirmar que links de boleto/anexo abrem corretamente em navegador externo.
5. Definir uma URL de suporte visível no app/site.

## Observação importante sobre aprovação na Play

Apps muito simples de WebView podem ser rejeitados se parecerem apenas um "atalho de site" sem cuidado de qualidade.

Seu caso tem boas chances porque o portal possui funcionalidades reais (cliente, faturas, suporte, chat, chamados). Mesmo assim, o app precisa estar bem finalizado:

- navegação correta
- botão voltar funcionando
- tratamento de erro/sem internet
- ícone/splash
- política de privacidade

## Passo a passo (Android WebView)

## Etapa 1 - Criar o projeto Android

No Android Studio:

1. `New Project`
2. Escolha `Empty Views Activity` (ou `Empty Activity` em Kotlin)
3. Nome do app: `MonitorMK Cliente`
4. Package name (exemplo): `com.monitormk.portalcliente`
5. Linguagem: `Kotlin` (recomendado)
6. Min SDK: escolha uma versão compatível com sua base de clientes (ex.: Android 7+)

## Etapa 2 - Permissões e configurações básicas

No `AndroidManifest.xml`, você vai precisar no mínimo:

- Permissão de internet: `android.permission.INTERNET`

Recomendado:

- `android.permission.ACCESS_NETWORK_STATE` (para detectar offline)

Se for permitir upload com câmera direto no app (opcional):

- `android.permission.CAMERA` (e tratamento em runtime)

Observação:

- Se o portal é `HTTPS`, não use `cleartextTraffic` para HTTP.

## Etapa 3 - Criar a tela com WebView

Configurar o `WebView` para:

- abrir `https://monitormk.com/portal-cliente/`
- habilitar JavaScript
- habilitar DOM storage
- manter navegação interna no portal
- abrir links externos (boletos/PDFs/anexos) no navegador
- suportar upload de arquivo

Configurações comuns necessárias no `WebView`:

- `javaScriptEnabled = true`
- `domStorageEnabled = true`
- `allowFileAccess = true` (se necessário para upload)
- `setSupportMultipleWindows(false)` e tratar `target="_blank"`

## Etapa 4 - Tratar navegação (botão voltar)

O botão voltar do Android deve:

- voltar página anterior do `WebView`, se existir histórico
- fechar o app apenas quando não houver mais histórico

Isso é essencial para usabilidade e aprovação.

## Etapa 5 - Tratar links externos (`target="_blank"`)

Como o portal tem links de boleto/anexos em nova aba:

- Se a URL for do próprio portal (`monitormk.com/portal-cliente`), manter no `WebView`
- Se for PDF, boleto, banco, WhatsApp ou outro domínio, abrir no navegador externo (`Intent`)

Isso evita telas em branco e falhas com pop-up.

## Etapa 6 - Tratar upload de imagem/arquivo no chat

O portal do cliente usa `input type="file"` no chat.

No app Android, você precisa implementar:

- `WebChromeClient`
- `onShowFileChooser(...)`
- seletor de arquivos (galeria/câmera opcional)

Sem isso, o botão de anexar imagem no chat pode não funcionar.

## Etapa 7 - Tela de erro / sem internet

Implemente tratamento quando:

- sem internet
- servidor indisponível
- erro SSL (não ignore SSL em produção)

Recomendado:

- mostrar tela amigável com botão `Tentar novamente`

## Etapa 8 - Splash screen e identidade visual

Adicionar:

- ícone do app
- nome correto
- splash screen simples com sua marca

Isso melhora a percepção de qualidade e ajuda na aprovação.

## Etapa 9 - Testes antes de gerar o pacote

Teste em celular real:

1. Abrir app
2. Login com CPF/CNPJ e senha
3. Navegar no painel
4. Abrir faturas/boletos
5. Abrir chamado
6. Chat do cliente
7. Enviar imagem no chat
8. Logout
9. Reabrir app
10. Testar sem internet

## Etapa 10 - Gerar assinatura e `AAB`

Para publicar na Play Store, gere:

- **Android App Bundle (`.aab`)** (não APK, salvo testes locais)

Passos:

1. `Build` -> `Generate Signed Bundle / APK`
2. Escolher `Android App Bundle`
3. Criar keystore (guarde com segurança)
4. Definir alias/senha
5. Gerar `release`

Guarde estes dados:

- arquivo `.jks` / `.keystore`
- senha do keystore
- alias
- senha do alias

Sem isso, futuras atualizações ficam comprometidas.

## Publicação na Google Play (Play Console)

## Etapa 11 - Criar o app na Play Console

No Play Console:

1. `Create app`
2. Definir:
   - Nome
   - Idioma padrão
   - Tipo (`App`)
   - Gratuito ou pago
3. Confirmar políticas iniciais

## Etapa 12 - Configurar ficha da loja (Store Listing)

Preencher:

- Nome do app
- Descrição curta
- Descrição completa
- Ícone 512x512
- Feature Graphic 1024x500
- Screenshots (celular)
- Categoria (ex.: `Produtividade`, `Ferramentas` ou similar)
- E-mail de suporte
- URL de política de privacidade

## Etapa 13 - App Content (conteúdo do app)

Você precisará responder formulários da Play (podem mudar com o tempo), normalmente incluindo:

- Público-alvo / faixa etária
- Presença de anúncios (`Ads`)
- Classificação de conteúdo
- Segurança de dados (`Data safety`)
- Permissões usadas

### Sobre `Data safety` (muito importante)

Como o app acessa login de cliente e dados de conta, você precisa declarar corretamente o que o app coleta/compartilha.

Mesmo sendo WebView, a Google avalia o comportamento do app e do serviço.

Sugestão prática:

- Levante quais dados o portal usa (CPF/CNPJ, dados cadastrais, contratos, mensagens, anexos, etc.)
- Declare de forma honesta na Play Console
- Alinhe com a sua Política de Privacidade

## Etapa 14 - Política de privacidade e exclusão de conta

Se o app permitir criação/gestão de conta ou dados pessoais, a Google pode exigir fluxo claro relacionado a conta/dados.

Você deve ter:

- URL de política de privacidade
- Canal de suporte para solicitação de exclusão/atendimento
- (Recomendado) página explicando como o cliente solicita exclusão de conta/dados

## Etapa 15 - Enviar a primeira versão

1. Vá em `Production` (ou teste fechado primeiro)
2. Criar nova release
3. Enviar o arquivo `.aab`
4. Adicionar notas de versão (ex.: `Versão inicial do app do cliente`)
5. Revisar warnings/erros
6. Enviar para revisão

## Etapa 16 - Acompanhar revisão e corrigir se necessário

Se houver rejeição, normalmente a Google informa o motivo.

Motivos comuns em app WebView:

- Falta de política de privacidade
- App muito simples / sem acabamento
- Navegação ruim
- Funcionalidade quebrada (upload/links/login)
- Declaração de dados inconsistente

## Estrutura recomendada do app (escopo mínimo)

Para aumentar a chance de aprovação, o app WebView deve ter pelo menos:

- Splash screen
- WebView principal
- Indicador de carregamento
- Tratamento de offline
- Botão voltar integrado
- Abertura externa de links não internos
- Suporte a upload de arquivo no chat

## Alternativa futura (melhor experiência): TWA/PWA

Se depois você quiser um app mais moderno (ainda carregando seu site), pode migrar para **TWA (Trusted Web Activity)**.

Mas para isso o portal precisa virar PWA, com:

- `manifest.json`
- `service worker`
- ícones PWA
- `assetlinks.json` no domínio

Hoje, pela varredura, esse caminho exigiria mais ajustes. Para publicar rápido, WebView é o melhor.

## Checklist final de publicação

- [ ] Portal do cliente funcionando bem em celular
- [ ] Política de privacidade publicada
- [ ] App Android com WebView pronto
- [ ] Upload de imagem no chat funcionando
- [ ] Links de boleto/anexo abrindo corretamente
- [ ] Botão voltar funcionando
- [ ] Tela de erro/sem internet
- [ ] Ícone, splash e materiais da Play prontos
- [ ] `.aab` assinado gerado
- [ ] Ficha da loja preenchida
- [ ] `Data safety` preenchido corretamente
- [ ] Release enviada para revisão

## Próximo passo recomendado (prático)

Se você quiser, o próximo passo é eu criar aqui no projeto uma pasta separada com um **app Android WebView pronto (Kotlin)** já configurado para:

- abrir `https://monitormk.com/portal-cliente/`
- tratar botão voltar
- tratar links externos
- suportar upload de imagem no chat

Assim você só abre no Android Studio, coloca ícone, assina e publica.

# Como Transformar o `portal-cliente` em APK (Sem Publicar na Play Store)

## Objetivo

Criar um **APK Android** que abre o seu portal web (`https://monitormk.com/portal-cliente/`) dentro de um app, para enviar diretamente aos clientes (WhatsApp, site, e-mail, etc.), **sem publicar na Play Store**.

## O que você precisa

- Android Studio instalado
- URL do portal funcionando em HTTPS:
  - `https://monitormk.com/portal-cliente/`
- Ícone do app (opcional, mas recomendado)
- Um celular Android para testar

## Melhor forma (simples): APK com WebView

Você vai criar um app Android simples com:

- 1 tela
- `WebView`
- carregando seu portal

Isso gera um APK instalável.

## Atenção (importante)

Como não será pela Play Store:

- o cliente precisará permitir instalação de apps de fora da loja ("fontes desconhecidas")
- alguns celulares mostram alerta de segurança
- você será responsável por distribuir atualizações manualmente (novo APK)

## Passo a passo (APK)

## Etapa 1 - Criar o projeto no Android Studio

1. Abra o Android Studio
2. Clique em `New Project`
3. Escolha `Empty Activity` (Kotlin)
4. Nome do app: `MonitorMK Cliente`
5. Package name (exemplo): `com.monitormk.portalcliente`
6. `Finish`

## Etapa 2 - Adicionar permissão de internet

No arquivo `AndroidManifest.xml`, adicione dentro de `<manifest>`:

```xml
<uses-permission android:name="android.permission.INTERNET" />
```

Recomendado também:

```xml
<uses-permission android:name="android.permission.ACCESS_NETWORK_STATE" />
```

## Etapa 3 - Criar layout com WebView

No `activity_main.xml`, deixe um `WebView` ocupando a tela toda.

Exemplo:

```xml
<?xml version="1.0" encoding="utf-8"?>
<FrameLayout xmlns:android="http://schemas.android.com/apk/res/android"
    android:layout_width="match_parent"
    android:layout_height="match_parent">

    <WebView
        android:id="@+id/webView"
        android:layout_width="match_parent"
        android:layout_height="match_parent" />

</FrameLayout>
```

## Etapa 4 - Configurar o WebView no `MainActivity.kt`

Use este exemplo básico (funciona para abrir o portal):

```kotlin
package com.monitormk.portalcliente

import android.annotation.SuppressLint
import android.content.Intent
import android.net.Uri
import android.os.Bundle
import android.webkit.WebChromeClient
import android.webkit.WebResourceRequest
import android.webkit.WebView
import android.webkit.WebViewClient
import androidx.activity.OnBackPressedCallback
import androidx.appcompat.app.AppCompatActivity

class MainActivity : AppCompatActivity() {

    private lateinit var webView: WebView
    private val portalUrl = "https://monitormk.com/portal-cliente/"

    @SuppressLint("SetJavaScriptEnabled")
    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        setContentView(R.layout.activity_main)

        webView = findViewById(R.id.webView)

        webView.settings.javaScriptEnabled = true
        webView.settings.domStorageEnabled = true
        webView.settings.allowFileAccess = true

        webView.webChromeClient = WebChromeClient()
        webView.webViewClient = object : WebViewClient() {
            override fun shouldOverrideUrlLoading(
                view: WebView?,
                request: WebResourceRequest?
            ): Boolean {
                val url = request?.url.toString()

                // Mantém o portal dentro do app
                if (url.startsWith("https://monitormk.com/portal-cliente/")) {
                    return false
                }

                // Abre links externos no navegador (boleto, banco, whatsapp, etc.)
                startActivity(Intent(Intent.ACTION_VIEW, Uri.parse(url)))
                return true
            }
        }

        webView.loadUrl(portalUrl)

        onBackPressedDispatcher.addCallback(this, object : OnBackPressedCallback(true) {
            override fun handleOnBackPressed() {
                if (webView.canGoBack()) {
                    webView.goBack()
                } else {
                    finish()
                }
            }
        })
    }
}
```

## Etapa 5 - Testar no celular

1. Conecte o celular por USB (modo desenvolvedor + depuração USB)
2. Rode o app pelo Android Studio
3. Teste:
   - login
   - painel
   - boletos
   - chat
   - abertura de links externos

## Etapa 6 - Gerar o APK (para instalar e compartilhar)

No Android Studio:

1. `Build`
2. `Generate Signed Bundle / APK`
3. Escolha `APK`
4. Crie uma `keystore` (se for a primeira vez)
5. Selecione `release`
6. Gere o arquivo

Saída típica:

- `app-release.apk`

## Muito importante: guarde sua assinatura

Guarde com segurança:

- arquivo `.jks` / `.keystore`
- senha
- alias

Se perder isso, você pode ter problema para atualizar o app depois.

## Como enviar para seus clientes

Você pode distribuir o APK por:

- WhatsApp
- Link no seu site (ex.: botão "Baixar App")
- E-mail
- Google Drive / OneDrive

## Como o cliente instala (sideload)

O cliente precisa:

1. Baixar o arquivo `.apk`
2. Tocar no arquivo
3. Permitir instalação de fontes desconhecidas para o app usado (WhatsApp/Chrome/Arquivos)
4. Confirmar instalação

Observação:

- Em Androids novos, a permissão é por aplicativo (ex.: permitir instalar via Chrome)

## Como atualizar depois (sem Play Store)

Quando você fizer melhorias:

1. Gere um novo `APK` com a **mesma assinatura**
2. Aumente a versão do app (`versionCode` e `versionName`)
3. Envie o novo APK
4. O cliente instala por cima da versão anterior

## Ajustes recomendados para ficar melhor (sem Play também)

- Ícone personalizado
- Splash screen
- Tela de erro/sem internet
- Indicador de carregamento
- Suporte a upload de imagem no chat (se necessário)

## Limitações de distribuir sem Play Store

- Instalação menos simples para clientes leigos
- Alguns aparelhos bloqueiam/alertam mais
- Atualizações manuais
- Menor confiança do usuário comparado à Play Store

## Alternativa ainda mais simples (sem APK)

Se você quiser algo imediato, sem Android Studio:

- peça para o cliente abrir `https://monitormk.com/portal-cliente/` no Chrome
- usar `Adicionar à tela inicial`

Isso cria um atalho no celular, mas **não é APK**.

## Checklist rápido

- [ ] URL HTTPS funcionando
- [ ] Projeto Android com WebView criado
- [ ] Permissão de internet no Manifest
- [ ] Botão voltar funcionando
- [ ] Links externos abrindo no navegador
- [ ] APK `release` assinado gerado
- [ ] Testado em celular real
- [ ] Instrução de instalação enviada aos clientes

## Próximo passo

Se você quiser, eu posso criar para você um **projeto Android base** (Kotlin + WebView) já pronto para gerar APK, apontando para `https://monitormk.com/portal-cliente/`.

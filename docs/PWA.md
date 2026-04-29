# 🚀 GUIA COMPLETO: Transformando o Portal Cliente em PWA com Push Notifications

## 📋 Índice
1. [O que é PWA?](#o-que-é-pwa)
2. [Pré-requisitos](#pré-requisitos)
3. [Passo 1: Configurar o Manifest](#passo-1-configurar-o-manifest)
4. [Passo 2: Criar Ícones PWA](#passo-2-criar-ícones-pwa)
5. [Passo 3: Implementar Service Worker](#passo-3-implementar-service-worker)
6. [Passo 4: Registrar Service Worker](#passo-4-registrar-service-worker)
7. [Passo 5: Configurar Push Notifications](#passo-5-configurar-push-notifications)
8. [Passo 6: Backend para Notificações](#passo-6-backend-para-notificações)
9. [Passo 7: Frontend para Gerenciar Notificações](#passo-7-frontend-para-gerenciar-notificações)
10. [Passo 8: Testar e Validar](#passo-8-testar-e-validar)
11. [Troubleshooting](#troubleshooting)

---

## O que é PWA?

**Progressive Web App (PWA)** é uma aplicação web que oferece recursos típicos de apps nativos:

✅ **Instalável** - Pode ser instalado na tela inicial do dispositivo  
✅ **Offline** - Funciona sem internet (cache inteligente)  
✅ **Push Notifications** - Recebe notificações mesmo quando fechado  
✅ **Rápido** - Cache de recursos estáticos  
✅ **Engajamento** - Parece um app nativo  
✅ **Multiplataforma** - Funciona em desktop, mobile e tablet  

---

## Pré-requisitos

### Requisitos Obrigatórios:
- ✅ **HTTPS** - PWA só funciona com conexão segura (ou localhost)
- ✅ **Laravel 10+** (já instalado)
- ✅ **Composer** instalado
- ✅ **NPM/Node.js** instalado
- ✅ **Acesso ao servidor** para editar arquivos

### Verificar HTTPS:
```bash
# Seu site DEVE estar em HTTPS
# Se estiver em http://, você precisa configurar SSL primeiro
# Use Let's Encrypt (gratuito): https://certbot.eff.org/
```

---

## Passo 1: Configurar o Manifest

### 1.1. Atualizar manifest.json

O portal já tem um `manifest.json` básico em `/var/www/html/portal-cliente/manifest.json`.

**Atualize para uma versão mais completa:**

```json
{
  "name": "Portal do Cliente - VoLFibra",
  "short_name": "VoLFibra",
  "description": "Portal do cliente para consulta de faturas, suporte, atendimento e gestão de serviços de internet.",
  "start_url": "/portal-cliente/app-laravel/public/",
  "scope": "/portal-cliente/app-laravel/public/",
  "display": "standalone",
  "orientation": "portrait-primary",
  "background_color": "#f8fafc",
  "theme_color": "#2563eb",
  "lang": "pt-BR",
  "categories": ["business", "utilities"],
  "shortcuts": [
    {
      "name": "Minhas Faturas",
      "short_name": "Faturas",
      "description": "Ver minhas faturas e boletos",
      "url": "/portal-cliente/app-laravel/public/faturas",
      "icons": [{ "src": "/portal-cliente/favicon/icon-192.png", "sizes": "192x192" }]
    },
    {
      "name": "Abrir Chamado",
      "short_name": "Suporte",
      "description": "Abrir chamado de suporte",
      "url": "/portal-cliente/app-laravel/public/chamado",
      "icons": [{ "src": "/portal-cliente/favicon/icon-192.png", "sizes": "192x192" }]
    },
    {
      "name": "Liberar Sinal",
      "short_name": "Liberar",
      "description": "Liberar sinal após pagamento",
      "url": "/portal-cliente/app-laravel/public/liberar-sinal",
      "icons": [{ "src": "/portal-cliente/favicon/icon-192.png", "sizes": "192x192" }]
    }
  ],
  "icons": [
    {
      "src": "/portal-cliente/favicon/icon-72.png",
      "sizes": "72x72",
      "type": "image/png",
      "purpose": "any"
    },
    {
      "src": "/portal-cliente/favicon/icon-96.png",
      "sizes": "96x96",
      "type": "image/png",
      "purpose": "any"
    },
    {
      "src": "/portal-cliente/favicon/icon-128.png",
      "sizes": "128x128",
      "type": "image/png",
      "purpose": "any"
    },
    {
      "src": "/portal-cliente/favicon/icon-144.png",
      "sizes": "144x144",
      "type": "image/png",
      "purpose": "any"
    },
    {
      "src": "/portal-cliente/favicon/icon-152.png",
      "sizes": "152x152",
      "type": "image/png",
      "purpose": "any"
    },
    {
      "src": "/portal-cliente/favicon/icon-192.png",
      "sizes": "192x192",
      "type": "image/png",
      "purpose": "any"
    },
    {
      "src": "/portal-cliente/favicon/icon-384.png",
      "sizes": "384x384",
      "type": "image/png",
      "purpose": "any"
    },
    {
      "src": "/portal-cliente/favicon/icon-512.png",
      "sizes": "512x512",
      "type": "image/png",
      "purpose": "any"
    },
    {
      "src": "/portal-cliente/favicon/icon-maskable-192.png",
      "sizes": "192x192",
      "type": "image/png",
      "purpose": "maskable"
    },
    {
      "src": "/portal-cliente/favicon/icon-maskable-512.png",
      "sizes": "512x512",
      "type": "image/png",
      "purpose": "maskable"
    }
  ],
  "screenshots": [
    {
      "src": "/portal-cliente/favicon/screenshot-mobile.png",
      "sizes": "540x720",
      "type": "image/png",
      "form_factor": "narrow"
    },
    {
      "src": "/portal-cliente/favicon/screenshot-desktop.png",
      "sizes": "1280x720",
      "type": "image/png",
      "form_factor": "wide"
    }
  ]
}
```

### 1.2. Vincular manifest no HTML

O arquivo `app.blade.php` já tem a referência, mas confirme:

```html
<link rel="manifest" href="/portal-cliente/manifest.json">
<meta name="theme-color" content="#2563eb">
```

---

## Passo 2: Criar Ícones PWA

### 2.1. Tamanhos Necessários

Você precisa criar ícones nos seguintes tamanhos:
- **72x72** (obrigatório)
- **96x96** (obrigatório)
- **128x128** (obrigatório)
- **144x144** (obrigatório)
- **152x152** (obrigatório)
- **192x192** (obrigatório)
- **384x384** (obrigatório)
- **512x512** (obrigatório)
- **192x192 maskable** (recomendado)
- **512x512 maskable** (recomendado)

### 2.2. Ferramentas Online (Gratuitas)

Use estas ferramentas para gerar todos os tamanhos automaticamente:

1. **PWA Asset Generator**  
   https://progressier.com/pwa-icons-and-ios-splash-screen-generator
   
2. **Favicon Generator**  
   https://realfavicongenerator.net/
   
3. **PWA Builder**  
   https://www.pwabuilder.com/imageGenerator

### 2.3. Como Criar Ícones Maskable

**Ícones Maskable** são ícones que se adaptam a diferentes formatos (círculo, quadrado, etc).

**Dica:** Crie o ícone com **20% de padding** em todos os lados para garantir que não seja cortado.

**Ferramenta online:**  
https://maskable.app/editor

### 2.4. Salvar Ícones

Coloque todos os ícones em:
```
/var/www/html/portal-cliente/favicon/
```

Estrutura:
```
favicon/
├── icon-72.png
├── icon-96.png
├── icon-128.png
├── icon-144.png
├── icon-152.png
├── icon-192.png
├── icon-384.png
├── icon-512.png
├── icon-maskable-192.png
├── icon-maskable-512.png
├── screenshot-mobile.png (opcional)
└── screenshot-desktop.png (opcional)
```

---

## Passo 3: Implementar Service Worker

O **Service Worker** é o coração do PWA. Ele roda em background e gerencia cache, sincronização e notificações.

### 3.1. Criar Service Worker

**Arquivo:** `/var/www/html/portal-cliente/app-laravel/public/sw.js`

```javascript
const CACHE_NAME = 'portal-cliente-v1.0.0';
const OFFLINE_URL = '/offline';

// Recursos críticos que devem ser cacheados na instalação
const PRECACHE_RESOURCES = [
  '/',
  '/offline',
  '/portal-cliente/manifest.json',
  '/portal-cliente/favicon/icon-192.png',
  '/portal-cliente/favicon/icon-512.png',
];

// ========== INSTALAÇÃO DO SERVICE WORKER ==========
self.addEventListener('install', (event) => {
  console.log('[SW] Instalando Service Worker...');
  
  event.waitUntil(
    caches.open(CACHE_NAME).then((cache) => {
      console.log('[SW] Pré-cache de recursos críticos');
      return cache.addAll(PRECACHE_RESOURCES).catch((err) => {
        console.error('[SW] Erro ao fazer pré-cache:', err);
      });
    })
  );
  
  // Força o SW a assumir o controle imediatamente
  self.skipWaiting();
});

// ========== ATIVAÇÃO DO SERVICE WORKER ==========
self.addEventListener('activate', (event) => {
  console.log('[SW] Ativando Service Worker...');
  
  event.waitUntil(
    caches.keys().then((cacheNames) => {
      return Promise.all(
        cacheNames
          .filter((cacheName) => cacheName !== CACHE_NAME)
          .map((cacheName) => {
            console.log('[SW] Removendo cache antigo:', cacheName);
            return caches.delete(cacheName);
          })
      );
    })
  );
  
  // Assume o controle de todas as páginas imediatamente
  self.clients.claim();
});

// ========== INTERCEPTAÇÃO DE REQUISIÇÕES ==========
self.addEventListener('fetch', (event) => {
  const { request } = event;
  const url = new URL(request.url);
  
  // Ignorar requisições de extensões do navegador
  if (url.protocol === 'chrome-extension:' || url.protocol === 'moz-extension:') {
    return;
  }
  
  // Ignorar requisições de API externa
  if (url.origin !== location.origin) {
    return;
  }
  
  // Estratégia: Network First, Cache Fallback
  event.respondWith(
    fetch(request)
      .then((response) => {
        // Se a resposta é válida, cachear e retornar
        if (response && response.status === 200) {
          const responseClone = response.clone();
          caches.open(CACHE_NAME).then((cache) => {
            cache.put(request, responseClone);
          });
        }
        return response;
      })
      .catch(() => {
        // Se falhar (offline), tentar buscar no cache
        return caches.match(request).then((cachedResponse) => {
          if (cachedResponse) {
            return cachedResponse;
          }
          
          // Se não houver cache e for navegação, retornar página offline
          if (request.mode === 'navigate') {
            return caches.match(OFFLINE_URL);
          }
          
          // Para recursos não encontrados
          return new Response('Recurso não disponível offline', {
            status: 503,
            statusText: 'Service Unavailable',
          });
        });
      })
  );
});

// ========== PUSH NOTIFICATIONS ==========
self.addEventListener('push', (event) => {
  console.log('[SW] Push recebido:', event);
  
  let notificationData = {
    title: 'Portal do Cliente',
    body: 'Você tem uma nova notificação',
    icon: '/portal-cliente/favicon/icon-192.png',
    badge: '/portal-cliente/favicon/icon-96.png',
    tag: 'notification',
    requireInteraction: false,
  };
  
  // Se veio com dados, usar
  if (event.data) {
    try {
      const data = event.data.json();
      notificationData = {
        title: data.title || notificationData.title,
        body: data.body || notificationData.body,
        icon: data.icon || notificationData.icon,
        badge: data.badge || notificationData.badge,
        tag: data.tag || notificationData.tag,
        data: data.url ? { url: data.url } : {},
        requireInteraction: data.requireInteraction || false,
        actions: data.actions || [],
      };
    } catch (e) {
      console.error('[SW] Erro ao parsear dados do push:', e);
    }
  }
  
  event.waitUntil(
    self.registration.showNotification(notificationData.title, notificationData)
  );
});

// ========== CLIQUE NA NOTIFICAÇÃO ==========
self.addEventListener('notificationclick', (event) => {
  console.log('[SW] Clique na notificação:', event);
  
  event.notification.close();
  
  // Se tem URL, abrir
  const urlToOpen = event.notification.data?.url || '/';
  
  event.waitUntil(
    clients.matchAll({ type: 'window', includeUncontrolled: true }).then((clientList) => {
      // Se já tem uma janela aberta, focar nela
      for (const client of clientList) {
        if (client.url === urlToOpen && 'focus' in client) {
          return client.focus();
        }
      }
      
      // Caso contrário, abrir nova janela
      if (clients.openWindow) {
        return clients.openWindow(urlToOpen);
      }
    })
  );
});

// ========== SINCRONIZAÇÃO EM BACKGROUND ==========
self.addEventListener('sync', (event) => {
  console.log('[SW] Background sync:', event.tag);
  
  if (event.tag === 'sync-messages') {
    event.waitUntil(syncMessages());
  }
});

async function syncMessages() {
  // Implementar lógica de sincronização de mensagens não enviadas
  console.log('[SW] Sincronizando mensagens...');
}

// ========== LOG DE ERROS ==========
self.addEventListener('error', (event) => {
  console.error('[SW] Erro no Service Worker:', event.error);
});

self.addEventListener('unhandledrejection', (event) => {
  console.error('[SW] Promise rejeitada não tratada:', event.reason);
});
```

### 3.2. Criar Página Offline

**Arquivo:** `/var/www/html/portal-cliente/app-laravel/resources/views/offline.blade.php`

```php
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sem conexão - Portal Cliente</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            padding: 20px;
        }
        
        .offline-container {
            text-align: center;
            max-width: 500px;
        }
        
        .offline-icon {
            font-size: 80px;
            margin-bottom: 20px;
            opacity: 0.9;
        }
        
        h1 {
            font-size: 32px;
            margin-bottom: 16px;
            font-weight: 700;
        }
        
        p {
            font-size: 18px;
            opacity: 0.9;
            line-height: 1.6;
            margin-bottom: 30px;
        }
        
        .btn-retry {
            background: white;
            color: #667eea;
            padding: 14px 32px;
            border-radius: 8px;
            font-size: 16px;
            font-weight: 600;
            border: none;
            cursor: pointer;
            transition: transform 0.2s ease;
            box-shadow: 0 4px 12px rgba(0,0,0,0.2);
        }
        
        .btn-retry:hover {
            transform: translateY(-2px);
        }
        
        .btn-retry:active {
            transform: translateY(0);
        }
    </style>
</head>
<body>
    <div class="offline-container">
        <div class="offline-icon">📡</div>
        <h1>Você está offline</h1>
        <p>Parece que você perdeu a conexão com a internet. Verifique sua conexão e tente novamente.</p>
        <button class="btn-retry" onclick="window.location.reload()">
            Tentar novamente
        </button>
    </div>
</body>
</html>
```

### 3.3. Criar Rota para Página Offline

**Arquivo:** `/var/www/html/portal-cliente/app-laravel/routes/web.php`

Adicione:

```php
Route::get('/offline', function () {
    return view('offline');
})->name('offline');
```

---

## Passo 4: Registrar Service Worker

### 4.1. Atualizar app.js

**Arquivo:** `/var/www/html/portal-cliente/app-laravel/resources/js/app.js`

Adicione no final:

```javascript
// ========== REGISTRO DO SERVICE WORKER ==========
if ('serviceWorker' in navigator) {
  window.addEventListener('load', () => {
    navigator.serviceWorker
      .register('/sw.js', { scope: '/' })
      .then((registration) => {
        console.log('✅ Service Worker registrado:', registration.scope);
        
        // Verificar atualizações a cada 60 segundos
        setInterval(() => {
          registration.update();
        }, 60000);
      })
      .catch((error) => {
        console.error('❌ Erro ao registrar Service Worker:', error);
      });
  });
}

// ========== DETECTAR INSTALAÇÃO DO PWA ==========
let deferredPrompt;

window.addEventListener('beforeinstallprompt', (e) => {
  console.log('💡 PWA pode ser instalado');
  e.preventDefault();
  deferredPrompt = e;
  
  // Você pode mostrar um botão customizado para instalar
  // Exemplo: mostrarBotaoInstalar();
});

window.addEventListener('appinstalled', (e) => {
  console.log('✅ PWA instalado com sucesso!');
  deferredPrompt = null;
});

// Função para mostrar prompt de instalação
export function mostrarPromptInstalacao() {
  if (deferredPrompt) {
    deferredPrompt.prompt();
    deferredPrompt.userChoice.then((choiceResult) => {
      if (choiceResult.outcome === 'accepted') {
        console.log('✅ Usuário aceitou instalar o PWA');
      } else {
        console.log('❌ Usuário recusou instalar o PWA');
      }
      deferredPrompt = null;
    });
  }
}
```

### 4.2. Recompilar Assets

```bash
cd /var/www/html/portal-cliente/app-laravel
npm run build
```

---

## Passo 5: Configurar Push Notifications

### 5.1. Instalar Pacote Web Push para Laravel

```bash
cd /var/www/html/portal-cliente/app-laravel
composer require laravel-notification-channels/webpush
```

### 5.2. Publicar Configuração

```bash
php artisan vendor:publish --provider="NotificationChannels\WebPush\WebPushServiceProvider" --tag="config"
php artisan vendor:publish --provider="NotificationChannels\WebPush\WebPushServiceProvider" --tag="migrations"
```

### 5.3. Executar Migrações

```bash
php artisan migrate
```

Isso criará uma tabela `push_subscriptions` para armazenar as inscrições de notificações.

### 5.4. Gerar Chaves VAPID

As chaves VAPID são necessárias para autenticar o servidor ao enviar notificações push.

```bash
php artisan webpush:vapid
```

Este comando gerará duas chaves e adicionará automaticamente ao arquivo `.env`:

```env
VAPID_PUBLIC_KEY=BExNa-de-chave-publica-aqui...
VAPID_PRIVATE_KEY=chave-privada-secreta-aqui...
```

**⚠️ IMPORTANTE:** Nunca compartilhe a chave privada! Mantenha-a segura.

### 5.5. Configurar Subject do VAPID

Adicione no `.env`:

```env
VAPID_SUBJECT=mailto:seu-email@dominio.com
```

Substitua por um email válido do seu domínio.

---

## Passo 6: Backend para Notificações

### 6.1. Criar Model e Migration para Subscriptions

**Já foi criado pela migração anterior**, mas vamos criar um helper para gerenciar inscrições.

**Arquivo:** `/var/www/html/portal-cliente/app-laravel/app/Models/PushSubscription.php`

Verifique se existe, caso não, crie:

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use NotificationChannels\WebPush\PushSubscription as WebPushSubscription;

class PushSubscription extends WebPushSubscription
{
    protected $fillable = [
        'user_id',
        'endpoint',
        'public_key',
        'auth_token',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
```

### 6.2. Adicionar Trait ao Model User

**Arquivo:** `/var/www/html/portal-cliente/app-laravel/app/Models/User.php`

Adicione:

```php
use NotificationChannels\WebPush\HasPushSubscriptions;

class User extends Authenticatable
{
    use HasPushSubscriptions; // Adicionar esta linha
    
    // ... resto do código
}
```

### 6.3. Criar Notification Class

```bash
php artisan make:notification NovaFaturaNotification
```

**Arquivo:** `/var/www/html/portal-cliente/app-laravel/app/Notifications/NovaFaturaNotification.php`

```php
<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushMessage;
use NotificationChannels\WebPush\WebPushChannel;

class NovaFaturaNotification extends Notification
{
    use Queueable;

    protected $fatura;

    public function __construct($fatura)
    {
        $this->fatura = $fatura;
    }

    public function via($notifiable)
    {
        return [WebPushChannel::class];
    }

    public function toWebPush($notifiable, $notification)
    {
        return (new WebPushMessage())
            ->title('Nova Fatura Disponível')
            ->icon('/portal-cliente/favicon/icon-192.png')
            ->body("Sua fatura de {$this->fatura['mes']} no valor de R$ {$this->fatura['valor']} está disponível.")
            ->action('Ver Fatura', 'view_fatura')
            ->data(['url' => '/faturas'])
            ->options(['TTL' => 3600]);
    }
}
```

### 6.4. Criar Notificação de Novo Chamado

```bash
php artisan make:notification NovoChamadoNotification
```

**Arquivo:** `/var/www/html/portal-cliente/app-laravel/app/Notifications/NovoChamadoNotification.php`

```php
<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushMessage;
use NotificationChannels\WebPush\WebPushChannel;

class NovoChamadoNotification extends Notification
{
    use Queueable;

    protected $chamado;

    public function __construct($chamado)
    {
        $this->chamado = $chamado;
    }

    public function via($notifiable)
    {
        return [WebPushChannel::class];
    }

    public function toWebPush($notifiable, $notification)
    {
        return (new WebPushMessage())
            ->title('Novo Chamado Aberto')
            ->icon('/portal-cliente/favicon/icon-192.png')
            ->body("Seu chamado #{$this->chamado->id} de {$this->chamado->tipo} foi aberto.")
            ->action('Ver Chamado', 'view_chamado')
            ->data(['url' => '/chat'])
            ->options(['TTL' => 3600]);
    }
}
```

### 6.5. Criar Controller para Subscriptions

```bash
php artisan make:controller Api/PushNotificationController
```

**Arquivo:** `/var/www/html/portal-cliente/app-laravel/app/Http/Controllers/Api/PushNotificationController.php`

```php
<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class PushNotificationController extends Controller
{
    /**
     * Retornar chave pública VAPID
     */
    public function getPublicKey()
    {
        return response()->json([
            'success' => true,
            'publicKey' => config('webpush.vapid.public_key'),
        ]);
    }

    /**
     * Salvar subscription de notificação push
     */
    public function subscribe(Request $request)
    {
        $request->validate([
            'endpoint' => 'required|string',
            'keys.p256dh' => 'required|string',
            'keys.auth' => 'required|string',
        ]);

        $user = Auth::user();

        if (!$user) {
            return response()->json([
                'success' => false,
                'error' => 'Usuário não autenticado',
            ], 401);
        }

        try {
            $user->updatePushSubscription(
                $request->input('endpoint'),
                $request->input('keys.p256dh'),
                $request->input('keys.auth')
            );

            return response()->json([
                'success' => true,
                'message' => 'Inscrição salva com sucesso',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => 'Erro ao salvar inscrição: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Remover subscription
     */
    public function unsubscribe(Request $request)
    {
        $request->validate([
            'endpoint' => 'required|string',
        ]);

        $user = Auth::user();

        if (!$user) {
            return response()->json([
                'success' => false,
                'error' => 'Usuário não autenticado',
            ], 401);
        }

        try {
            $user->deletePushSubscription($request->input('endpoint'));

            return response()->json([
                'success' => true,
                'message' => 'Inscrição removida com sucesso',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => 'Erro ao remover inscrição: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Enviar notificação de teste
     */
    public function sendTest(Request $request)
    {
        $user = Auth::user();

        if (!$user) {
            return response()->json([
                'success' => false,
                'error' => 'Usuário não autenticado',
            ], 401);
        }

        try {
            $user->notify(new \App\Notifications\TestNotification());

            return response()->json([
                'success' => true,
                'message' => 'Notificação de teste enviada',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => 'Erro ao enviar notificação: ' . $e->getMessage(),
            ], 500);
        }
    }
}
```

### 6.6. Criar Notificação de Teste

```bash
php artisan make:notification TestNotification
```

**Arquivo:** `/var/www/html/portal-cliente/app-laravel/app/Notifications/TestNotification.php`

```php
<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushMessage;
use NotificationChannels\WebPush\WebPushChannel;

class TestNotification extends Notification
{
    use Queueable;

    public function via($notifiable)
    {
        return [WebPushChannel::class];
    }

    public function toWebPush($notifiable, $notification)
    {
        return (new WebPushMessage())
            ->title('🎉 Notificações ativadas!')
            ->icon('/portal-cliente/favicon/icon-192.png')
            ->badge('/portal-cliente/favicon/icon-96.png')
            ->body('Você receberá notificações sobre faturas, chamados e novidades.')
            ->action('Abrir Portal', 'open_portal')
            ->data(['url' => '/'])
            ->options(['TTL' => 1000]);
    }
}
```

### 6.7. Adicionar Rotas da API

**Arquivo:** `/var/www/html/portal-cliente/app-laravel/routes/web.php`

Adicione dentro do grupo de rotas autenticadas:

```php
use App\Http\Controllers\Api\PushNotificationController;

// Rotas de Push Notifications
Route::get('/api/push/public-key', [PushNotificationController::class, 'getPublicKey'])
    ->name('push.publicKey');
    
Route::post('/api/push/subscribe', [PushNotificationController::class, 'subscribe'])
    ->middleware('auth')
    ->name('push.subscribe');
    
Route::post('/api/push/unsubscribe', [PushNotificationController::class, 'unsubscribe'])
    ->middleware('auth')
    ->name('push.unsubscribe');
    
Route::post('/api/push/test', [PushNotificationController::class, 'sendTest'])
    ->middleware('auth')
    ->name('push.test');
```

---

## Passo 7: Frontend para Gerenciar Notificações

### 7.1. Criar Composable para Push Notifications

**Arquivo:** `/var/www/html/portal-cliente/app-laravel/resources/js/composables/usePushNotifications.js`

```javascript
import { ref } from 'vue';

const isSupported = ref('Notification' in window && 'serviceWorker' in navigator && 'PushManager' in window);
const permission = ref(Notification.permission);
const isSubscribed = ref(false);

export function usePushNotifications() {
  
  /**
   * Solicitar permissão para notificações
   */
  async function requestPermission() {
    if (!isSupported.value) {
      console.error('Push notifications não suportado neste navegador');
      return false;
    }

    try {
      const result = await Notification.requestPermission();
      permission.value = result;
      
      if (result === 'granted') {
        console.log('✅ Permissão concedida para notificações');
        return true;
      } else {
        console.log('❌ Permissão negada para notificações');
        return false;
      }
    } catch (error) {
      console.error('Erro ao solicitar permissão:', error);
      return false;
    }
  }

  /**
   * Obter chave pública VAPID do servidor
   */
  async function getPublicKey() {
    try {
      const response = await fetch('/api/push/public-key');
      const data = await response.json();
      return data.publicKey;
    } catch (error) {
      console.error('Erro ao obter chave pública:', error);
      throw error;
    }
  }

  /**
   * Converter chave VAPID para Uint8Array
   */
  function urlBase64ToUint8Array(base64String) {
    const padding = '='.repeat((4 - (base64String.length % 4)) % 4);
    const base64 = (base64String + padding).replace(/-/g, '+').replace(/_/g, '/');
    const rawData = window.atob(base64);
    const outputArray = new Uint8Array(rawData.length);
    
    for (let i = 0; i < rawData.length; ++i) {
      outputArray[i] = rawData.charCodeAt(i);
    }
    
    return outputArray;
  }

  /**
   * Inscrever-se para receber notificações push
   */
  async function subscribe() {
    if (!isSupported.value) {
      throw new Error('Push notifications não suportado');
    }

    // Solicitar permissão primeiro
    const hasPermission = await requestPermission();
    if (!hasPermission) {
      throw new Error('Permissão negada para notificações');
    }

    try {
      // Obter service worker registration
      const registration = await navigator.serviceWorker.ready;
      
      // Obter chave pública do servidor
      const publicKey = await getPublicKey();
      const applicationServerKey = urlBase64ToUint8Array(publicKey);

      // Criar subscription
      const subscription = await registration.pushManager.subscribe({
        userVisibleOnly: true,
        applicationServerKey: applicationServerKey,
      });

      // Enviar subscription para o servidor
      const response = await fetch('/api/push/subscribe', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
        },
        body: JSON.stringify(subscription.toJSON()),
      });

      const data = await response.json();
      
      if (data.success) {
        isSubscribed.value = true;
        console.log('✅ Inscrito para receber notificações push');
        return true;
      } else {
        throw new Error(data.error || 'Erro ao inscrever');
      }
    } catch (error) {
      console.error('❌ Erro ao inscrever para notificações:', error);
      throw error;
    }
  }

  /**
   * Cancelar inscrição de notificações push
   */
  async function unsubscribe() {
    if (!isSupported.value) {
      throw new Error('Push notifications não suportado');
    }

    try {
      const registration = await navigator.serviceWorker.ready;
      const subscription = await registration.pushManager.getSubscription();

      if (subscription) {
        // Remover no servidor
        await fetch('/api/push/unsubscribe', {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
          },
          body: JSON.stringify({ endpoint: subscription.endpoint }),
        });

        // Cancelar localmente
        await subscription.unsubscribe();
        isSubscribed.value = false;
        console.log('✅ Inscrição cancelada');
        return true;
      }
    } catch (error) {
      console.error('❌ Erro ao cancelar inscrição:', error);
      throw error;
    }
  }

  /**
   * Verificar se já está inscrito
   */
  async function checkSubscription() {
    if (!isSupported.value) {
      return false;
    }

    try {
      const registration = await navigator.serviceWorker.ready;
      const subscription = await registration.pushManager.getSubscription();
      isSubscribed.value = !!subscription;
      return !!subscription;
    } catch (error) {
      console.error('Erro ao verificar subscription:', error);
      return false;
    }
  }

  /**
   * Enviar notificação de teste
   */
  async function sendTestNotification() {
    try {
      const response = await fetch('/api/push/test', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
        },
      });

      const data = await response.json();
      return data.success;
    } catch (error) {
      console.error('Erro ao enviar notificação de teste:', error);
      throw error;
    }
  }

  return {
    isSupported,
    permission,
    isSubscribed,
    requestPermission,
    subscribe,
    unsubscribe,
    checkSubscription,
    sendTestNotification,
  };
}
```

### 7.2. Criar Componente de Configuração de Notificações

**Arquivo:** `/var/www/html/portal-cliente/app-laravel/resources/js/Components/NotificationSettings.vue`

```vue
<template>
  <div class="notification-settings">
    <div class="notification-card">
      <div class="notification-header">
        <i class="fas fa-bell"></i>
        <h3>Notificações Push</h3>
      </div>

      <div v-if="!isSupported" class="notification-alert notification-error">
        <i class="fas fa-exclamation-circle"></i>
        <p>Seu navegador não suporta notificações push.</p>
      </div>

      <div v-else class="notification-content">
        <p class="notification-description">
          Receba notificações em tempo real sobre faturas, chamados e atualizações importantes.
        </p>

        <div class="notification-status">
          <div class="status-item">
            <span class="status-label">Status:</span>
            <span class="status-badge" :class="statusClass">
              <i :class="statusIcon"></i>
              {{ statusText }}
            </span>
          </div>
        </div>

        <div class="notification-actions">
          <button 
            v-if="!isSubscribed" 
            @click="enableNotifications" 
            :disabled="loading"
            class="btn btn-primary"
          >
            <i class="fas fa-bell"></i>
            {{ loading ? 'Ativando...' : 'Ativar Notificações' }}
          </button>

          <button 
            v-else 
            @click="disableNotifications" 
            :disabled="loading"
            class="btn btn-secondary"
          >
            <i class="fas fa-bell-slash"></i>
            {{ loading ? 'Desativando...' : 'Desativar Notificações' }}
          </button>

          <button 
            v-if="isSubscribed" 
            @click="testNotification" 
            :disabled="loading"
            class="btn btn-test"
          >
            <i class="fas fa-paper-plane"></i>
            Enviar Teste
          </button>
        </div>

        <div v-if="message" class="notification-alert" :class="messageType">
          <i :class="messageIcon"></i>
          <p>{{ message }}</p>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue';
import { usePushNotifications } from '@/composables/usePushNotifications';

const { isSupported, permission, isSubscribed, subscribe, unsubscribe, checkSubscription, sendTestNotification } = usePushNotifications();

const loading = ref(false);
const message = ref('');
const messageType = ref('');

const statusText = computed(() => {
  if (permission.value === 'granted' && isSubscribed.value) {
    return 'Ativado';
  } else if (permission.value === 'denied') {
    return 'Bloqueado';
  } else {
    return 'Desativado';
  }
});

const statusClass = computed(() => {
  if (permission.value === 'granted' && isSubscribed.value) {
    return 'status-active';
  } else if (permission.value === 'denied') {
    return 'status-blocked';
  } else {
    return 'status-inactive';
  }
});

const statusIcon = computed(() => {
  if (permission.value === 'granted' && isSubscribed.value) {
    return 'fas fa-check-circle';
  } else if (permission.value === 'denied') {
    return 'fas fa-times-circle';
  } else {
    return 'fas fa-minus-circle';
  }
});

const messageIcon = computed(() => {
  return messageType.value === 'notification-success' ? 'fas fa-check-circle' : 'fas fa-exclamation-circle';
});

async function enableNotifications() {
  loading.value = true;
  message.value = '';

  try {
    await subscribe();
    message.value = 'Notificações ativadas com sucesso! Você receberá atualizações importantes.';
    messageType.value = 'notification-success';
  } catch (error) {
    message.value = error.message || 'Erro ao ativar notificações. Verifique as permissões do navegador.';
    messageType.value = 'notification-error';
  } finally {
    loading.value = false;
  }
}

async function disableNotifications() {
  loading.value = true;
  message.value = '';

  try {
    await unsubscribe();
    message.value = 'Notificações desativadas.';
    messageType.value = 'notification-success';
  } catch (error) {
    message.value = 'Erro ao desativar notificações.';
    messageType.value = 'notification-error';
  } finally {
    loading.value = false;
  }
}

async function testNotification() {
  loading.value = true;
  message.value = '';

  try {
    await sendTestNotification();
    message.value = 'Notificação de teste enviada! Verifique se você recebeu.';
    messageType.value = 'notification-success';
  } catch (error) {
    message.value = 'Erro ao enviar notificação de teste.';
    messageType.value = 'notification-error';
  } finally {
    loading.value = false;
  }
}

onMounted(() => {
  checkSubscription();
});
</script>

<style scoped>
.notification-settings {
  max-width: 600px;
  margin: 0 auto;
}

.notification-card {
  background: white;
  border-radius: 12px;
  box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
  overflow: hidden;
}

.notification-header {
  background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
  color: white;
  padding: 20px;
  display: flex;
  align-items: center;
  gap: 12px;
}

.notification-header i {
  font-size: 24px;
}

.notification-header h3 {
  font-size: 20px;
  font-weight: 600;
  margin: 0;
}

.notification-content {
  padding: 24px;
}

.notification-description {
  color: #64748b;
  line-height: 1.6;
  margin-bottom: 20px;
}

.notification-status {
  background: #f8fafc;
  border-radius: 8px;
  padding: 16px;
  margin-bottom: 20px;
}

.status-item {
  display: flex;
  align-items: center;
  gap: 12px;
}

.status-label {
  font-weight: 600;
  color: #334155;
}

.status-badge {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 4px 12px;
  border-radius: 20px;
  font-size: 14px;
  font-weight: 600;
}

.status-active {
  background: #dcfce7;
  color: #166534;
}

.status-inactive {
  background: #fef3c7;
  color: #92400e;
}

.status-blocked {
  background: #fee2e2;
  color: #991b1b;
}

.notification-actions {
  display: flex;
  gap: 12px;
  flex-wrap: wrap;
}

.btn {
  flex: 1;
  min-width: 160px;
  padding: 12px 20px;
  border: none;
  border-radius: 8px;
  font-size: 14px;
  font-weight: 600;
  cursor: pointer;
  transition: all 0.2s ease;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
}

.btn:disabled {
  opacity: 0.6;
  cursor: not-allowed;
}

.btn-primary {
  background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
  color: white;
}

.btn-primary:hover:not(:disabled) {
  transform: translateY(-2px);
  box-shadow: 0 4px 12px rgba(102, 126, 234, 0.4);
}

.btn-secondary {
  background: #e2e8f0;
  color: #334155;
}

.btn-secondary:hover:not(:disabled) {
  background: #cbd5e1;
}

.btn-test {
  background: #3b82f6;
  color: white;
}

.btn-test:hover:not(:disabled) {
  background: #2563eb;
}

.notification-alert {
  margin-top: 16px;
  padding: 12px 16px;
  border-radius: 8px;
  display: flex;
  align-items: center;
  gap: 10px;
  font-size: 14px;
  line-height: 1.5;
}

.notification-success {
  background: #dcfce7;
  color: #166534;
}

.notification-error {
  background: #fee2e2;
  color: #991b1b;
}

.notification-alert i {
  font-size: 18px;
}

@media (max-width: 640px) {
  .btn {
    min-width: 100%;
  }
}
</style>
```

### 7.3. Adicionar Componente nas Páginas

Por exemplo, na página de Meus Dados ou Configurações:

```vue
<script setup>
import NotificationSettings from '@/Components/NotificationSettings.vue';
</script>

<template>
  <div>
    <!-- Seu conteúdo existente -->
    
    <NotificationSettings />
  </div>
</template>
```

---

## Passo 8: Testar e Validar

### 8.1. Compilar Assets

```bash
cd /var/www/html/portal-cliente/app-laravel
npm run build
```

### 8.2. Limpar Cache do Laravel

```bash
php artisan cache:clear
php artisan config:clear
php artisan route:clear
php artisan view:clear
```

### 8.3. Testar PWA

#### 8.3.1. Abrir DevTools (F12)

1. **Chrome/Edge:**
   - Abrir DevTools (F12)
   - Ir em `Application` → `Manifest`
   - Verificar se o manifest está carregado corretamente

2. **Verificar Service Worker:**
   - `Application` → `Service Workers`
   - Deve aparecer `/sw.js` ativo

3. **Testar Instalação:**
   - Chrome mostrará um ícone de instalação na barra de endereço
   - Clicar e instalar

#### 8.3.2. Usar Lighthouse

1. **Abrir DevTools (F12)**
2. **Ir em Lighthouse**
3. **Selecionar "Progressive Web App"**
4. **Clicar em "Generate report"**

**Meta:** Pontuar acima de 90/100

### 8.4. Testar Notificações Push

1. **Fazer login no portal**
2. **Ir para a página com NotificationSettings**
3. **Clicar em "Ativar Notificações"**
4. **Permitir quando o navegador solicitar**
5. **Clicar em "Enviar Teste"**
6. **Você deve receber uma notificação**

### 8.5. Testar Modo Offline

1. **Abrir DevTools (F12)**
2. **Ir em Network**
3. **Marcar "Offline"**
4. **Recarregar a página**
5. **Deve aparecer a página offline customizada**

---

## Troubleshooting

### ❌ Service Worker não registra

**Causa:** HTTPS não configurado ou erro de sintaxe no `sw.js`

**Solução:**
- Verificar se está em HTTPS
- Verificar console do navegador para erros
- Verificar se o caminho `/sw.js` está acessível

### ❌ Manifest não carrega

**Causa:** Caminho incorreto ou JSON inválido

**Solução:**
- Validar JSON: https://jsonlint.com/
- Verificar caminho no `<link rel="manifest">`
- Verificar permissões de arquivo (644)

### ❌ Ícones não aparecem

**Causa:** Ícones não encontrados ou tamanhos incorretos

**Solução:**
- Verificar se os ícones existem nos caminhos especificados
- Usar ferramenta online para gerar tamanhos corretos
- Verificar CORS (ícones devem estar no mesmo domínio)

### ❌ Notificações não funcionam

**Causa:** Chaves VAPID incorretas ou permissão negada

**Solução:**
- Verificar se executou `php artisan webpush:vapid`
- Verificar se as chaves estão no `.env`
- Limpar cache: `php artisan config:clear`
- Testar se permissão está "granted" no console

### ❌ Erro "Failed to register service worker"

**Causa:** Service worker fora do scope correto

**Solução:**
- Service worker deve estar na raiz pública
- Verificar se o arquivo existe em `/var/www/html/portal-cliente/app-laravel/public/sw.js`

### ❌ Push subscription falha

**Causa:** Chave VAPID inválida ou formato incorreto

**Solução:**
```bash
# Regerar chaves
php artisan webpush:vapid

# Limpar config
php artisan config:clear

# Recompilar
npm run build
```

---

## 🎯 Checklist Final

Antes de colocar em produção, confirme:

- [ ] HTTPS configurado e funcionando
- [ ] Manifest.json válido e acessível
- [ ] Ícones em todos os tamanhos necessários
- [ ] Service Worker registrado com sucesso
- [ ] Página offline customizada funcionando
- [ ] Chaves VAPID geradas e configuradas
- [ ] Migrações executadas (`push_subscriptions` existe)
- [ ] Notificações de teste funcionando
- [ ] PWA instalável no dispositivo
- [ ] Lighthouse score acima de 90
- [ ] Testado em diferentes navegadores (Chrome, Edge, Safari)
- [ ] Testado em mobile e desktop
- [ ] Cache funcionando corretamente
- [ ] Notificações chegando mesmo com app fechado

---

## 📚 Recursos Adicionais

### Documentação Oficial:
- **PWA:** https://web.dev/progressive-web-apps/
- **Service Workers:** https://developer.mozilla.org/en-US/docs/Web/API/Service_Worker_API
- **Web Push API:** https://developer.mozilla.org/en-US/docs/Web/API/Push_API
- **Laravel WebPush:** https://github.com/laravel-notification-channels/webpush

### Ferramentas Úteis:
- **PWA Builder:** https://www.pwabuilder.com/
- **Lighthouse:** https://developers.google.com/web/tools/lighthouse
- **Web Push Tester:** https://web-push-codelab.glitch.me/
- **Manifest Generator:** https://app-manifest.firebaseapp.com/

### Exemplos de Uso no Código:

```php
// Enviar notificação quando criar fatura
$user->notify(new NovaFaturaNotification($fatura));

// Enviar notificação quando abrir chamado
$user->notify(new NovoChamadoNotification($chamado));

// Enviar para todos os usuários
User::all()->each(fn($user) => $user->notify(new AnuncioNotification()));
```

---

## 🚀 Próximos Passos

Depois de implementar o PWA básico, você pode adicionar:

1. **Background Sync** - Enviar mensagens quando voltar online
2. **Geolocalização** - Salvar localização para serviços de campo
3. **Compartilhamento Web** - Compartilhar faturas nativas
4. **Badge API** - Mostrar número de notificações não lidas
5. **Shortcuts** - Atalhos rápidos na home screen
6. **Install Prompt Custom** - Prompt de instalação personalizado

---

**Desenvolvido para:** Portal do Cliente VoLFibra  
**Data:** Março 2026  
**Versão:** 1.0.0

Caso encontre problemas, consulte a seção de [Troubleshooting](#troubleshooting) ou abra uma issue no repositório do projeto.

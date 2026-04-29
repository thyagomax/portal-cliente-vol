# 💬 Sistema de Chat - Portal do Cliente

## Visão Geral

Sistema completo de atendimento com chat em tempo real entre clientes e atendentes da VOLFIBRA.

## Estrutura do Sistema

### Arquivos Criados

1. **chat-cliente.php** - Interface do cliente
2. **chat-atendente.php** - Painel dos atendentes  
3. **api-chat.php** - API REST para gerenciamento de mensagens
4. **abrir-chamado.php** - Formulário de abertura de chamados (modificado)

### Diretórios de Dados

```
portal-cliente/
├── data/
│   ├── chamados.json       # Armazena todos os chamados
│   ├── mensagens.json      # Armazena todas as mensagens
│   └── uploads/            # Arquivos enviados (imagens, PDFs)
```

## Fluxo de Atendimento

### 1. Cliente Abre Chamado

```
Cliente preenche formulário em abrir-chamado.php
    ↓
Sistema gera ID único (ex: CH1737000001234)
    ↓
Salva chamado em data/chamados.json
    ↓
Redireciona para chat-cliente.php?chamado=ID
```

### 2. Cliente no Chat

- Interface limpa com mensagens em bolhas
- Envio de mensagens de texto
- Upload de imagens e PDFs
- Atualização automática a cada 3 segundos
- Indicador de digitação
- Scroll automático para novas mensagens

### 3. Atendente Recebe Chamado

```
Atendente acessa chat-atendente.php
    ↓
Seleciona seu nome (Vinícius ou Willana)
    ↓
Vê lista de chamados abertos
    ↓
Clica em um chamado para atender
    ↓
Interface de chat abre com histórico completo
```

### 4. Conversação

- **Cliente** envia mensagens (remetente: "cliente")
- **Atendente** responde (remetente: "vinicius" ou "willana")
- Mensagens aparecem em tempo real para ambos
- Arquivos são exibidos inline
- Histórico completo preservado

## API - api-chat.php

### GET - Buscar Mensagens

```http
GET api-chat.php?chamado_id=CH1737000001234
```

**Resposta:**
```json
[
  {
    "id": "abc123",
    "chamado_id": "CH1737000001234",
    "remetente": "cliente",
    "remetente_nome": "Você",
    "tipo": "texto",
    "mensagem": "Minha internet está lenta",
    "data_envio": "2025-02-10 14:30:00",
    "lida": false
  },
  {
    "id": "def456",
    "chamado_id": "CH1737000001234",
    "remetente": "vinicius",
    "remetente_nome": "Vinícius",
    "tipo": "texto",
    "mensagem": "Vou verificar seu sinal",
    "data_envio": "2025-02-10 14:32:00",
    "lida": true
  }
]
```

### POST - Enviar Mensagem de Texto

```http
POST api-chat.php
Content-Type: application/x-www-form-urlencoded

chamado_id=CH1737000001234
&remetente=vinicius
&mensagem=Qual a velocidade contratada?
```

**Resposta:**
```json
{
  "success": true,
  "mensagem": { ... }
}
```

### POST - Enviar Arquivo

```http
POST api-chat.php
Content-Type: multipart/form-data

chamado_id=CH1737000001234
&remetente=cliente
&arquivo=[FILE]
```

**Resposta:**
```json
{
  "success": true,
  "mensagem": { ... },
  "arquivo_url": "data/uploads/1737000500_abc123.jpg"
}
```

## Estrutura de Dados

### Chamado (chamados.json)

```json
{
  "CH1737000001234": {
    "id": "CH1737000001234",
    "tipo": "tecnico",
    "cliente_nome": "João Silva",
    "cliente_cpf": "123.456.789-00",
    "contrato_id": "12345",
    "descricao": "Internet lenta nos últimos dias",
    "data_criacao": "2025-02-10 14:28:00",
    "status": "aberto"
  }
}
```

### Mensagem (mensagens.json)

```json
[
  {
    "id": "abc123",
    "chamado_id": "CH1737000001234",
    "remetente": "cliente|vinicius|willana",
    "remetente_nome": "Vinícius",
    "tipo": "texto|arquivo",
    "mensagem": "Texto da mensagem",
    "arquivo_nome": "screenshot.png",
    "arquivo_url": "data/uploads/1737000500_abc.png",
    "arquivo_tipo": "png",
    "data_envio": "2025-02-10 14:30:00",
    "lida": false
  }
]
```

## Funcionalidades Implementadas

### Chat Cliente (chat-cliente.php)

✅ Header com gradiente azul/roxo  
✅ Box de informações do chamado  
✅ Mensagens em bolhas (enviadas à direita, recebidas à esquerda)  
✅ Campo de texto com auto-resize  
✅ Botão de anexar arquivo  
✅ Botão de enviar mensagem  
✅ Preview de imagens enviadas  
✅ Loading automático de mensagens (polling 3s)  
✅ Scroll automático para última mensagem  
✅ Indicador de digitação animado  
✅ Horário de cada mensagem  

### Painel Atendente (chat-atendente.php)

✅ Layout em 2 colunas (lista + chat)  
✅ Seletor de atendente (Vinícius/Willana)  
✅ Lista de chamados abertos com preview  
✅ Badges coloridos por tipo de chamado  
✅ Indicador de chamados não lidos  
✅ Interface de chat integrada  
✅ Envio de mensagens e arquivos  
✅ Informações completas do cliente  
✅ Atualização automática (polling 3s mensagens, 5s chamados)  

### API Backend (api-chat.php)

✅ Método GET para buscar mensagens  
✅ Método POST para enviar texto  
✅ Método POST para upload de arquivos  
✅ Método PUT para marcar como lido  
✅ Validação de tipos de arquivo (jpg, png, gif, pdf)  
✅ Geração de nomes únicos para uploads  
✅ Criação automática de diretórios  
✅ Retorno JSON padronizado  

## Configuração

### Permissões Necessárias

```bash
chmod 755 data/
chmod 755 data/uploads/
chmod 644 data/chamados.json
chmod 644 data/mensagens.json
```

### Tipos de Arquivo Permitidos

- **Imagens:** jpg, jpeg, png, gif  
- **Documentos:** pdf

### Intervalos de Atualização

- **Mensagens:** 3 segundos (polling)  
- **Chamados:** 5 segundos (polling)

## Atendentes

1. **Vinícius** - Atendente técnico
2. **Willana** - Atendente comercial/financeiro

## Segurança

- Validação de tipos de arquivo no upload
- Nomes únicos para evitar sobrescrição
- Diretórios criados com permissões 755
- JSON encode/decode com tratamento de erros
- Sanitização de inputs

## Próximos Passos (Opcional)

- [ ] Sistema de notificações push
- [ ] Indicador "digitando..." em tempo real
- [ ] WebSocket para comunicação instantânea
- [ ] Histórico de atendimentos por cliente
- [ ] Estatísticas de tempo de resposta
- [ ] Transferência de chamados entre atendentes
- [ ] Mensagens automáticas (boas-vindas, ausência)
- [ ] Avaliação de atendimento ao finalizar
- [ ] Tags e categorização de chamados
- [ ] Busca no histórico de conversas

## URLs do Sistema

- **Cliente:** `chat-cliente.php?chamado=ID`
- **Atendente:** `chat-atendente.php`
- **Abrir Chamado:** `abrir-chamado.php`

## Teste Rápido

1. Acesse `abrir-chamado.php`
2. Preencha tipo e descrição
3. Clique em "Enviar Chamado"
4. Será redirecionado para o chat
5. Em outra aba, abra `chat-atendente.php`
6. Selecione um atendente
7. Clique no chamado recém-criado
8. Troque mensagens entre as duas abas

---

**Sistema desenvolvido em:** Fevereiro 2025  
**Tecnologias:** PHP 7+, JavaScript Vanilla, CSS3, JSON  
**Provedor:** VOLFIBRA

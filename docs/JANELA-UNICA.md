# 🔄 Sistema de Janela Única de Conversação

## 📌 Mudança Implementada em 13/02/2026

### 🎯 Objetivo

Manter uma **única janela de conversação** por cliente, evitando múltiplos chamados abertos simultaneamente.

---

## 🔧 Como Funciona

### Antes (Sistema Antigo):

```
Cliente abre chamado #1
↓
Cliente abre chamado #2
↓
Cliente abre chamado #3
↓
Resultado: 3 janelas de chat separadas
```

### Agora (Sistema Novo):

```
Cliente acessa "Abrir Chamado"
↓
Sistema verifica: já existe chamado aberto?
├─ SIM → Redireciona para chat existente
└─ NÃO → Cria novo chamado e abre chat
```

---

## 💻 Implementação Técnica

### 1. Verificação ao Acessar Suporte

**Arquivo:** `abrir-chamado.php`

```php
// Buscar chamado existente do cliente (por CPF)
$chamado_existente = null;
foreach ($chamados as $id => $chamado) {
    if ($chamado['cliente_cpf'] === $cpf && $chamado['status'] !== 'fechado') {
        $chamado_existente = $id;
        break;
    }
}

// Se já existe chamado, redirecionar direto para o chat
if ($chamado_existente) {
    header('Location: chat-cliente.php?chamado=' . $chamado_existente);
    exit;
}
```

### 2. Status de Chamado

Adicionado campo `status` na estrutura do chamado:

```json
{
  "CH1737000123456": {
    "id": "CH1737000123456",
    "tipo": "tecnico",
    "cliente_cpf": "123.456.789-00",
    "status": "aberto",
    ...
  }
}
```

**Valores possíveis:**
- `aberto` - Chamado ativo, cliente pode continuar conversando
- `fechado` - Chamado encerrado, permite criar novo

---

## 🌟 Benefícios

### Para o Cliente:

✅ **Continuidade:** Todo histórico de conversas em um único lugar  
✅ **Simplicidade:** Não precisa se preocupar em qual chamado está  
✅ **Contexto:** Atendente vê toda conversa anterior  
✅ **Praticidade:** Clica em "Suporte" e vai direto para o chat ativo  

### Para o Atendente:

✅ **Organização:** Um chat por cliente  
✅ **Histórico completo:** Toda conversa em uma timeline  
✅ **Menos confusão:** Não tem múltiplos chamados do mesmo cliente  
✅ **Melhor atendimento:** Contexto completo disponível  

### Para o Sistema:

✅ **Performance:** Menos registros duplicados  
✅ **Armazenamento:** Economia de espaço  
✅ **Manutenção:** Mais fácil rastrear conversas  

---

## 🔄 Fluxo Completo

### Primeira vez que cliente abre suporte:

```
1. Cliente clica em "Suporte" → abrir-chamado.php
2. Sistema verifica chamados existentes
3. Nenhum encontrado
4. Cliente preenche formulário
5. Cria chamado CH1234567890
6. Redireciona para chat-cliente.php?chamado=CH1234567890
7. Conversa inicia
```

### Segunda vez (e demais):

```
1. Cliente clica em "Suporte" → abrir-chamado.php
2. Sistema verifica chamados existentes
3. Encontra CH1234567890 (status: aberto)
4. Redireciona DIRETO para chat-cliente.php?chamado=CH1234567890
5. Conversa continua de onde parou
```

---

## 📊 Exemplo Prático

### Cenário Real:

**Segunda-feira, 10h:**
- Cliente João (CPF: 123.456.789-00)
- Abre suporte sobre internet lenta
- Chamado CH1737000001 criado
- Conversa com atendente Vinícius

**Segunda-feira, 15h:**
- João clica em "Suporte" novamente
- Sistema detecta CH1737000001 ainda aberto
- João volta PARA A MESMA CONVERSA
- Histórico completo visível

**Terça-feira:**
- João continua conversando no CH1737000001
- Problema resolvido
- Atendente fecha o chamado

**Quarta-feira:**
- João tem novo problema
- Sistema não encontra chamado aberto
- Novo formulário é exibido
- Cria CH1737000002

---

## 🛠️ Futuras Implementações

### Histórico de Chamados (Planejado):

```
┌─────────────────────────────┐
│  MEUS CHAMADOS              │
├─────────────────────────────┤
│ ✅ CH123 - Internet (Aberto)│
│ 📁 CH122 - Boleto (Fechado) │
│ 📁 CH121 - Senha (Fechado)  │
└─────────────────────────────┘
```

Permitirá:
- Ver todos os chamados (abertos + fechados)
- Reabrir chamado fechado
- Criar novo chamado manualmente
- Consultar histórico antigo

### Botão Fechar Chamado:

```php
// Para atendente marcar como resolvido
$chamado['status'] = 'fechado';
$chamado['data_fechamento'] = date('Y-m-d H:i:s');
```

### Notificações:

- Email quando chamado é fechado
- Push quando atendente responde
- Badge com número de mensagens não lidas

---

## 🔐 Identificação por CPF

**Por que usar CPF?**

✅ Único por cliente  
✅ Já disponível na sessão  
✅ Confiável (vem da API SGP)  
✅ Permite rastrear cliente mesmo após logout  

**Lógica de busca:**

```php
if ($chamado['cliente_cpf'] === $cpf && $chamado['status'] !== 'fechado')
```

---

## ⚠️ Migrando Dados Antigos

Se já existem chamados sem status:

```php
// Script one-time para adicionar status aos chamados existentes
$chamados = json_decode(file_get_contents('data/chamados.json'), true);

foreach ($chamados as $id => &$chamado) {
    if (!isset($chamado['status'])) {
        $chamado['status'] = 'aberto';
    }
}

file_put_contents('data/chamados.json', json_encode($chamados, JSON_PRETTY_PRINT));
```

---

## 📱 Interface do Usuário

### Antes:
- Cliente via formulário sempre
- Tinha que preencher dados repetidamente

### Agora:
- **Se tem chat aberto:** Vai direto para ele
- **Se não tem chat:** Mostra formulário

### Visual:

```
Cliente sem chamado:
┌──────────────────────┐
│ ABRIR CHAMADO        │
│ [Técnico] [Financ.]  │
│ [Descricao...]       │
│ [Enviar]             │
└──────────────────────┘

Cliente com chamado:
┌──────────────────────┐
│ CHAT - Suporte       │
│ ────────────────────│
│ Cliente: Oi          │
│ Atend: Como posso... │
│ [Digite aqui...]     │
└──────────────────────┘
```

---

## ✅ Checklist de Teste

- [ ] Cliente novo abre primeiro chamado
- [ ] Cliente clica em "Suporte" novamente → vai para chat existente
- [ ] Histórico completo é preservado
- [ ] Atendente vê todas as mensagens
- [ ] Após fechar chamado, novo formulário aparece
- [ ] Dois clientes diferentes têm chats separados

---

**Desenvolvido em:** 13 de Fevereiro de 2026  
**Versão:** 4.2.0  
**Status:** ✅ Produção

# 🚀 Como Testar o Sistema de Chat

## Passo 1: Configurar Permissões

No terminal, navegue até o diretório do projeto e execute:

```bash
cd c:\Users\Maximus\Desktop\Projetos_Gravity\portal-cliente

# Garantir que os diretórios existam
mkdir -p data
mkdir -p data/uploads

# No Windows, não precisa chmod - apenas garanta que o PHP tem permissão de escrita
```

## Passo 2: Abrir Chamado (Cliente)

1. Acesse no navegador: `http://localhost/portal-cliente/abrir-chamado.php`
2. Preencha os campos:
   - **Tipo:** Técnico, Financeiro, Comercial ou Outro
   - **Descrição:** Descreva o problema
3. Clique em **"Enviar Chamado"**
4. Você será redirecionado automaticamente para o chat

## Passo 3: Atender Chamado (Atendente)

1. **Em OUTRA ABA** do navegador, acesse: `http://localhost/portal-cliente/chat-atendente.php`
2. Escolha o atendente: **Vinícius** ou **Willana**
3. Você verá o chamado recém-criado na lista à esquerda
4. Clique no chamado para abrir o chat

## Passo 4: Trocar Mensagens

Agora você pode:

- **Aba Cliente:** Digite mensagens, envie arquivos
- **Aba Atendente:** Responda as mensagens

As mensagens aparecerão automaticamente em ambas as abas (atualização a cada 3 segundos).

---

## 📋 Estrutura de Teste Completo

```
[ABA 1 - CLIENTE]
→ http://localhost/portal-cliente/abrir-chamado.php
   └─ Preencher formulário
   └─ Enviar
   └─ Redireciona para: chat-cliente.php?chamado=CH123456789

[ABA 2 - ATENDENTE]
→ http://localhost/portal-cliente/chat-atendente.php
   └─ Selecionar: Vinícius
   └─ Clicar no chamado CH123456789
   └─ Conversar com o cliente
```

---

## 🎯 Funcionalidades para Testar

### No Chat do Cliente:

✅ Enviar mensagem de texto  
✅ Enviar imagem (JPG, PNG, GIF)  
✅ Enviar PDF  
✅ Ver respostas do atendente  
✅ Scroll automático  
✅ Informações do chamado (ID, tipo, contrato)  

### No Painel do Atendente:

✅ Ver lista de chamados abertos  
✅ Escolher atendente (Vinícius/Willana)  
✅ Clicar em chamado para abrir chat  
✅ Ver informações completas do cliente  
✅ Enviar mensagens de texto  
✅ Enviar arquivos  
✅ Ver histórico completo da conversa  
✅ Atualização automática de mensagens  

---

## 🐛 Resolução de Problemas

### Erro: "Permissão negada ao salvar arquivo"

**Solução Windows:**
1. Clique com botão direito na pasta `portal-cliente`
2. Propriedades → Segurança
3. Editar → Adicionar → "Todos"
4. Marcar "Controle total"

**Solução Linux/Mac:**
```bash
chmod 755 data/
chmod 755 data/uploads/
chmod 666 data/chamados.json
chmod 666 data/mensagens.json
```

### Arquivos JSON vazios ou inexistentes

Os arquivos serão criados automaticamente na primeira execução. Se não funcionar:

```bash
echo "{}" > data/chamados.json
echo "[]" > data/mensagens.json
```

### Mensagens não aparecem

1. Abra o **Console do Navegador** (F12)
2. Verifique erros JavaScript
3. Vá em "Network" e veja se `api-chat.php` está retornando dados
4. Confirme que `data/mensagens.json` existe e é gravável

### Upload de imagem não funciona

1. Verifique se a pasta `data/uploads/` existe
2. Confirme que é gravável (permissões)
3. Teste com imagem pequena primeiro (< 2MB)
4. Tipos permitidos: jpg, jpeg, png, gif, pdf

---

## 📊 Exemplo de Dados Armazenados

### data/chamados.json
```json
{
  "CH1737000123456": {
    "id": "CH1737000123456",
    "tipo": "tecnico",
    "cliente_nome": "João Silva",
    "cliente_cpf": "123.456.789-00",
    "contrato_id": "12345",
    "descricao": "Internet está lenta",
    "data_criacao": "2025-02-10 15:30:00",
    "status": "aberto"
  }
}
```

### data/mensagens.json
```json
[
  {
    "id": "abc123",
    "chamado_id": "CH1737000123456",
    "remetente": "vinicius",
    "remetente_nome": "Vinícius",
    "tipo": "texto",
    "mensagem": "Olá! Vou verificar seu sinal",
    "data_envio": "2025-02-10 15:31:00",
    "lida": false
  }
]
```

---

## 🔐 Acesso Direto (URLs)

| Página | URL | Usuário |
|--------|-----|---------|
| Abrir Chamado | `/abrir-chamado.php` | Cliente logado |
| Chat Cliente | `/chat-cliente.php?chamado=ID` | Cliente logado |
| Painel Atendente | `/chat-atendente.php` | Atendentes (sem autenticação ainda) |

---

## 💡 Dicas de Uso

1. **Teste com 2 navegadores diferentes** para simular cliente e atendente simultaneamente
2. **Abra DevTools (F12)** para ver requisições em tempo real
3. **Limpe os arquivos JSON** entre testes se quiser começar do zero:
   ```bash
   echo "{}" > data/chamados.json
   echo "[]" > data/mensagens.json
   ```

---

## ✅ Checklist de Teste

- [ ] Abrir chamado técnico
- [ ] Abrir chamado financeiro  
- [ ] Cliente envia mensagem de texto
- [ ] Cliente envia imagem
- [ ] Atendente vê mensagem do cliente
- [ ] Atendente responde
- [ ] Cliente vê resposta do atendente
- [ ] Trocar entre Vinícius e Willana
- [ ] Testar múltiplos chamados abertos
- [ ] Verificar scroll automático
- [ ] Testar em mobile (modo responsivo F12)

---

**Desenvolvido para VOLFIBRA** 🌐

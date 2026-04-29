# 🔐 Configuração de Permissões - Ubuntu Server

## 📍 Informações do Servidor

- **Domínio:** https://monitormk.com/portal-cliente
- **Diretório:** `/var/www/html/portal-cliente`
- **Sistema:** Ubuntu Server
- **Usuário Web:** www-data (padrão Apache/Nginx)

---

## 🚀 Comandos para Executar

### 1️⃣ Acessar o Diretório

```bash
cd /var/www/html/portal-cliente
```

---

### 2️⃣ Criar Diretórios Necessários

```bash
# Criar diretório data e uploads
mkdir -p data/uploads

# Criar arquivos JSON iniciais
echo "{}" > data/chamados.json
echo "[]" > data/mensagens.json
```

---

### 3️⃣ Configurar Ownership (Propriedade)

```bash
# Dar ownership ao usuário do servidor web (www-data)
sudo chown -R www-data:www-data data/
```

---

### 4️⃣ Configurar Permissões de Diretórios

```bash
# Diretório data - escrita e leitura
sudo chmod 755 data/

# Diretório uploads - escrita e leitura
sudo chmod 755 data/uploads/
```

---

### 5️⃣ Configurar Permissões de Arquivos JSON

```bash
# Arquivos JSON - leitura e escrita para www-data
sudo chmod 666 data/chamados.json
sudo chmod 666 data/mensagens.json
```

---

### 6️⃣ Verificar Permissões

```bash
# Listar permissões para confirmar
ls -la data/
```

**Saída esperada:**
```
drwxr-xr-x 3 www-data www-data 4096 Feb 13 10:30 .
drwxr-xr-x 8 www-data www-data 4096 Feb 13 10:25 ..
-rw-rw-rw- 1 www-data www-data    2 Feb 13 10:30 chamados.json
-rw-rw-rw- 1 www-data www-data    2 Feb 13 10:30 mensagens.json
drwxr-xr-x 2 www-data www-data 4096 Feb 13 10:30 uploads
```

---

## 🔧 Comando Único (Copiar e Colar)

Se preferir executar tudo de uma vez:

```bash
cd /var/www/html/portal-cliente && \
mkdir -p data/uploads && \
echo "{}" > data/chamados.json && \
echo "[]" > data/mensagens.json && \
sudo chown -R www-data:www-data data/ && \
sudo chmod 755 data/ && \
sudo chmod 755 data/uploads/ && \
sudo chmod 666 data/chamados.json && \
sudo chmod 666 data/mensagens.json && \
ls -la data/
```

---

## 📊 Explicação das Permissões

| Arquivo/Diretório | Permissão | Dono | Descrição |
|-------------------|-----------|------|-----------|
| `data/` | `755` | www-data | Diretório principal - leitura para todos, escrita para dono |
| `data/uploads/` | `755` | www-data | Diretório de uploads - arquivos enviados no chat |
| `data/chamados.json` | `666` | www-data | Leitura e escrita para todos (necessário para PHP gravar) |
| `data/mensagens.json` | `666` | www-data | Leitura e escrita para todos (necessário para PHP gravar) |

### Código de Permissões:
- **7** = rwx (read, write, execute) - Dono
- **5** = r-x (read, execute) - Grupo
- **5** = r-x (read, execute) - Outros
- **6** = rw- (read, write) - Para arquivos que precisam ser alterados

---

## 🧪 Testar se Funcionou

### Teste 1: Verificar se PHP pode escrever

```bash
# Criar arquivo de teste
sudo -u www-data touch data/uploads/teste.txt
```

Se não der erro, está OK! Remova o arquivo:

```bash
rm data/uploads/teste.txt
```

### Teste 2: Acessar o Chat

1. Acesse: https://monitormk.com/portal-cliente/abrir-chamado.php
2. Preencha e envie um chamado
3. Deve redirecionar para o chat
4. Envie uma mensagem
5. Abra em outra aba: https://monitormk.com/portal-cliente/chat-atendente.php
6. Deve aparecer o chamado

---

## 🐛 Resolução de Problemas

### Erro: "Permission denied"

```bash
# Dar permissão total temporariamente para testar
sudo chmod 777 data/
sudo chmod 777 data/uploads/
sudo chmod 666 data/*.json
```

⚠️ **Atenção:** `777` é inseguro para produção! Use apenas para testar.

### Erro: "file_put_contents(): failed to open stream"

```bash
# Verificar se www-data é o dono
sudo chown -R www-data:www-data /var/www/html/portal-cliente/data/

# Reiniciar Apache/Nginx
sudo systemctl restart apache2
# OU
sudo systemctl restart nginx
```

### Erro: Upload de arquivo não funciona

```bash
# Verificar limite de upload no PHP
sudo nano /etc/php/8.1/apache2/php.ini

# Procurar e alterar:
upload_max_filesize = 10M
post_max_size = 10M

# Reiniciar Apache
sudo systemctl restart apache2
```

---

## 🔒 Permissões Recomendadas para Produção

Para maior segurança em produção:

```bash
# Diretórios
sudo chmod 750 data/
sudo chmod 750 data/uploads/

# Arquivos JSON - apenas www-data pode escrever
sudo chmod 640 data/chamados.json
sudo chmod 640 data/mensagens.json

# Garantir ownership
sudo chown -R www-data:www-data data/
```

---

## 📝 Notas Importantes

1. ✅ O usuário `www-data` é o padrão do Apache e Nginx no Ubuntu
2. ✅ Se usar outro usuário (ex: `nginx`), substitua nos comandos
3. ✅ Os comandos `sudo` requerem privilégios de administrador
4. ✅ Após qualquer mudança, teste o upload de arquivo no chat
5. ✅ Os arquivos JSON crescerão com o tempo - considere backup periódico

---

## 🔄 Backup Automático (Opcional)

Criar script de backup diário:

```bash
# Criar script
sudo nano /usr/local/bin/backup-chat.sh
```

**Conteúdo do script:**
```bash
#!/bin/bash
BACKUP_DIR="/var/backups/portal-cliente"
DATA_DIR="/var/www/html/portal-cliente/data"
DATE=$(date +%Y%m%d_%H%M%S)

mkdir -p $BACKUP_DIR
tar -czf $BACKUP_DIR/chat_backup_$DATE.tar.gz $DATA_DIR
find $BACKUP_DIR -name "chat_backup_*.tar.gz" -mtime +7 -delete
```

**Dar permissão de execução:**
```bash
sudo chmod +x /usr/local/bin/backup-chat.sh
```

**Adicionar ao cron (executar todo dia às 3h da manhã):**
```bash
sudo crontab -e

# Adicionar linha:
0 3 * * * /usr/local/bin/backup-chat.sh
```

---

## ✅ Checklist Final

Após executar todos os comandos, verifique:

- [ ] Diretório `data/` existe
- [ ] Diretório `data/uploads/` existe
- [ ] Arquivo `data/chamados.json` existe com `{}`
- [ ] Arquivo `data/mensagens.json` existe com `[]`
- [ ] Ownership é `www-data:www-data`
- [ ] Permissões estão corretas (755 para pastas, 666 para JSON)
- [ ] Chat do cliente funciona
- [ ] Painel do atendente funciona
- [ ] Upload de arquivo funciona
- [ ] Mensagens são salvas e aparecem em tempo real

---

**Domínio:** https://monitormk.com/portal-cliente  
**Sistema:** Ubuntu Server  
**Última atualização:** 13 de Fevereiro de 2026

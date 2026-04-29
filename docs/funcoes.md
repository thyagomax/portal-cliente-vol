# Resumo do Portal do Cliente

## Intuito Principal
O **Portal do Cliente** é um sistema web de autoatendimento focado em Provedores de Internet (ISP), como a VOLFIBRA. O seu principal objetivo é fornecer independência aos assinantes, permitindo que eles resolvam problemas cotidianos (como obter 2ª via de boleto, solicitar suporte ou liberar sinal) de forma autônoma. O sistema age no intuito de reduzir o volume de chamadas e a sobrecarga na equipe de suporte do provedor. Trabalha de forma 100% integrada com a API do **SGP (Sistema de Gestão de Provedores)** / TSMX.

## Resumo das Funcionalidades

### 👤 Área do Cliente
- **Autenticação Segura:** Login utilizando o CPF/CNPJ e senha cadastrados no SGP.
- **Dados Cadastrais e Contratos:** Visualização dos dados pessoais, do endereço de instalação e das informações/status do plano contratado.
- **Gestão Financeira:** 
  - Visualização de faturas abertas, pagas e atrasadas.
  - Download / Impressão de 2ª via de boletos de pagamento.
- **Suporte e Atendimento:**
  - Abertura de chamados ou tickets (técnicos, financeiros, comerciais, etc).
  - Chat em tempo real diretamente com a equipe de atendimento (operadores).
  - Acompanhamento do "Meu Histórico" de atendimentos e solicitações.
- **Recursos Técnicos / Redes:**
  - **Auto-liberação de Sinal em Confiança:** Permite que clientes momentaneamente bloqueados por falta de pagamento solicitem o restabelecimento do sinal provisório de forma autônoma.
  - **Alteração de Senhas:** Troca da senha de login do portal e do serviço de Wi-Fi.
- **Notificações:** Caixa de mensagens para o recebimento de alertas do provedor, avisos de faturas e campanhas em geral.

### 🎧 Área do Atendente (Operador do Provedor)
- **Acesso Restrito:** Login específico para a equipe de suporte e moderação.
- **Central de Atendimento (Chat):** Interface dedicada (`chat-atendente.php`) para administrar e responder aos chamados abertos em tempo real.
- **Encerramento de Chamados:** API para resolver/fechar os chamados assim que a solicitação for concluída.

### ⚙️ Integrações e Background
- **Integração SGP:** Forte comunicação via `api_sgp.php` para validar clientes, listar boletos, conferir status e bloquear conexões.
- **Persistência MySQL:** Base de dados local (`appvol`) responsável por armazenar, de forma altamente eficiente, as notificações, históricos, mensagens do chat em tempo real e os chamados abertos.
- **Integração Mikrotik:** Comunicação dedicada na API (`api-mikrotik.php`) focada provavelmente na área de gestão de bloqueios ou troca de senhas Wi-Fi.

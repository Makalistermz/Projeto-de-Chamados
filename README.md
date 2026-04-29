# 🖥️ Gerenciador de Chamados & Infraestrutura TI

Sistema web de gerenciamento de infraestrutura de TI desenvolvido com **PHP + Adianti Framework 8.4**.

## 📋 Funcionalidades

- 🎫 **Chamados** — Abertura, acompanhamento e etiquetagem de tickets de suporte
- 📦 **Estoque** — Controle de equipamentos com entradas, saídas e alertas de quantidade mínima
- 🌐 **Pontos de Internet** — Cadastro de IPs, portas e usuários com geolocalização no mapa
- 🔧 **Manutenções & Vencimentos** — Agendamento de manutenções preventivas, corretivas e vencimentos de contratos/licenças
- 📊 **Dashboards** — Gráficos de distribuição de estoque e saídas por item

## 🛠️ Tecnologias

- **Backend:** PHP 8+
- **Framework:** Adianti Framework 8.4
- **Banco de dados:** MySQL / MariaDB
- **Frontend:** Bootstrap 4 + FontAwesome
- **Servidor:** Apache (XAMPP)

## 🚀 Instalação

### Pré-requisitos
- PHP 8.0+
- MySQL 5.7+ / MariaDB 10+
- Apache 2.4+
- XAMPP (recomendado para desenvolvimento)

### Passos

1. Clone o repositório:
```bash
   git clone https://github.com/Makalistermz/Projeto-de-Chamados.git
   cd seu-repositorio
```

2. Copie para o diretório do servidor:
```bash
   cp -r . /xampp/htdocs/Gerenciador-de-chamados
```

3. Crie os bancos de dados necessários:
```sql
   -- Execute os arquivos SQL da pasta /sql
```

4. Configure as conexões em `app/config/`:
```php
   // Exemplo: app/config/calendario_manutencao.php
   return [
       'host' => 'localhost',
       'name' => 'calendario_manutencao',
       'user' => 'root',
       'pass' => '',
       'type' => 'mysql',
       'port' => '3306',
       'char' => 'utf8mb4',
   ];
```
## 🗄️ Bancos de Dados

| Banco | Descrição |
|---|---|
| `calendario_manutencao` | Manutenções e vencimentos |
| `chamados` | Tickets de suporte |
| `estoque` | Controle de estoque |
| `rede` | Pontos de internet |

## 📁 Estrutura do Projeto
/
├── app/
│   ├── config/          # Configurações de banco de dados
│   ├── control/         # Controllers (páginas PHP)
│   └── model/           # Models
├── lib/
│   └── adianti/         # Adianti Framework
├── sql/                 # Scripts SQL para criação das tabelas
├── menu.xml             # Definição do menu do sistema
└── engine.php           # Entry point da aplicação

## 📸 Screenshots

| Chamados | Estoque | Pontos de Internet |
|---|---|---|
| ![Chamados](screenshots/chamados.png) | ![Estoque](screenshots/estoque.png) | ![Pontos](screenshots/pontos.png) |

## 🤝 Contribuindo

1. Faça um fork do projeto
2. Crie sua branch: `git checkout -b feature/nova-funcionalidade`
3. Commit suas mudanças: `git commit -m 'feat: adiciona nova funcionalidade'`
4. Push para a branch: `git push origin feature/nova-funcionalidade`
5. Abra um Pull Request

## 📄 Licença

Este projeto está sob a licença MIT. Veja o arquivo [LICENSE](LICENSE) para mais detalhes.

---

Desenvolvido com ❤️ usando [Adianti Framework](https://www.adianti.com.br/)

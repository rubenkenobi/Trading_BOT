# Sistema de Cálculo de DARF para Day Trade

Sistema completo em PHP e MySQL para cálculo de imposto de renda (DARF) sobre operações de day trade.

## Funcionalidades

- ✅ Cadastro manual de notas de negociação
- ✅ Importação de PDF de notas de negociação (leitura automática dos campos)
- ✅ Cálculo automático de DARF com alíquota de 20%
- ✅ Compensação de prejuízos acumulados entre meses
- ✅ Dashboard com estatísticas mensais e anuais
- ✅ Relatórios detalhados por mês/ano
- ✅ Gestão de usuários (administração)
- ✅ Controle de DARFs pendentes e pagos

## Requisitos

- PHP 7.4 ou superior
- MySQL 5.7 ou superior
- Servidor web (Apache, Nginx)
- Extensão PDO MySQL habilitada no PHP

## Instalação

### 1. Clone ou copie os arquivos para seu servidor

```bash
cp -r darf_system /var/www/html/
```

### 2. Configure o banco de dados

Edite o arquivo `config/config.php` e ajuste as configurações:

```php
define('DB_HOST', 'localhost');
define('DB_NAME', 'darf_system');
define('DB_USER', 'root');
define('DB_PASS', 'sua_senha');
```

### 3. Execute a instalação do banco de dados

Acesse via navegador:
```
http://localhost/darf_system/config/install.php
```

Ou via linha de comando:
```bash
php config/install.php
```

### 4. Acesse o sistema

- URL: `http://localhost/darf_system/`
- Usuário admin: `admin@darf.com.br`
- Senha: `admin123`

**⚠️ IMPORTANTE:** Altere a senha do administrador após o primeiro login!

## Como Usar

### 1. Cadastrar Nota Manualmente

1. Acesse "Notas" → "Nova Nota de Negociação"
2. Preencha os dados da nota:
   - Data da operação
   - Volume de compra e venda
   - IRRF retido
   - Total líquido
   - Tipo: Crédito (C) para lucro, Débito (D) para prejuízo
3. Clique em "Salvar Nota"

### 2. Importar PDF

1. Acesse "Notas" → "Importar PDF"
2. Selecione o arquivo PDF da nota de negociação
3. O sistema irá extrair automaticamente os dados do final da nota
4. Verifique os dados extraídos e confirme

### 3. Visualizar DARFs

1. Acesse "DARFs" para ver todos os DARFs gerados
2. O sistema calcula automaticamente quando há lucro líquido no mês
3. Prejuízos são acumulados e abatidos de lucros futuros
4. Marque como pago quando efetuar o pagamento

### 4. Gerar Relatórios

1. Acesse "Relatórios"
2. Filtre por ano e mês
3. Visualize resumo anual e mensal
4. Imprima o relatório se necessário

## Regras de Cálculo

### DARF (Documento de Arrecadação de Receitas Federais)

- **Alíquota:** 20% sobre o lucro líquido
- **Vencimento:** Último dia útil do mês seguinte
- **Código da Receita:** 6015

### Compensação de Prejuízos

- Prejuízos de meses anteriores podem ser abatidos de lucros futuros
- Não há limite de tempo para compensação
- O sistema calcula automaticamente o prejuízo acumulado

### Exemplo de Cálculo

```
Janeiro/2026:
- Resultado: -R$ 2.000,00 (prejuízo)
- DARF: R$ 0,00
- Prejuízo Acumulado: R$ 2.000,00

Fevereiro/2026:
- Resultado: +R$ 3.000,00 (lucro)
- Abate prejuízo: R$ 3.000 - R$ 2.000 = R$ 1.000,00 (lucro tributável)
- DARF: R$ 1.000 × 20% = R$ 200,00
- Prejuízo Acumulado: R$ 0,00
```

## Estrutura de Arquivos

```
darf_system/
├── config/
│   ├── config.php        # Configurações do sistema
│   └── install.php       # Script de instalação do BD
├── includes/
│   ├── Database.php      # Classe de conexão com BD
│   ├── DARFCalculator.php # Classe de cálculo do DARF
│   ├── PDFProcessor.php  # Processamento de PDF
│   ├── header.php        # Cabeçalho comum
│   └── footer.php        # Rodapé comum
├── assets/
│   ├── css/
│   │   └── style.css     # Estilos do sistema
│   └── js/               # Scripts JavaScript
├── uploads/              # Uploads temporários de PDF
├── index.php             # Login
├── dashboard.php         # Painel principal
├── trade_notes.php       # Listagem de notas
├── trade_note_form.php   # Formulário de nota
├── import_pdf.php        # Importação de PDF
├── darfs.php             # Gestão de DARFs
├── reports.php           # Relatórios
├── users.php             # Admin de usuários
├── profile.php           # Perfil do usuário
└── logout.php            # Logout
```

## Banco de Dados

### Tabelas

- **users:** Usuários do sistema
- **trade_notes:** Notas de negociação
- **monthly_summary:** Resumo mensal para cálculo
- **darfs:** DARFs gerados

## Segurança

- Senhas criptografadas com bcrypt
- Sessões seguras
- Proteção contra SQL Injection (PDO prepared statements)
- Validação de upload de arquivos

## Suporte

Para dúvidas ou problemas, verifique:
1. Se o banco de dados foi criado corretamente
2. Se as permissões de pasta estão adequadas
3. Os logs de erro do PHP

## Licença

Sistema desenvolvido para uso pessoal e empresarial.

---

**Nota:** Este sistema é uma ferramenta de apoio ao cálculo. Sempre consulte um contador para validação das informações fiscais.

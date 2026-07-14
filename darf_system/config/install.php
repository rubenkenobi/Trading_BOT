<?php
/**
 * Sistema de Cálculo de DARF para Day Trade
 * Script de instalação do banco de dados
 */

require_once __DIR__ . '/config/config.php';

try {
    // Conectar sem selecionar banco
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";charset=" . DB_CHARSET,
        DB_USER,
        DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    // Criar banco de dados
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `" . DB_NAME . "` DEFAULT CHARACTER SET " . DB_CHARSET . " COLLATE utf8mb4_unicode_ci");
    $pdo->exec("USE `" . DB_NAME . "`");

    // Tabela de usuários
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS users (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(100) NOT NULL,
            email VARCHAR(100) UNIQUE NOT NULL,
            password VARCHAR(255) NOT NULL,
            role ENUM('admin', 'user') DEFAULT 'user',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_email (email),
            INDEX idx_role (role)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // Tabela de notas de negociação
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS trade_notes (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            note_date DATE NOT NULL,
            market VARCHAR(50) DEFAULT 'BOVESPA',
            buy_volume DECIMAL(15,2) DEFAULT 0.00,
            sell_volume DECIMAL(15,2) DEFAULT 0.00,
            gross_total DECIMAL(15,2) DEFAULT 0.00,
            irrf DECIMAL(15,2) DEFAULT 0.00,
            net_total DECIMAL(15,2) DEFAULT 0.00,
            credit_debit ENUM('C', 'D') NOT NULL,
            brokerage_fees DECIMAL(15,2) DEFAULT 0.00,
            other_fees DECIMAL(15,2) DEFAULT 0.00,
            observations TEXT,
            pdf_filename VARCHAR(255),
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            INDEX idx_user_date (user_id, note_date),
            INDEX idx_credit_debit (credit_debit)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // Tabela de resumo mensal para cálculo de DARF
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS monthly_summary (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            reference_year INT NOT NULL,
            reference_month INT NOT NULL,
            total_gross DECIMAL(15,2) DEFAULT 0.00,
            total_irrf_collected DECIMAL(15,2) DEFAULT 0.00,
            total_net_profit DECIMAL(15,2) DEFAULT 0.00,
            accumulated_loss DECIMAL(15,2) DEFAULT 0.00,
            taxable_profit DECIMAL(15,2) DEFAULT 0.00,
            darf_value DECIMAL(15,2) DEFAULT 0.00,
            darf_generated BOOLEAN DEFAULT FALSE,
            darf_paid BOOLEAN DEFAULT FALSE,
            darf_due_date DATE,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            UNIQUE KEY unique_user_month (user_id, reference_year, reference_month),
            INDEX idx_user_year_month (user_id, reference_year, reference_month)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // Tabela de DARF gerados
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS darfs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            reference_year INT NOT NULL,
            reference_month INT NOT NULL,
            calculation_date DATE NOT NULL,
            profit_base DECIMAL(15,2) NOT NULL,
            irrf_rate DECIMAL(5,4) DEFAULT 0.2000,
            darf_amount DECIMAL(15,2) NOT NULL,
            due_date DATE NOT NULL,
            payment_date DATE,
            status ENUM('pending', 'paid', 'cancelled') DEFAULT 'pending',
            notes TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            INDEX idx_user_status (user_id, status),
            INDEX idx_due_date (due_date)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // Inserir usuário admin padrão (senha: admin123)
    $admin_password = password_hash('admin123', PASSWORD_DEFAULT);
    $stmt = $pdo->prepare("INSERT IGNORE INTO users (name, email, password, role) VALUES (?, ?, ?, ?)");
    $stmt->execute(['Administrador', 'admin@darf.com.br', $admin_password, 'admin']);

    echo "✅ Banco de dados criado com sucesso!\n";
    echo "✅ Tabelas criadas:\n";
    echo "   - users\n";
    echo "   - trade_notes\n";
    echo "   - monthly_summary\n";
    echo "   - darfs\n";
    echo "\n📌 Usuário admin criado:\n";
    echo "   Email: admin@darf.com.br\n";
    echo "   Senha: admin123\n";
    echo "\n⚠️  Altere a senha do administrador após o primeiro login!\n";

} catch (PDOException $e) {
    echo "❌ Erro ao criar banco de dados: " . $e->getMessage() . "\n";
    exit(1);
}

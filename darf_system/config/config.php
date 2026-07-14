<?php
/**
 * Sistema de Cálculo de DARF para Day Trade
 * Configuração do Banco de Dados
 */

define('DB_HOST', 'localhost');
define('DB_NAME', 'darf_system');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

// Configurações da aplicação
define('APP_NAME', 'Sistema DARF Day Trade');
define('APP_URL', 'http://localhost/darf_system');
define('UPLOAD_DIR', __DIR__ . '/uploads/');
define('PDF_SAMPLE_DIR', __DIR__ . '/pdf_samples/');

// Taxa de imposto (20% para day trade)
define('IRRF_RATE', 0.20);

// Fuso horário
date_default_timezone_set('America/Sao_Paulo');

// Configurações de sessão
ini_set('session.cookie_httponly', 1);
ini_set('session.use_strict_mode', 1);

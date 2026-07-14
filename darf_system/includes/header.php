<?php
/**
 * Sistema de Cálculo de DARF para Day Trade
 * Header comum das páginas internas
 */

if (!isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= APP_NAME ?></title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
    <header class="header">
        <nav>
            <div class="logo"><?= APP_NAME ?></div>
            <ul>
                <li><a href="dashboard.php">Dashboard</a></li>
                <li><a href="trade_notes.php">Notas</a></li>
                <li><a href="darfs.php">DARFs</a></li>
                <li><a href="reports.php">Relatórios</a></li>
                <li><a href="profile.php">Perfil</a></li>
                <?php if ($_SESSION['user_role'] === 'admin'): ?>
                    <li><a href="users.php">Admin</a></li>
                <?php endif; ?>
                <li><a href="logout.php" style="color: #ffcccc;">Sair</a></li>
            </ul>
        </nav>
    </header>

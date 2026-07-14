<?php
/**
 * Sistema de Cálculo de DARF para Day Trade
 * Dashboard principal
 */

session_start();
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/Database.php';
require_once __DIR__ . '/includes/DARFCalculator.php';

// Verifica se está logado
if (!isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

$userId = $_SESSION['user_id'];
$db = getDB();
$calculator = new DARFCalculator();

// Busca estatísticas do mês atual
$currentYear = date('Y');
$currentMonth = date('m');

$stmt = $db->prepare("
    SELECT 
        COUNT(*) as total_notes,
        SUM(CASE WHEN credit_debit = 'C' THEN net_total ELSE 0 END) as total_credit,
        SUM(CASE WHEN credit_debit = 'D' THEN ABS(net_total) ELSE 0 END) as total_debit,
        SUM(irrf) as total_irrf
    FROM trade_notes
    WHERE user_id = ? AND YEAR(note_date) = ? AND MONTH(note_date) = ?
");
$stmt->execute([$userId, $currentYear, $currentMonth]);
$monthStats = $stmt->fetch();

// Busca DARFs pendentes
$stmt = $db->prepare("
    SELECT COUNT(*) as pending_count, SUM(darf_amount) as pending_value
    FROM darfs
    WHERE user_id = ? AND status = 'pending'
");
$stmt->execute([$userId]);
$darfStats = $stmt->fetch();

// Busca prejuízo acumulado
$stmt = $db->prepare("
    SELECT accumulated_loss
    FROM monthly_summary
    WHERE user_id = ?
    ORDER BY reference_year DESC, reference_month DESC
    LIMIT 1
");
$stmt->execute([$userId]);
$lastSummary = $stmt->fetch();
$accumulatedLoss = $lastSummary ? (float)$lastSummary['accumulated_loss'] : 0;

// Busca últimas notas
$stmt = $db->prepare("
    SELECT * FROM trade_notes
    WHERE user_id = ?
    ORDER BY note_date DESC
    LIMIT 5
");
$stmt->execute([$userId]);
$recentNotes = $stmt->fetchAll();

include __DIR__ . '/includes/header.php';
?>

<div class="container">
    <h1 style="margin-bottom: 2rem;">Dashboard</h1>

    <!-- Estatísticas do Mês -->
    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-value"><?= $monthStats['total_notes'] ?? 0 ?></div>
            <div class="stat-label">Operações no Mês</div>
        </div>

        <div class="stat-card success">
            <div class="stat-value" style="color: var(--success-color);">
                R$ <?= number_format($monthStats['total_credit'] ?? 0, 2, ',', '.') ?>
            </div>
            <div class="stat-label">Crédito (Lucro)</div>
        </div>

        <div class="stat-card danger">
            <div class="stat-value" style="color: var(--danger-color);">
                R$ <?= number_format($monthStats['total_debit'] ?? 0, 2, ',', '.') ?>
            </div>
            <div class="stat-label">Débito (Prejuízo)</div>
        </div>

        <div class="stat-card warning">
            <div class="stat-value" style="color: var(--warning-color);">
                R$ <?= number_format($monthStats['total_irrf'] ?? 0, 2, ',', '.') ?>
            </div>
            <div class="stat-label">IRRF Retido</div>
        </div>

        <div class="stat-card">
            <div class="stat-value" style="color: <?= $accumulatedLoss > 0 ? 'var(--danger-color)' : 'var(--success-color)' ?>">
                R$ <?= number_format($accumulatedLoss, 2, ',', '.') ?>
            </div>
            <div class="stat-label">Prejuízo Acumulado</div>
        </div>

        <div class="stat-card danger">
            <div class="stat-value" style="color: var(--danger-color);">
                R$ <?= number_format($darfStats['pending_value'] ?? 0, 2, ',', '.') ?>
            </div>
            <div class="stat-label">DARF Pendente (<?= $darfStats['pending_count'] ?? 0 ?>)</div>
        </div>
    </div>

    <!-- Ações Rápidas -->
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Ações Rápidas</h3>
        </div>
        <div style="display: flex; gap: 1rem; flex-wrap: wrap;">
            <a href="trade_note_form.php" class="btn btn-primary">Nova Nota de Negociação</a>
            <a href="import_pdf.php" class="btn btn-success">Importar PDF</a>
            <a href="darfs.php" class="btn btn-warning">Ver DARFs</a>
            <a href="reports.php" class="btn btn-primary">Relatórios</a>
            <?php if ($_SESSION['user_role'] === 'admin'): ?>
                <a href="users.php" class="btn btn-secondary">Administrar Usuários</a>
            <?php endif; ?>
        </div>
    </div>

    <!-- Últimas Notas -->
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Últimas Notas de Negociação</h3>
        </div>
        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th>Data</th>
                        <th>Mercado</th>
                        <th>Venda</th>
                        <th>Compra</th>
                        <th>Líquido</th>
                        <th>C/D</th>
                        <th>IRRF</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($recentNotes as $note): ?>
                        <tr>
                            <td><?= date('d/m/Y', strtotime($note['note_date'])) ?></td>
                            <td><?= htmlspecialchars($note['market']) ?></td>
                            <td>R$ <?= number_format($note['sell_volume'], 2, ',', '.') ?></td>
                            <td>R$ <?= number_format($note['buy_volume'], 2, ',', '.') ?></td>
                            <td>R$ <?= number_format($note['net_total'], 2, ',', '.') ?></td>
                            <td>
                                <span class="badge badge-<?= $note['credit_debit'] === 'C' ? 'success' : 'danger' ?>">
                                    <?= $note['credit_debit'] ?>
                                </span>
                            </td>
                            <td>R$ <?= number_format($note['irrf'], 2, ',', '.') ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (empty($recentNotes)): ?>
                        <tr>
                            <td colspan="7" style="text-align: center;">Nenhuma nota registrada</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <div style="margin-top: 1rem;">
            <a href="trade_notes.php" class="btn btn-primary">Ver todas as notas</a>
        </div>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>

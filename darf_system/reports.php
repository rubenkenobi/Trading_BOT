<?php
/**
 * Sistema de Cálculo de DARF para Day Trade
 * Relatórios e dashboards analíticos
 */

session_start();
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/Database.php';
require_once __DIR__ . '/includes/DARFCalculator.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

$userId = $_SESSION['user_id'];
$db = getDB();
$calculator = new DARFCalculator();

// Filtros
$year = isset($_GET['year']) ? (int)$_GET['year'] : date('Y');
$month = isset($_GET['month']) ? (int)$_GET['month'] : null;

// Busca anos disponíveis
$stmt = $db->prepare("
    SELECT DISTINCT YEAR(note_date) as year
    FROM trade_notes
    WHERE user_id = ?
    ORDER BY year DESC
");
$stmt->execute([$userId]);
$years = $stmt->fetchAll(PDO::FETCH_COLUMN);

// Relatório anual
$annualReport = $calculator->generateAnnualReport($userId, $year);

// Resumo mensal detalhado
if ($month) {
    $monthlyDetail = $calculator->calculateMonthlySummary($userId, $year, $month);
} else {
    $monthlyDetail = null;
}

// Busca todas as notas do ano para relatório
$stmt = $db->prepare("
    SELECT * FROM trade_notes
    WHERE user_id = ? AND YEAR(note_date) = ?
    ORDER BY note_date DESC
");
$stmt->execute([$userId, $year]);
$allNotes = $stmt->fetchAll();

include __DIR__ . '/includes/header.php';
?>

<div class="container">
    <h1 style="margin-bottom: 2rem;">Relatórios</h1>

    <!-- Filtros -->
    <div class="card" style="margin-bottom: 1.5rem;">
        <div class="card-header">
            <h3 class="card-title">Filtros</h3>
        </div>
        <form method="GET" style="display: flex; gap: 1rem; align-items: center; flex-wrap: wrap;">
            <div class="form-group" style="margin-bottom: 0;">
                <label for="year">Ano</label>
                <select id="year" name="year" class="form-control" style="width: auto;" onchange="this.form.submit()">
                    <?php foreach ($years as $y): ?>
                        <option value="<?= $y ?>" <?= $y === $year ? 'selected' : '' ?>><?= $y ?></option>
                    <?php endforeach; ?>
                    <?php if (empty($years)): ?>
                        <option value="<?= date('Y') ?>" selected><?= date('Y') ?></option>
                    <?php endif; ?>
                </select>
            </div>

            <div class="form-group" style="margin-bottom: 0;">
                <label for="month">Mês (opcional)</label>
                <select id="month" name="month" class="form-control" style="width: auto;" onchange="this.form.submit()">
                    <option value="">Todos os meses</option>
                    <?php for ($m = 1; $m <= 12; $m++): ?>
                        <option value="<?= $m ?>" <?= $m === $month ? 'selected' : '' ?>>
                            <?= date('F', mktime(0, 0, 0, $m, 1)) ?>
                        </option>
                    <?php endfor; ?>
                </select>
            </div>

            <button type="button" class="btn btn-primary" onclick="window.print()" style="margin-top: 1.5rem;">
                📄 Imprimir Relatório
            </button>
        </form>
    </div>

    <!-- Resumo Anual -->
    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-value"><?= $annualReport['total_operations'] ?></div>
            <div class="stat-label">Total de Operações em <?= $year ?></div>
        </div>

        <div class="stat-card success">
            <div class="stat-value" style="color: var(--success-color);">
                R$ <?= number_format($annualReport['total_gross'], 2, ',', '.') ?>
            </div>
            <div class="stat-label">Volume Total Negociado</div>
        </div>

        <div class="stat-card">
            <div class="stat-value" style="color: <?= $annualReport['total_net_profit'] >= 0 ? 'var(--success-color)' : 'var(--danger-color)' ?>">
                R$ <?= number_format($annualReport['total_net_profit'], 2, ',', '.') ?>
            </div>
            <div class="stat-label">Resultado Líquido do Ano</div>
        </div>

        <div class="stat-card warning">
            <div class="stat-value" style="color: var(--warning-color);">
                R$ <?= number_format($annualReport['total_irrf'], 2, ',', '.') ?>
            </div>
            <div class="stat-label">Total IRRF Retido</div>
        </div>

        <div class="stat-card danger">
            <div class="stat-value" style="color: var(--danger-color);">
                R$ <?= number_format($annualReport['total_darf'], 2, ',', '.') ?>
            </div>
            <div class="stat-label">Total DARF Gerado</div>
        </div>

        <div class="stat-card">
            <div class="stat-value" style="color: <?= $annualReport['final_accumulated_loss'] > 0 ? 'var(--danger-color)' : 'var(--success-color)' ?>">
                R$ <?= number_format($annualReport['final_accumulated_loss'], 2, ',', '.') ?>
            </div>
            <div class="stat-label">Prejuízo Acumulado (fim do ano)</div>
        </div>
    </div>

    <!-- Detalhamento Mensal -->
    <div class="card" style="margin-top: 1.5rem;">
        <div class="card-header">
            <h3 class="card-title">Resumo Mensal de <?= $year ?></h3>
        </div>
        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th>Mês</th>
                        <th>Operações</th>
                        <th>Volume Bruto</th>
                        <th>Resultado Líquido</th>
                        <th>IRRF Retido</th>
                        <th>Prejuízo Acum.</th>
                        <th>Lucro Tributável</th>
                        <th>DARF</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    $monthsNames = ['', 'Jan', 'Fev', 'Mar', 'Abr', 'Mai', 'Jun', 'Jul', 'Ago', 'Set', 'Out', 'Nov', 'Dez'];
                    foreach ($annualReport['months'] as $monthData): 
                    ?>
                        <tr>
                            <td>
                                <a href="?year=<?= $year ?>&month=<?= $monthData['reference_month'] ?>" 
                                   style="color: var(--secondary-color); text-decoration: none;">
                                    <?= $monthsNames[$monthData['reference_month']] ?>/<?= $year ?>
                                </a>
                            </td>
                            <td><?= $monthData['operations_count'] ?? 0 ?></td>
                            <td>R$ <?= number_format($monthData['total_gross'], 2, ',', '.') ?></td>
                            <td style="color: <?= ((float)$monthData['total_net_profit']) >= 0 ? 'var(--success-color)' : 'var(--danger-color)' ?>">
                                R$ <?= number_format($monthData['total_net_profit'], 2, ',', '.') ?>
                            </td>
                            <td>R$ <?= number_format($monthData['total_irrf_collected'], 2, ',', '.') ?></td>
                            <td>R$ <?= number_format($monthData['accumulated_loss'], 2, ',', '.') ?></td>
                            <td>R$ <?= number_format($monthData['taxable_profit'], 2, ',', '.') ?></td>
                            <td style="font-weight: bold; color: var(--danger-color);">
                                R$ <?= number_format($monthData['darf_value'], 2, ',', '.') ?>
                            </td>
                            <td>
                                <?php if ($monthData['darf_value'] > 0): ?>
                                    <?php if ($monthData['darf_paid']): ?>
                                        <span class="badge badge-success">Pago</span>
                                    <?php else: ?>
                                        <span class="badge badge-warning">Pendente</span>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span style="color: #7f8c8d; font-size: 0.85rem;">-</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (empty($annualReport['months'])): ?>
                        <tr>
                            <td colspan="9" style="text-align: center;">Nenhum dado registrado para <?= $year ?></td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Detalhe do Mês Selecionado -->
    <?php if ($monthlyDetail): ?>
        <div class="card" style="margin-top: 1.5rem;">
            <div class="card-header">
                <h3 class="card-title">
                    Detalhe de <?= $monthsNames[$month] ?>/<?= $year ?>
                </h3>
            </div>
            <div class="stats-grid" style="grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));">
                <div class="stat-card">
                    <div class="stat-value"><?= $monthlyDetail['operations_count'] ?></div>
                    <div class="stat-label">Operações no Mês</div>
                </div>
                <div class="stat-card success">
                    <div class="stat-value">R$ <?= number_format($monthlyDetail['total_gross'], 2, ',', '.') ?></div>
                    <div class="stat-label">Volume Bruto</div>
                </div>
                <div class="stat-card">
                    <div class="stat-value">R$ <?= number_format($monthlyDetail['total_net_profit'], 2, ',', '.') ?></div>
                    <div class="stat-label">Resultado Líquido</div>
                </div>
                <div class="stat-card warning">
                    <div class="stat-value">R$ <?= number_format($monthlyDetail['total_irrf_collected'], 2, ',', '.') ?></div>
                    <div class="stat-label">IRRF Retido</div>
                </div>
                <div class="stat-card danger">
                    <div class="stat-value">R$ <?= number_format($monthlyDetail['accumulated_loss'], 2, ',', '.') ?></div>
                    <div class="stat-label">Prejuízo Acumulado</div>
                </div>
                <div class="stat-card">
                    <div class="stat-value">R$ <?= number_format($monthlyDetail['taxable_profit'], 2, ',', '.') ?></div>
                    <div class="stat-label">Lucro Tributável</div>
                </div>
                <div class="stat-card danger">
                    <div class="stat-value">R$ <?= number_format($monthlyDetail['darf_value'], 2, ',', '.') ?></div>
                    <div class="stat-label">DARF a Pagar</div>
                </div>
                <?php if ($monthlyDetail['darf_due_date']): ?>
                    <div class="stat-card">
                        <div class="stat-value" style="font-size: 1.25rem;">
                            <?= date('d/m/Y', strtotime($monthlyDetail['darf_due_date'])) ?>
                        </div>
                        <div class="stat-label">Vencimento DARF</div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>

    <!-- Lista de Notas do Ano -->
    <div class="card" style="margin-top: 1.5rem;">
        <div class="card-header">
            <h3 class="card-title">Todas as Notas de <?= $year ?></h3>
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
                    <?php foreach ($allNotes as $note): ?>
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
                    <?php if (empty($allNotes)): ?>
                        <tr>
                            <td colspan="7" style="text-align: center;">Nenhuma nota registrada</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>

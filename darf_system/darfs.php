<?php
/**
 * Sistema de Cálculo de DARF para Day Trade
 * Página de listagem e gestão de DARFs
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
$message = '';

// Processa pagamento de DARF
if (isset($_POST['mark_paid'])) {
    $darfId = (int)$_POST['darf_id'];
    $calculator->markDARFPaid($darfId);
    $message = 'DARF marcado como pago!';
}

// Processa recálculo
if (isset($_POST['recalculate'])) {
    $year = (int)$_POST['year'];
    $calculator->recalculateYear($userId, $year);
    $message = 'Cálculos recalculados para ' . $year . '!';
}

// Busca todos os DARFs
$stmt = $db->prepare("
    SELECT d.*, ms.accumulated_loss, ms.taxable_profit
    FROM darfs d
    LEFT JOIN monthly_summary ms ON d.user_id = ms.user_id 
        AND d.reference_year = ms.reference_year 
        AND d.reference_month = ms.reference_month
    WHERE d.user_id = ?
    ORDER BY d.reference_year DESC, d.reference_month DESC
");
$stmt->execute([$userId]);
$darfs = $stmt->fetchAll();

// Busca anos disponíveis
$stmt = $db->prepare("
    SELECT DISTINCT YEAR(note_date) as year
    FROM trade_notes
    WHERE user_id = ?
    ORDER BY year DESC
");
$stmt->execute([$userId]);
$years = $stmt->fetchAll(PDO::FETCH_COLUMN);

include __DIR__ . '/includes/header.php';
?>

<div class="container">
    <h1 style="margin-bottom: 2rem;">DARFs Gerados</h1>

    <?php if ($message): ?>
        <div class="alert alert-success"><?= htmlspecialchars($message) ?></div>
    <?php endif; ?>

    <!-- Recálculo -->
    <div class="card" style="margin-bottom: 1.5rem;">
        <div class="card-header">
            <h3 class="card-title">Recalcular</h3>
        </div>
        <form method="POST" style="display: flex; gap: 1rem; align-items: center;">
            <select name="year" class="form-control" style="width: auto;">
                <?php foreach ($years as $year): ?>
                    <option value="<?= $year ?>"><?= $year ?></option>
                <?php endforeach; ?>
                <?php if (empty($years)): ?>
                    <option value="<?= date('Y') ?>"><?= date('Y') ?></option>
                <?php endif; ?>
            </select>
            <button type="submit" name="recalculate" class="btn btn-warning">Recalcular Ano</button>
        </form>
        <p style="margin-top: 0.5rem; font-size: 0.85rem; color: #7f8c8d;">
            Use esta opção quando inserir notas retroativas ou corrigir valores.
        </p>
    </div>

    <!-- Lista de DARFs -->
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">DARFs Pendentes e Pagos</h3>
        </div>
        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th>Mês/Ano</th>
                        <th>Data Cálculo</th>
                        <th>Lucro Tributável</th>
                        <th>Prejuízo Acumulado</th>
                        <th>Alíquota</th>
                        <th>Valor DARF</th>
                        <th>Vencimento</th>
                        <th>Status</th>
                        <th>Ações</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($darfs as $darf): ?>
                        <tr>
                            <td>
                                <?= str_pad($darf['reference_month'], 2, '0', STR_PAD_LEFT) ?>/<?= $darf['reference_year'] ?>
                            </td>
                            <td><?= date('d/m/Y', strtotime($darf['calculation_date'])) ?></td>
                            <td>R$ <?= number_format($darf['profit_base'], 2, ',', '.') ?></td>
                            <td>R$ <?= number_format($darf['accumulated_loss'] ?? 0, 2, ',', '.') ?></td>
                            <td><?= number_format($darf['irrf_rate'] * 100, 2) ?>%</td>
                            <td style="font-weight: bold; color: var(--danger-color);">
                                R$ <?= number_format($darf['darf_amount'], 2, ',', '.') ?>
                            </td>
                            <td><?= date('d/m/Y', strtotime($darf['due_date'])) ?></td>
                            <td>
                                <?php if ($darf['status'] === 'pending'): ?>
                                    <span class="badge badge-warning">Pendente</span>
                                <?php elseif ($darf['status'] === 'paid'): ?>
                                    <span class="badge badge-success">Pago</span>
                                <?php else: ?>
                                    <span class="badge badge-danger">Cancelado</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($darf['status'] === 'pending'): ?>
                                    <form method="POST" style="display: inline;">
                                        <input type="hidden" name="darf_id" value="<?= $darf['id'] ?>">
                                        <button type="submit" name="mark_paid" class="btn btn-success" 
                                                style="padding: 0.25rem 0.5rem; font-size: 0.85rem;"
                                                onclick="return confirm('Confirmar pagamento deste DARF?')">
                                            Marcar Pago
                                        </button>
                                    </form>
                                <?php elseif ($darf['status'] === 'paid'): ?>
                                    <span style="color: #7f8c8d; font-size: 0.85rem;">
                                        Pago em <?= date('d/m/Y', strtotime($darf['payment_date'])) ?>
                                    </span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (empty($darfs)): ?>
                        <tr>
                            <td colspan="9" style="text-align: center;">
                                Nenhum DARF gerado ainda
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Informações importantes -->
    <div class="card" style="margin-top: 1.5rem;">
        <div class="card-header">
            <h3 class="card-title">Informações Importantes sobre o DARF</h3>
        </div>
        <div style="line-height: 1.8;">
            <ul style="margin-left: 1.5rem;">
                <li><strong>Vencimento:</strong> O DARF vence no último dia útil do mês seguinte ao das operações</li>
                <li><strong>Alíquota:</strong> 20% sobre o lucro líquido mensal (após abatimento de prejuízos acumulados)</li>
                <li><strong>Prejuízos:</strong> Prejuízos mensais podem ser abatidos de lucros futuros sem limite de tempo</li>
                <li><strong>Pagamento:</strong> O DARF deve ser pago via GRU no site da Receita Federal</li>
                <li><strong>Código da Receita:</strong> 6015 (Ganhos Líquidos em Operações em Bolsa)</li>
            </ul>
            <p style="margin-top: 1rem; padding: 1rem; background: #fff3cd; border-radius: 4px;">
                <strong>Atenção:</strong> Este sistema calcula o valor devido, mas o pagamento deve ser feito 
                através do programa GCAP ou diretamente no site da Receita Federal utilizando o código DARF correto.
            </p>
        </div>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>

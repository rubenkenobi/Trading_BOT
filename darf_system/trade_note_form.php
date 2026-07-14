<?php
/**
 * Sistema de Cálculo de DARF para Day Trade
 * Formulário para cadastro manual de nota de negociação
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
$message = '';
$error = '';

// Processa o formulário
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $noteDate = $_POST['note_date'] ?? '';
        $market = $_POST['market'] ?? 'BOVESPA';
        $buyVolume = floatval(str_replace(',', '.', $_POST['buy_volume'] ?? 0));
        $sellVolume = floatval(str_replace(',', '.', $_POST['sell_volume'] ?? 0));
        $grossTotal = floatval(str_replace(',', '.', $_POST['gross_total'] ?? 0));
        $irrf = floatval(str_replace(',', '.', $_POST['irrf'] ?? 0));
        $netTotal = floatval(str_replace(',', '.', $_POST['net_total'] ?? 0));
        $creditDebit = $_POST['credit_debit'] ?? 'D';
        $brokerageFees = floatval(str_replace(',', '.', $_POST['brokerage_fees'] ?? 0));
        $otherFees = floatval(str_replace(',', '.', $_POST['other_fees'] ?? 0));
        $observations = $_POST['observations'] ?? '';

        // Validações básicas
        if (empty($noteDate)) {
            throw new Exception('Data da nota é obrigatória');
        }

        if ($creditDebit !== 'C' && $creditDebit !== 'D') {
            throw new Exception('Tipo de operação (C/D) inválido');
        }

        // Insere no banco
        $stmt = $db->prepare("
            INSERT INTO trade_notes (
                user_id, note_date, market, buy_volume, sell_volume,
                gross_total, irrf, net_total, credit_debit,
                brokerage_fees, other_fees, observations
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");

        $stmt->execute([
            $userId, $noteDate, $market, $buyVolume, $sellVolume,
            $grossTotal, $irrf, $netTotal, $creditDebit,
            $brokerageFees, $otherFees, $observations
        ]);

        $noteId = $db->lastInsertId();

        // Recalcula resumo mensal
        $calculator = new DARFCalculator();
        $noteDateTime = new DateTime($noteDate);
        $year = $noteDateTime->format('Y');
        $month = $noteDateTime->format('m');
        
        // Recalcula o mês da nota e meses subsequentes
        for ($m = (int)$month; $m <= 12; $m++) {
            $summary = $calculator->calculateMonthlySummary($userId, $year, $m);
            $calculator->saveMonthlySummary($userId, $summary);
        }

        $message = 'Nota cadastrada com sucesso!';
        
        // Limpa os dados do formulário
        $_POST = [];
        
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

include __DIR__ . '/includes/header.php';
?>

<div class="container">
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Nova Nota de Negociação</h3>
        </div>

        <?php if ($message): ?>
            <div class="alert alert-success"><?= htmlspecialchars($message) ?></div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <form method="POST" action="">
            <div class="form-row">
                <div class="form-group">
                    <label for="note_date">Data da Nota *</label>
                    <input type="date" id="note_date" name="note_date" class="form-control" 
                           value="<?= htmlspecialchars($_POST['note_date'] ?? date('Y-m-d')) ?>" required>
                </div>

                <div class="form-group">
                    <label for="market">Mercado</label>
                    <select id="market" name="market" class="form-control">
                        <option value="BOVESPA" <?= (($_POST['market'] ?? '') === 'BOVESPA') ? 'selected' : '' ?>>BOVESPA</option>
                        <option value="BINANCE" <?= (($_POST['market'] ?? '') === 'BINANCE') ? 'selected' : '' ?>>BINANCE</option>
                        <option value="OUTRO" <?= (($_POST['market'] ?? '') === 'OUTRO') ? 'selected' : '' ?>>OUTRO</option>
                    </select>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="buy_volume">Volume Financeiro Compra (R$)</label>
                    <input type="text" id="buy_volume" name="buy_volume" class="form-control money" 
                           value="<?= htmlspecialchars($_POST['buy_volume'] ?? '0,00') ?>">
                </div>

                <div class="form-group">
                    <label for="sell_volume">Volume Financeiro Venda (R$)</label>
                    <input type="text" id="sell_volume" name="sell_volume" class="form-control money" 
                           value="<?= htmlspecialchars($_POST['sell_volume'] ?? '0,00') ?>">
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="gross_total">Bruto Total (R$)</label>
                    <input type="text" id="gross_total" name="gross_total" class="form-control money" 
                           value="<?= htmlspecialchars($_POST['gross_total'] ?? '0,00') ?>">
                </div>

                <div class="form-group">
                    <label for="irrf">IRRF Retido (R$)</label>
                    <input type="text" id="irrf" name="irrf" class="form-control money" 
                           value="<?= htmlspecialchars($_POST['irrf'] ?? '0,00') ?>" step="0.01">
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="net_total">Total Líquido (R$) *</label>
                    <input type="text" id="net_total" name="net_total" class="form-control money" 
                           value="<?= htmlspecialchars($_POST['net_total'] ?? '0,00') ?>" required>
                </div>

                <div class="form-group">
                    <label for="credit_debit">Crédito/Débito *</label>
                    <select id="credit_debit" name="credit_debit" class="form-control" required>
                        <option value="C" <?= (($_POST['credit_debit'] ?? '') === 'C') ? 'selected' : '' ?>>C - Crédito</option>
                        <option value="D" <?= (($_POST['credit_debit'] ?? '') === 'D') ? 'selected' : '' ?>>D - Débito</option>
                    </select>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="brokerage_fees">Corretagem (R$)</label>
                    <input type="text" id="brokerage_fees" name="brokerage_fees" class="form-control money" 
                           value="<?= htmlspecialchars($_POST['brokerage_fees'] ?? '0,00') ?>">
                </div>

                <div class="form-group">
                    <label for="other_fees">Outras Taxas (R$)</label>
                    <input type="text" id="other_fees" name="other_fees" class="form-control money" 
                           value="<?= htmlspecialchars($_POST['other_fees'] ?? '0,00') ?>">
                </div>
            </div>

            <div class="form-group">
                <label for="observations">Observações</label>
                <textarea id="observations" name="observations" class="form-control" rows="3"><?= htmlspecialchars($_POST['observations'] ?? '') ?></textarea>
            </div>

            <div style="margin-top: 1.5rem;">
                <button type="submit" class="btn btn-success">Salvar Nota</button>
                <a href="trade_notes.php" class="btn btn-primary">Voltar</a>
            </div>
        </form>
    </div>
</div>

<script>
// Máscara para campos monetários
document.querySelectorAll('.money').forEach(input => {
    input.addEventListener('input', function(e) {
        let value = this.value.replace(/\D/g, '');
        value = (value / 100).toFixed(2) + '';
        value = value.replace('.', ',');
        value = value.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
        this.value = value;
    });
});
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>

<?php
/**
 * Sistema de Cálculo de DARF para Day Trade
 * Listagem de todas as notas de negociação
 */

session_start();
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/Database.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

$userId = $_SESSION['user_id'];
$db = getDB();
$message = '';

// Exclusão de nota
if (isset($_POST['delete'])) {
    $noteId = (int)$_POST['note_id'];
    
    $stmt = $db->prepare("SELECT note_date FROM trade_notes WHERE id = ? AND user_id = ?");
    $stmt->execute([$noteId, $userId]);
    $note = $stmt->fetch();
    
    if ($note) {
        // Exclui a nota
        $stmt = $db->prepare("DELETE FROM trade_notes WHERE id = ? AND user_id = ?");
        $stmt->execute([$noteId, $userId]);
        
        // Recalcula o mês
        require_once __DIR__ . '/includes/DARFCalculator.php';
        $calculator = new DARFCalculator();
        $noteDateTime = new DateTime($note['note_date']);
        $year = $noteDateTime->format('Y');
        $month = $noteDateTime->format('m');
        
        for ($m = (int)$month; $m <= 12; $m++) {
            $summary = $calculator->calculateMonthlySummary($userId, $year, $m);
            $calculator->saveMonthlySummary($userId, $summary);
        }
        
        $message = 'Nota excluída com sucesso!';
    }
}

// Filtros
$year = isset($_GET['year']) ? (int)$_GET['year'] : null;
$month = isset($_GET['month']) ? (int)$_GET['month'] : null;
$status = isset($_GET['status']) ? $_GET['status'] : '';

// Busca notas
$sql = "SELECT * FROM trade_notes WHERE user_id = ?";
$params = [$userId];

if ($year) {
    $sql .= " AND YEAR(note_date) = ?";
    $params[] = $year;
}

if ($month) {
    $sql .= " AND MONTH(note_date) = ?";
    $params[] = $month;
}

if ($status === 'C') {
    $sql .= " AND credit_debit = 'C'";
} elseif ($status === 'D') {
    $sql .= " AND credit_debit = 'D'";
}

$sql .= " ORDER BY note_date DESC";

$stmt = $db->prepare($sql);
$stmt->execute($params);
$notes = $stmt->fetchAll();

// Busca anos e meses disponíveis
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
    <h1 style="margin-bottom: 2rem;">Notas de Negociação</h1>

    <?php if ($message): ?>
        <div class="alert alert-success"><?= htmlspecialchars($message) ?></div>
    <?php endif; ?>

    <!-- Filtros e Ações -->
    <div class="card" style="margin-bottom: 1.5rem;">
        <div class="card-header">
            <h3 class="card-title">Filtros e Ações</h3>
        </div>
        <form method="GET" style="display: flex; gap: 1rem; align-items: center; flex-wrap: wrap; margin-bottom: 1rem;">
            <select name="year" class="form-control" style="width: auto;" onchange="this.form.submit()">
                <option value="">Todos os anos</option>
                <?php foreach ($years as $y): ?>
                    <option value="<?= $y ?>" <?= $y === $year ? 'selected' : '' ?>><?= $y ?></option>
                <?php endforeach; ?>
            </select>

            <select name="month" class="form-control" style="width: auto;" onchange="this.form.submit()">
                <option value="">Todos os meses</option>
                <?php for ($m = 1; $m <= 12; $m++): ?>
                    <option value="<?= $m ?>" <?= $m === $month ? 'selected' : '' ?>>
                        <?= date('F', mktime(0, 0, 0, $m, 1)) ?>
                    </option>
                <?php endfor; ?>
            </select>

            <select name="status" class="form-control" style="width: auto;" onchange="this.form.submit()">
                <option value="">Todos os tipos</option>
                <option value="C" <?= $status === 'C' ? 'selected' : '' ?>>Crédito (Lucro)</option>
                <option value="D" <?= $status === 'D' ? 'selected' : '' ?>>Débito (Prejuízo)</option>
            </select>

            <a href="trade_notes.php" class="btn btn-primary" style="margin-top: 1.5rem;">Limpar Filtros</a>
        </form>

        <div style="display: flex; gap: 1rem;">
            <a href="trade_note_form.php" class="btn btn-primary">Nova Nota Manual</a>
            <a href="import_pdf.php" class="btn btn-success">Importar PDF</a>
        </div>
    </div>

    <!-- Lista de Notas -->
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">
                Notas (<?= count($notes) ?>)
            </h3>
        </div>
        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th>Data</th>
                        <th>Mercado</th>
                        <th>Venda</th>
                        <th>Compra</th>
                        <th>Bruto</th>
                        <th>Líquido</th>
                        <th>C/D</th>
                        <th>IRRF</th>
                        <th>Taxas</th>
                        <th>Ações</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($notes as $note): ?>
                        <tr>
                            <td><?= date('d/m/Y', strtotime($note['note_date'])) ?></td>
                            <td><?= htmlspecialchars($note['market']) ?></td>
                            <td>R$ <?= number_format($note['sell_volume'], 2, ',', '.') ?></td>
                            <td>R$ <?= number_format($note['buy_volume'], 2, ',', '.') ?></td>
                            <td>R$ <?= number_format($note['gross_total'], 2, ',', '.') ?></td>
                            <td>R$ <?= number_format($note['net_total'], 2, ',', '.') ?></td>
                            <td>
                                <span class="badge badge-<?= $note['credit_debit'] === 'C' ? 'success' : 'danger' ?>">
                                    <?= $note['credit_debit'] ?>
                                </span>
                            </td>
                            <td>R$ <?= number_format($note['irrf'], 2, ',', '.') ?></td>
                            <td>R$ <?= number_format($note['brokerage_fees'] + $note['other_fees'], 2, ',', '.') ?></td>
                            <td>
                                <a href="trade_note_form.php?id=<?= $note['id'] ?>" class="btn btn-primary" 
                                   style="padding: 0.25rem 0.5rem; font-size: 0.85rem;">Editar</a>
                                <form method="POST" style="display: inline;" 
                                      onsubmit="return confirm('Tem certeza que deseja excluir esta nota?')">
                                    <input type="hidden" name="note_id" value="<?= $note['id'] ?>">
                                    <button type="submit" name="delete" class="btn btn-danger" 
                                            style="padding: 0.25rem 0.5rem; font-size: 0.85rem;">Excluir</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (empty($notes)): ?>
                        <tr>
                            <td colspan="10" style="text-align: center;">
                                Nenhuma nota encontrada com os filtros selecionados
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>

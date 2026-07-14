<?php
/**
 * Sistema de Cálculo de DARF para Day Trade
 * Importação de PDF de notas de negociação
 */

session_start();
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/Database.php';
require_once __DIR__ . '/includes/PDFProcessor.php';
require_once __DIR__ . '/includes/DARFCalculator.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

$userId = $_SESSION['user_id'];
$db = getDB();
$message = '';
$error = '';
$extractedData = null;

// Processa upload do PDF
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['pdf_file'])) {
    try {
        $file = $_FILES['pdf_file'];
        
        // Validações do arquivo
        if ($file['error'] !== UPLOAD_ERR_OK) {
            throw new Exception('Erro no upload do arquivo');
        }

        $allowedTypes = ['application/pdf'];
        if (!in_array($file['type'], $allowedTypes)) {
            throw new Exception('Apenas arquivos PDF são permitidos');
        }

        $maxSize = 5 * 1024 * 1024; // 5MB
        if ($file['size'] > $maxSize) {
            throw new Exception('Arquivo muito grande. Máximo 5MB');
        }

        // Gera nome único para o arquivo
        $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
        $filename = uniqid('note_') . '.' . $extension;
        $uploadPath = UPLOAD_DIR . $filename;

        // Move o arquivo para a pasta de uploads
        if (!move_uploaded_file($file['tmp_name'], $uploadPath)) {
            throw new Exception('Falha ao salvar o arquivo');
        }

        // Extrai texto do PDF
        $text = PDFProcessor::extractTextFromPDF($uploadPath);
        
        // Parse dos dados
        $extractedData = PDFProcessor::parseNoteData($text);
        $extractedData['pdf_filename'] = $filename;

        // Validação dos dados extraídos
        $validation = PDFProcessor::validateExtractedData($extractedData);
        
        if (!$validation['valid']) {
            $error = implode(', ', $validation['errors']);
            // Remove arquivo se houver erro
            unlink($uploadPath);
            $extractedData = null;
        } else {
            $message = 'Dados extraídos com sucesso! Verifique e confirme os valores abaixo.';
        }

    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

// Confirma e salva os dados
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirm_data'])) {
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
        $pdfFilename = $_POST['pdf_filename'] ?? null;

        if (empty($noteDate)) {
            throw new Exception('Data da nota é obrigatória');
        }

        // Insere no banco
        $stmt = $db->prepare("
            INSERT INTO trade_notes (
                user_id, note_date, market, buy_volume, sell_volume,
                gross_total, irrf, net_total, credit_debit,
                brokerage_fees, other_fees, pdf_filename
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");

        $stmt->execute([
            $userId, $noteDate, $market, $buyVolume, $sellVolume,
            $grossTotal, $irrf, $netTotal, $creditDebit,
            $brokerageFees, $otherFees, $pdfFilename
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

        $message = 'Nota importada e cadastrada com sucesso!';
        
        // Redireciona para evitar reenvio
        header('Location: import_pdf.php?success=1');
        exit;

    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

// Mensagem de sucesso via GET
if (isset($_GET['success'])) {
    $message = 'Nota importada e cadastrada com sucesso!';
}

include __DIR__ . '/includes/header.php';
?>

<div class="container">
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Importar Nota de Negociação (PDF)</h3>
        </div>

        <?php if ($message): ?>
            <div class="alert alert-success"><?= htmlspecialchars($message) ?></div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <!-- Upload do PDF -->
        <form method="POST" enctype="multipart/form-data" style="margin-bottom: 2rem;">
            <div class="form-group">
                <label>Selecione o arquivo PDF da nota de negociação</label>
                <div class="file-upload" onclick="document.getElementById('pdf_file').click()">
                    <div style="font-size: 3rem; color: var(--secondary-color); margin-bottom: 1rem;">📄</div>
                    <p>Clique aqui ou arraste o arquivo PDF</p>
                    <p style="font-size: 0.85rem; color: #7f8c8d;">Máximo 5MB</p>
                </div>
                <input type="file" id="pdf_file" name="pdf_file" accept=".pdf,application/pdf" 
                       style="display: none;" required onchange="this.form.submit()">
            </div>
        </form>

        <!-- Dados extraídos para confirmação -->
        <?php if ($extractedData): ?>
            <div class="alert alert-info">
                <strong>Dados extraídos do PDF:</strong> Verifique as informações abaixo antes de confirmar.
            </div>

            <form method="POST" action="">
                <input type="hidden" name="confirm_data" value="1">
                <input type="hidden" name="pdf_filename" value="<?= htmlspecialchars($extractedData['pdf_filename']) ?>">

                <div class="form-row">
                    <div class="form-group">
                        <label for="note_date">Data da Nota *</label>
                        <input type="date" id="note_date" name="note_date" class="form-control" 
                               value="<?= htmlspecialchars($extractedData['note_date'] ?? '') ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="market">Mercado</label>
                        <select id="market" name="market" class="form-control">
                            <option value="BOVESPA" <?= ($extractedData['market'] === 'BOVESPA') ? 'selected' : '' ?>>BOVESPA</option>
                            <option value="BINANCE" <?= ($extractedData['market'] === 'BINANCE') ? 'selected' : '' ?>>BINANCE</option>
                            <option value="OUTRO" <?= ($extractedData['market'] === 'OUTRO') ? 'selected' : '' ?>>OUTRO</option>
                        </select>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="buy_volume">Volume Compra (R$)</label>
                        <input type="text" id="buy_volume" name="buy_volume" class="form-control money" 
                               value="<?= number_format($extractedData['buy_volume'] ?? 0, 2, ',', '.') ?>">
                    </div>

                    <div class="form-group">
                        <label for="sell_volume">Volume Venda (R$)</label>
                        <input type="text" id="sell_volume" name="sell_volume" class="form-control money" 
                               value="<?= number_format($extractedData['sell_volume'] ?? 0, 2, ',', '.') ?>">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="gross_total">Bruto Total (R$)</label>
                        <input type="text" id="gross_total" name="gross_total" class="form-control money" 
                               value="<?= number_format($extractedData['gross_total'] ?? 0, 2, ',', '.') ?>">
                    </div>

                    <div class="form-group">
                        <label for="irrf">IRRF Retido (R$)</label>
                        <input type="text" id="irrf" name="irrf" class="form-control money" 
                               value="<?= number_format($extractedData['irrf'] ?? 0, 2, ',', '.') ?>">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="net_total">Total Líquido (R$) *</label>
                        <input type="text" id="net_total" name="net_total" class="form-control money" 
                               value="<?= number_format($extractedData['net_total'] ?? 0, 2, ',', '.') ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="credit_debit">Crédito/Débito *</label>
                        <select id="credit_debit" name="credit_debit" class="form-control" required>
                            <option value="C" <?= ($extractedData['credit_debit'] === 'C') ? 'selected' : '' ?>>C - Crédito</option>
                            <option value="D" <?= ($extractedData['credit_debit'] === 'D') ? 'selected' : '' ?>>D - Débito</option>
                        </select>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="brokerage_fees">Corretagem (R$)</label>
                        <input type="text" id="brokerage_fees" name="brokerage_fees" class="form-control money" 
                               value="<?= number_format($extractedData['brokerage_fees'] ?? 0, 2, ',', '.') ?>">
                    </div>

                    <div class="form-group">
                        <label for="other_fees">Outras Taxas (R$)</label>
                        <input type="text" id="other_fees" name="other_fees" class="form-control money" 
                               value="<?= number_format($extractedData['other_fees'] ?? 0, 2, ',', '.') ?>">
                    </div>
                </div>

                <div style="margin-top: 1.5rem;">
                    <button type="submit" class="btn btn-success">Confirmar e Salvar</button>
                    <a href="import_pdf.php" class="btn btn-primary">Cancelar</a>
                </div>
            </form>
        <?php endif; ?>
    </div>

    <div class="card" style="margin-top: 1.5rem;">
        <div class="card-header">
            <h3 class="card-title">Instruções</h3>
        </div>
        <div style="line-height: 1.8;">
            <ol style="margin-left: 1.5rem;">
                <li>O sistema irá ler automaticamente os campos do final da nota de negociação</li>
                <li>Serão extraídos: Data, Volumes, IRRF, Total Líquido e tipo (C/D)</li>
                <li>Verifique sempre os dados extraídos antes de confirmar</li>
                <li>O PDF não será armazenado permanentemente (apenas temporariamente para leitura)</li>
                <li>Após confirmar, o cálculo do DARF será atualizado automaticamente</li>
            </ol>
            <p style="margin-top: 1rem; color: #e74c3c;">
                <strong>Atenção:</strong> A leitura automática de PDF pode não ser 100% precisa dependendo do formato. 
                Sempre revise os dados antes de confirmar!
            </p>
        </div>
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

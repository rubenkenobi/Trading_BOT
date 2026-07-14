<?php
/**
 * Sistema de Cálculo de DARF para Day Trade
 * Classe para cálculo do imposto e geração de DARF
 */

class DARFCalculator {
    
    private $db;

    public function __construct() {
        $this->db = getDB();
    }

    /**
     * Calcula o resumo mensal das operações de um usuário
     * Considera lucro/prejuízo e acumula prejuízos de meses anteriores
     */
    public function calculateMonthlySummary($userId, $year, $month) {
        // Busca todas as notas do mês
        $stmt = $this->db->prepare("
            SELECT 
                SUM(CASE WHEN credit_debit = 'C' THEN net_total ELSE 0 END) as total_credit,
                SUM(CASE WHEN credit_debit = 'D' THEN ABS(net_total) ELSE 0 END) as total_debit,
                SUM(irrf) as total_irrf,
                COUNT(*) as operations_count
            FROM trade_notes
            WHERE user_id = ?
            AND YEAR(note_date) = ?
            AND MONTH(note_date) = ?
        ");
        
        $stmt->execute([$userId, $year, $month]);
        $result = $stmt->fetch();

        $totalCredit = (float)$result['total_credit'];
        $totalDebit = (float)$result['total_debit'];
        $totalIrrf = (float)$result['total_irrf'];
        
        // Resultado líquido do mês
        $netResult = $totalCredit - $totalDebit;

        // Busca prejuízos acumulados de meses anteriores
        $accumulatedLoss = $this->getAccumulatedLoss($userId, $year, $month);

        // Calcula lucro tributável
        $taxableProfit = 0;
        $darfValue = 0;
        $newAccumulatedLoss = 0;

        if ($netResult > 0) {
            // Mês com lucro
            // Abate prejuízos acumulados primeiro
            if ($accumulatedLoss > 0) {
                if ($accumulatedLoss >= $netResult) {
                    // Prejuízo acumulado cobre todo o lucro
                    $newAccumulatedLoss = $accumulatedLoss - $netResult;
                    $taxableProfit = 0;
                } else {
                    // Lucro supera prejuízo acumulado
                    $taxableProfit = $netResult - $accumulatedLoss;
                    $newAccumulatedLoss = 0;
                }
            } else {
                // Sem prejuízo acumulado, tributa tudo
                $taxableProfit = $netResult;
            }

            // Calcula DARF (20% sobre o lucro tributável)
            if ($taxableProfit > 0) {
                $darfValue = $taxableProfit * IRRF_RATE;
            }
        } else {
            // Mês com prejuízo
            // Acumula para abater em meses futuros
            $newAccumulatedLoss = $accumulatedLoss + abs($netResult);
            $taxableProfit = 0;
            $darfValue = 0;
        }

        // Data de vencimento do DARF (último dia útil do mês seguinte)
        $darfDueDate = null;
        if ($darfValue > 0) {
            $darfDueDate = $this->getDueDate($year, $month);
        }

        return [
            'reference_year' => $year,
            'reference_month' => $month,
            'total_gross' => $totalCredit + $totalDebit,
            'total_irrf_collected' => $totalIrrf,
            'total_net_profit' => $netResult,
            'accumulated_loss' => $accumulatedLoss,
            'taxable_profit' => $taxableProfit,
            'darf_value' => $darfValue,
            'darf_due_date' => $darfDueDate,
            'new_accumulated_loss' => $newAccumulatedLoss,
            'operations_count' => $result['operations_count']
        ];
    }

    /**
     * Obtém prejuízos acumulados até o mês anterior
     */
    private function getAccumulatedLoss($userId, $year, $month) {
        // Busca todos os meses anteriores com prejuízo acumulado
        $stmt = $this->db->prepare("
            SELECT accumulated_loss
            FROM monthly_summary
            WHERE user_id = ?
            AND (reference_year < ? OR (reference_year = ? AND reference_month < ?))
            ORDER BY reference_year DESC, reference_month DESC
            LIMIT 1
        ");
        
        $stmt->execute([$userId, $year, $year, $month]);
        $result = $stmt->fetch();

        return $result ? (float)$result['accumulated_loss'] : 0;
    }

    /**
     * Calcula data de vencimento do DARF (último dia útil do mês seguinte)
     */
    private function getDueDate($year, $month) {
        // Mês seguinte
        $nextMonth = $month + 1;
        $nextYear = $year;
        
        if ($nextMonth > 12) {
            $nextMonth = 1;
            $nextYear++;
        }

        // Último dia do mês
        $lastDay = date('t', mktime(0, 0, 0, $nextMonth, 1, $nextYear));
        $dueDate = new DateTime(sprintf('%d-%02d-%02d', $nextYear, $nextMonth, $lastDay));

        // Ajusta para último dia útil (segunda a sexta)
        while ($dueDate->format('N') >= 6) { // Sábado = 6, Domingo = 7
            $dueDate->sub(new DateInterval('P1D'));
        }

        return $dueDate->format('Y-m-d');
    }

    /**
     * Salva ou atualiza o resumo mensal no banco
     */
    public function saveMonthlySummary($userId, $summary) {
        $sql = "
            INSERT INTO monthly_summary (
                user_id, reference_year, reference_month,
                total_gross, total_irrf_collected, total_net_profit,
                accumulated_loss, taxable_profit, darf_value,
                darf_due_date
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                total_gross = VALUES(total_gross),
                total_irrf_collected = VALUES(total_irrf_collected),
                total_net_profit = VALUES(total_net_profit),
                accumulated_loss = VALUES(accumulated_loss),
                taxable_profit = VALUES(taxable_profit),
                darf_value = VALUES(darf_value),
                darf_due_date = VALUES(darf_due_date),
                updated_at = CURRENT_TIMESTAMP
        ";

        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            $userId,
            $summary['reference_year'],
            $summary['reference_month'],
            $summary['total_gross'],
            $summary['total_irrf_collected'],
            $summary['total_net_profit'],
            $summary['accumulated_loss'],
            $summary['taxable_profit'],
            $summary['darf_value']
        ]);

        // Se gerou DARF, cria registro na tabela darfs
        if ($summary['darf_value'] > 0) {
            $this->createDARF($userId, $summary);
        }

        return $this->db->lastInsertId();
    }

    /**
     * Cria registro de DARF
     */
    private function createDARF($userId, $summary) {
        // Verifica se já existe DARF para este mês
        $stmt = $this->db->prepare("
            SELECT id FROM darfs
            WHERE user_id = ?
            AND reference_year = ?
            AND reference_month = ?
        ");
        $stmt->execute([$userId, $summary['reference_year'], $summary['reference_month']]);
        
        if ($stmt->fetch()) {
            // Já existe, não cria duplicado
            return false;
        }

        $sql = "
            INSERT INTO darfs (
                user_id, reference_year, reference_month,
                calculation_date, profit_base, irrf_rate,
                darf_amount, due_date, status
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending')
        ";

        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            $userId,
            $summary['reference_year'],
            $summary['reference_month'],
            date('Y-m-d'),
            $summary['taxable_profit'],
            IRRF_RATE,
            $summary['darf_value'],
            $summary['darf_due_date']
        ]);

        return $this->db->lastInsertId();
    }

    /**
     * Recalcula todos os meses de um ano (útil quando insere nota retroativa)
     */
    public function recalculateYear($userId, $year) {
        for ($month = 1; $month <= 12; $month++) {
            $summary = $this->calculateMonthlySummary($userId, $year, $month);
            
            // Atualiza accumulated_loss com o valor calculado
            $summary['accumulated_loss'] = $month === 1 ? 0 : $summary['accumulated_loss'];
            
            $this->saveMonthlySummary($userId, $summary);
        }
    }

    /**
     * Gera relatório anual completo
     */
    public function generateAnnualReport($userId, $year) {
        $stmt = $this->db->prepare("
            SELECT * FROM monthly_summary
            WHERE user_id = ? AND reference_year = ?
            ORDER BY reference_month
        ");
        $stmt->execute([$userId, $year]);
        
        $months = $stmt->fetchAll();
        
        $report = [
            'year' => $year,
            'months' => $months,
            'total_operations' => 0,
            'total_gross' => 0,
            'total_irrf' => 0,
            'total_net_profit' => 0,
            'total_darf' => 0,
            'final_accumulated_loss' => 0
        ];

        foreach ($months as $month) {
            $report['total_operations'] += $month['operations_count'] ?? 0;
            $report['total_gross'] += (float)$month['total_gross'];
            $report['total_irrf'] += (float)$month['total_irrf_collected'];
            $report['total_net_profit'] += (float)$month['total_net_profit'];
            $report['total_darf'] += (float)$month['darf_value'];
            $report['final_accumulated_loss'] = (float)$month['accumulated_loss'];
        }

        return $report;
    }

    /**
     * Marca DARF como pago
     */
    public function markDARFPaid($darfId, $paymentDate = null) {
        if ($paymentDate === null) {
            $paymentDate = date('Y-m-d');
        }

        $stmt = $this->db->prepare("
            UPDATE darfs
            SET status = 'paid',
                payment_date = ?,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = ?
        ");

        $stmt->execute([$paymentDate, $darfId]);

        // Atualiza também na tabela monthly_summary
        $stmt = $this->db->prepare("
            UPDATE monthly_summary ms
            JOIN darfs d ON ms.user_id = d.user_id 
                AND ms.reference_year = d.reference_year 
                AND ms.reference_month = d.reference_month
            SET ms.darf_paid = TRUE
            WHERE d.id = ?
        ");

        $stmt->execute([$darfId]);

        return true;
    }
}

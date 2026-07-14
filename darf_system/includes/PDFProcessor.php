<?php
/**
 * Sistema de Cálculo de DARF para Day Trade
 * Classe para processamento de PDF de notas de negociação
 */

class PDFProcessor {
    
    /**
     * Extrai texto de um arquivo PDF
     * Usa pdftotext ou similar se disponível, caso contrário usa regex básico
     */
    public static function extractTextFromPDF($filePath) {
        if (!file_exists($filePath)) {
            throw new Exception("Arquivo PDF não encontrado: " . $filePath);
        }

        // Tenta usar pdftotext se disponível
        if (function_exists('shell_exec')) {
            $output = shell_exec('pdftotext -layout "' . $filePath . '" - 2>&1');
            if ($output && strpos($output, 'sh:') === false) {
                return $output;
            }
        }

        // Fallback: leitura básica do PDF (funciona para PDFs simples)
        return self::readPDFFallback($filePath);
    }

    /**
     * Leitura fallback de PDF (limitada a PDFs simples)
     */
    private static function readPDFFallback($filePath) {
        $content = file_get_contents($filePath);
        
        // Remove streams binários e tenta extrair texto
        $text = '';
        
        // Padrão para extrair texto de objetos PDF
        preg_match_all('/\(([^)]+)\)/', $content, $matches);
        if (!empty($matches[1])) {
            $text = implode(' ', $matches[1]);
        }
        
        return $text;
    }

    /**
     * Processa o texto extraído do PDF e retorna os dados da nota
     * Foca nos campos do final da nota conforme especificação
     */
    public static function parseNoteData($text) {
        $data = [
            'note_date' => null,
            'market' => 'BOVESPA',
            'buy_volume' => 0.00,
            'sell_volume' => 0.00,
            'gross_total' => 0.00,
            'irrf' => 0.00,
            'net_total' => 0.00,
            'credit_debit' => null,
            'brokerage_fees' => 0.00,
            'other_fees' => 0.00,
        ];

        // Normaliza o texto
        $text = strtoupper($text);
        
        // Extrai data da nota (padrões comuns)
        if (preg_match('/DATA\s*[:\-]?\s*(\d{2}\/\d{2}\/\d{4})/', $text, $matches)) {
            $data['note_date'] = self::convertDate($matches[1]);
        } elseif (preg_match('/(\d{2}\/\d{2}\/\d{4})/', $text, $matches)) {
            $data['note_date'] = self::convertDate($matches[1]);
        }

        // Extrai volume financeiro de COMPRA
        if (preg_match('/COMPRA\s*[R\$]*\s*([\d\.]+,\d{2})/', $text, $matches)) {
            $data['buy_volume'] = self::convertCurrency($matches[1]);
        } elseif (preg_match('/VLR\s*LIQ\.?\s*C.*?([\d\.]+,\d{2})/', $text, $matches)) {
            $data['buy_volume'] = self::convertCurrency($matches[1]);
        }

        // Extrai volume financeiro de VENDA
        if (preg_match('/VENDA\s*[R\$]*\s*([\d\.]+,\d{2})/', $text, $matches)) {
            $data['sell_volume'] = self::convertCurrency($matches[1]);
        } elseif (preg_match('/VLR\s*LIQ\.?\s*V.*?([\d\.]+,\d{2})/', $text, $matches)) {
            $data['sell_volume'] = self::convertCurrency($matches[1]);
        }

        // Extrai IRRF (Imposto de Renda Retido na Fonte)
        if (preg_match('/IRRF\s*[R\$]*\s*([\d\.]+,\d{2})/', $text, $matches)) {
            $data['irrf'] = self::convertCurrency($matches[1]);
        } elseif (preg_match('/IMPOSTO\s*DE\s*RENDA\s*[R\$]*\s*([\d\.]+,\d{2})/', $text, $matches)) {
            $data['irrf'] = self::convertCurrency($matches[1]);
        }

        // Extrai Total Líquido e identifica se é Crédito (C) ou Débito (D)
        if (preg_match('/TOTAL\s*LÍQUIDO\s*[R\$]*\s*([\d\.]+,\d{2})\s*([CD])/', $text, $matches)) {
            $data['net_total'] = self::convertCurrency($matches[1]);
            $data['credit_debit'] = $matches[2];
        } elseif (preg_match('/LÍQUIDO\s*[R\$]*\s*([\d\.]+,\d{2})\s*([CD])/', $text, $matches)) {
            $data['net_total'] = self::convertCurrency($matches[1]);
            $data['credit_debit'] = $matches[2];
        } elseif (preg_match('/([\d\.]+,\d{2})\s*([CD])\s*$/', $text, $matches)) {
            // Procura por valor seguido de C ou D no final do texto
            $data['net_total'] = self::convertCurrency($matches[1]);
            $data['credit_debit'] = $matches[2];
        }

        // Extrai taxas de corretagem
        if (preg_match(/('CORRETAGEM'|TAXA\s*DE\s*CORRETAGEM)\s*[R\$]*\s*([\d\.]+,\d{2})/, $text, $matches)) {
            $data['brokerage_fees'] = self::convertCurrency($matches[2]);
        }

        // Extrai outras taxas
        if (preg_match(/('OUTRAS\s*TAXAS'|TAXAS\s*DIVERSAS)\s*[R\$]*\s*([\d\.]+,\d{2})/, $text, $matches)) {
            $data['other_fees'] = self::convertCurrency($matches[2]);
        }

        // Extrai Bruto total
        if (preg_match(/BRUTO\s*[R\$]*\s*([\d\.]+,\d{2})/, $text, $matches)) {
            $data['gross_total'] = self::convertCurrency($matches[1]);
        }

        // Se não encontrou Credit/Debit, tenta inferir pelo contexto
        if ($data['credit_debit'] === null) {
            if ($data['net_total'] > 0) {
                $data['credit_debit'] = 'C';
            } elseif ($data['net_total'] < 0) {
                $data['credit_debit'] = 'D';
            } else {
                // Tenta identificar pelo padrão C/D no final
                if (preg_match('/\s+([CD])\s*$/', trim($text), $matches)) {
                    $data['credit_debit'] = $matches[1];
                } else {
                    $data['credit_debit'] = 'D'; // Default para débito se não encontrar
                }
            }
        }

        return $data;
    }

    /**
     * Converte data no formato DD/MM/YYYY para YYYY-MM-DD
     */
    private static function convertDate($dateString) {
        $parts = explode('/', $dateString);
        if (count($parts) === 3) {
            return sprintf('%s-%s-%s', $parts[2], $parts[1], $parts[0]);
        }
        return null;
    }

    /**
     * Converte valor monetário brasileiro para float
     * Ex: 1.234,56 -> 1234.56
     */
    private static function convertCurrency($value) {
        // Remove pontos de milhar e substitui vírgula por ponto
        $value = str_replace('.', '', $value);
        $value = str_replace(',', '.', $value);
        return (float)$value;
    }

    /**
     * Valida se os dados extraídos são consistentes
     */
    public static function validateExtractedData($data) {
        $errors = [];

        if (empty($data['note_date'])) {
            $errors[] = "Data da nota não encontrada";
        }

        if ($data['credit_debit'] === null || !in_array($data['credit_debit'], ['C', 'D'])) {
            $errors[] = "Não foi possível identificar se é Crédito (C) ou Débito (D)";
        }

        // Valida consistência entre IRRF e tipo de operação
        if ($data['credit_debit'] === 'D' && $data['irrf'] > 0) {
            $warnings[] = "Atenção: Nota com Débito mas possui IRRF retido. Verifique.";
        }

        if ($data['credit_debit'] === 'C' && $data['irrf'] == 0 && $data['net_total'] > 0) {
            $warnings[] = "Atenção: Nota com Crédito mas sem IRRF. Pode ser isento ou erro na leitura.";
        }

        return [
            'valid' => empty($errors),
            'errors' => $errors,
            'warnings' => isset($warnings) ? $warnings : []
        ];
    }
}

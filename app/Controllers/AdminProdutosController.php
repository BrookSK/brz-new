<?php
namespace App\Controllers;

use App\Core\Request;
use App\Core\Url;
use App\Services\AuthService;

class AdminProdutosController extends Controller {

    private function assocGetAny(array $row, array $keys): string {
        if (empty($row)) return '';
        $lower = [];
        foreach ($row as $k => $v) {
            $lk = strtolower(trim((string) $k));
            if ($lk === '') continue;
            if (!array_key_exists($lk, $lower)) {
                $lower[$lk] = trim((string) $v);
            }
        }
        foreach ($keys as $k) {
            $lk = strtolower(trim((string) $k));
            if ($lk === '') continue;
            if (array_key_exists($lk, $lower)) {
                return (string) $lower[$lk];
            }
        }
        return '';
    }

    public function importarProdutosModelo(Request $request) {
        $auth = new AuthService();
        $auth->requerPerfis(['admin', 'vendedor', 'suporte', 'representante']);

        $headers = explode("\t", trim("ID\tTitle\tContent\tExcerpt\tDate\tPost Type\tPermalink\tParent Product ID\tSku\tPrice\tRegular Price\tSale Price\tStock Status\tStock\tExternal Product URL\tTotal Sales\tAttribute Name (pa_cores)\tAttribute Value (pa_cores)\tAttribute In Variations (pa_cores)\tAttribute Is Visible (pa_cores)\tAttribute Is Taxonomy (pa_cores)\tAttribute Name (pa_fragrancia)\tAttribute Value (pa_fragrancia)\tAttribute In Variations (pa_fragrancia)\tAttribute Is Visible (pa_fragrancia)\tAttribute Is Taxonomy (pa_fragrancia)\tAttribute Name (pa_modelo)\tAttribute Value (pa_modelo)\tAttribute In Variations (pa_modelo)\tAttribute Is Visible (pa_modelo)\tAttribute Is Taxonomy (pa_modelo)\tAttribute Name (pa_sabor)\tAttribute Value (pa_sabor)\tAttribute In Variations (pa_sabor)\tAttribute Is Visible (pa_sabor)\tAttribute Is Taxonomy (pa_sabor)\tAttribute Name (pa_tamanho)\tAttribute Value (pa_tamanho)\tAttribute In Variations (pa_tamanho)\tAttribute Is Visible (pa_tamanho)\tAttribute Is Taxonomy (pa_tamanho)\tAttribute Name (Cor)\tAttribute Value (Cor)\tAttribute In Variations (Cor)\tAttribute Is Visible (Cor)\tAttribute Is Taxonomy (Cor)\tAttribute Name (Cores)\tAttribute Value (Cores)\tAttribute In Variations (Cores)\tAttribute Is Visible (Cores)\tAttribute Is Taxonomy (Cores)\tAttribute Name (Estampa)\tAttribute Value (Estampa)\tAttribute In Variations (Estampa)\tAttribute Is Visible (Estampa)\tAttribute Is Taxonomy (Estampa)\tAttribute Name (Fragance)\tAttribute Value (Fragance)\tAttribute In Variations (Fragance)\tAttribute Is Visible (Fragance)\tAttribute Is Taxonomy (Fragance)\tAttribute Name (Fragrance)\tAttribute Value (Fragrance)\tAttribute In Variations (Fragrance)\tAttribute Is Visible (Fragrance)\tAttribute Is Taxonomy (Fragrance)\tAttribute Name (Fragrancia)\tAttribute Value (Fragrancia)\tAttribute In Variations (Fragrancia)\tAttribute Is Visible (Fragrancia)\tAttribute Is Taxonomy (Fragrancia)\tAttribute Name (Funcionalidade)\tAttribute Value (Funcionalidade)\tAttribute In Variations (Funcionalidade)\tAttribute Is Visible (Funcionalidade)\tAttribute Is Taxonomy (Funcionalidade)\tAttribute Name (Modelo)\tAttribute Value (Modelo)\tAttribute In Variations (Modelo)\tAttribute Is Visible (Modelo)\tAttribute Is Taxonomy (Modelo)\tAttribute Name (Quantidade)\tAttribute Value (Quantidade)\tAttribute In Variations (Quantidade)\tAttribute Is Visible (Quantidade)\tAttribute Is Taxonomy (Quantidade)\tAttribute Name (Sabor)\tAttribute Value (Sabor)\tAttribute In Variations (Sabor)\tAttribute Is Visible (Sabor)\tAttribute Is Taxonomy (Sabor)\tAttribute Name (Sabores)\tAttribute Value (Sabores)\tAttribute In Variations (Sabores)\tAttribute Is Visible (Sabores)\tAttribute Is Taxonomy (Sabores)\tAttribute Name (Tamanho)\tAttribute Value (Tamanho)\tAttribute In Variations (Tamanho)\tAttribute Is Visible (Tamanho)\tAttribute Is Taxonomy (Tamanho)\tAttribute Name (Tipo-de-manchas)\tAttribute Value (Tipo-de-manchas)\tAttribute In Variations (Tipo-de-manchas)\tAttribute Is Visible (Tipo-de-manchas)\tAttribute Is Taxonomy (Tipo-de-manchas)\tAttribute Name (Tipos)\tAttribute Value (Tipos)\tAttribute In Variations (Tipos)\tAttribute Is Visible (Tipos)\tAttribute Is Taxonomy (Tipos)\tAttribute Name (Unidades)\tAttribute Value (Unidades)\tAttribute In Variations (Unidades)\tAttribute Is Visible (Unidades)\tAttribute Is Taxonomy (Unidades)\tAttribute Name (Versao)\tAttribute Value (Versao)\tAttribute In Variations (Versao)\tAttribute Is Visible (Versao)\tAttribute Is Taxonomy (Versao)\tShipping Class\tURL\tTitle\tDescription\tFeatured\tURL\tProduct Type\tProduct visibility\tProduct Categories\tProduct Tags\tProduct Visibility\tStatus\tSlug\tTemplate\tParent Slug\tOrder\tWeight\tLength\tWidth\tHeight\tManage Stock\tButton Text\tBackorders\tTax Status\tTax Class\tProduct Image Gallery\tDefault Attributes\tProduct Attributes\tProduct Version\tVariation Description\tChildren"));

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="import_produtos_modelo.csv"');
        echo "\xEF\xBB\xBF";
        $out = fopen('php://output', 'w');
        fputcsv($out, $headers);
        fclose($out);
        exit;
    }

    public function importarProdutosIniciar(Request $request) {
        $auth = new AuthService();
        $auth->requerPerfis(['admin', 'vendedor', 'suporte', 'representante']);

        header('Content-Type: application/json; charset=UTF-8');

        @ini_set('max_execution_time', '0');
        @set_time_limit(0);
        @ini_set('memory_limit', '-1');
        if (function_exists('ignore_user_abort')) {
            @ignore_user_abort(true);
        }
        if (function_exists('session_write_close')) {
            @session_write_close();
        }

        if (!isset($_FILES['produtos_import_csv']) || empty($_FILES['produtos_import_csv']['tmp_name'])) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => __('admin.products.err_csv_not_sent', 'Arquivo CSV não enviado.')]);
            exit;
        }
        if (!empty($_FILES['produtos_import_csv']['error']) && $_FILES['produtos_import_csv']['error'] !== UPLOAD_ERR_OK) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => __('admin.products.err_csv_upload', 'Falha no upload do CSV.')]);
            exit;
        }

        $tmpUpload = (string) $_FILES['produtos_import_csv']['tmp_name'];
        $token = bin2hex(random_bytes(16));
        $csvPath = rtrim((string) sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'produtos_import_' . $token . '.csv';
        $statePath = rtrim((string) sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'produtos_import_' . $token . '.json';

        if (!@move_uploaded_file($tmpUpload, $csvPath)) {
            if (!@copy($tmpUpload, $csvPath)) {
                http_response_code(500);
                echo json_encode(['ok' => false, 'error' => __('admin.products.err_save_file', 'Não foi possível salvar o arquivo no servidor.')]);
                exit;
            }
        }

        $scan = $this->scanProdutosCsv($csvPath);
        if (!($scan['ok'] ?? false)) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => (string) ($scan['error'] ?? __('admin.products.err_csv_invalid', 'CSV inválido'))]);
            exit;
        }

        $state = [
            'token' => $token,
            'csv' => $csvPath,
            'delimiter' => (string) ($scan['delimiter'] ?? ','),
            'hasHeader' => (bool) ($scan['hasHeader'] ?? true),
            'header' => (is_array($scan['header'] ?? null) ? ($scan['header'] ?? null) : null),
            'total' => (int) ($scan['total'] ?? 0),
            'offset' => 0,
            'okCount' => 0,
            'failCount' => 0,
            'done' => false,
            'createdAt' => date('c'),
        ];
        @file_put_contents($statePath, json_encode($state));

        echo json_encode([
            'ok' => true,
            'token' => $token,
            'total' => $state['total'],
            'processed' => 0,
            'okCount' => 0,
            'failCount' => 0,
            'done' => false,
        ]);
        exit;
    }

    public function importarProdutosProcessar(Request $request) {
        $auth = new AuthService();
        $auth->requerPerfis(['admin', 'vendedor', 'suporte', 'representante']);

        header('Content-Type: application/json; charset=UTF-8');

        @ini_set('max_execution_time', '0');
        @set_time_limit(0);

        $pdo = \Config\Database::getConnection();
        $token = trim((string) ($request->getParam('token') ?? ''));
        $batchSize = (int) ($request->getParam('batch') ?? 300);
        if ($batchSize <= 0) $batchSize = 300;
        if ($batchSize > 1000) $batchSize = 1000;

        if ($token === '' || !preg_match('/^[a-f0-9]{32}$/', $token)) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => __('admin.products.err_invalid_token', 'Token inválido.')]);
            exit;
        }

        $statePath = rtrim((string) sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'produtos_import_' . $token . '.json';
        if (!is_file($statePath)) {
            http_response_code(404);
            echo json_encode(['ok' => false, 'error' => __('admin.products.err_import_not_found', 'Importação não encontrada (expirada).')]);
            exit;
        }

        $stateRaw = @file_get_contents($statePath);
        $state = is_string($stateRaw) ? json_decode($stateRaw, true) : null;
        if (!is_array($state)) {
            http_response_code(500);
            echo json_encode(['ok' => false, 'error' => __('admin.products.err_import_corrupted', 'Estado da importação corrompido.')]);
            exit;
        }

        if (!empty($state['done'])) {
            echo json_encode([
                'ok' => true,
                'token' => $token,
                'total' => (int) ($state['total'] ?? 0),
                'processed' => (int) ($state['offset'] ?? 0),
                'okCount' => (int) ($state['okCount'] ?? 0),
                'failCount' => (int) ($state['failCount'] ?? 0),
                'done' => true,
            ]);
            exit;
        }

        $csvPath = (string) ($state['csv'] ?? '');
        if ($csvPath === '' || !is_file($csvPath)) {
            http_response_code(404);
            echo json_encode(['ok' => false, 'error' => __('admin.products.err_csv_not_found', 'Arquivo CSV não encontrado no servidor.')]);
            exit;
        }

        $delimiter = (string) ($state['delimiter'] ?? ',');
        $hasHeader = (bool) ($state['hasHeader'] ?? true);
        $header = (is_array($state['header'] ?? null) ? ($state['header'] ?? null) : null);
        $offset = (int) ($state['offset'] ?? 0);
        if ($offset < 0) $offset = 0;

        $res = $this->processProdutosCsvBatch($pdo, $state, $csvPath, $delimiter, $hasHeader, $header, $offset, $batchSize);

        $state['offset'] = $offset + (int) ($res['processedNow'] ?? 0);
        $state['okCount'] = (int) ($state['okCount'] ?? 0) + (int) ($res['okNow'] ?? 0);
        $state['failCount'] = (int) ($state['failCount'] ?? 0) + (int) ($res['failNow'] ?? 0);
        $total = (int) ($state['total'] ?? 0);
        $processed = (int) ($state['offset'] ?? 0);
        $state['done'] = ($total > 0 && $processed >= $total) || (int) ($res['processedNow'] ?? 0) === 0;

        @file_put_contents($statePath, json_encode($state));

        if (!empty($state['done'])) {
            try { @unlink($csvPath); } catch (\Exception $e) {}
            try { @unlink($statePath); } catch (\Exception $e) {}
        }

        echo json_encode([
            'ok' => true,
            'token' => $token,
            'total' => $total,
            'processed' => $processed,
            'okCount' => (int) ($state['okCount'] ?? 0),
            'failCount' => (int) ($state['failCount'] ?? 0),
            'done' => (bool) ($state['done'] ?? false),
        ]);
        exit;
    }

    private function scanProdutosCsv(string $csvPath): array {
        $fh = @fopen($csvPath, 'r');
        if (!$fh) {
            return ['ok' => false, 'error' => __('admin.products.err_csv_read', 'Não foi possível ler o CSV.')];
        }

        $candidates = [',', ';', "\t"];
        $best = null;
        $bestDelim = ',';
        $bestCount = 0;
        foreach ($candidates as $d) {
            rewind($fh);
            $row = fgetcsv($fh, 0, $d);
            $cnt = is_array($row) ? count($row) : 0;
            if ($cnt > $bestCount) {
                $bestCount = $cnt;
                $best = $row;
                $bestDelim = $d;
            }
        }
        $first = is_array($best) ? $best : [];
        $delimiter = $bestDelim;

        $normalizeHeader = function($v) {
            $s = trim((string) $v);
            $s = preg_replace('/\s+/', ' ', $s);
            return $s;
        };

        $header = is_array($first) ? array_map($normalizeHeader, $first) : [];
        $hasHeader = !empty($header);
        if ($hasHeader) {
            $joined = strtolower(implode('|', $header));
            $hasSku = (strpos($joined, 'sku') !== false);
            $hasTitleOrName = (strpos($joined, 'title') !== false) || (strpos($joined, 'name') !== false) || (strpos($joined, 'nome') !== false);
            $hasId = (strpos($joined, 'id') !== false);
            if (!$hasSku || (!$hasTitleOrName && !$hasId)) {
                $hasHeader = false;
                $header = null;
                rewind($fh);
            }
        } else {
            rewind($fh);
        }

        $total = 0;
        while (($row = fgetcsv($fh, 0, $delimiter)) !== false) {
            if (!is_array($row) || count($row) < 2) {
                continue;
            }
            $total++;
        }
        fclose($fh);
        return ['ok' => true, 'delimiter' => $delimiter, 'hasHeader' => (bool) $hasHeader, 'header' => $header, 'total' => $total];
    }

    private function processProdutosCsvBatch(\PDO $pdo, array &$state, string $csvPath, string $delimiter, bool $hasHeader, ?array $header, int $offset, int $limit): array {
        $fh = @fopen($csvPath, 'r');
        if (!$fh) {
            return ['processedNow' => 0, 'okNow' => 0, 'failNow' => 0];
        }

        $normalizeHeader = function($v) {
            $s = trim((string) $v);
            $s = preg_replace('/\s+/', ' ', $s);
            return $s;
        };

        if ($hasHeader) {
            $hdrRow = fgetcsv($fh, 0, $delimiter);
            if ($header === null && is_array($hdrRow)) {
                $header = array_map($normalizeHeader, $hdrRow);
            }
        }

        $skipped = 0;
        while ($skipped < $offset && ($rowSkip = fgetcsv($fh, 0, $delimiter)) !== false) {
            $skipped++;
        }

        $processedNow = 0;
        $okNow = 0;
        $failNow = 0;

        $this->ensureImportRowStatusTable($pdo);

        // Tentar reprocessar variações pendentes de batches anteriores
        if (isset($state['pendingVariations']) && is_array($state['pendingVariations']) && !empty($state['pendingVariations'])) {
            $pending = $state['pendingVariations'];
            $state['pendingVariations'] = [];
            foreach ($pending as $rowKey => $assoc) {
                if (!is_array($assoc)) continue;
                try {
                    $this->processProdutoAssocRow($pdo, $assoc);
                    if (is_string($rowKey) && $rowKey !== '') {
                        $this->markImportRowOk($pdo, 'produtos', $rowKey);
                    }
                    $okNow++;
                } catch (\Exception $e) {
                    // Continua pendente
                    if (is_string($rowKey) && $rowKey !== '') {
                        $state['pendingVariations'][$rowKey] = $assoc;
                    }
                }
            }
        }

        while ($processedNow < $limit && ($row = fgetcsv($fh, 0, $delimiter)) !== false) {
            if (!is_array($row) || count($row) < 2) {
                continue;
            }

            $assoc = [];
            if ($hasHeader && is_array($header)) {
                foreach ($header as $i => $k) {
                    if ($k === '') continue;
                    $assoc[$k] = array_key_exists($i, $row) ? (string) $row[$i] : '';
                }
            } else {
                foreach ($row as $i => $v) {
                    $assoc[(string) $i] = (string) $v;
                }
            }

            $isRowEmpty = true;
            foreach ($assoc as $v) {
                if (trim((string) $v) !== '') {
                    $isRowEmpty = false;
                    break;
                }
            }
            if ($isRowEmpty) {
                // Linha vazia no CSV: não é erro, apenas pular
                $processedNow++;
                continue;
            }

            $rowKey = $this->getProdutoImportRowKey($assoc);
            if ($rowKey !== '' && $this->isImportRowOk($pdo, 'produtos', $rowKey)) {
                $okNow++;
                $processedNow++;
                continue;
            }
            try {
                $this->processProdutoAssocRow($pdo, $assoc);
                if ($rowKey !== '') {
                    $this->markImportRowOk($pdo, 'produtos', $rowKey);
                }
                $okNow++;
            } catch (\Exception $e) {
                $msg = $e->getMessage();
                $isPendingParent = (strpos($msg, 'Variação sem vínculo do produto pai') !== false);

                if ($isPendingParent && $rowKey !== '') {
                    // Guardar para tentar novamente em próximos batches (pai pode vir depois)
                    if (!isset($state['pendingVariations']) || !is_array($state['pendingVariations'])) {
                        $state['pendingVariations'] = [];
                    }
                    $state['pendingVariations'][$rowKey] = $assoc;
                } else {
                    if ($rowKey !== '') {
                        $this->markImportRowFail($pdo, 'produtos', $rowKey, $msg);
                    }
                    $failNow++;
                }
            }
            $processedNow++;
        }

        // Se acabou o arquivo (último batch), tentar reprocessar pendências uma última vez.
        // NOTA: aqui não sabemos com certeza se é o último batch, mas se processou menos que o limite,
        // geralmente significa EOF.
        if ($processedNow < $limit && isset($state['pendingVariations']) && is_array($state['pendingVariations']) && !empty($state['pendingVariations'])) {
            $pending = $state['pendingVariations'];
            $state['pendingVariations'] = [];
            foreach ($pending as $rowKey => $assoc) {
                if (!is_array($assoc)) continue;
                try {
                    $this->processProdutoAssocRow($pdo, $assoc);
                    if (is_string($rowKey) && $rowKey !== '') {
                        $this->markImportRowOk($pdo, 'produtos', $rowKey);
                    }
                    $okNow++;
                } catch (\Exception $e) {
                    // Agora sim: marca como falha definitiva
                    if (is_string($rowKey) && $rowKey !== '') {
                        $this->markImportRowFail($pdo, 'produtos', $rowKey, $e->getMessage());
                    }
                    $failNow++;
                }
            }
        }

        fclose($fh);
        return ['processedNow' => $processedNow, 'okNow' => $okNow, 'failNow' => $failNow];
    }

    private function getProdutoImportRowKey(array $assoc): string {
        $sku = strtolower(trim((string) $this->assocGetAny($assoc, ['Sku', 'SKU', 'sku'])));
        $idExt = trim((string) $this->assocGetAny($assoc, ['ID', 'Id', 'id', 'product_id', 'produto_id']));
        $slug = strtolower(trim((string) $this->assocGetAny($assoc, ['Slug', 'slug', 'post_name'])));

        if ($sku !== '') return 'sku:' . $sku;
        if ($idExt !== '') return 'id:' . $idExt;
        if ($slug !== '') return 'slug:' . $slug;
        return '';
    }

    private function ensureImportRowStatusTable(\PDO $pdo): void {
        try {
            $st = $pdo->prepare('SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ? LIMIT 1');
            $st->execute(['import_row_status']);
            $ok = (bool) $st->fetchColumn();
            if ($ok) return;
        } catch (\Exception $e) {
        }

        try {
            $pdo->exec("CREATE TABLE IF NOT EXISTS import_row_status (
                id INT AUTO_INCREMENT PRIMARY KEY,
                import_type VARCHAR(40) NOT NULL,
                row_key VARCHAR(191) NOT NULL,
                status VARCHAR(10) NOT NULL,
                attempts INT NOT NULL DEFAULT 0,
                last_error TEXT NULL,
                ok_at DATETIME NULL,
                fail_at DATETIME NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uk_import_row (import_type, row_key),
                KEY idx_import_type_status (import_type, status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        } catch (\Exception $e) {
        }
    }

    private function isImportRowOk(\PDO $pdo, string $type, string $rowKey): bool {
        try {
            $st = $pdo->prepare('SELECT status FROM import_row_status WHERE import_type = :t AND row_key = :k LIMIT 1');
            $st->execute([':t' => $type, ':k' => $rowKey]);
            $s = strtolower((string) ($st->fetchColumn() ?: ''));
            return $s === 'ok';
        } catch (\Exception $e) {
            return false;
        }
    }

    private function markImportRowOk(\PDO $pdo, string $type, string $rowKey): void {
        try {
            $st = $pdo->prepare('INSERT INTO import_row_status (import_type, row_key, status, attempts, ok_at) VALUES (:t,:k,\'ok\',1,NOW()) ON DUPLICATE KEY UPDATE status=\'ok\', attempts=attempts+1, last_error=NULL, ok_at=NOW(), updated_at=NOW()');
            $st->execute([':t' => $type, ':k' => $rowKey]);
        } catch (\Exception $e) {
        }
    }

    private function markImportRowFail(\PDO $pdo, string $type, string $rowKey, string $error): void {
        $error = trim((string) $error);
        if (strlen($error) > 2000) {
            $error = substr($error, 0, 2000);
        }
        try {
            $st = $pdo->prepare('INSERT INTO import_row_status (import_type, row_key, status, attempts, last_error, fail_at) VALUES (:t,:k,\'fail\',1,:e,NOW()) ON DUPLICATE KEY UPDATE status=\'fail\', attempts=attempts+1, last_error=:e, fail_at=NOW(), updated_at=NOW()');
            $st->execute([':t' => $type, ':k' => $rowKey, ':e' => $error]);
        } catch (\Exception $e) {
        }
    }

    private function parseMoneyCsv(string $raw): float {
        $raw = trim((string) $raw);
        if ($raw === '') return 0.0;
        $num = str_replace(['R$', 'USD', 'BRL', '$'], '', $raw);
        $num = preg_replace('/\s+/', '', (string) $num);
        if (strpos($num, ',') !== false && strpos($num, '.') !== false) {
            $num = str_replace('.', '', $num);
            $num = str_replace(',', '.', $num);
        } elseif (strpos($num, ',') !== false) {
            $num = str_replace(',', '.', $num);
        }
        return is_numeric($num) ? (float) $num : 0.0;
    }

    private function processProdutoAssocRow(\PDO $pdo, array $row): void {
        $getAny = function(array $keys) use ($row) {
            return $this->assocGetAny($row, $keys);
        };

        $idExt = $getAny(['ID', 'Id', 'id', 'product_id', 'produto_id']);
        $typeRaw = strtolower(trim((string) $getAny(['Product Type', 'product_type', 'Type', 'type', 'tipo'])));
        $sku = $getAny(['Sku', 'SKU', 'sku']);
        $title = $getAny(['Title', 'title', 'Name', 'name', 'nome', 'product_name']);
        $publishedRaw = strtolower(trim((string) $getAny(['Published', 'published'])));
        $statusFromCsv = strtolower(trim((string) $getAny(['Status', 'status'])));
        $manageStockRaw = strtolower(trim((string) $getAny(['Manage Stock', 'manage_stock', 'controla_estoque'])));
        $dateRaw = trim((string) $getAny(['Date', 'date', 'created_at', 'published_at']));
        $excerpt = $getAny(['Excerpt', 'excerpt', 'Short description', 'short_description', 'Descricao curta', 'descricao_curta']);
        $content = $getAny(['Content', 'content', 'Description', 'description', 'Descricao', 'descricao']);
        $slug = $getAny(['Slug', 'slug', 'post_name']);

        $regularPrice = $this->parseMoneyCsv($getAny(['Regular Price', 'Regular price', 'regular_price', 'preco_regular', 'Price', 'price', 'preco', 'valor']));
        $salePrice = $this->parseMoneyCsv($getAny(['Sale Price', 'Sale price', 'sale_price', 'preco_promocao']));
        $price = ($regularPrice > 0 ? $regularPrice : ($salePrice > 0 ? $salePrice : 0));

        $stockRaw = $getAny(['Stock', 'stock', 'Estoque', 'estoque']);
        $stock = (int) ($stockRaw !== '' ? $stockRaw : 0);
        $stockStatus = strtolower($getAny(['Stock Status', 'stock_status']));
        $weight = (float) str_replace(',', '.', $getAny(['Weight (kg)', 'Weight', 'weight', 'peso']));
        $length = (float) str_replace(',', '.', $getAny(['Length (cm)', 'Length', 'length', 'comprimento']));
        $width = (float) str_replace(',', '.', $getAny(['Width (cm)', 'Width', 'width', 'largura']));
        $height = (float) str_replace(',', '.', $getAny(['Height (cm)', 'Height', 'height', 'altura']));
        $statusRaw = ($statusFromCsv !== '' ? $statusFromCsv : $publishedRaw);

        $imagesRaw = $getAny(['URL', 'url', 'Product Image Gallery', 'product_image_gallery', 'Images', 'images', 'Product Image', 'product_image']);
        $tagsRaw = $getAny(['Product Tags', 'product_tags', 'Tags', 'tags']);
        $catsRaw = $getAny(['Product Categories', 'product_categories', 'Categories', 'categories', 'Categoria', 'categoria']);
        $attrsRaw = $getAny(['Product Attributes', 'product_attributes', 'Attributes', 'attributes', 'Default Attributes', 'default_attributes']);
        $childrenRaw = $getAny(['Children', 'children', 'Variations', 'variations', 'Variation Description', 'variation_description']);

        $parentSku = trim((string) $getAny(['Parent SKU', 'parent_sku', 'Parent', 'parent', 'Parent product SKU', 'parent_product_sku']));
        $parentIdExt = trim((string) $getAny(['Parent product ID', 'parent_product_id', 'Parent ID', 'parent_id', 'Parent Product ID']));

        if ($parentSku === '0') {
            $parentSku = '';
        }
        if ($parentIdExt !== '' && ctype_digit($parentIdExt) && (int) $parentIdExt === 0) {
            $parentIdExt = '';
        }

        $toJsonList = function($raw): string {
            $raw = trim((string) $raw);
            if ($raw === '') return '';
            if ($raw[0] === '[' || $raw[0] === '{') {
                return $raw;
            }
            $parts = preg_split('/[\|,]/', $raw);
            $items = [];
            foreach (($parts ?: []) as $p) {
                $p = trim((string) $p);
                if ($p === '') continue;
                $items[] = $p;
            }
            if (empty($items)) return '';
            $items = array_values(array_unique($items));
            return json_encode($items, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        };

        if (trim((string) $tagsRaw) !== '') {
            $tagsRaw = $toJsonList($tagsRaw);
        }
        if (trim((string) $imagesRaw) !== '') {
            $imagesRaw = $toJsonList($imagesRaw);
        }
        if (trim((string) $childrenRaw) !== '') {
            $childrenRaw = $toJsonList($childrenRaw);
        }

        $extractFirstImageUrl = function($rawOrJson): string {
            $s = trim((string) $rawOrJson);
            if ($s === '') return '';

            if ($s[0] === '[' || $s[0] === '{') {
                $decoded = json_decode($s, true);
                if (is_array($decoded)) {
                    if (array_is_list($decoded)) {
                        $first = (string) ($decoded[0] ?? '');
                        $first = trim($first);
                        return $first;
                    }
                    $first = (string) (reset($decoded) ?: '');
                    $first = trim($first);
                    return $first;
                }
            }

            $first = trim((string) preg_split('/[\|,]/', $s)[0]);
            $first = trim($first, " \t\n\r\0\x0B\"'[]");
            return $first;
        };

        // Campo Product Attributes do Woo pode vir como PHP serialized (a:...), que NÃO é JSON.
        // Para evitar erro 4025 em colunas JSON, sempre preferir gerar JSON válido a partir das colunas Attribute Name/Value.
        $attrsRawTrim = trim((string) $attrsRaw);
        $attrsRawIsJsonish = ($attrsRawTrim !== '' && ($attrsRawTrim[0] === '[' || $attrsRawTrim[0] === '{'));
        if ($attrsRawTrim === '' || !$attrsRawIsJsonish) {
            $attrs = [];
            foreach ($row as $k => $v) {
                $k = trim((string) $k);
                if ($k === '') continue;
                if (!preg_match('/^Attribute Name\s*\((.+)\)$/i', $k, $m)) {
                    continue;
                }
                $code = trim((string) ($m[1] ?? ''));
                if ($code === '') continue;

                $name = trim((string) $v);
                if ($name === '') {
                    $name = $code;
                }

                $value = (string) $this->assocGetAny($row, [
                    'Attribute Value (' . $code . ')',
                    'Attribute value (' . $code . ')',
                ]);
                $value = trim($value);

                $inVar = strtolower(trim((string) $this->assocGetAny($row, [
                    'Attribute In Variations (' . $code . ')',
                    'Attribute in variations (' . $code . ')',
                ])));
                $isVisible = strtolower(trim((string) $this->assocGetAny($row, [
                    'Attribute Is Visible (' . $code . ')',
                    'Attribute is visible (' . $code . ')',
                ])));
                $isTax = strtolower(trim((string) $this->assocGetAny($row, [
                    'Attribute Is Taxonomy (' . $code . ')',
                    'Attribute is taxonomy (' . $code . ')',
                ])));

                $attrs[] = [
                    'code' => $code,
                    'name' => $name,
                    'value' => $value,
                    'in_variations' => ($inVar === '1' || $inVar === 'yes' || $inVar === 'true'),
                    'visible' => ($isVisible === '1' || $isVisible === 'yes' || $isVisible === 'true'),
                    'taxonomy' => ($isTax === '1' || $isTax === 'yes' || $isTax === 'true'),
                ];
            }

            if (!empty($attrs)) {
                $attrsRaw = json_encode($attrs, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            } else {
                $attrsRaw = '';
            }
        }

        $catsRaw = trim((string) $catsRaw);
        if ($catsRaw !== '') {
            $parts = preg_split('/\|/', $catsRaw);
            $normalized = [];
            foreach (($parts ?: []) as $p) {
                $p = trim((string) $p);
                if ($p === '') continue;
                $levels = preg_split('/\s*>\s*/', $p);
                $last = trim((string) ($levels ? end($levels) : $p));
                if ($last !== '') {
                    $normalized[] = $last;
                }
            }
            if (!empty($normalized)) {
                $catsRaw = implode('|', $normalized);
            }
        }

        if ($sku === '' && $title === '' && $idExt === '') {
            throw new \RuntimeException('Linha vazia');
        }

        $cols = $this->getTableColumns($pdo, 'produtos');
        if (empty($cols)) {
            throw new \RuntimeException('Tabela produtos não encontrada');
        }

        $pickCol = function(array $cands) use ($cols): string {
            foreach ($cands as $c) {
                if (in_array($c, $cols, true)) return $c;
            }
            return '';
        };

        $colName = $pickCol(['name', 'nome', 'titulo']);
        $colSku = $pickCol(['sku']);
        $colSlug = $pickCol(['slug']);
        $colDesc = $pickCol(['description', 'descricao', 'content']);
        $colShort = $pickCol(['short_description', 'descricao_curta', 'excerpt']);
        $colPrice = $pickCol(['price', 'preco', 'valor']);
        $colRegular = $pickCol(['regular_price']);
        $colSale = $pickCol(['sale_price', 'preco_promocao']);
        $colStock = $pickCol(['stock', 'estoque']);
        $colActive = $pickCol(['active', 'ativo']);
        $colFeatured = '';
        $colWeight = $pickCol(['weight', 'peso']);
        $colLength = $pickCol(['length', 'comprimento']);
        $colWidth = $pickCol(['width', 'largura']);
        $colHeight = $pickCol(['height', 'altura']);
        $colImages = $pickCol(['images']);
        $colTags = $pickCol(['tags']);
        $colAttributes = $pickCol(['attributes']);
        $colVariations = $pickCol(['variations']);
        $colStatus = $pickCol(['status']);
        $colType = $pickCol(['type', 'tipo']);

        $colControlaEstoque = $pickCol(['controla_estoque', 'manage_stock']);
        $colCreatedAt = $pickCol(['created_at']);
        $colPublishedAt = $pickCol(['published_at']);

        $manageStock = null;
        if ($colControlaEstoque !== '' && $manageStockRaw !== '') {
            if ($manageStockRaw === '1' || $manageStockRaw === 'yes' || $manageStockRaw === 'true' || $manageStockRaw === 'sim') {
                $manageStock = 1;
            } elseif ($manageStockRaw === '0' || $manageStockRaw === 'no' || $manageStockRaw === 'false' || $manageStockRaw === 'nao' || $manageStockRaw === 'não') {
                $manageStock = 0;
            }
        }

        $dateSql = '';
        if ($dateRaw !== '') {
            $ts = strtotime($dateRaw);
            if ($ts !== false) {
                $dateSql = date('Y-m-d H:i:s', $ts);
            }
        }

        $colCategoriaId = $pickCol(['categoria_id', 'category_id']);
        $colCategoria = $pickCol(['categoria', 'category']);
        $colFoto = $pickCol(['foto_principal', 'image', 'imagem', 'featured_image']);

        if ($slug === '' && $title !== '') {
            $slug = strtolower(trim((string) $title));
            $slug = preg_replace('/\s+/', '-', $slug);
            $slug = preg_replace('/[^a-z0-9\-]/', '', $slug);
        }

        $isParentRow = ($parentSku === '' && $parentIdExt === '');
        if ($isParentRow) {
            $newPrice = ($price > 0 ? $price : ($regularPrice > 0 ? $regularPrice : ($salePrice > 0 ? $salePrice : 0)));
            if ($newPrice <= 0) {
                throw new \RuntimeException('Preço zero (produto ignorado)');
            }
        }

        if (trim((string) $sku) === '') {
            if (trim((string) $idExt) !== '') {
                $sku = 'imp-' . preg_replace('/\s+/', '', (string) $idExt);
            } elseif (trim((string) $slug) !== '') {
                $sku = 'imp-' . (string) $slug;
            } elseif (trim((string) $title) !== '') {
                $sku = 'imp-' . substr(md5((string) $title), 0, 12);
            }
            $sku = substr((string) $sku, 0, 100);
        }

        $categoriaId = 0;
        if ($colCategoriaId !== '' && $catsRaw !== '') {
            // Categorias podem vir como lista (|) e/ou hierarquia (>)
            $firstCat = trim((string) preg_split('/[\|,]/', (string) $catsRaw)[0]);
            if ($firstCat !== '') {
                try {
                    $st = $pdo->query('SHOW TABLES LIKE "categorias"');
                    $hasCatTable = (bool) ($st && $st->fetchColumn());
                } catch (\Exception $e) {
                    $hasCatTable = false;
                }
                if (!empty($hasCatTable)) {
                    $catSlug = strtolower(trim((string) $firstCat));
                    $catSlug = preg_replace('/\s+/', '-', $catSlug);
                    $catSlug = preg_replace('/[^a-z0-9\-]/', '', $catSlug);
                    try {
                        $stFind = $pdo->prepare('SELECT id FROM categorias WHERE LOWER(slug) = LOWER(?) OR LOWER(nome) = LOWER(?) ORDER BY id DESC LIMIT 1');
                        $stFind->execute([(string) $catSlug, (string) $firstCat]);
                        $categoriaId = (int) ($stFind->fetchColumn() ?: 0);
                    } catch (\Exception $e) {
                        $categoriaId = 0;
                    }
                }
            }
        }

        $produtoId = 0;
        try {
            if ($sku !== '' && $colSku !== '') {
                $st = $pdo->prepare('SELECT id FROM produtos WHERE ' . $colSku . ' = :sku LIMIT 1');
                $st->execute([':sku' => $sku]);
                $produtoId = (int) ($st->fetchColumn() ?: 0);
            }
            if ($produtoId <= 0 && $idExt !== '' && ctype_digit($idExt)) {
                $st = $pdo->prepare('SELECT id FROM produtos WHERE id = :id LIMIT 1');
                $st->execute([':id' => (int) $idExt]);
                $produtoId = (int) ($st->fetchColumn() ?: 0);
            }
        } catch (\Exception $e) {
            $produtoId = 0;
        }

        $active = null;
        if ($colActive !== '') {
            if ($publishedRaw === '1' || $publishedRaw === 'yes' || $publishedRaw === 'true' || $publishedRaw === 'publish' || $publishedRaw === 'published' || $publishedRaw === 'ativo' || $publishedRaw === 'active') {
                $active = 1;
            } elseif ($publishedRaw === '0' || $publishedRaw === 'no' || $publishedRaw === 'false' || $publishedRaw === 'draft' || $publishedRaw === 'rascunho' || $publishedRaw === 'inativo' || $publishedRaw === 'inactive') {
                $active = 0;
            }
        }

        if ($statusRaw === '') {
            $statusRaw = $publishedRaw;
        }
        if (($statusRaw === '1' || $statusRaw === '0' || $statusRaw === 'yes' || $statusRaw === 'no' || $statusRaw === 'true' || $statusRaw === 'false') && $active !== null) {
            $statusRaw = ($active === 1) ? 'publish' : 'draft';
        }

        if ($stockStatus === 'outofstock' && $stock <= 0) {
            $stock = 0;
        }

        $featured = null;

        $isVariationRow = ($typeRaw === 'variation' || $typeRaw === 'variacao' || $typeRaw === 'variação');
        if (!$isVariationRow && ($parentSku !== '' || ($parentIdExt !== '' && ctype_digit($parentIdExt)))) {
            $isVariationRow = true;
        }

        if ($isVariationRow) {
            if (!$this->tableExists($pdo, 'produto_variacoes')) {
                throw new \RuntimeException('CSV possui Type=variation, mas schema de variações (produto_variacoes) não existe');
            }

            $parentProdutoId = 0;
            if ($parentSku !== '') {
                $stP = $pdo->prepare('SELECT id FROM produtos WHERE sku = :sku LIMIT 1');
                $stP->execute([':sku' => $parentSku]);
                $parentProdutoId = (int) ($stP->fetchColumn() ?: 0);
            }
            if ($parentProdutoId <= 0 && $parentIdExt !== '' && ctype_digit($parentIdExt)) {
                $stP = $pdo->prepare('SELECT id FROM produtos WHERE id = :id LIMIT 1');
                $stP->execute([':id' => (int) $parentIdExt]);
                $parentProdutoId = (int) ($stP->fetchColumn() ?: 0);
            }

            if ($parentProdutoId <= 0 && $parentIdExt !== '' && ctype_digit($parentIdExt)) {
                // Parent Product ID do Woo não é o mesmo ID interno do nosso banco.
                // Resolver via produto_meta (onde salvamos o CSV inteiro, incluindo coluna ID).
                if ($this->tableExists($pdo, 'produto_meta')) {
                    try {
                        $stPM = $pdo->prepare("SELECT produto_id FROM produto_meta WHERE meta_key IN ('ID','Id','id','product_id','produto_id','woo_id','external_id') AND meta_value = :v ORDER BY produto_id DESC LIMIT 1");
                        $stPM->execute([':v' => (string) $parentIdExt]);
                        $parentProdutoId = (int) ($stPM->fetchColumn() ?: 0);
                    } catch (\Exception $e) {
                        $parentProdutoId = 0;
                    }
                }
            }

            if ($parentProdutoId <= 0) {
                $findParents = function(string $sql, array $params) use ($pdo): array {
                    $st = $pdo->prepare($sql);
                    $st->execute($params);
                    return $st->fetchAll(\PDO::FETCH_ASSOC) ?: [];
                };

                $typeCol = $colType;
                $typeWhere = ($typeCol !== '' ? (' AND LOWER(COALESCE(p.' . $typeCol . ", '')) = 'variable' ") : '');

                $skuPrefix = '';
                $skuTrim = trim((string) $sku);
                if ($skuTrim !== '') {
                    $parts = preg_split('/[-_\s]+/', $skuTrim);
                    $skuPrefix = trim((string) ($parts[0] ?? ''));
                }

                $namePrefix = '';
                $t = trim((string) $title);
                if ($t !== '') {
                    $namePrefix = (string) preg_split('/\s[-–—]\s|\s:\s/', $t)[0];
                    $namePrefix = trim($namePrefix);
                }

                $cands = [];
                if ($skuPrefix !== '') {
                    $sql = 'SELECT p.id, p.sku, ' . ($colName !== '' ? ('p.' . $colName . ' AS nome') : "'' AS nome")
                        . ' FROM produtos p WHERE 1=1'
                        . $typeWhere
                        . ' AND p.sku LIKE :pref ORDER BY LENGTH(p.sku) DESC, p.id DESC LIMIT 5';
                    $cands = $findParents($sql, [':pref' => $skuPrefix . '%']);
                }

                if (count($cands) !== 1 && $namePrefix !== '') {
                    $sql = 'SELECT p.id, p.sku, ' . ($colName !== '' ? ('p.' . $colName . ' AS nome') : "'' AS nome")
                        . ' FROM produtos p WHERE 1=1'
                        . $typeWhere
                        . ($colName !== '' ? (' AND p.' . $colName . ' LIKE :nm ') : ' AND 1=0 ')
                        . ' ORDER BY p.id DESC LIMIT 5';
                    $cands = $findParents($sql, [':nm' => $namePrefix . '%']);
                }

                if (count($cands) === 1) {
                    $parentProdutoId = (int) ($cands[0]['id'] ?? 0);
                } elseif (count($cands) > 1) {
                    $hint = [];
                    foreach ($cands as $c) {
                        $hint[] = 'id=' . (int) ($c['id'] ?? 0) . ' sku=' . (string) ($c['sku'] ?? '') . ' nome=' . (string) ($c['nome'] ?? '');
                    }
                    throw new \RuntimeException('Variação ambígua: não foi possível identificar produto pai. Candidatos: ' . implode(' | ', $hint));
                }
            }

            if ($parentProdutoId <= 0) {
                throw new \RuntimeException('Variação sem vínculo do produto pai (faltando coluna Parent SKU/Parent product ID no CSV)');
            }

            $variationAttrs = [];
            foreach ($row as $k => $v) {
                $k = trim((string) $k);
                if ($k === '') continue;
                if (!preg_match('/^Attribute Value\s*\((.+)\)$/i', $k, $m)) {
                    continue;
                }
                $code = trim((string) ($m[1] ?? ''));
                if ($code === '') continue;

                $inVar = strtolower(trim((string) $this->assocGetAny($row, [
                    'Attribute In Variations (' . $code . ')',
                    'Attribute in variations (' . $code . ')',
                ])));
                $isInVar = ($inVar === '1' || $inVar === 'yes' || $inVar === 'true' || $inVar === 'sim');
                if (!$isInVar) continue;

                $val = trim((string) $v);
                if ($val === '' || $val === 'no') continue;

                $name = trim((string) $this->assocGetAny($row, [
                    'Attribute Name (' . $code . ')',
                    'Attribute name (' . $code . ')',
                ]));
                if ($name === '') {
                    $name = $code;
                }

                $variationAttrs[] = [
                    'code' => $code,
                    'name' => $name,
                    'value' => $val,
                ];
            }

            $skuTrimVar = trim((string) $sku);
            $skuLooksInvalid = false;
            if ($skuTrimVar === '') {
                $skuLooksInvalid = true;
            } elseif (preg_match('/\s/', $skuTrimVar)) {
                // SKU com espaço costuma ser atributo/nome, não um SKU real
                $skuLooksInvalid = true;
            } elseif (preg_match('/^\d+$/', $skuTrimVar) && strlen($skuTrimVar) <= 3) {
                // Valores muito curtos só numéricos (ex: "9") tendem a ser coluna deslocada
                $skuLooksInvalid = true;
            } elseif (!preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{1,}$/', $skuTrimVar)) {
                // Regras mínimas de SKU: sem espaços e com chars comuns
                $skuLooksInvalid = true;
            }

            if ($skuLooksInvalid) {
                $seed = (string) $parentProdutoId
                    . '|' . trim((string) $idExt)
                    . '|' . trim((string) $title)
                    . '|' . (string) $regularPrice
                    . '|' . (string) $salePrice
                    . '|' . (string) $stock
                    . '|' . trim((string) $imagesRaw);
                $sku = 'var-' . (int) $parentProdutoId . '-' . substr(md5($seed), 0, 12);
                $sku = substr((string) $sku, 0, 120);
            }

            $stV = $pdo->prepare('SELECT id FROM produto_variacoes WHERE produto_id = :pid AND sku = :sku LIMIT 1');
            $stV->execute([':pid' => (int) $parentProdutoId, ':sku' => (string) $sku]);
            $varId = (int) ($stV->fetchColumn() ?: 0);

            $sqlCols = $this->getTableColumns($pdo, 'produto_variacoes');
            $set = [];
            $paramsV = [':pid' => (int) $parentProdutoId, ':sku' => (string) $sku];
            if (in_array('price_override', $sqlCols, true)) { $set[] = 'price_override = :po'; $paramsV[':po'] = ($price > 0 ? $price : null); }
            if (in_array('stock', $sqlCols, true)) { $set[] = 'stock = :st'; $paramsV[':st'] = (int) $stock; }
            if (in_array('ativo', $sqlCols, true)) { $set[] = 'ativo = :at'; $paramsV[':at'] = ($active !== null ? (int) $active : 1); }
            if (in_array('updated_at', $sqlCols, true)) { $set[] = 'updated_at = NOW()'; }

            if ($varId > 0) {
                if (!empty($set)) {
                    $stUpV = $pdo->prepare('UPDATE produto_variacoes SET ' . implode(', ', $set) . ' WHERE id = :id');
                    $paramsV[':id'] = (int) $varId;
                    $stUpV->execute($paramsV);
                }
            } else {
                $colsInsV = ['produto_id', 'sku'];
                $valsInsV = [':pid', ':sku'];
                if (in_array('price_override', $sqlCols, true)) { $colsInsV[] = 'price_override'; $valsInsV[] = ':po'; }
                if (in_array('stock', $sqlCols, true)) { $colsInsV[] = 'stock'; $valsInsV[] = ':st'; }
                if (in_array('ativo', $sqlCols, true)) { $colsInsV[] = 'ativo'; $valsInsV[] = ':at'; }
                if (in_array('created_at', $sqlCols, true)) { $colsInsV[] = 'created_at'; $valsInsV[] = 'NOW()'; }
                if (in_array('updated_at', $sqlCols, true)) { $colsInsV[] = 'updated_at'; $valsInsV[] = 'NOW()'; }

                $stInV = $pdo->prepare('INSERT INTO produto_variacoes (' . implode(', ', $colsInsV) . ') VALUES (' . implode(', ', $valsInsV) . ')');
                $paramsV[':po'] = ($price > 0 ? $price : null);
                $paramsV[':st'] = (int) $stock;
                $paramsV[':at'] = ($active !== null ? (int) $active : 1);
                $stInV->execute($paramsV);
                $varId = (int) $pdo->lastInsertId();
            }

            if ($varId > 0 && !empty($variationAttrs)) {
                if ($this->tableExists($pdo, 'variacao_tipos') && $this->tableExists($pdo, 'variacao_opcoes') && $this->tableExists($pdo, 'produto_atributos') && $this->tableExists($pdo, 'produto_variacao_itens')) {
                    foreach ($variationAttrs as $a) {
                        $tipoNome = (string) ($a['name'] ?? '');
                        $tipoSlug = strtolower(trim((string) ($a['code'] ?? $tipoNome)));
                        $tipoSlug = preg_replace('/\s+/', '-', $tipoSlug);
                        $tipoSlug = preg_replace('/[^a-z0-9\-]/', '', $tipoSlug);
                        if ($tipoSlug === '') continue;

                        $stT = $pdo->prepare('SELECT id FROM variacao_tipos WHERE slug = ? LIMIT 1');
                        $stT->execute([$tipoSlug]);
                        $tipoId = (int) ($stT->fetchColumn() ?: 0);
                        if ($tipoId <= 0) {
                            $stInsT = $pdo->prepare('INSERT INTO variacao_tipos (nome, slug, ativo, created_at, updated_at) VALUES (?, ?, 1, NOW(), NOW())');
                            $stInsT->execute([$tipoNome !== '' ? $tipoNome : $tipoSlug, $tipoSlug]);
                            $tipoId = (int) $pdo->lastInsertId();
                        }

                        if ($tipoId > 0) {
                            $stPA = $pdo->prepare('INSERT IGNORE INTO produto_atributos (produto_id, tipo_id, created_at, updated_at) VALUES (?, ?, NOW(), NOW())');
                            $stPA->execute([(int) $parentProdutoId, (int) $tipoId]);

                            $optVal = trim((string) ($a['value'] ?? ''));
                            $optSlug = strtolower($optVal);
                            $optSlug = preg_replace('/\s+/', '-', $optSlug);
                            $optSlug = preg_replace('/[^a-z0-9\-]/', '', $optSlug);
                            if ($optSlug === '') {
                                $optSlug = substr(md5($optVal), 0, 12);
                            }

                            $stO = $pdo->prepare('SELECT id FROM variacao_opcoes WHERE tipo_id = ? AND slug = ? LIMIT 1');
                            $stO->execute([(int) $tipoId, (string) $optSlug]);
                            $opcaoId = (int) ($stO->fetchColumn() ?: 0);
                            if ($opcaoId <= 0) {
                                $stInsO = $pdo->prepare('INSERT INTO variacao_opcoes (tipo_id, valor, slug, ordem, ativo, created_at, updated_at) VALUES (?, ?, ?, 0, 1, NOW(), NOW())');
                                $stInsO->execute([(int) $tipoId, $optVal !== '' ? $optVal : $optSlug, (string) $optSlug]);
                                $opcaoId = (int) $pdo->lastInsertId();
                            }

                            if ($opcaoId > 0) {
                                $stVI = $pdo->prepare('INSERT INTO produto_variacao_itens (produto_variacao_id, tipo_id, opcao_id, created_at, updated_at) VALUES (?, ?, ?, NOW(), NOW()) ON DUPLICATE KEY UPDATE opcao_id = VALUES(opcao_id), updated_at = NOW()');
                                $stVI->execute([(int) $varId, (int) $tipoId, (int) $opcaoId]);
                            }
                        }
                    }
                }
            }
            return;
        }

        if ($produtoId > 0) {
            $existing = [];
            try {
                $stCur = $pdo->prepare('SELECT * FROM produtos WHERE id = :id LIMIT 1');
                $stCur->execute([':id' => (int) $produtoId]);
                $existing = $stCur->fetch(\PDO::FETCH_ASSOC) ?: [];
            } catch (\Exception $e) {
                $existing = [];
            }

            $isEmpty = function($v): bool {
                if ($v === null) return true;
                if (is_string($v)) return trim($v) === '';
                return false;
            };

            $isZeroish = function($v): bool {
                if ($v === null) return false;
                if (is_string($v)) {
                    $vv = trim($v);
                    if ($vv === '') return false;
                    if (!is_numeric($vv)) return false;
                    return ((float) $vv) == 0.0;
                }
                if (is_int($v) || is_float($v)) {
                    return ((float) $v) == 0.0;
                }
                return false;
            };

            $set = [];
            $params = [':id' => (int) $produtoId];

            if ($colName !== '' && $title !== '' && (!array_key_exists($colName, $existing) || $isEmpty($existing[$colName] ?? null))) { $set[] = $colName . ' = :name'; $params[':name'] = $title; }
            if ($colSku !== '' && $sku !== '' && (!array_key_exists($colSku, $existing) || $isEmpty($existing[$colSku] ?? null))) { $set[] = $colSku . ' = :sku'; $params[':sku'] = $sku; }
            if ($colSlug !== '' && $slug !== '' && (!array_key_exists($colSlug, $existing) || $isEmpty($existing[$colSlug] ?? null))) { $set[] = $colSlug . ' = :slug'; $params[':slug'] = $slug; }
            if ($colDesc !== '' && $content !== '' && (!array_key_exists($colDesc, $existing) || $isEmpty($existing[$colDesc] ?? null))) { $set[] = $colDesc . ' = :desc'; $params[':desc'] = $content; }
            if ($colShort !== '' && $excerpt !== '' && (!array_key_exists($colShort, $existing) || $isEmpty($existing[$colShort] ?? null))) { $set[] = $colShort . ' = :short'; $params[':short'] = $excerpt; }
            if ($colPrice !== '') {
                $newPrice = ($price > 0 ? $price : ($regularPrice > 0 ? $regularPrice : 0));
                $curr = $existing[$colPrice] ?? null;
                if ($newPrice > 0 && (!array_key_exists($colPrice, $existing) || $isEmpty($curr) || $isZeroish($curr))) { $set[] = $colPrice . ' = :price'; $params[':price'] = $newPrice; }
            }
            if ($colRegular !== '' && $regularPrice > 0) {
                $curr = $existing[$colRegular] ?? null;
                if (!array_key_exists($colRegular, $existing) || $isEmpty($curr) || $isZeroish($curr)) { $set[] = $colRegular . ' = :rp'; $params[':rp'] = $regularPrice; }
            }
            if ($colSale !== '' && $salePrice > 0) {
                $curr = $existing[$colSale] ?? null;
                if (!array_key_exists($colSale, $existing) || $isEmpty($curr) || $isZeroish($curr)) { $set[] = $colSale . ' = :sp'; $params[':sp'] = $salePrice; }
            }
            if ($colStock !== '') {
                $curr = $existing[$colStock] ?? null;
                if ($stockRaw !== '' && (!array_key_exists($colStock, $existing) || $isEmpty($curr) || $isZeroish($curr))) { $set[] = $colStock . ' = :st'; $params[':st'] = (int) $stock; }
            }
            if ($colActive !== '' && $active !== null && (!array_key_exists($colActive, $existing) || $isEmpty($existing[$colActive] ?? null))) { $set[] = $colActive . ' = :ac'; $params[':ac'] = (int) $active; }
            
            if ($colWeight !== '' && $weight > 0) { $curr = $existing[$colWeight] ?? null; if (!array_key_exists($colWeight, $existing) || $isEmpty($curr) || $isZeroish($curr)) { $set[] = $colWeight . ' = :w'; $params[':w'] = $weight; } }
            if ($colLength !== '' && $length > 0) { $curr = $existing[$colLength] ?? null; if (!array_key_exists($colLength, $existing) || $isEmpty($curr) || $isZeroish($curr)) { $set[] = $colLength . ' = :l'; $params[':l'] = $length; } }
            if ($colWidth !== '' && $width > 0) { $curr = $existing[$colWidth] ?? null; if (!array_key_exists($colWidth, $existing) || $isEmpty($curr) || $isZeroish($curr)) { $set[] = $colWidth . ' = :wd'; $params[':wd'] = $width; } }
            if ($colHeight !== '' && $height > 0) { $curr = $existing[$colHeight] ?? null; if (!array_key_exists($colHeight, $existing) || $isEmpty($curr) || $isZeroish($curr)) { $set[] = $colHeight . ' = :h'; $params[':h'] = $height; } }
            if ($colStatus !== '' && $statusRaw !== '' && (!array_key_exists($colStatus, $existing) || $isEmpty($existing[$colStatus] ?? null))) { $set[] = $colStatus . ' = :sts'; $params[':sts'] = $statusRaw; }
            if ($colImages !== '' && trim((string) $imagesRaw) !== '' && (!array_key_exists($colImages, $existing) || $isEmpty($existing[$colImages] ?? null))) { $set[] = $colImages . ' = :imgs'; $params[':imgs'] = $imagesRaw; }
            if ($colTags !== '' && trim((string) $tagsRaw) !== '' && (!array_key_exists($colTags, $existing) || $isEmpty($existing[$colTags] ?? null))) { $set[] = $colTags . ' = :tags'; $params[':tags'] = $tagsRaw; }
            if ($colAttributes !== '' && trim((string) $attrsRaw) !== '' && (!array_key_exists($colAttributes, $existing) || $isEmpty($existing[$colAttributes] ?? null))) { $set[] = $colAttributes . ' = :attrs'; $params[':attrs'] = $attrsRaw; }
            if ($colVariations !== '' && trim((string) $childrenRaw) !== '' && (!array_key_exists($colVariations, $existing) || $isEmpty($existing[$colVariations] ?? null))) { $set[] = $colVariations . ' = :vars'; $params[':vars'] = $childrenRaw; }
            if ($colCategoriaId !== '' && $categoriaId > 0 && (!array_key_exists($colCategoriaId, $existing) || $isEmpty($existing[$colCategoriaId] ?? null))) { $set[] = $colCategoriaId . ' = :cid'; $params[':cid'] = (int) $categoriaId; }
            if ($colCategoria !== '' && trim((string) $catsRaw) !== '' && (!array_key_exists($colCategoria, $existing) || $isEmpty($existing[$colCategoria] ?? null))) { $set[] = $colCategoria . ' = :cat'; $params[':cat'] = $catsRaw; }
            if ($colFoto !== '' && trim((string) $imagesRaw) !== '' && (!array_key_exists($colFoto, $existing) || $isEmpty($existing[$colFoto] ?? null))) {
                $firstImg = $extractFirstImageUrl($imagesRaw);
                if ($firstImg !== '') { $set[] = $colFoto . ' = :foto'; $params[':foto'] = $firstImg; }
            }
            if ($colControlaEstoque !== '' && $manageStock !== null && (!array_key_exists($colControlaEstoque, $existing) || $isEmpty($existing[$colControlaEstoque] ?? null) || $isZeroish($existing[$colControlaEstoque] ?? null))) {
                $set[] = $colControlaEstoque . ' = :mstock';
                $params[':mstock'] = (int) $manageStock;
            }
            if ($colCreatedAt !== '' && $dateSql !== '' && (!array_key_exists($colCreatedAt, $existing) || $isEmpty($existing[$colCreatedAt] ?? null))) {
                $set[] = $colCreatedAt . ' = :cat';
                $params[':cat'] = $dateSql;
            }
            if ($colPublishedAt !== '' && $dateSql !== '' && (!array_key_exists($colPublishedAt, $existing) || $isEmpty($existing[$colPublishedAt] ?? null))) {
                $set[] = $colPublishedAt . ' = :pat';
                $params[':pat'] = $dateSql;
            }
            if ($colType !== '') {
                $type = $typeRaw;
                if ($type !== '' && (!array_key_exists($colType, $existing) || $isEmpty($existing[$colType] ?? null))) { $set[] = $colType . ' = :tp'; $params[':tp'] = $type; }
            }

            if (in_array('updated_at', $cols, true)) {
                $set[] = 'updated_at = NOW()';
            }

            if (!empty($set)) {
                $sqlUp = 'UPDATE produtos SET ' . implode(', ', $set) . ' WHERE id = :id';
                $st = $pdo->prepare($sqlUp);
                $st->execute($params);
            }
        } else {
            $colsIns = [];
            $valsIns = [];
            $params = [];

            if ($colName !== '') { $colsIns[] = $colName; $valsIns[] = ':name'; $params[':name'] = ($title !== '' ? $title : ($sku !== '' ? $sku : 'Produto')); }
            if ($colSku !== '' && $sku !== '') { $colsIns[] = $colSku; $valsIns[] = ':sku'; $params[':sku'] = $sku; }
            if ($colSlug !== '' && $slug !== '') { $colsIns[] = $colSlug; $valsIns[] = ':slug'; $params[':slug'] = $slug; }
            if ($colDesc !== '' && $content !== '') { $colsIns[] = $colDesc; $valsIns[] = ':desc'; $params[':desc'] = $content; }
            if ($colShort !== '' && $excerpt !== '') { $colsIns[] = $colShort; $valsIns[] = ':short'; $params[':short'] = $excerpt; }
            if ($colPrice !== '') { $colsIns[] = $colPrice; $valsIns[] = ':price'; $params[':price'] = ($price > 0 ? $price : ($regularPrice > 0 ? $regularPrice : 0)); }
            if ($colRegular !== '' && $regularPrice > 0) { $colsIns[] = $colRegular; $valsIns[] = ':rp'; $params[':rp'] = $regularPrice; }
            if ($colSale !== '' && $salePrice > 0) { $colsIns[] = $colSale; $valsIns[] = ':sp'; $params[':sp'] = $salePrice; }
            if ($colStock !== '') { $colsIns[] = $colStock; $valsIns[] = ':st'; $params[':st'] = (int) $stock; }
            if ($colActive !== '' && $active !== null) { $colsIns[] = $colActive; $valsIns[] = ':ac'; $params[':ac'] = (int) $active; }
            
            if ($colWeight !== '' && $weight > 0) { $colsIns[] = $colWeight; $valsIns[] = ':w'; $params[':w'] = $weight; }
            if ($colLength !== '' && $length > 0) { $colsIns[] = $colLength; $valsIns[] = ':l'; $params[':l'] = $length; }
            if ($colWidth !== '' && $width > 0) { $colsIns[] = $colWidth; $valsIns[] = ':wd'; $params[':wd'] = $width; }
            if ($colHeight !== '' && $height > 0) { $colsIns[] = $colHeight; $valsIns[] = ':h'; $params[':h'] = $height; }
            if ($colStatus !== '' && $statusRaw !== '') { $colsIns[] = $colStatus; $valsIns[] = ':sts'; $params[':sts'] = $statusRaw; }
            if ($colImages !== '' && trim((string) $imagesRaw) !== '') { $colsIns[] = $colImages; $valsIns[] = ':imgs'; $params[':imgs'] = $imagesRaw; }
            if ($colTags !== '' && trim((string) $tagsRaw) !== '') { $colsIns[] = $colTags; $valsIns[] = ':tags'; $params[':tags'] = $tagsRaw; }
            if ($colAttributes !== '' && trim((string) $attrsRaw) !== '') { $colsIns[] = $colAttributes; $valsIns[] = ':attrs'; $params[':attrs'] = $attrsRaw; }
            if ($colVariations !== '' && trim((string) $childrenRaw) !== '') { $colsIns[] = $colVariations; $valsIns[] = ':vars'; $params[':vars'] = $childrenRaw; }
            if ($colCategoriaId !== '' && $categoriaId > 0) { $colsIns[] = $colCategoriaId; $valsIns[] = ':cid'; $params[':cid'] = (int) $categoriaId; }
            if ($colCategoria !== '' && trim((string) $catsRaw) !== '') { $colsIns[] = $colCategoria; $valsIns[] = ':cat'; $params[':cat'] = $catsRaw; }
            if ($colFoto !== '' && trim((string) $imagesRaw) !== '') {
                $firstImg = $extractFirstImageUrl($imagesRaw);
                if ($firstImg !== '') { $colsIns[] = $colFoto; $valsIns[] = ':foto'; $params[':foto'] = $firstImg; }
            }

            if ($colType !== '' && $typeRaw !== '') { $colsIns[] = $colType; $valsIns[] = ':tp'; $params[':tp'] = $typeRaw; }

            if ($colControlaEstoque !== '' && $manageStock !== null) { $colsIns[] = $colControlaEstoque; $valsIns[] = ':mstock'; $params[':mstock'] = (int) $manageStock; }
            if ($colCreatedAt !== '' && $dateSql !== '') { $colsIns[] = $colCreatedAt; $valsIns[] = ':cat'; $params[':cat'] = $dateSql; }
            if ($colPublishedAt !== '' && $dateSql !== '') { $colsIns[] = $colPublishedAt; $valsIns[] = ':pat'; $params[':pat'] = $dateSql; }

            if (empty($colsIns)) {
                throw new \RuntimeException('Nenhuma coluna compatível para inserir produto');
            }

            $sqlIn = 'INSERT INTO produtos (' . implode(', ', $colsIns) . ') VALUES (' . implode(', ', $valsIns) . ')';
            $st = $pdo->prepare($sqlIn);
            $st->execute($params);
            $produtoId = (int) $pdo->lastInsertId();
        }

        if ($produtoId <= 0) {
            throw new \RuntimeException('Falha ao persistir produto');
        }

        $this->ensureProdutoMetaTable($pdo);

        foreach ($row as $k => $v) {
            $k = trim((string) $k);
            if ($k === '') continue;
            $this->upsertProdutoMeta($pdo, $produtoId, $k, (string) $v);
        }
    }

    private function ensureProdutoMetaTable(\PDO $pdo): void {
        try {
            $st = $pdo->prepare('SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ? LIMIT 1');
            $st->execute(['produto_meta']);
            $ok = (bool) $st->fetchColumn();
            if ($ok) {
                return;
            }
        } catch (\Exception $e) {
        }

        $pdo->exec("CREATE TABLE IF NOT EXISTS produto_meta (
            id INT AUTO_INCREMENT PRIMARY KEY,
            produto_id INT NOT NULL,
            meta_key VARCHAR(191) NOT NULL,
            meta_value LONGTEXT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uk_produto_meta (produto_id, meta_key),
            KEY idx_meta_key (meta_key),
            KEY idx_produto_id (produto_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    private function upsertProdutoMeta(\PDO $pdo, int $produtoId, string $key, string $value): void {
        $key = trim($key);
        if ($key === '') return;
        try {
            $stSel = $pdo->prepare('SELECT meta_value FROM produto_meta WHERE produto_id = :pid AND meta_key = :k LIMIT 1');
            $stSel->execute([':pid' => (int) $produtoId, ':k' => $key]);
            $curr = $stSel->fetchColumn();

            $isEmpty = function($v): bool {
                if ($v === null) return true;
                if (is_string($v)) return trim($v) === '';
                return false;
            };

            if ($curr === false) {
                $st = $pdo->prepare('INSERT INTO produto_meta (produto_id, meta_key, meta_value) VALUES (:pid, :k, :v)');
                $st->execute([':pid' => (int) $produtoId, ':k' => $key, ':v' => $value]);
                return;
            }

            if ($isEmpty($curr) && trim((string) $value) !== '') {
                $stUp = $pdo->prepare('UPDATE produto_meta SET meta_value = :v, updated_at = NOW() WHERE produto_id = :pid AND meta_key = :k');
                $stUp->execute([':pid' => (int) $produtoId, ':k' => $key, ':v' => $value]);
            }
        } catch (\Exception $e) {
        }
    }

    private function getSessionPerfil(): string {
        try {
            if (session_status() === PHP_SESSION_NONE) {
                session_start();
            }
        } catch (\Throwable $e) {
        }
        return strtolower(trim((string) ($_SESSION['usuario_perfil'] ?? '')));
    }

    private function getSessionUserId(): int {
        try {
            if (session_status() === PHP_SESSION_NONE) {
                session_start();
            }
        } catch (\Throwable $e) {
        }
        return (int) ($_SESSION['usuario_id'] ?? 0);
    }

    private function getSessionUserEmail(): string {
        try {
            if (session_status() === PHP_SESSION_NONE) {
                session_start();
            }
        } catch (\Throwable $e) {
        }
        return (string) ($_SESSION['usuario_email'] ?? '');
    }

    private function requireProdutoOwnerIfRepresentante(\PDO $pdo, int $produtoId): void {
        $perfil = $this->getSessionPerfil();
        if ($perfil !== 'representante') {
            return;
        }
        $uid = $this->getSessionUserId();
        if ($uid <= 0) {
            throw new \Exception('Sessão inválida.');
        }

        $cols = $this->getTableColumns($pdo, 'produtos');
        if (!in_array('representante_id', $cols, true)) {
            throw new \Exception('Schema não possui representante_id em produtos (rodar migration 071).');
        }

        $st = $pdo->prepare('SELECT id FROM produtos WHERE id = ? AND representante_id = ? LIMIT 1');
        $st->execute([(int) $produtoId, (int) $uid]);
        if (!$st->fetch()) {
            throw new \Exception('Acesso negado: produto não pertence ao representante.');
        }
    }

    public function togglePublicacao(Request $request, $id = null) {
        $auth = new AuthService();
        $auth->requerPerfis(['admin', 'vendedor', 'suporte', 'representante']);
        $id = (int) ($id ?? $request->getParam('id'));

        try {
            $pdo = \Config\Database::getConnection();
            $this->requireProdutoOwnerIfRepresentante($pdo, (int) $id);

            $cols = $this->getTableColumns($pdo, 'produtos');
            $colActive = null;
            if (in_array('active', $cols, true)) {
                $colActive = 'active';
            } elseif (in_array('ativo', $cols, true)) {
                $colActive = 'ativo';
            }
            if ($colActive === null) {
                throw new \Exception('Campo de publicação não encontrado no schema de produtos.');
            }

            $st = $pdo->prepare('SELECT ' . $colActive . ' FROM produtos WHERE id = ? LIMIT 1');
            $st->execute([$id]);
            $curr = $st->fetchColumn();
            $currInt = (int) ($curr ?? 0);
            $novo = $currInt ? 0 : 1;

            $stUp = $pdo->prepare('UPDATE produtos SET ' . $colActive . ' = ? WHERE id = ?');
            $stUp->execute([$novo, $id]);

            header('Location: ' . ($_SERVER['HTTP_REFERER'] ?? '/admin/representante/produtos'));
            exit;
        } catch (\Exception $e) {
            echo '<div class="alert alert-danger">' . __('admin.products.error_label', 'Erro:') . ' ' . $e->getMessage() . '</div>';
            exit;
        }
    }

    private function requireVariacaoOwnerIfRepresentante(\PDO $pdo, int $variacaoId): void {
        $perfil = $this->getSessionPerfil();
        if ($perfil !== 'representante') {
            return;
        }
        $uid = $this->getSessionUserId();
        if ($uid <= 0) {
            throw new \Exception('Sessão inválida.');
        }

        if (!$this->tableExists($pdo, 'produto_variacoes')) {
            throw new \Exception('Schema de variações não encontrado.');
        }

        $colsProd = $this->getTableColumns($pdo, 'produtos');
        if (!in_array('representante_id', $colsProd, true)) {
            throw new \Exception('Schema não possui representante_id em produtos (rodar migration 071).');
        }

        $st = $pdo->prepare('SELECT pr.id FROM produto_variacoes pv INNER JOIN produtos pr ON pr.id = pv.produto_id WHERE pv.id = ? AND pr.representante_id = ? LIMIT 1');
        $st->execute([(int) $variacaoId, (int) $uid]);
        if (!$st->fetch()) {
            throw new \Exception('Acesso negado: variação não pertence ao representante.');
        }
    }

    private function fetchLojasSafe(): array {
        try {
            $pdo = \Config\Database::getConnection();
            $stmt = $pdo->query("SHOW TABLES LIKE 'lojas'");
            $exists = $stmt->fetchColumn();
            if (!$exists) {
                return [];
            }

            $stmtLojas = $pdo->query("SELECT id, nome, slug, ativo FROM lojas ORDER BY nome ASC");
            $rows = $stmtLojas->fetchAll(\PDO::FETCH_ASSOC);
            return $rows ?: [];
        } catch (\Exception $e) {
            return [];
        }
    }

    private function getProdutoUploadsDir(): string {
        $docRoot = rtrim((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''), '/\\');
        $candidates = [
            $docRoot . '/public/uploads/produtos/',
            $docRoot . '/uploads/produtos/',
        ];

        foreach ($candidates as $dir) {
            if (is_dir($dir)) {
                return rtrim($dir, '/\\') . '/';
            }
        }

        // Prefer the path that matches .htaccess rewrite (/uploads -> public/uploads)
        return rtrim($candidates[0], '/\\') . '/';
    }

    private function ensureDir(string $dir): void {
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
    }

    private function resolveUploadsPublicPath(string $urlPath): ?string {
        $normalized = $this->normalizeUploadsWebPath($urlPath);
        if ($normalized === null) {
            return null;
        }

        $docRoot = rtrim((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''), '/\\');
        $candidates = [
            $docRoot . '/public' . $normalized,
            $docRoot . $normalized,
        ];

        foreach ($candidates as $path) {
            $path = str_replace('\\', '/', $path);
            if (file_exists($path)) {
                return $path;
            }
        }

        return null;
    }

    private function normalizeUploadsWebPath(string $path): ?string {
        $path = is_string($path) ? trim($path) : '';
        if ($path === '') {
            return null;
        }

        // If a full URL was stored, keep only the path part
        if (preg_match('#^https?://#i', $path)) {
            $parsed = parse_url($path);
            $path = (string) ($parsed['path'] ?? '');
        }

        if ($path === '') {
            return null;
        }

        if ($path[0] !== '/') {
            $path = '/' . $path;
        }

        if (strpos($path, '/uploads/') === 0) {
            return $path;
        }

        return '/uploads/produtos/' . ltrim($path, '/');
    }

    private function isAjaxRequest(): bool {
        return (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower((string) $_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest');
    }

    private function getTableColumns(\PDO $pdo, string $table): array {
        $cols = [];
        try {
            $stmt = $pdo->query('SHOW COLUMNS FROM ' . $table);
            $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
            foreach ($rows as $r) {
                if (!empty($r['Field'])) {
                    $cols[] = $r['Field'];
                }
            }
        } catch (\Exception $e) {
        }

        return $cols;
    }

    public function getPublicNcmOptions(): array {
        return $this->getNcmOptions();
    }

    private function getNcmOptions(): array {
        return [
            '09019000' => 'Cafés',
            '09024000' => 'Chá Preto',
            '17041000' => 'Chicletes',
            '17049020' => 'Balas, Confeitos, Pastilhas, Pirulitos',
            '18063110' => 'Chocolates',
            '19012090' => 'Massas para Bolos, Panquecas, Paes',
            '19041000' => 'Pipocas e Cereais',
            '19049000' => 'Salgadinhos e Snacks',
            '19059090' => 'Bolachas e Biscoitos',
            '21011110' => 'Cafés Soluveis',
            '21039021' => 'Temperos e Preparações',
            '21039099' => 'Molhos (geral)',
            '21069030' => 'Suplementos',
            '23091000' => 'Petisco para caes e gatos',
            '30051090' => 'Curativos',
            '33030010' => 'Perfumes',
            '33041000' => 'Maquiagem para os Labios',
            '33042090' => 'Maquiagem para os Olhos',
            '33043000' => 'Manicure e Pedicure',
            '33049910' => 'Cremes de Beleza, Tonicos',
            '33049990' => 'Protetor Solar e Bronzeadores',
            '33051000' => 'Shampoos',
            '33059000' => 'Produtos p Cabelo (geral)',
            '33061000' => 'Creme Dental',
            '33062000' => 'Fio Dental',
            '33069000' => 'Enxaguante Bucal (outros)',
            '33071000' => 'Creme de Barbear',
            '33072090' => 'Desodorantes',
            '33073000' => 'Sais de Banho e outras Preparações',
            '33074900' => 'Cheirinho de Carro e Casa',
            '34011190' => 'Lenços Umedecidos',
            '34013000' => 'Sabonete Liquido, Detergente',
            '34024190' => 'Produtos de Limpeza',
            '34060000' => 'Velas e Pavis',
            '38089199' => 'Repelentes para Corpo',
            '38099190' => 'Lenços Para Secadora',
            '38229000' => 'NIMA, Fita Teste e outros medidores',
            '39204390' => 'Plastico Filme e Semelhantes',
            '39232190' => 'Sacos de Lixo/ Sacos Ziplock',
            '39241000' => 'Utensilios de Cozinha, Banheiro e Geral (PLÁSTICO)',
            '39264000' => 'Decorações e Estatuetas',
            '40149090' => 'Chupetas',
            '42029900' => 'Bolsas (geral)',
            '42010090' => 'Coleiras de Cachorro',
            '48182000' => 'Lenços, lenços (toalhitas) demaquilantes e toalhas de mão',
            '48201000' => 'Post It, Papel para Cartas e Agendas',
            '48202000' => 'Cadernos',
            '48236900' => 'Forro de AirFryer (papel)',
            '49019900' => 'Livros',
            '48025610' => 'Folha Sulfite',
            '62099090' => 'Roupas Bebe (geral)',
            '62121000' => 'Sutias e Topes',
            '63022900' => 'Roupas de Cama',
            '63026000' => 'Toalhas de Banho',
            '63071000' => 'Pano de Chão, Pano Prato, Esponja de Louça',
            '63079090' => 'Brinquedo Pelucia Pet',
            '63080000' => 'Capas de Tecido, Tapetes, Toalhas de Mesa, Guardanapos, Cestos',
            '63090090' => 'Roupas (geral)',
            '64059000' => 'Sapatos em Geral',
            '67049000' => 'Cílios Postiços, Perucas',
            '69119000' => 'Utensilios de Cozinha, Banheiro e Geral (PORCELANA)',
            '70109090' => 'Recipientes de Vidro',
            '70134210' => 'Cafeteiras e Chaleiras (VIDRO)',
            '70134900' => 'Utensilios de Cozinha, Banheiro e Geral  (VIDRO)',
            '71179000' => 'Bijuterias',
            '73102190' => 'Latas (Lavanderia)',
            '76151000' => 'Utensilios de Cozinha (Panelas), Banheiro e Geral (ALUMINIO)',
            '82059000' => 'Ferramentas Manuais',
            '82119290' => 'Facas de Cozinha',
            '82130000' => 'Tesouras',
            '82159990' => 'Talheres (Aço)',
            '84141000' => 'Bombas de Leite Materno',
            '84145990' => 'Ventiladores',
            '84148019' => 'Compressores de Ar',
            '84433240' => 'Impressoras a folhas',
            '84672100' => 'Furadeiras',
            '84716052' => 'Teclados',
            '84716053' => 'Mouses e Canetas Digitais',
            '85044010' => 'Carregadores (geral)',
            '85068090' => 'Pilhas e Baterias',
            '85086000' => 'Aspiradores',
            '85094010' => 'Liquidificadores',
            '85094020' => 'Batedeiras',
            '85094040' => 'Extratores de Suco e Polpas',
            '85094050' => 'Processadores de Alimentos',
            '85098090' => 'Esfregões e Escovas Elétricas de Limpeza',
            '85101000' => 'Aparelhos de Barbear',
            '85102000' => 'Máquinas de Cortar Cabelo',
            '85103000' => 'Aparelhos de Depilar',
            '85163100' => 'Secadores de Cabelo',
            '85163200' => 'Outros Aparelhos para Arranjo de Cabelo',
            '85164000' => 'Ferros de Passar Roupas',
            '85166000' => 'Fornos, Grelhas e Assadeiras',
            '85167100' => 'Aparelhos para fazer chás e cafés',
            '85167990' => 'Dash, Panela Ninja',
            '85171300' => 'Celulares',
            '85183000' => 'Fones de Ouvido',
            '85235190' => 'Cartão de Memória',
            '85258929' => 'Cameras e Baba Eletronicas',
            '85269200' => 'Controles Remotos',
            '85393120' => 'Lampadas',
            '85444200' => 'Fios, Cabos e Outros Condutores',
            '87150000' => 'Carrinhos de Bebê e Suas Partes',
            '90191000' => 'Massageadores',
            '90251990' => 'Termometro Digital',
            '94012000' => 'Cadeirinhas e Assentos para Carros',
            '94017100' => 'Cadeiras de Alimentação',
            '94049000' => 'Travesseiros, Almofadas, Puffes e Edredões',
            '94052900' => 'Luminária e Abajures Elétricos',
            '94055000' => 'Luminarias não eletricas',
            '95030022' => 'Bonecos',
            '95030099' => 'Brinquedos em Geral',
            '95045000' => 'Video Games',
            '95069100' => 'Produtos de Ginastica e Esportes',
            '96032100' => 'Escova de Dentes',
            '96033000' => 'Pincéis de Maquiagem/ Pincéis Artista',
            '96081000' => 'Canetas Esferograficas',
            '96082000' => 'Canetas e Marcadores',
            '96084000' => 'Lapiseiras',
            '96159000' => 'Pentes, Presilhas, Grampos',
            '96162000' => 'Esponja de Maquiagem',
            '96170010' => 'Garrafas e Recipientes Termicos',
            '96190000' => 'Absorventes, Tampões e Fraldas',
            '96200000' => 'Monopés, bipés, tripés e artigos semelhantes.',
        ];
    }

    public function listarCategorias(Request $request) {
        $auth = new AuthService();
        $auth->requerPerfis(['admin', 'vendedor', 'suporte']);
        header('Content-Type: application/json; charset=UTF-8');
        try {
            $pdo = \Config\Database::getConnection();
            $cols = $this->getTableColumns($pdo, 'categorias');
            $statusCol = in_array('status', $cols, true) ? 'status' : null;
            $nomeCol = in_array('nome', $cols, true) ? 'nome' : (in_array('name', $cols, true) ? 'name' : 'nome');
            $sql = "SELECT id, {$nomeCol} AS nome FROM categorias";
            if ($statusCol) $sql .= " WHERE {$statusCol} = 'ativo'";
            $sql .= " ORDER BY {$nomeCol} ASC";
            $st = $pdo->query($sql);
            echo json_encode(['ok' => true, 'categorias' => $st->fetchAll(\PDO::FETCH_ASSOC) ?: []]);
        } catch (\Exception $e) {
            echo json_encode(['ok' => false, 'categorias' => []]);
        }
        exit;
    }

    public function criarCategoria(Request $request) {
        $auth = new AuthService();
        $auth->requerPerfis(['admin', 'vendedor', 'suporte']);
        header('Content-Type: application/json; charset=UTF-8');

        $nome = trim((string) ($request->getParam('nome') ?? ''));
        if ($nome === '') {
            echo json_encode(['ok' => false, 'error' => __('admin.products.err_name_required', 'Nome é obrigatório.')]);
            exit;
        }

        try {
            $pdo = \Config\Database::getConnection();
            $cols = $this->getTableColumns($pdo, 'categorias');
            $nomeCol = in_array('nome', $cols, true) ? 'nome' : (in_array('name', $cols, true) ? 'name' : 'nome');

            // Verificar duplicata
            $st = $pdo->prepare("SELECT id FROM categorias WHERE LOWER({$nomeCol}) = LOWER(?) LIMIT 1");
            $st->execute([$nome]);
            if ($st->fetchColumn()) {
                echo json_encode(['ok' => false, 'error' => __('admin.products.err_category_exists', 'Categoria já existe.')]);
                exit;
            }

            $data = [$nomeCol => $nome];
            if (in_array('status', $cols, true)) $data['status'] = 'ativo';
            if (in_array('descricao', $cols, true)) $data['descricao'] = '';
            if (in_array('created_at', $cols, true)) $data['created_at'] = date('Y-m-d H:i:s');
            if (in_array('updated_at', $cols, true)) $data['updated_at'] = date('Y-m-d H:i:s');

            $colsSql = implode(', ', array_keys($data));
            $placeholders = ':' . implode(', :', array_keys($data));
            $st = $pdo->prepare("INSERT INTO categorias ({$colsSql}) VALUES ({$placeholders})");
            foreach ($data as $k => $v) $st->bindValue(':' . $k, $v);
            $st->execute();

            $id = (int) $pdo->lastInsertId();
            echo json_encode(['ok' => true, 'categoria' => ['id' => $id, 'nome' => $nome]]);
        } catch (\Exception $e) {
            echo json_encode(['ok' => false, 'error' => __('admin.products.err_create', 'Erro ao criar: {e}', ['e' => $e->getMessage()])]);
        }
        exit;
    }

    public function transcreverAudio(Request $request) {
        $auth = new AuthService();
        $auth->requerPerfis(['admin', 'vendedor', 'suporte']);
        header('Content-Type: application/json; charset=UTF-8');

        $apiKey = $this->getChatGPTApiKey();
        if (!$apiKey) {
            echo json_encode(['ok' => false, 'error' => __('admin.products.err_no_api_key_config', 'API Key do ChatGPT não configurada. Vá em Configurações.')]);
            exit;
        }

        if (empty($_FILES['audio']) || $_FILES['audio']['error'] !== UPLOAD_ERR_OK) {
            echo json_encode(['ok' => false, 'error' => __('admin.products.err_no_audio', 'Nenhum áudio recebido.')]);
            exit;
        }

        $tmpFile = $_FILES['audio']['tmp_name'];
        $mime = $_FILES['audio']['type'] ?? 'audio/webm';
        $ext = 'webm';
        if (strpos($mime, 'mp4') !== false || strpos($mime, 'm4a') !== false) $ext = 'm4a';
        elseif (strpos($mime, 'wav') !== false) $ext = 'wav';
        elseif (strpos($mime, 'mp3') !== false || strpos($mime, 'mpeg') !== false) $ext = 'mp3';

        $cFile = new \CURLFile($tmpFile, $mime, 'audio.' . $ext);

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => 'https://api.openai.com/v1/audio/transcriptions',
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $apiKey],
            CURLOPT_POSTFIELDS => ['file' => $cFile, 'model' => 'whisper-1', 'language' => 'pt'],
            CURLOPT_TIMEOUT => 60,
            CURLOPT_CONNECTTIMEOUT => 15,
        ]);
        $resp = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode !== 200) {
            $err = json_decode($resp, true);
            echo json_encode(['ok' => false, 'error' => __('admin.products.err_transcription', 'Erro na transcrição: {e}', ['e' => ($err['error']['message'] ?? 'HTTP ' . $httpCode)])]);
            exit;
        }

        $data = json_decode($resp, true);
        echo json_encode(['ok' => true, 'text' => trim($data['text'] ?? '')]);
        exit;
    }

    public function enriquecerComIA(Request $request) {
        $auth = new AuthService();
        $auth->requerPerfis(['admin', 'vendedor', 'suporte']);
        header('Content-Type: application/json; charset=UTF-8');

        $apiKey = $this->getChatGPTApiKey();
        if (!$apiKey) {
            echo json_encode(['ok' => false, 'error' => __('admin.products.err_no_api_key', 'API Key do ChatGPT não configurada.')]);
            exit;
        }

        $nome = trim((string) ($request->getParam('nome') ?? ''));
        $transcricao = trim((string) ($request->getParam('transcricao') ?? ''));
        $preco = trim((string) ($request->getParam('preco') ?? ''));
        $peso = trim((string) ($request->getParam('peso') ?? ''));
        $grupo = trim((string) ($request->getParam('grupo') ?? ''));

        if ($nome === '' && $transcricao === '') {
            echo json_encode(['ok' => false, 'error' => __('admin.products.err_name_or_transcription', 'Informe o nome ou a transcrição do produto.')]);
            exit;
        }

        $prompt = "Você é um especialista em produtos e e-commerce. Você tem conhecimento enciclopédico sobre todos os produtos vendidos nos EUA.\n\n";
        $prompt .= "Com base nas informações abaixo, PESQUISE o produto real e gere dados COMPLETOS e PRECISOS para uma loja online brasileira que importa dos EUA.\n\n";
        $prompt .= "Informações disponíveis:\n";
        if ($nome !== '') $prompt .= "- Nome do produto: {$nome}\n";
        if ($transcricao !== '') $prompt .= "- Descrição falada pela operadora: {$transcricao}\n";
        if ($preco !== '') $prompt .= "- Preço: USD {$preco}\n";
        if ($peso !== '') $prompt .= "- Peso: {$peso} kg\n";
        if ($grupo !== '') $prompt .= "- Loja/Grupo de compras: {$grupo}\n";

        $prompt .= "\nRetorne APENAS um JSON válido com estes campos:\n";
        $prompt .= '{"marca": "marca real do produto", "descricao": "descrição detalhada em português do Brasil (2-3 parágrafos, profissional, explicando benefícios, para quem é indicado e diferenciais)", "especificacoes": "HTML com <table class=\'table table-sm\'><tr><td><strong>Campo</strong></td><td>Valor</td></tr></table>", "tags": "palavras-chave separadas por vírgula"}';

        $prompt .= "\n\nREGRAS OBRIGATÓRIAS PARA AS ESPECIFICAÇÕES:";
        $prompt .= "\n1. Você DEVE identificar o produto real pelo nome/descrição e preencher com dados REAIS. NUNCA coloque 'N/A', 'Não especificado' ou 'Não informado' se o dado puder ser descoberto pelo nome do produto.";
        $prompt .= "\n2. Para produtos elétricos/eletrônicos: Voltagem REAL (ex: '110V' ou '110V-240V Bivolt'), Tipo de tomada ('Americana (tipo A/B)'), Precisa de adaptador no Brasil? ('Sim, necessita adaptador de tomada americana para brasileira').";
        $prompt .= "\n3. Para produtos que NÃO usam eletricidade: simplesmente não inclua as linhas de voltagem/tomada/adaptador.";
        $prompt .= "\n4. SEMPRE inclua: Marca, Modelo completo, Material principal, Cor(es) disponível(is), Dimensões aproximadas (pesquise!), Peso.";
        $prompt .= "\n5. Inclua também especificações relevantes ao tipo de produto (ex: capacidade em litros para aspirador, potência em watts, tipo de bateria, autonomia, etc).";
        $prompt .= "\n6. NÃO inclua o campo 'nome' no JSON.";
        $prompt .= "\n7. A descrição deve ser em português do Brasil, atrativa e informativa.";

        $model = $this->getChatGPTModel();

        $payload = [
            'model' => $model,
            'messages' => [
                ['role' => 'system', 'content' => 'Você é um banco de dados de produtos. Conhece especificações técnicas detalhadas de qualquer produto vendido nos EUA. Retorne apenas JSON válido, sem comentários e sem marcações markdown.'],
                ['role' => 'user', 'content' => $prompt],
            ],
            'temperature' => 0.3,
            'max_tokens' => 1500,
        ];
        if (strpos($model, 'gpt-4') !== false || strpos($model, 'gpt-3.5') !== false) {
            $payload['response_format'] = ['type' => 'json_object'];
        }

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => 'https://api.openai.com/v1/chat/completions',
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $apiKey],
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_TIMEOUT => 60,
            CURLOPT_CONNECTTIMEOUT => 15,
        ]);
        $resp = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode !== 200) {
            $err = json_decode($resp, true);
            echo json_encode(['ok' => false, 'error' => __('admin.products.err_chatgpt', 'Erro ChatGPT: {e}', ['e' => ($err['error']['message'] ?? 'HTTP ' . $httpCode)])]);
            exit;
        }

        $data = json_decode($resp, true);
        $content = trim($data['choices'][0]['message']['content'] ?? '');
        $parsed = json_decode($content, true);
        if (!is_array($parsed)) {
            // Tentar extrair JSON de dentro de markdown
            if (preg_match('/\{[\s\S]*\}/', $content, $m)) {
                $parsed = json_decode($m[0], true);
            }
        }

        if (!is_array($parsed)) {
            echo json_encode(['ok' => false, 'error' => __('admin.products.err_invalid_ai_response', 'Resposta inválida da IA.'), 'raw' => $content]);
            exit;
        }

        echo json_encode(['ok' => true, 'dados' => $parsed]);
        exit;
    }

    private function getChatGPTApiKey(): ?string {
        try {
            $pdo = \Config\Database::getConnection();
            $st = $pdo->prepare("SELECT valor FROM configuracoes_sistema WHERE chave = ? LIMIT 1");
            $st->execute(['chatgpt_api_key']);
            $v = (string) ($st->fetchColumn() ?: '');
            return $v !== '' ? $v : null;
        } catch (\Exception $e) { return null; }
    }

    private function getChatGPTModel(): string {
        try {
            $pdo = \Config\Database::getConnection();
            $st = $pdo->prepare("SELECT valor FROM configuracoes_sistema WHERE chave = ? LIMIT 1");
            $st->execute(['chatgpt_model']);
            $v = trim((string) ($st->fetchColumn() ?: ''));
            return $v !== '' ? $v : 'gpt-4o-mini';
        } catch (\Exception $e) { return 'gpt-4o-mini'; }
    }

    public function cadastroRapido(Request $request) {
        $auth = new AuthService();
        $auth->requerPerfis(['admin', 'vendedor', 'suporte']);
        if (!$this->ensureCadastroRapidoAccess($request)) {
            return;
        }
        $this->renderCadastroRapidoGrupos(null, null);
    }

    public function cadastroRapidoSalvar(Request $request) {
        $auth = new AuthService();
        $auth->requerPerfis(['admin', 'vendedor', 'suporte']);
        if (!$this->ensureCadastroRapidoAccess($request)) {
            return;
        }

        $isAjax = (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
            || (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false)
            || ($request->getParam('_ajax') === '1');

        try {
            $created = $this->salvarCadastroRapido($request);
            if ($isAjax) {
                header('Content-Type: application/json; charset=UTF-8');
                echo json_encode(['ok' => true, 'id' => $created['id'], 'name' => $created['name'], 'foto_principal' => $created['foto_principal']]);
                exit;
            }
            $this->renderCadastroRapidoGrupos($created, null);
        } catch (\Exception $e) {
            if ($isAjax) {
                header('Content-Type: application/json; charset=UTF-8');
                echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
                exit;
            }
            $this->renderCadastroRapidoGrupos(null, $e->getMessage());
        }
    }

    public function cadastroRapidoSalvarLote(Request $request) {
        $auth = new AuthService();
        $auth->requerPerfis(['admin', 'vendedor', 'suporte']);

        header('Content-Type: application/json; charset=UTF-8');

        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        if (empty($_SESSION['cadastro_rapido_autorizado'])) {
            echo json_encode(['ok' => false, 'error' => __('admin.products.err_not_authorized', 'Não autorizado.')]);
            exit;
        }

        try {
            $reutilizarFoto = (string) ($request->getParam('reutilizar_foto') ?? '');

            $created = $this->salvarCadastroRapidoLoteItem($request, $reutilizarFoto);
            echo json_encode(['ok' => true, 'id' => $created['id'], 'name' => $created['name'], 'foto_principal' => $created['foto_principal']]);
        } catch (\Exception $e) {
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    private function salvarCadastroRapidoLoteItem(Request $request, string $reutilizarFoto = ''): array {
        $pdo = \Config\Database::getConnection();

        // DDL (CREATE TABLE) faz commit implícito no MySQL, então executar ANTES da transação
        try {
            $pdo->exec("CREATE TABLE IF NOT EXISTS lojas (id INT AUTO_INCREMENT PRIMARY KEY, nome VARCHAR(120) NOT NULL, slug VARCHAR(120) NOT NULL UNIQUE, ativo TINYINT(1) NOT NULL DEFAULT 1, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        } catch (\Throwable $e) {}

        $pdo->beginTransaction();

        $cols = $this->getTableColumns($pdo, 'produtos');

        $name = (string) $request->getParam('name');
        $price = $this->parseMoneyToDb($request->getParam('price'));
        $weight = str_replace([','], ['.'], (string) $request->getParam('weight'));
        $stock = (int) $request->getParam('stock', 999);
        $featured = $request->getParam('featured') ? 1 : 0;

        if (trim($name) === '') {
            throw new \Exception('Nome/descrição é obrigatório');
        }

        $data = [];
        if (in_array('name', $cols, true)) {
            $data['name'] = $name;
        } elseif (in_array('nome', $cols, true)) {
            $data['nome'] = $name;
        }

        if (in_array('price', $cols, true)) $data['price'] = $price;
        if (in_array('valor', $cols, true) && !isset($data['price'])) $data['valor'] = $price;

        // Valor promocional (opcional)
        $salePriceRaw = trim((string) $request->getParam('sale_price', ''));
        if ($salePriceRaw !== '') {
            $salePrice = $this->parseMoneyToDb($salePriceRaw);
            if ($salePrice > 0 && in_array('sale_price', $cols, true)) {
                $data['sale_price'] = $salePrice;
            }
        } elseif (in_array('sale_price', $cols, true)) {
            $data['sale_price'] = null;
        }

        // Data limite da promoção (opcional)
        $salePriceExpiresRaw = trim((string) $request->getParam('sale_price_expires', ''));
        if ($salePriceExpiresRaw !== '' && in_array('sale_price_expires', $cols, true)) {
            $dt = \DateTime::createFromFormat('Y-m-d\TH:i', $salePriceExpiresRaw);
            $data['sale_price_expires'] = $dt ? $dt->format('Y-m-d H:i:59') : null;
        } elseif (in_array('sale_price_expires', $cols, true)) {
            $data['sale_price_expires'] = null;
        }

        if (in_array('weight', $cols, true)) $data['weight'] = $weight;
        if (in_array('peso', $cols, true) && !isset($data['weight'])) $data['peso'] = $weight;

        if (in_array('stock', $cols, true)) $data['stock'] = $stock;
        if (in_array('estoque', $cols, true) && !isset($data['stock'])) $data['estoque'] = $stock;

        if (in_array('status', $cols, true)) $data['status'] = 'published';
        if (in_array('active', $cols, true)) $data['active'] = 1;
        if (in_array('ativo', $cols, true) && !isset($data['active'])) $data['ativo'] = 1;
        if (in_array('featured', $cols, true)) $data['featured'] = $featured;

        // Ocultar em todo o site (só pedido manual)
        $ocultoLote = $request->getParam('oculto') ? 1 : 0;
        if (in_array('oculto', $cols, true)) $data['oculto'] = $ocultoLote;

        // Braziliana Outlet
        $outletLote = $request->getParam('outlet') ? 1 : 0;
        if (in_array('outlet', $cols, true)) $data['outlet'] = $outletLote;

        // Desapego Braziliana
        $desapegoLote = $request->getParam('desapego') ? 1 : 0;
        if (in_array('desapego', $cols, true)) $data['desapego'] = $desapegoLote;
        $desapeguistaIdLote = (int) $request->getParam('desapeguista_id', 0);
        if ($desapeguistaIdLote > 0 && in_array('desapeguista_id', $cols, true)) {
            $data['desapeguista_id'] = $desapeguistaIdLote;
        }

        // Custo = valor do produto
        if ($request->getParam('custo_igual_preco') && in_array('cost_price', $cols, true)) {
            $data['cost_price'] = $price;
        }

        $grupoId = (int) $request->getParam('grupo_compras_id', 0);
        if ($grupoId > 0 && in_array('grupo_compras_id', $cols, true)) {
            $data['grupo_compras_id'] = $grupoId;
            // Auto-associar loja pelo nome do grupo
            if (in_array('loja_id', $cols, true)) {
                try {
                    $stGN = $pdo->prepare("SELECT nome FROM grupos_compras WHERE id = ? LIMIT 1");
                    $stGN->execute([$grupoId]);
                    $gNome = trim((string) ($stGN->fetchColumn() ?: ''));
                    if ($gNome !== '') {
                        $stFL = $pdo->prepare("SELECT id FROM lojas WHERE LOWER(nome) = LOWER(?) LIMIT 1");
                        $stFL->execute([$gNome]);
                        $autoLojaId = (int) ($stFL->fetchColumn() ?: 0);
                        if ($autoLojaId <= 0) {
                            $sL = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-', $gNome), '-'));
                            if ($sL === '') $sL = 'loja-' . time();
                            $chk = $pdo->prepare("SELECT id FROM lojas WHERE slug = ? LIMIT 1");
                            $chk->execute([$sL]);
                            if ($chk->fetchColumn()) $sL .= '-' . bin2hex(random_bytes(2));
                            $pdo->prepare("INSERT INTO lojas (nome, slug, ativo, created_at) VALUES (?, ?, 1, NOW())")->execute([$gNome, $sL]);
                            $autoLojaId = (int) $pdo->lastInsertId();
                        }
                        if ($autoLojaId > 0) $data['loja_id'] = $autoLojaId;
                    }
                } catch (\Throwable $e) {}
            }
        }

        $ncm = trim((string) $request->getParam('ncm', ''));
        if ($ncm !== '') {
            $ncmCol = null;
            foreach (['ncm', 'codigo_ncm', 'ncm_code', 'tariff_code'] as $c) {
                if (in_array($c, $cols, true)) { $ncmCol = $c; break; }
            }
            if ($ncmCol) $data[$ncmCol] = $ncm;
        }

        // Categoria (lote)
        $categoriaIdLote = (int) $request->getParam('categoria_id', 0);
        if ($categoriaIdLote > 0) {
            foreach (['categoria_id', 'category_id'] as $c) {
                if (in_array($c, $cols, true)) { $data[$c] = $categoriaIdLote; break; }
            }
        }
        // Campos IA (lote)
        foreach (['ia_descricao' => ['description','descricao','desc'], 'ia_marca' => ['brand','marca'], 'ia_especificacoes' => ['specifications','especificacoes','specs'], 'ia_tags' => ['tags','keywords']] as $param => $cands) {
            $val = trim((string) ($request->getParam($param) ?? ''));
            if ($val !== '') {
                // Tags: converter para JSON array se necessário
                if ($param === 'ia_tags') {
                    $decoded = json_decode($val, true);
                    if (!is_array($decoded)) {
                        $parts = array_map('trim', explode(',', $val));
                        $parts = array_values(array_filter($parts, fn($p) => $p !== ''));
                        $val = json_encode($parts, JSON_UNESCAPED_UNICODE);
                    }
                }
                foreach ($cands as $c) { if (in_array($c, $cols, true)) { $data[$c] = $val; break; } }
            }
        }

        if (in_array('created_at', $cols, true)) $data['created_at'] = date('Y-m-d H:i:s');
        if (in_array('updated_at', $cols, true)) $data['updated_at'] = date('Y-m-d H:i:s');

        $columnsSql = implode(', ', array_keys($data));
        $placeholders = ':' . implode(', :', array_keys($data));
        $stmt = $pdo->prepare("INSERT INTO produtos ({$columnsSql}) VALUES ({$placeholders})");
        foreach ($data as $k => $v) {
            $stmt->bindValue(':' . $k, $v);
        }
        $stmt->execute();

        $produtoId = (int) $pdo->lastInsertId();
        $fotoWebPath = '';

        // Reutilizar foto de outro produto do lote
        if ($reutilizarFoto !== '' && in_array('foto_principal', $cols, true)) {
            $fotoWebPath = $reutilizarFoto;
            $stmtCover = $pdo->prepare('UPDATE produtos SET foto_principal = ? WHERE id = ?');
            $stmtCover->execute([$fotoWebPath, $produtoId]);
        } elseif (isset($_FILES['capa']) && !empty($_FILES['capa']['name']) && ($_FILES['capa']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            $uploadDir = $this->getProdutoUploadsDir();
            $webDir = '/uploads/produtos/';
            $this->ensureDir($uploadDir);

            $orig = (string) $_FILES['capa']['name'];
            $fileName = preg_replace('/[^A-Za-z0-9\-_\.]/', '', $orig);
            $fileName = time() . '_' . $fileName;
            $filePath = $uploadDir . $fileName;
            $fotoWebPath = $webDir . $fileName;

            if (move_uploaded_file($_FILES['capa']['tmp_name'], $filePath)) {
                if (in_array('foto_principal', $cols, true)) {
                    $stmtCover = $pdo->prepare('UPDATE produtos SET foto_principal = ? WHERE id = ?');
                    $stmtCover->execute([$fotoWebPath, $produtoId]);
                }
            }
        }

        $pdo->commit();

        return [
            'id' => $produtoId,
            'name' => $name,
            'foto_principal' => $fotoWebPath,
        ];
    }

    private function renderCadastroRapidoGrupos(?array $created, ?string $error): void {
        $successHtml = '';
        if (!empty($error)) {
            $successHtml = '<div class="alert alert-danger" style="border-radius:14px;">' . htmlspecialchars($error, ENT_QUOTES, 'UTF-8') . '</div>';
        } elseif (is_array($created) && !empty($created['id'])) {
            $id = (int) $created['id'];
            $nome = htmlspecialchars((string) ($created['name'] ?? ''), ENT_QUOTES, 'UTF-8');
            $foto = (string) ($created['foto_principal'] ?? '');
            if ($foto === '') $foto = '/uploads/produtos/placeholder.jpg';
            $fotoEsc = htmlspecialchars($foto, ENT_QUOTES, 'UTF-8');
            $link = '/produto/detalhes/' . $id;
            $linkEsc = htmlspecialchars($link, ENT_QUOTES, 'UTF-8');
            $successHtml = '<div class="alert alert-success d-flex align-items-start gap-2" role="alert" style="border-radius:14px;">'
                . '<i class="fas fa-check-circle mt-1"></i>'
                . '<div><div class="fw-bold">' . __('admin.products.js_product_saved_success', 'Produto salvo com sucesso.') . '</div></div>'
                . '</div>'
                . '<div class="card border-0 shadow-sm mb-3" style="border-radius:18px;overflow:hidden;">'
                . '<div class="row g-0"><div class="col-4"><img src="' . $fotoEsc . '" alt="' . $nome . '" style="width:100%;height:100%;object-fit:cover;min-height:92px;"></div>'
                . '<div class="col-8"><div class="card-body py-3"><div class="fw-bold">' . $nome . '</div>'
                . '<div class="d-grid gap-2 mt-2">'
                . '<a class="btn btn-outline-primary btn-sm" href="' . $linkEsc . '" target="_blank"><i class="fas fa-external-link-alt me-1"></i>' . __('admin.products.js_open_product', 'Abrir produto') . '</a>'
                . '<a class="btn btn-primary btn-sm" href="/admin/produtos/cadastro-rapido"><i class="fas fa-plus me-1"></i>' . __('admin.products.js_new_product', 'Novo produto') . '</a>'
                . '</div></div></div></div></div>';
        }

        $ncmOptions = $this->getNcmOptions();
        $ncmOptionsJson = json_encode(array_map(function($code, $label) {
            return ['code' => $code, 'label' => $label];
        }, array_keys($ncmOptions), array_values($ncmOptions)));

        // Buscar grupos existentes
        $grupos = [];
        try {
            $pdo = \Config\Database::getConnection();
            $pdo->exec("CREATE TABLE IF NOT EXISTS grupos_compras (
                id INT AUTO_INCREMENT PRIMARY KEY,
                nome VARCHAR(255) NOT NULL,
                slug VARCHAR(255) NOT NULL UNIQUE,
                descricao TEXT NULL,
                cobra_imposto_eua TINYINT(1) NOT NULL DEFAULT 0,
                ativo TINYINT(1) NOT NULL DEFAULT 1,
                criado_por INT NULL,
                criado_por_nome VARCHAR(255) NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            try { $pdo->exec("ALTER TABLE produtos ADD COLUMN grupo_compras_id INT NULL DEFAULT NULL"); } catch (\Throwable $e) {}
            try { $pdo->exec("ALTER TABLE grupos_compras ADD COLUMN imposto_local_percent DECIMAL(5,2) NULL DEFAULT 0"); } catch (\Throwable $e) {}

            $colsGrupos = [];
            try {
                $stCols = $pdo->query('DESCRIBE grupos_compras');
                $colsGrupos = $stCols ? $stCols->fetchAll(\PDO::FETCH_COLUMN) : [];
            } catch (\Throwable $e) { $colsGrupos = []; }

            $selectCols = ['id', 'nome'];
            if (is_array($colsGrupos) && in_array('slug', $colsGrupos, true)) $selectCols[] = 'slug';
            if (is_array($colsGrupos) && in_array('cobra_imposto_eua', $colsGrupos, true)) $selectCols[] = 'cobra_imposto_eua';
            if (is_array($colsGrupos) && in_array('imposto_local_percent', $colsGrupos, true)) $selectCols[] = 'imposto_local_percent';

            $stmt = $pdo->query("SELECT " . implode(', ', $selectCols) . " FROM grupos_compras ORDER BY nome ASC");
            $grupos = $stmt ? ($stmt->fetchAll(\PDO::FETCH_ASSOC) ?: []) : [];
        } catch (\Throwable $e) {
            error_log('[CADASTRO_RAPIDO] Erro ao carregar grupos: ' . $e->getMessage());
        }

        $gruposJson = json_encode($grupos);

        // Buscar lojas para o campo de seleção (produto para o site)
        $lojas = [];
        try {
            $pdoL = \Config\Database::getConnection();
            $stL = $pdoL->query("SELECT id, nome FROM lojas WHERE ativo = 1 ORDER BY nome ASC");
            $lojas = $stL ? ($stL->fetchAll(\PDO::FETCH_ASSOC) ?: []) : [];
        } catch (\Throwable $e) {}
        $lojasJson = json_encode($lojas);

        // Buscar desapeguistas (usuários marcados como is_desapeguista = 1)
        $desapeguistas = [];
        try {
            $pdoD = \Config\Database::getConnection();
            // Verificar se a coluna existe
            $colsUsr = [];
            try { $stCU = $pdoD->query('DESCRIBE usuarios'); $colsUsr = $stCU ? $stCU->fetchAll(\PDO::FETCH_COLUMN) : []; } catch (\Throwable $e) { $colsUsr = []; }
            if (in_array('is_desapeguista', $colsUsr, true)) {
                $nomeCol = in_array('nome', $colsUsr, true) ? 'nome' : (in_array('name', $colsUsr, true) ? 'name' : 'nome');
                $stD = $pdoD->query("SELECT id, {$nomeCol} AS nome, desapeguista_comissao FROM usuarios WHERE is_desapeguista = 1 ORDER BY {$nomeCol} ASC");
                $desapeguistas = $stD ? ($stD->fetchAll(\PDO::FETCH_ASSOC) ?: []) : [];
            }
        } catch (\Throwable $e) {}
        $desapeguistasJson = json_encode($desapeguistas);

        $successHtmlJs = json_encode($successHtml);

        echo '<!DOCTYPE html>
<html lang="' . \App\Core\I18n::getLocaleHtml() . '">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>' . __('admin.products.quick_add_title', 'Cadastro Rápido') . '</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        :root { --primary: #0b1f3a; --bg: #f6f8fb; --radius: 18px; --shadow: 0 12px 34px rgba(15,23,42,.10); }
        body { background: var(--bg); }
        .topbar { background: linear-gradient(180deg,rgba(11,31,58,.06),rgba(11,31,58,0)); padding: 16px 0 10px; }
        .page-title { color: var(--primary); font-weight: 800; letter-spacing: -.02em; }
        .subtle { color: rgba(15,23,42,.62); }
        .glass { background: rgba(255,255,255,.86); border: 1px solid rgba(148,163,184,.24); border-radius: var(--radius); box-shadow: var(--shadow); backdrop-filter: blur(10px); }
        .form-control, .input-group-text, .btn, .form-select { border-radius: 14px; }
        .input-group .input-group-text { border-top-right-radius:0; border-bottom-right-radius:0; }
        .input-group .form-control { border-top-left-radius:0; border-bottom-left-radius:0; }
        .btn-primary { background: var(--primary); border-color: var(--primary); }
        .btn-outline-primary { border-color: rgba(11,31,58,.35); color: var(--primary); }
        .grupo-card { cursor: pointer; border: 2px solid transparent; transition: border-color .15s, box-shadow .15s; }
        .grupo-card:hover { border-color: var(--primary); box-shadow: 0 4px 16px rgba(11,31,58,.12); }
        .grupo-card.selected { border-color: var(--primary); background: rgba(11,31,58,.04); }
        .step { display: none; }
        .step.active { display: block; }
        .step-indicator { display: flex; gap: 8px; justify-content: center; margin-bottom: 20px; }
        .step-dot { width: 8px; height: 8px; border-radius: 50%; background: rgba(11,31,58,.2); transition: background .2s; }
        .step-dot.active { background: var(--primary); }
    </style>
</head>
<body>
<div class="topbar">
    <div class="container" style="max-width:560px;">
        <div class="d-flex align-items-center justify-content-between">
            <a href="/admin/produtos" class="btn btn-outline-secondary btn-sm" style="border-radius:999px;"><i class="fas fa-arrow-left"></i></a>
            <div class="text-center">
                <div class="page-title">' . __('admin.products.quick_add', 'Cadastro rápido') . '</div>
                <div class="small subtle" id="stepSubtitle">' . __('admin.products.select_or_create_group', 'Selecione ou crie um grupo') . '</div>
            </div>
            <span style="width:40px;"></span>
        </div>
    </div>
</div>
<div class="container pb-4" style="max-width:560px;">
    <div class="step-indicator mt-3">
        <div class="step-dot active" id="dot1"></div>
        <div class="step-dot" id="dot2"></div>
        <div class="step-dot" id="dot3"></div>
    </div>

    <div id="successArea">' . ($successHtml ? $successHtml : '') . '</div>

    <!-- STEP 1: Grupos -->
    <div class="step active" id="step1">
        <div class="glass p-3 mb-3">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div class="fw-semibold">' . __('admin.products.purchase_group', 'Grupo de Compras') . '</div>
                <button class="btn btn-sm btn-primary" id="btnAbrirGrupo"><i class="fas fa-plus me-1"></i>' . __('admin.products.open_group', 'Abrir Grupo') . '</button>
            </div>
            <div id="listaGrupos" class="row g-2"></div>
            <div id="emptyGrupos" class="text-center text-muted py-3 small" style="display:none">' . __('admin.products.no_group', 'Nenhum grupo cadastrado. Crie o primeiro!') . '</div>
        </div>
        <!-- Opção: Produto para o Site (sem grupo) -->
        <div class="glass p-3 mb-3">
            <div class="card border-0 shadow-sm grupo-card p-3 d-flex flex-row align-items-center gap-3" id="btnProdutoSite" style="cursor:pointer;border:2px solid transparent;">
                <i class="fas fa-globe fa-lg text-success"></i>
                <div class="flex-fill">
                    <div class="fw-semibold">' . __('admin.products.product_for_site', 'Produto para o Site') . '</div>
                    <div class="small text-muted">' . __('admin.products.product_for_site_desc', 'Cadastrar produto avulso (sem grupo de compras)') . '</div>
                </div>
                <i class="fas fa-chevron-right text-muted"></i>
            </div>
        </div>
        <!-- Opção: Desapego Braziliana -->
        <div class="glass p-3 mb-3">
            <div class="card border-0 shadow-sm grupo-card p-3 d-flex flex-row align-items-center gap-3" id="btnDesapego" style="cursor:pointer;border:2px solid transparent;">
                <i class="fas fa-hand-holding-heart fa-lg text-info"></i>
                <div class="flex-fill">
                    <div class="fw-semibold">' . __('admin.products.desapego', 'Desapego Braziliana') . '</div>
                    <div class="small text-muted">' . __('admin.products.desapego_desc', 'Produto de desapego (venda somente para EUA)') . '</div>
                </div>
                <i class="fas fa-chevron-right text-muted"></i>
            </div>
        </div>
        <!-- Form novo grupo (inline) -->
        <div class="glass p-3" id="formNovoGrupo" style="display:none">
            <div class="fw-semibold mb-3">' . __('admin.products.new_purchase_group', 'Novo grupo de compras') . '</div>
            <div class="mb-3"><label class="form-label">' . __('admin.products.name', 'Nome') . ' <span class="text-danger">*</span></label><input class="form-control" type="text" id="ngNome" placeholder="' . htmlspecialchars(__('admin.products.eg_walmart', 'Ex: Walmart'), ENT_QUOTES, 'UTF-8') . '"></div>
            <div class="mb-3"><label class="form-label">' . __('admin.products.description', 'Descrição') . '</label><textarea class="form-control" id="ngDesc" rows="2" placeholder="' . htmlspecialchars(__('admin.products.optional', 'Opcional'), ENT_QUOTES, 'UTF-8') . '"></textarea></div>
            <div class="form-check form-switch mb-2">
                <input class="form-check-input" type="checkbox" id="ngImposto" role="switch">
                <label class="form-check-label" for="ngImposto">' . __('admin.products.charge_local_tax', 'Cobrar imposto local') . '</label>
            </div>
            <div class="mb-3" id="ngImpostoPercentWrap" style="display:none">
                <label class="form-label">' . __('admin.products.percentage', 'Percentual (%)') . '</label>
                <input class="form-control" type="number" id="ngImpostoPercent" step="0.1" min="0" max="99" value="8" placeholder="' . htmlspecialchars(__('admin.products.eg_8', 'Ex: 8'), ENT_QUOTES, 'UTF-8') . '">
            </div>
            <div class="form-check form-switch mb-2">
                <input class="form-check-input" type="checkbox" id="ngClubeOnly" role="switch">
                <label class="form-check-label" for="ngClubeOnly">' . __('admin.products.club_exclusive', 'Exclusivo do Clube Braziliana') . '</label>
            </div>
            <div class="form-check form-switch mb-2">
                <input class="form-check-input" type="checkbox" id="ngAtivo" role="switch" checked>
                <label class="form-check-label" for="ngAtivo">' . __('admin.products.group_active', 'Grupo ativo') . '</label>
            </div>
            <div id="msgNovoGrupo" class="mb-2"></div>
            <div class="d-flex gap-2">
                <button class="btn btn-outline-secondary flex-fill" id="btnCancelarGrupo">' . __('admin.products.cancel', 'Cancelar') . '</button>
                <button class="btn btn-primary flex-fill" id="btnSalvarNovoGrupo"><i class="fas fa-check me-1"></i>' . __('admin.products.create_group', 'Criar grupo') . '</button>
            </div>
        </div>
    </div>

    <!-- STEP 2: Tipo de cadastro -->
    <div class="step" id="step2">
        <div class="glass p-3">
            <div class="fw-semibold mb-1">' . __('admin.products.selected_group', 'Grupo selecionado:') . ' <span id="grupoSelecionadoNome" class="text-primary"></span></div>
            <div class="small subtle mb-4">' . __('admin.products.how_to_register', 'Como deseja cadastrar os produtos?') . '</div>
            <div class="d-grid gap-3">
                <button class="btn btn-primary btn-lg" id="btnNovoProduto"><i class="fas fa-plus me-2"></i>' . __('admin.products.new_product', 'Novo produto') . '</button>
                <button class="btn btn-outline-primary btn-lg" id="btnEmLote"><i class="fas fa-layer-group me-2"></i>' . __('admin.products.batch_variants', 'Em lote (variantes)') . '</button>
            </div>
            <div class="mt-3 text-center"><button class="btn btn-link btn-sm text-muted" id="btnVoltarStep1">← ' . __('admin.products.back', 'Voltar') . '</button></div>
        </div>
    </div>

    <!-- STEP 3: Formulário produto -->
    <div class="step" id="step3">
        <div class="glass p-3 p-sm-4">
            <div class="fw-semibold mb-3">' . __('admin.products.new_product', 'Novo produto') . ' — <span id="grupoNomeProduto" class="text-primary"></span></div>
            <form method="POST" action="/admin/produtos/cadastro-rapido/salvar" enctype="multipart/form-data" id="formProduto">
                <input type="hidden" name="grupo_compras_id" id="inputGrupoId">
                <input type="hidden" name="desapego" id="inputDesapego" value="0">
                <div class="mb-3" id="desapeguistaFieldSingle" style="display:none">
                    <label class="form-label fw-semibold">' . __('admin.products.desapeguista', 'Desapeguista') . ' <span class="text-muted fw-normal small">' . __('admin.products.optional', 'Opcional') . '</span></label>
                    <select class="form-select" name="desapeguista_id" id="desapeguistaSelectSingle">
                        <option value="">' . __('admin.products.none_own_product', 'Nenhum (produto próprio)') . '</option>
                    </select>
                    <small class="text-muted">' . __('admin.products.desapeguista_help', 'Selecione o desapeguista dono deste produto (se houver).') . '</small>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold">' . __('admin.products.product_photo', 'Foto do produto') . '</label>
                    <input type="file" class="form-control" name="capa" accept="image/*" id="capaInput">
                    <div id="capaPreview" class="mt-2"></div>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold">' . __('admin.products.name', 'Nome') . ' <span class="text-danger">*</span></label>
                    <input type="text" class="form-control form-control-lg" name="name" required autocomplete="off" placeholder="' . htmlspecialchars(__('admin.products.eg_iphone', 'Ex: iPhone 15 Pro'), ENT_QUOTES, 'UTF-8') . '">
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-6">
                        <label class="form-label fw-semibold">' . __('admin.products.value_usd', 'Valor (USD)') . '</label>
                        <div class="input-group input-group-lg"><span class="input-group-text">$</span><input type="text" class="form-control" name="price" required inputmode="decimal" placeholder="0,00"></div>
                    </div>
                    <div class="col-6">
                        <label class="form-label fw-semibold">' . __('admin.products.weight_kg', 'Peso (kg)') . '</label>
                        <input type="text" class="form-control form-control-lg" name="weight" required inputmode="decimal" placeholder="0,000">
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold">' . __('admin.products.sale_price_usd', 'Valor Promocional (USD)') . ' <span class="text-muted fw-normal small">' . __('admin.products.optional', 'Opcional') . '</span></label>
                    <div class="input-group"><span class="input-group-text">$</span><input type="text" class="form-control" name="sale_price" inputmode="decimal" placeholder="' . htmlspecialchars(__('admin.products.leave_empty_no_promo', 'Deixe vazio se não houver promoção'), ENT_QUOTES, 'UTF-8') . '"></div>
                    <small class="text-muted">' . __('admin.products.sale_price_help', 'Se preenchido, o produto aparece com preço riscado e destaque no valor promocional.') . '</small>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold">' . __('admin.products.promo_deadline', 'Data Limite da Promoção') . ' <span class="text-muted fw-normal small">' . __('admin.products.optional', 'Opcional') . '</span></label>
                    <input type="datetime-local" class="form-control" name="sale_price_expires" placeholder="' . htmlspecialchars(__('admin.products.leave_empty_no_deadline', 'Deixe vazio para promoção sem prazo'), ENT_QUOTES, 'UTF-8') . '">
                    <small class="text-muted">' . __('admin.products.promo_deadline_help', 'Após essa data, o preço volta ao valor normal automaticamente.') . '</small>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold">' . __('admin.products.stock', 'Estoque') . '</label>
                    <input type="number" class="form-control form-control-lg" name="stock" value="999" min="0">
                </div>
                <div class="mb-3" id="lojaFieldSingle" style="display:none">
                    <label class="form-label fw-semibold">' . __('admin.products.store', 'Loja') . ' <span class="text-danger">*</span></label>
                    <div class="d-flex gap-2 align-items-start">
                        <div class="flex-fill">
                            <input type="text" class="form-control" id="lojaSearchSingle" placeholder="' . htmlspecialchars(__('admin.products.search_store', 'Pesquisar loja...'), ENT_QUOTES, 'UTF-8') . '" autocomplete="off">
                            <select class="form-select mt-2" name="loja_id" id="lojaSelectSingle">
                                <option value="">' . __('admin.products.select_store', 'Selecione a loja...') . '</option>
                            </select>
                        </div>
                        <button type="button" class="btn btn-outline-primary mt-0" id="btnNovaLojaSingle" title="' . htmlspecialchars(__('admin.products.new_store', 'Nova loja'), ENT_QUOTES, 'UTF-8') . '" style="border-radius:14px;min-width:42px;height:42px;"><i class="fas fa-plus"></i></button>
                    </div>
                    <div id="novaLojaFormSingle" style="display:none" class="mt-2 p-2 border rounded">
                        <div class="input-group input-group-sm">
                            <input type="text" class="form-control" id="novaLojaNomeSingle" placeholder="' . htmlspecialchars(__('admin.products.new_store_name', 'Nome da nova loja'), ENT_QUOTES, 'UTF-8') . '">
                            <button type="button" class="btn btn-primary btn-sm" id="btnSalvarLojaSingle"><i class="fas fa-check"></i></button>
                            <button type="button" class="btn btn-outline-secondary btn-sm" id="btnCancelarLojaSingle"><i class="fas fa-times"></i></button>
                        </div>
                        <div id="novaLojaMsgSingle" class="small mt-1"></div>
                    </div>
                    <small class="text-muted">' . __('admin.products.store_required_site', 'Obrigatório para produtos do site (sem grupo de compras).') . '</small>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold">NCM</label>
                    <input type="text" class="form-control" id="ncmSearchSingle" placeholder="' . htmlspecialchars(__('admin.products.search_ncm', 'Pesquisar NCM (código ou descrição)...'), ENT_QUOTES, 'UTF-8') . '" autocomplete="off">
                    <select class="form-select mt-2" name="ncm" id="ncmSelectSingle">
                        <option value="">' . __('admin.products.select', 'Selecione...') . '</option>
                    </select>
                    <small class="text-muted">' . __('admin.products.optional', 'Opcional') . '</small>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold">' . __('admin.products.category', 'Categoria') . '</label>
                    <div class="d-flex gap-2 align-items-start">
                        <div class="flex-fill">
                            <input type="text" class="form-control" id="catSearchSingle" placeholder="' . htmlspecialchars(__('admin.products.search_category', 'Pesquisar categoria...'), ENT_QUOTES, 'UTF-8') . '" autocomplete="off">
                            <select class="form-select mt-2" name="categoria_id" id="catSelectSingle">
                                <option value="">' . __('admin.products.select', 'Selecione...') . '</option>
                            </select>
                        </div>
                        <button type="button" class="btn btn-outline-primary mt-0" id="btnNovaCatSingle" title="' . htmlspecialchars(__('admin.products.new_category', 'Nova categoria'), ENT_QUOTES, 'UTF-8') . '" style="border-radius:14px;min-width:42px;height:42px;"><i class="fas fa-plus"></i></button>
                    </div>
                    <div id="novaCatFormSingle" style="display:none" class="mt-2 p-2 border rounded" style="border-radius:12px;">
                        <div class="input-group input-group-sm">
                            <input type="text" class="form-control" id="novaCatNomeSingle" placeholder="' . htmlspecialchars(__('admin.products.new_category_name', 'Nome da nova categoria'), ENT_QUOTES, 'UTF-8') . '">
                            <button type="button" class="btn btn-primary btn-sm" id="btnSalvarCatSingle"><i class="fas fa-check"></i></button>
                            <button type="button" class="btn btn-outline-secondary btn-sm" id="btnCancelarCatSingle"><i class="fas fa-times"></i></button>
                        </div>
                        <div id="novaCatMsgSingle" class="small mt-1"></div>
                    </div>
                    <small class="text-muted">' . __('admin.products.optional', 'Opcional') . '</small>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold"><i class="fas fa-microphone me-1"></i>' . __('admin.products.voice_description', 'Descrição por voz (IA)') . '</label>
                    <div class="input-group">
                        <input type="text" class="form-control" id="transcricaoSingle" placeholder="' . htmlspecialchars(__('admin.products.mic_placeholder', 'Clique no microfone e descreva o produto...'), ENT_QUOTES, 'UTF-8') . '" readonly>
                        <button type="button" class="btn btn-outline-danger" id="btnMicSingle" title="' . htmlspecialchars(__('admin.products.record_audio', 'Gravar áudio'), ENT_QUOTES, 'UTF-8') . '"><i class="fas fa-microphone"></i></button>
                    </div>
                    <div id="micStatusSingle" class="small text-muted mt-1"></div>
                    <small class="text-muted">' . __('admin.products.voice_help', 'Grave um áudio descrevendo o produto. A IA vai transcrever e usar para preencher os campos automaticamente.') . '</small>
                    <input type="hidden" name="ia_descricao" id="iaDescricaoSingle">
                    <input type="hidden" name="ia_marca" id="iaMarcaSingle">
                    <input type="hidden" name="ia_especificacoes" id="iaEspecificacoesSingle">
                    <input type="hidden" name="ia_tags" id="iaTagsSingle">
                </div>
                <div class="form-check form-switch mb-3">
                    <input class="form-check-input" type="checkbox" role="switch" id="featuredSwitch" name="featured" value="1" checked>
                    <label class="form-check-label fw-semibold" for="featuredSwitch">' . __('admin.products.featured', 'Destaque (aparece na Home)') . '</label>
                </div>
                <div class="form-check form-switch mb-3">
                    <input class="form-check-input" type="checkbox" role="switch" id="ocultoSwitch" name="oculto" value="1">
                    <label class="form-check-label fw-semibold" for="ocultoSwitch">' . __('admin.products.hide_from_site', 'Ocultar em todo o site') . '</label>
                    <div class="small text-muted">' . __('admin.products.hide_help', 'Se marcado, o produto só aparece para admin/vendedor no pedido manual.') . '</div>
                </div>
                <div class="form-check form-switch mb-3">
                    <input class="form-check-input" type="checkbox" role="switch" id="outletSwitch" name="outlet" value="1">
                    <label class="form-check-label fw-semibold" for="outletSwitch">' . __('admin.products.outlet', 'Braziliana Outlet') . '</label>
                    <div class="small text-muted">' . __('admin.products.outlet_help', 'Se marcado, o produto aparece na página Braziliana Outlet.') . '</div>
                </div>
                <div class="form-check form-switch mb-3">
                    <input class="form-check-input" type="checkbox" role="switch" id="custoIgualPrecoSwitch" name="custo_igual_preco" value="1" checked>
                    <label class="form-check-label fw-semibold" for="custoIgualPrecoSwitch">' . __('admin.products.cost_equals_price', 'Custo = Valor do produto') . '</label>
                    <div class="small text-muted">' . __('admin.products.cost_equals_price_help', 'Se ativado, o custo será preenchido com o valor de venda.') . '</div>
                </div>
                <div class="form-check form-switch mb-3">
                    <input class="form-check-input" type="checkbox" role="switch" id="manterDadosSwitch">
                    <label class="form-check-label fw-semibold" for="manterDadosSwitch">' . __('admin.products.keep_data_after_save', 'Manter dados após salvar') . '</label>
                </div>
                <div id="produtoMsg" class="mb-2"></div>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-outline-secondary flex-fill" id="btnVoltarStep2">← ' . __('admin.products.back', 'Voltar') . '</button>
                    <button type="submit" class="btn btn-primary flex-fill btn-lg" id="btnSalvarProduto"><i class="fas fa-bolt me-2"></i>' . __('admin.products.save', 'Salvar') . '</button>
                </div>
            </form>
        </div>
        <!-- Lote (variantes) -->
        <div class="glass p-3 p-sm-4 mt-3" id="loteArea" style="display:none">
            <div class="fw-semibold mb-2">' . __('admin.products.batch_registration', 'Cadastro em lote') . ' — <span id="grupoNomeLote" class="text-primary"></span></div>
            <div class="small text-muted mb-3">' . __('admin.products.batch_same_data_help', 'Mesma foto, peso, preço e estoque para todos. Só muda a descrição.') . '</div>
            <form id="formLote" enctype="multipart/form-data">
                <input type="hidden" name="grupo_compras_id" id="inputGrupoIdLote">
                <div class="mb-3">
                    <label class="form-label fw-semibold">' . __('admin.products.product_photo', 'Foto do produto') . '</label>
                    <input type="file" class="form-control" name="capa" accept="image/*" id="capaInputLote">
                    <div id="capaPreviewLote" class="mt-2"></div>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-6">
                        <label class="form-label fw-semibold">' . __('admin.products.value_usd', 'Valor (USD)') . '</label>
                        <div class="input-group input-group-lg"><span class="input-group-text">$</span><input type="text" class="form-control" name="price" required inputmode="decimal" placeholder="0,00" id="lotePriceInput"></div>
                    </div>
                    <div class="col-6">
                        <label class="form-label fw-semibold">' . __('admin.products.weight_kg', 'Peso (kg)') . '</label>
                        <input type="text" class="form-control form-control-lg" name="weight" required inputmode="decimal" placeholder="0,000" id="loteWeightInput">
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold">' . __('admin.products.sale_price_usd', 'Valor Promocional (USD)') . ' <span class="text-muted fw-normal small">' . __('admin.products.optional', 'Opcional') . '</span></label>
                    <div class="input-group"><span class="input-group-text">$</span><input type="text" class="form-control" name="sale_price" inputmode="decimal" placeholder="' . htmlspecialchars(__('admin.products.leave_empty_no_promo', 'Deixe vazio se não houver promoção'), ENT_QUOTES, 'UTF-8') . '" id="loteSalePriceInput"></div>
                    <small class="text-muted">' . __('admin.products.sale_price_help', 'Se preenchido, o produto aparece com preço riscado e destaque no valor promocional.') . '</small>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold">' . __('admin.products.sale_price_expires', 'Data Limite da Promoção') . ' <span class="text-muted fw-normal small">' . __('admin.products.optional', 'Opcional') . '</span></label>
                    <input type="datetime-local" class="form-control" name="sale_price_expires" placeholder="' . htmlspecialchars(__('admin.products.leave_empty_no_deadline', 'Deixe vazio para promoção sem prazo'), ENT_QUOTES, 'UTF-8') . '" id="loteSalePriceExpiresInput">
                    <small class="text-muted">' . __('admin.products.sale_price_expires_help', 'Após essa data, o preço volta ao valor normal automaticamente.') . '</small>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-6">
                        <label class="form-label fw-semibold">' . __('admin.products.stock', 'Estoque') . '</label>
                        <input type="number" class="form-control form-control-lg" name="stock" value="999" min="0" id="loteStockInput">
                    </div>
                    <div class="col-6 d-flex align-items-end">
                        <div class="form-check form-switch mb-2">
                            <input class="form-check-input" type="checkbox" role="switch" id="loteFeaturedSwitch" name="featured" value="1" checked>
                            <label class="form-check-label fw-semibold" for="loteFeaturedSwitch">' . __('admin.products.featured', 'Destaque') . '</label>
                        </div>
                    </div>
                </div>
                <div class="form-check form-switch mb-3">
                    <input class="form-check-input" type="checkbox" role="switch" id="ocultoSwitchLote" name="oculto" value="1">
                    <label class="form-check-label fw-semibold" for="ocultoSwitchLote">' . __('admin.products.hide_from_site', 'Ocultar em todo o site') . '</label>
                    <div class="small text-muted">' . __('admin.products.hide_help_batch', 'Se marcado, os produtos só aparecem para admin/vendedor no pedido manual.') . '</div>
                </div>
                <div class="form-check form-switch mb-3">
                    <input class="form-check-input" type="checkbox" role="switch" id="outletSwitchLote" name="outlet" value="1">
                    <label class="form-check-label fw-semibold" for="outletSwitchLote">' . __('admin.products.outlet', 'Braziliana Outlet') . '</label>
                    <div class="small text-muted">' . __('admin.products.outlet_help_batch', 'Se marcado, os produtos aparecem na página Braziliana Outlet.') . '</div>
                </div>
                <div class="form-check form-switch mb-3">
                    <input class="form-check-input" type="checkbox" role="switch" id="custoIgualPrecoSwitchLote" name="custo_igual_preco" value="1" checked>
                    <label class="form-check-label fw-semibold" for="custoIgualPrecoSwitchLote">' . __('admin.products.cost_equals_price', 'Custo = Valor do produto') . '</label>
                    <div class="small text-muted">' . __('admin.products.cost_equals_price_help', 'Se ativado, o custo será preenchido com o valor de venda.') . '</div>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold">NCM</label>
                    <input type="text" class="form-control" id="ncmSearchLote" placeholder="' . htmlspecialchars(__('admin.products.search_ncm', 'Pesquisar NCM (código ou descrição)...'), ENT_QUOTES, 'UTF-8') . '" autocomplete="off">
                    <select class="form-select mt-2" name="ncm" id="ncmSelectLote">
                        <option value="">' . __('admin.products.select_placeholder', 'Selecione...') . '</option>
                    </select>
                    <small class="text-muted">' . __('admin.products.optional_applied_all_batch', 'Opcional — aplicado a todos os itens do lote') . '</small>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold">' . __('admin.products.category', 'Categoria') . '</label>
                    <div class="d-flex gap-2 align-items-start">
                        <div class="flex-fill">
                            <input type="text" class="form-control" id="catSearchLote" placeholder="' . htmlspecialchars(__('admin.products.search_category', 'Pesquisar categoria...'), ENT_QUOTES, 'UTF-8') . '" autocomplete="off">
                            <select class="form-select mt-2" name="categoria_id" id="catSelectLote">
                                <option value="">' . __('admin.products.select_placeholder', 'Selecione...') . '</option>
                            </select>
                        </div>
                        <button type="button" class="btn btn-outline-primary mt-0" id="btnNovaCatLote" title="' . htmlspecialchars(__('admin.products.new_category', 'Nova categoria'), ENT_QUOTES, 'UTF-8') . '" style="border-radius:14px;min-width:42px;height:42px;"><i class="fas fa-plus"></i></button>
                    </div>
                    <div id="novaCatFormLote" style="display:none" class="mt-2 p-2 border rounded" style="border-radius:12px;">
                        <div class="input-group input-group-sm">
                            <input type="text" class="form-control" id="novaCatNomeLote" placeholder="' . htmlspecialchars(__('admin.products.new_category_name', 'Nome da nova categoria'), ENT_QUOTES, 'UTF-8') . '">
                            <button type="button" class="btn btn-primary btn-sm" id="btnSalvarCatLote"><i class="fas fa-check"></i></button>
                            <button type="button" class="btn btn-outline-secondary btn-sm" id="btnCancelarCatLote"><i class="fas fa-times"></i></button>
                        </div>
                        <div id="novaCatMsgLote" class="small mt-1"></div>
                    </div>
                    <small class="text-muted">' . __('admin.products.optional_applied_all_batch_f', 'Opcional — aplicada a todos os itens do lote') . '</small>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold"><i class="fas fa-microphone me-1"></i>' . __('admin.products.voice_description_ai', 'Descrição por voz (IA)') . '</label>
                    <div class="input-group">
                        <input type="text" class="form-control" id="transcricaoLote" placeholder="' . htmlspecialchars(__('admin.products.click_mic_describe', 'Clique no microfone e descreva o produto...'), ENT_QUOTES, 'UTF-8') . '" readonly>
                        <button type="button" class="btn btn-outline-danger" id="btnMicLote" title="' . htmlspecialchars(__('admin.products.record_audio', 'Gravar áudio'), ENT_QUOTES, 'UTF-8') . '"><i class="fas fa-microphone"></i></button>
                    </div>
                    <div id="micStatusLote" class="small text-muted mt-1"></div>
                    <small class="text-muted">' . __('admin.products.voice_description_help', 'Grave um áudio descrevendo o produto. A IA vai preencher os campos automaticamente.') . '</small>
                    <input type="hidden" name="ia_descricao" id="iaDescricaoLote">
                    <input type="hidden" name="ia_marca" id="iaMarcaLote">
                    <input type="hidden" name="ia_especificacoes" id="iaEspecificacoesLote">
                    <input type="hidden" name="ia_tags" id="iaTagsLote">
                </div>
                <hr>
                <div class="fw-semibold mb-2"><i class="fas fa-list me-1"></i>' . __('admin.products.descriptions_variants', 'Descrições (variantes)') . '</div>
                <div class="small text-muted mb-3">' . __('admin.products.add_description_per_variant', 'Adicione uma descrição para cada variante do produto.') . '</div>
                <div id="loteDescricoes">
                    <div class="input-group mb-2 lote-desc-row">
                        <span class="input-group-text" style="border-top-right-radius:0;border-bottom-right-radius:0;min-width:36px;justify-content:center;">1</span>
                        <input type="text" class="form-control" name="descricoes[]" required placeholder="' . htmlspecialchars(__('admin.products.eg_iphone_variant', 'Ex: iPhone 15 Pro - Azul 128GB'), ENT_QUOTES, 'UTF-8') . '" autocomplete="off">
                    </div>
                </div>
                <button type="button" class="btn btn-outline-primary btn-sm mb-3" id="btnAddDescricao"><i class="fas fa-plus me-1"></i>' . __('admin.products.add_description', 'Adicionar descrição') . '</button>
                <div id="loteMsg"></div>
                <div id="loteProgress" style="display:none" class="mb-3">
                    <div class="progress" style="height:24px;border-radius:12px;">
                        <div class="progress-bar" id="loteProgressBar" role="progressbar" style="width:0%">0%</div>
                    </div>
                    <div class="small text-muted mt-1" id="loteProgressLabel">' . __('admin.products.saving', 'Salvando...') . '</div>
                </div>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-outline-secondary flex-fill" id="btnVoltarStep2Lote">← ' . __('admin.products.back', 'Voltar') . '</button>
                    <button type="submit" class="btn btn-primary flex-fill btn-lg" id="btnSalvarLote"><i class="fas fa-bolt me-2"></i>' . __('admin.products.save_all', 'Salvar todos') . '</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
const GRUPOS = ' . $gruposJson . ';
const NCM_OPTIONS = ' . $ncmOptionsJson . ';
const LOJAS = ' . $lojasJson . ';
const DESAPEGUISTAS = ' . $desapeguistasJson . ';
let grupoSelecionado = null;
let modoProdutoSite = false;
let modoDesapego = false;
let currentStep = 1;

// Popular selects de NCM
function populateNcmSelect(selectId) {
    const sel = document.getElementById(selectId);
    if (!sel) return;
    NCM_OPTIONS.forEach(n => {
        const opt = document.createElement("option");
        opt.value = n.code;
        opt.textContent = n.code + " - " + n.label;
        sel.appendChild(opt);
    });
}
populateNcmSelect("ncmSelectSingle");
populateNcmSelect("ncmSelectLote");

// Filtro de pesquisa NCM
function setupNcmFilter(inputId, selectId) {
    const input = document.getElementById(inputId);
    const select = document.getElementById(selectId);
    if (!input || !select) return;
    input.addEventListener("input", function() {
        const q = (input.value || "").toLowerCase().trim();
        let firstVisible = null;
        Array.from(select.options).forEach(opt => {
            if (opt.value === "") { opt.hidden = q !== ""; return; }
            const text = (opt.text || "").toLowerCase();
            const visible = q === "" || text.includes(q);
            opt.hidden = !visible;
            if (visible && !firstVisible) firstVisible = opt;
        });
        if (q !== "" && firstVisible) {
            select.value = firstVisible.value;
        } else if (q === "") {
            select.value = "";
        }
    });
}
setupNcmFilter("ncmSearchSingle", "ncmSelectSingle");
setupNcmFilter("ncmSearchLote", "ncmSelectLote");

function showStep(n) {
    document.querySelectorAll(".step").forEach(s => s.classList.remove("active"));
    document.getElementById("step" + n).classList.add("active");
    document.querySelectorAll(".step-dot").forEach((d,i) => d.classList.toggle("active", i < n));
    const subtitles = ["Selecione ou crie um grupo","Como deseja cadastrar?","Dados do produto"];
    document.getElementById("stepSubtitle").textContent = subtitles[n-1];
    currentStep = n;
}

function renderGrupos() {
    const lista = document.getElementById("listaGrupos");
    const empty = document.getElementById("emptyGrupos");
    lista.innerHTML = "";
    if (!GRUPOS.length) { empty.style.display = ""; return; }
    empty.style.display = "none";
    GRUPOS.forEach(g => {
        const div = document.createElement("div");
        div.className = "col-12";
        div.innerHTML = `<div class="card border-0 shadow-sm grupo-card p-3 d-flex flex-row align-items-center gap-3" data-id="${g.id}" data-nome="${g.nome}" data-imposto-local="${g.imposto_local_percent || 0}">
            <i class="fas fa-store fa-lg text-muted"></i>
            <div class="flex-fill">
                <div class="fw-semibold">${g.nome}</div>
                ${parseFloat(g.imposto_local_percent || 0) > 0 ? \'<div class="small text-warning">Imposto local \' + parseFloat(g.imposto_local_percent).toFixed(0) + \'%</div>\' : ""}
            </div>
            <i class="fas fa-chevron-right text-muted"></i>
        </div>`;
        div.querySelector(".grupo-card").addEventListener("click", () => selecionarGrupo(g));
        lista.appendChild(div);
    });
}

function selecionarGrupo(g) {
    grupoSelecionado = g;
    modoProdutoSite = false;
    modoDesapego = false;
    document.getElementById("lojaFieldSingle").style.display = "none";
    document.getElementById("desapeguistaFieldSingle").style.display = "none";
    document.getElementById("inputDesapego").value = "0";
    document.getElementById("grupoSelecionadoNome").textContent = g.nome;
    document.getElementById("grupoNomeProduto").textContent = g.nome;
    document.getElementById("grupoNomeLote").textContent = g.nome;
    document.getElementById("inputGrupoId").value = g.id;
    document.getElementById("inputGrupoIdLote").value = g.id;
    showStep(2);
}

// Abrir form novo grupo
document.getElementById("btnAbrirGrupo").addEventListener("click", () => {
    document.getElementById("formNovoGrupo").style.display = "";
    document.getElementById("btnAbrirGrupo").style.display = "none";
});
document.getElementById("ngImposto").addEventListener("change", function() {
    document.getElementById("ngImpostoPercentWrap").style.display = this.checked ? "" : "none";
});
document.getElementById("btnCancelarGrupo").addEventListener("click", () => {
    document.getElementById("formNovoGrupo").style.display = "none";
    document.getElementById("btnAbrirGrupo").style.display = "";
});

document.getElementById("btnSalvarNovoGrupo").addEventListener("click", async () => {
    const btn = document.getElementById("btnSalvarNovoGrupo");
    const msg = document.getElementById("msgNovoGrupo");
    const nome = document.getElementById("ngNome").value.trim();
    if (!nome) { msg.innerHTML = \'<div class="alert alert-danger py-1 small">' . htmlspecialchars(__('admin.products.js_name_required', 'Nome obrigatório.'), ENT_QUOTES, 'UTF-8') . '</div>\'; return; }
    btn.disabled = true; btn.innerHTML = \'<i class="fas fa-spinner fa-spin me-1"></i>' . htmlspecialchars(__('admin.products.js_creating', 'Criando...'), ENT_QUOTES, 'UTF-8') . '\';
    const fd = new FormData();
    fd.append("nome", nome);
    fd.append("descricao", document.getElementById("ngDesc").value);
    if (document.getElementById("ngImposto").checked) {
        fd.append("cobra_imposto_eua", "1");
        fd.append("imposto_local_percent", document.getElementById("ngImpostoPercent").value || "8");
    } else {
        fd.append("imposto_local_percent", "0");
    }
    if (document.getElementById("ngClubeOnly").checked) {
        fd.append("clube_only", "1");
    }
    fd.append("ativo", document.getElementById("ngAtivo").checked ? "1" : "0");
    const r = await fetch("/admin/grupos-compras/salvar", {method:"POST", body:fd});
    const j = await r.json();
    btn.disabled = false; btn.innerHTML = \'<i class="fas fa-check me-1"></i>' . htmlspecialchars(__('admin.products.js_create_group', 'Criar grupo'), ENT_QUOTES, 'UTF-8') . '\';
    if (j.ok) {
        GRUPOS.push(j.grupo);
        renderGrupos();
        document.getElementById("formNovoGrupo").style.display = "none";
        document.getElementById("btnAbrirGrupo").style.display = "";
        document.getElementById("ngNome").value = "";
        document.getElementById("ngDesc").value = "";
        document.getElementById("ngImposto").checked = false;
        document.getElementById("ngImpostoPercentWrap").style.display = "none";
        document.getElementById("ngImpostoPercent").value = "7";
        document.getElementById("ngClubeOnly").checked = false;
        selecionarGrupo(j.grupo);
    } else { msg.innerHTML = \'<div class="alert alert-danger py-1 small">\' + (j.msg||"' . htmlspecialchars(__('admin.products.js_error', 'Erro'), ENT_QUOTES, 'UTF-8') . '") + \'</div>\'; }
});

// Tipo de cadastro
document.getElementById("btnNovoProduto").addEventListener("click", () => {
    document.getElementById("loteArea").style.display = "none";
    document.getElementById("formProduto").style.display = "";
    showStep(3);
});
document.getElementById("btnEmLote").addEventListener("click", () => {
    document.getElementById("formProduto").style.display = "none";
    document.getElementById("loteArea").style.display = "";
    showStep(3);
});

document.getElementById("btnVoltarStep1").addEventListener("click", () => showStep(1));
document.getElementById("btnVoltarStep2").addEventListener("click", () => showStep(2));
document.getElementById("btnVoltarStep2Lote").addEventListener("click", () => showStep(2));

// Preview foto (produto individual)
document.getElementById("capaInput").addEventListener("change", function(e) {
    const preview = document.getElementById("capaPreview");
    preview.innerHTML = "";
    const file = (e.target.files||[])[0];
    if (file && file.type.startsWith("image/")) {
        const reader = new FileReader();
        reader.onload = ev => {
            const img = document.createElement("img");
            img.src = ev.target.result;
            img.style.cssText = "width:100%;max-height:200px;object-fit:cover;border-radius:14px;";
            preview.appendChild(img);
        };
        reader.readAsDataURL(file);
    }
});

// Preview foto (lote)
document.getElementById("capaInputLote").addEventListener("change", function(e) {
    const preview = document.getElementById("capaPreviewLote");
    preview.innerHTML = "";
    const file = (e.target.files||[])[0];
    if (file && file.type.startsWith("image/")) {
        const reader = new FileReader();
        reader.onload = ev => {
            const img = document.createElement("img");
            img.src = ev.target.result;
            img.style.cssText = "width:100%;max-height:200px;object-fit:cover;border-radius:14px;";
            preview.appendChild(img);
        };
        reader.readAsDataURL(file);
    }
});

// Lote: adicionar/remover descrições
let descCount = 1;
function renumerarDescricoes() {
    const rows = document.querySelectorAll("#loteDescricoes .lote-desc-row");
    rows.forEach((row, i) => {
        row.querySelector(".input-group-text").textContent = i + 1;
    });
    descCount = rows.length;
    // Mostrar/esconder botão remover
    rows.forEach(row => {
        const btn = row.querySelector(".btn-remove-desc");
        if (btn) btn.style.display = rows.length > 1 ? "" : "none";
    });
}

function criarLinhaDescricao() {
    descCount++;
    const div = document.createElement("div");
    div.className = "input-group mb-2 lote-desc-row";
    div.innerHTML = \'<span class="input-group-text" style="border-top-right-radius:0;border-bottom-right-radius:0;min-width:36px;justify-content:center;">\' + descCount + \'</span>\'
        + \'<input type="text" class="form-control" name="descricoes[]" required placeholder="' . htmlspecialchars(__('admin.products.variant_description', 'Descrição da variante'), ENT_QUOTES, 'UTF-8') . '" autocomplete="off">\'
        + \'<button type="button" class="btn btn-outline-danger btn-remove-desc" style="border-top-left-radius:0;border-bottom-left-radius:0;"><i class="fas fa-times"></i></button>\';
    div.querySelector(".btn-remove-desc").addEventListener("click", () => {
        div.remove();
        renumerarDescricoes();
    });
    document.getElementById("loteDescricoes").appendChild(div);
    renumerarDescricoes();
    div.querySelector("input").focus();
}

document.getElementById("btnAddDescricao").addEventListener("click", criarLinhaDescricao);

// Lote: submit via AJAX
document.getElementById("formLote").addEventListener("submit", async function(e) {
    e.preventDefault();
    const msg = document.getElementById("loteMsg");
    const progress = document.getElementById("loteProgress");
    const bar = document.getElementById("loteProgressBar");
    const label = document.getElementById("loteProgressLabel");
    const btn = document.getElementById("btnSalvarLote");

    const descInputs = document.querySelectorAll(\'#loteDescricoes input[name="descricoes[]"]\');
    const descricoes = [];
    descInputs.forEach(inp => { const v = inp.value.trim(); if (v) descricoes.push(v); });

    if (!descricoes.length) {
        msg.innerHTML = \'<div class="alert alert-danger py-1 small">' . htmlspecialchars(__('admin.products.js_add_at_least_one_desc', 'Adicione pelo menos uma descrição.'), ENT_QUOTES, 'UTF-8') . '</div>\';
        return;
    }

    const price = document.getElementById("lotePriceInput").value.trim();
    const weight = document.getElementById("loteWeightInput").value.trim();
    if (!price || !weight) {
        msg.innerHTML = \'<div class="alert alert-danger py-1 small">' . htmlspecialchars(__('admin.products.js_fill_value_weight', 'Preencha valor e peso.'), ENT_QUOTES, 'UTF-8') . '</div>\';
        return;
    }

    btn.disabled = true;
    msg.innerHTML = "";
    progress.style.display = "";
    bar.style.width = "0%";
    bar.textContent = "0%";
    label.textContent = "' . htmlspecialchars(__('admin.products.js_saving_x_of', 'Salvando'), ENT_QUOTES, 'UTF-8') . ' 0 ' . htmlspecialchars(__('admin.products.js_of', 'de'), ENT_QUOTES, 'UTF-8') . ' " + descricoes.length + "...";

    let okCount = 0;
    let failCount = 0;
    const total = descricoes.length;
    const resultados = [];

    for (let i = 0; i < total; i++) {
        const fd = new FormData();
        fd.append("grupo_compras_id", document.getElementById("inputGrupoIdLote").value);
        fd.append("price", price);
        fd.append("weight", weight);
        fd.append("stock", document.getElementById("loteStockInput").value);
        fd.append("featured", document.getElementById("loteFeaturedSwitch").checked ? "1" : "0");
        fd.append("oculto", document.getElementById("ocultoSwitchLote") && document.getElementById("ocultoSwitchLote").checked ? "1" : "0");
        fd.append("outlet", document.getElementById("outletSwitchLote") && document.getElementById("outletSwitchLote").checked ? "1" : "0");
        fd.append("desapego", document.getElementById("inputDesapego").value || "0");
        if (document.getElementById("desapeguistaSelectSingle") && document.getElementById("desapeguistaSelectSingle").value) {
            fd.append("desapeguista_id", document.getElementById("desapeguistaSelectSingle").value);
        }
        fd.append("custo_igual_preco", document.getElementById("custoIgualPrecoSwitchLote") && document.getElementById("custoIgualPrecoSwitchLote").checked ? "1" : "0");
        fd.append("name", descricoes[i]);
        const salePriceLote = document.getElementById("loteSalePriceInput").value.trim();
        if (salePriceLote) fd.append("sale_price", salePriceLote);
        const ncmLoteVal = document.getElementById("ncmSelectLote").value;
        if (ncmLoteVal) fd.append("ncm", ncmLoteVal);
        const catLoteVal = document.getElementById("catSelectLote").value;
        if (catLoteVal) fd.append("categoria_id", catLoteVal);
        // IA fields
        const iaDescLote = document.getElementById("iaDescricaoLote").value;
        if (iaDescLote) fd.append("ia_descricao", iaDescLote);
        const iaMarcaLote = document.getElementById("iaMarcaLote").value;
        if (iaMarcaLote) fd.append("ia_marca", iaMarcaLote);
        const iaSpecLote = document.getElementById("iaEspecificacoesLote").value;
        if (iaSpecLote) fd.append("ia_especificacoes", iaSpecLote);
        const iaTagsLote = document.getElementById("iaTagsLote").value;
        if (iaTagsLote) fd.append("ia_tags", iaTagsLote);

        // Enviar foto apenas no primeiro produto, depois reutilizar o path
        const capaFile = document.getElementById("capaInputLote").files[0];
        if (capaFile) fd.append("capa", capaFile);

        // Se já temos foto do primeiro produto, enviar o path pra reutilizar
        if (i > 0 && resultados.length > 0 && resultados[0].foto_principal) {
            fd.append("reutilizar_foto", resultados[0].foto_principal);
        }

        try {
            const resp = await fetch("/admin/produtos/cadastro-rapido/salvar-lote", { method: "POST", body: fd });
            const json = await resp.json();
            if (json.ok) {
                okCount++;
                resultados.push(json);
            } else {
                failCount++;
            }
        } catch (err) {
            failCount++;
        }

        const pct = Math.round(((i + 1) / total) * 100);
        bar.style.width = pct + "%";
        bar.textContent = pct + "%";
        label.textContent = "' . htmlspecialchars(__('admin.products.js_saving_x_of', 'Salvando'), ENT_QUOTES, 'UTF-8') . ' " + (i + 1) + " ' . htmlspecialchars(__('admin.products.js_of', 'de'), ENT_QUOTES, 'UTF-8') . ' " + total + "...";
    }

    progress.style.display = "none";
    btn.disabled = false;

    if (okCount > 0 && failCount === 0) {
        msg.innerHTML = \'<div class="alert alert-success" style="border-radius:14px;"><i class="fas fa-check-circle me-2"></i>\' + okCount + \' ' . htmlspecialchars(__('admin.products.js_products_saved_success', 'produto(s) cadastrado(s) com sucesso.'), ENT_QUOTES, 'UTF-8') . '</div>\'
            + \'<div class="d-grid gap-2 mt-2"><a class="btn btn-primary" href="/admin/produtos/cadastro-rapido"><i class="fas fa-plus me-1"></i>' . htmlspecialchars(__('admin.products.js_new_registration', 'Novo cadastro'), ENT_QUOTES, 'UTF-8') . '</a></div>\';
    } else if (okCount > 0) {
        msg.innerHTML = \'<div class="alert alert-warning" style="border-radius:14px;"><i class="fas fa-exclamation-triangle me-2"></i>\' + okCount + \' ' . htmlspecialchars(__('admin.products.js_saved_partial_1', 'salvo(s),'), ENT_QUOTES, 'UTF-8') . ' \' + failCount + \' ' . htmlspecialchars(__('admin.products.js_saved_partial_2', 'com falha.'), ENT_QUOTES, 'UTF-8') . '</div>\';
    } else {
        msg.innerHTML = \'<div class="alert alert-danger" style="border-radius:14px;"><i class="fas fa-times-circle me-2"></i>' . htmlspecialchars(__('admin.products.js_no_product_saved', 'Nenhum produto foi salvo. Verifique os dados.'), ENT_QUOTES, 'UTF-8') . '</div>\';
    }
});

// Submit AJAX do formulário individual (com suporte a "Manter dados")
document.getElementById("formProduto").addEventListener("submit", async function(e) {
    e.preventDefault();
    const btn = document.getElementById("btnSalvarProduto");
    const msg = document.getElementById("produtoMsg");
    const manterDados = document.getElementById("manterDadosSwitch").checked;

    btn.disabled = true;
    btn.innerHTML = \'<i class="fas fa-spinner fa-spin me-2"></i>' . htmlspecialchars(__('admin.products.js_saving', 'Salvando...'), ENT_QUOTES, 'UTF-8') . '\';
    msg.innerHTML = "";

    const fd = new FormData(this);

    try {
        const resp = await fetch("/admin/produtos/cadastro-rapido/salvar", { method: "POST", body: fd, headers: {"X-Requested-With": "XMLHttpRequest"} });
        const json = await resp.json();

        if (json.ok) {
            if (manterDados) {
                const fotoPath = json.foto_principal || null;
                if (fotoPath) {
                    let reutilizarInput = document.getElementById("reutilizarFotoInput");
                    if (!reutilizarInput) {
                        reutilizarInput = document.createElement("input");
                        reutilizarInput.type = "hidden";
                        reutilizarInput.id = "reutilizarFotoInput";
                        reutilizarInput.name = "reutilizar_foto";
                        this.appendChild(reutilizarInput);
                    }
                    reutilizarInput.value = fotoPath;
                }
                document.getElementById("capaInput").value = "";
                msg.innerHTML = \'<div class="alert alert-success py-2 small" style="border-radius:12px;"><i class="fas fa-check-circle me-1"></i>' . htmlspecialchars(__('admin.products.js_product_saved_kept', 'Produto salvo! Dados mantidos para o próximo.'), ENT_QUOTES, 'UTF-8') . '</div>\';
                this.querySelector(\'input[name="name"]\').value = "";
                this.querySelector(\'input[name="name"]\').focus();
            } else {
                const successArea = document.getElementById("successArea");
                const pid = json.id || 0;
                const pnome = json.name || "";
                const pfoto = json.foto_principal || "/uploads/produtos/placeholder.jpg";
                const plink = "/produto/detalhes/" + pid;
                const cardHtml = \'<div class="alert alert-success d-flex align-items-start gap-2" role="alert" style="border-radius:14px;">\'
                    + \'<i class="fas fa-check-circle mt-1"></i>\'
                    + \'<div><div class="fw-bold">' . htmlspecialchars(__('admin.products.js_product_saved_success', 'Produto salvo com sucesso.'), ENT_QUOTES, 'UTF-8') . '</div></div>\'
                    + \'</div>\'
                    + \'<div class="card border-0 shadow-sm mb-3" style="border-radius:18px;overflow:hidden;">\'
                    + \'<div class="row g-0"><div class="col-4"><img src="\' + pfoto + \'" alt="\' + pnome + \'" style="width:100%;height:100%;object-fit:cover;min-height:92px;"></div>\'
                    + \'<div class="col-8"><div class="card-body py-3"><div class="fw-bold">\' + pnome + \'</div>\'
                    + \'<div class="d-grid gap-2 mt-2">\'
                    + \'<a class="btn btn-outline-primary btn-sm" href="\' + plink + \'" target="_blank"><i class="fas fa-external-link-alt me-1"></i>' . htmlspecialchars(__('admin.products.js_open_product', 'Abrir produto'), ENT_QUOTES, 'UTF-8') . '</a>\'
                    + \'<a class="btn btn-primary btn-sm" href="/admin/produtos/cadastro-rapido"><i class="fas fa-plus me-1"></i>' . htmlspecialchars(__('admin.products.js_new_product', 'Novo produto'), ENT_QUOTES, 'UTF-8') . '</a>\'
                    + \'</div></div></div></div></div>\';
                if (successArea) {
                    successArea.innerHTML = cardHtml;
                    successArea.scrollIntoView({ behavior: "smooth", block: "start" });
                } else {
                    msg.innerHTML = cardHtml;
                }
                this.reset();
                document.getElementById("capaPreview").innerHTML = "";
            }
        } else {
            msg.innerHTML = \'<div class="alert alert-danger py-2 small" style="border-radius:12px;"><i class="fas fa-times-circle me-1"></i>\' + (json.error || json.msg || "' . htmlspecialchars(__('admin.products.js_error_saving', 'Erro ao salvar.'), ENT_QUOTES, 'UTF-8') . '") + \'</div>\';
        }
    } catch (err) {
        msg.innerHTML = \'<div class="alert alert-danger py-2 small" style="border-radius:12px;"><i class="fas fa-times-circle me-1"></i>' . htmlspecialchars(__('admin.products.js_connection_error', 'Erro de conexão. Tente novamente.'), ENT_QUOTES, 'UTF-8') . '</div>\';
    }

    btn.disabled = false;
    btn.innerHTML = \'<i class="fas fa-bolt me-2"></i>' . htmlspecialchars(__('admin.products.save', 'Salvar'), ENT_QUOTES, 'UTF-8') . '\';
});

renderGrupos();

// Auto-selecionar grupo se veio via ?grupo_id=X
(function() {
    var params = new URLSearchParams(window.location.search);
    var gid = parseInt(params.get("grupo_id") || "0", 10);
    if (gid > 0) {
        var g = GRUPOS.find(function(gr) { return parseInt(gr.id, 10) === gid; });
        if (g) {
            selecionarGrupo(g);
        }
    }
})();

// ─── Produto para o Site (sem grupo) ───
document.getElementById("btnProdutoSite").addEventListener("click", function() {
    modoProdutoSite = true;
    modoDesapego = false;
    grupoSelecionado = null;
    document.getElementById("inputGrupoId").value = "";
    document.getElementById("inputDesapego").value = "0";
    document.getElementById("grupoNomeProduto").textContent = "' . htmlspecialchars(__('admin.products.product_for_site', 'Produto para o Site'), ENT_QUOTES, 'UTF-8') . '";
    document.getElementById("grupoSelecionadoNome").textContent = "' . htmlspecialchars(__('admin.products.product_for_site', 'Produto para o Site'), ENT_QUOTES, 'UTF-8') . '";
    document.getElementById("lojaFieldSingle").style.display = "";
    document.getElementById("desapeguistaFieldSingle").style.display = "none";
    document.getElementById("loteArea").style.display = "none";
    document.getElementById("formProduto").style.display = "";
    showStep(3);
});

// ─── Desapego Braziliana ───
document.getElementById("btnDesapego").addEventListener("click", function() {
    modoDesapego = true;
    modoProdutoSite = false;
    grupoSelecionado = null;
    document.getElementById("inputGrupoId").value = "";
    document.getElementById("inputDesapego").value = "1";
    document.getElementById("grupoNomeProduto").textContent = "' . htmlspecialchars(__('admin.products.desapego', 'Desapego Braziliana'), ENT_QUOTES, 'UTF-8') . '";
    document.getElementById("grupoSelecionadoNome").textContent = "' . htmlspecialchars(__('admin.products.desapego', 'Desapego Braziliana'), ENT_QUOTES, 'UTF-8') . '";
    document.getElementById("lojaFieldSingle").style.display = "none";
    document.getElementById("desapeguistaFieldSingle").style.display = "";
    populateDesapeguistaSelect("desapeguistaSelectSingle");
    document.getElementById("loteArea").style.display = "none";
    document.getElementById("formProduto").style.display = "";
    showStep(3);
});

// Popular select de lojas
function populateLojaSelect(selectId) {
    var sel = document.getElementById(selectId);
    if (!sel) return;
    sel.innerHTML = \'<option value="">' . htmlspecialchars(__('admin.products.select_store', 'Selecione a loja...'), ENT_QUOTES, 'UTF-8') . '</option>\';
    LOJAS.forEach(function(l) {
        var opt = document.createElement("option");
        opt.value = l.id;
        opt.textContent = l.nome;
        sel.appendChild(opt);
    });
}
populateLojaSelect("lojaSelectSingle");

// Popular select de desapeguistas
function populateDesapeguistaSelect(selectId) {
    var sel = document.getElementById(selectId);
    if (!sel) return;
    sel.innerHTML = \'<option value="">' . htmlspecialchars(__('admin.products.none_own_product', 'Nenhum (produto próprio)'), ENT_QUOTES, 'UTF-8') . '</option>\';
    DESAPEGUISTAS.forEach(function(d) {
        var opt = document.createElement("option");
        opt.value = d.id;
        opt.textContent = d.nome + " (" + d.desapeguista_comissao + "%)";
        sel.appendChild(opt);
    });
}

// Filtro de pesquisa de loja
(function() {
    var input = document.getElementById("lojaSearchSingle");
    var select = document.getElementById("lojaSelectSingle");
    if (!input || !select) return;
    input.addEventListener("input", function() {
        var q = (input.value || "").toLowerCase().trim();
        Array.from(select.options).forEach(function(opt) {
            if (opt.value === "") { opt.hidden = q !== ""; return; }
            opt.hidden = q !== "" && !(opt.text || "").toLowerCase().includes(q);
        });
        var visible = Array.from(select.options).find(function(o) { return !o.hidden && o.value !== ""; });
        if (q !== "" && visible) select.value = visible.value;
        else if (q === "") select.value = "";
    });
})();

// Nova loja inline
(function() {
    var btn = document.getElementById("btnNovaLojaSingle");
    var form = document.getElementById("novaLojaFormSingle");
    var input = document.getElementById("novaLojaNomeSingle");
    var btnSalvar = document.getElementById("btnSalvarLojaSingle");
    var btnCancelar = document.getElementById("btnCancelarLojaSingle");
    var msg = document.getElementById("novaLojaMsgSingle");
    if (!btn || !form) return;
    btn.addEventListener("click", function() { form.style.display = ""; input.value = ""; msg.innerHTML = ""; input.focus(); });
    btnCancelar.addEventListener("click", function() { form.style.display = "none"; });
    btnSalvar.addEventListener("click", async function() {
        var nome = input.value.trim();
        if (!nome) { msg.innerHTML = \'<span class="text-danger">' . htmlspecialchars(__('admin.products.js_name_required', 'Nome obrigatório.'), ENT_QUOTES, 'UTF-8') . '</span>\'; return; }
        btnSalvar.disabled = true; msg.innerHTML = \'<i class="fas fa-spinner fa-spin"></i>\';
        try {
            var fd = new FormData(); fd.append("nome", nome);
            var r = await fetch("/admin/lojas/salvar", { method: "POST", body: fd, headers: {"X-Requested-With": "XMLHttpRequest"} });
            var j = await r.json();
            if (j.success || j.ok) {
                var novaLoja = j.loja || { id: j.id, nome: nome };
                LOJAS.push(novaLoja);
                populateLojaSelect("lojaSelectSingle");
                document.getElementById("lojaSelectSingle").value = novaLoja.id;
                form.style.display = "none"; msg.innerHTML = "";
            } else { msg.innerHTML = \'<span class="text-danger">\' + (j.error || j.message || "' . htmlspecialchars(__('admin.products.js_error', 'Erro'), ENT_QUOTES, 'UTF-8') . '") + \'</span>\'; }
        } catch(e) { msg.innerHTML = \'<span class="text-danger">' . htmlspecialchars(__('admin.products.js_connection_error_short', 'Erro de conexão.'), ENT_QUOTES, 'UTF-8') . '</span>\'; }
        btnSalvar.disabled = false;
    });
    input.addEventListener("keydown", function(e) { if (e.key === "Enter") { e.preventDefault(); btnSalvar.click(); } });
})();

// ─── Categorias ───
let CATEGORIAS = [];
async function loadCategorias() {
    try {
        const r = await fetch("/admin/produtos/cadastro-rapido/categorias");
        const j = await r.json();
        if (j.ok) CATEGORIAS = j.categorias || [];
    } catch(e) {}
    populateCatSelect("catSelectSingle");
    populateCatSelect("catSelectLote");
}
function populateCatSelect(id) {
    const sel = document.getElementById(id);
    if (!sel) return;
    sel.innerHTML = \'<option value="">' . htmlspecialchars(__('admin.products.select_placeholder', 'Selecione...'), ENT_QUOTES, 'UTF-8') . '</option>\';
    CATEGORIAS.forEach(c => {
        const opt = document.createElement("option");
        opt.value = c.id;
        opt.textContent = c.nome;
        sel.appendChild(opt);
    });
}
function setupCatFilter(inputId, selectId) {
    const input = document.getElementById(inputId);
    const select = document.getElementById(selectId);
    if (!input || !select) return;
    input.addEventListener("input", function() {
        const q = (input.value || "").toLowerCase().trim();
        Array.from(select.options).forEach(opt => {
            if (opt.value === "") { opt.hidden = q !== ""; return; }
            opt.hidden = q !== "" && !(opt.text || "").toLowerCase().includes(q);
        });
        const visible = Array.from(select.options).find(o => !o.hidden && o.value !== "");
        if (q !== "" && visible) select.value = visible.value;
        else if (q === "") select.value = "";
    });
}
loadCategorias();
setupCatFilter("catSearchSingle", "catSelectSingle");
setupCatFilter("catSearchLote", "catSelectLote");

// Nova categoria inline
function setupNovaCat(btnId, formId, inputId, btnSalvarId, btnCancelarId, msgId, selectId) {
    const btn = document.getElementById(btnId);
    const form = document.getElementById(formId);
    const input = document.getElementById(inputId);
    const btnSalvar = document.getElementById(btnSalvarId);
    const btnCancelar = document.getElementById(btnCancelarId);
    const msg = document.getElementById(msgId);
    if (!btn || !form) return;

    btn.addEventListener("click", () => { form.style.display = ""; input.value = ""; msg.innerHTML = ""; input.focus(); });
    btnCancelar.addEventListener("click", () => { form.style.display = "none"; });
    btnSalvar.addEventListener("click", async () => {
        const nome = input.value.trim();
        if (!nome) { msg.innerHTML = \'<span class="text-danger">' . htmlspecialchars(__('admin.products.js_name_required', 'Nome obrigatório.'), ENT_QUOTES, 'UTF-8') . '</span>\'; return; }
        btnSalvar.disabled = true;
        msg.innerHTML = \'<i class="fas fa-spinner fa-spin"></i>\';
        try {
            const fd = new FormData(); fd.append("nome", nome);
            const r = await fetch("/admin/produtos/cadastro-rapido/categorias/criar", { method: "POST", body: fd });
            const j = await r.json();
            if (j.ok && j.categoria) {
                CATEGORIAS.push(j.categoria);
                populateCatSelect("catSelectSingle");
                populateCatSelect("catSelectLote");
                document.getElementById(selectId).value = j.categoria.id;
                form.style.display = "none";
                msg.innerHTML = "";
            } else { msg.innerHTML = \'<span class="text-danger">\' + (j.error || "' . htmlspecialchars(__('admin.products.js_error', 'Erro'), ENT_QUOTES, 'UTF-8') . '") + \'</span>\'; }
        } catch(e) { msg.innerHTML = \'<span class="text-danger">' . htmlspecialchars(__('admin.products.js_connection_error_short', 'Erro de conexão.'), ENT_QUOTES, 'UTF-8') . '</span>\'; }
        btnSalvar.disabled = false;
    });
    input.addEventListener("keydown", (e) => { if (e.key === "Enter") { e.preventDefault(); btnSalvar.click(); } });
}
setupNovaCat("btnNovaCatSingle", "novaCatFormSingle", "novaCatNomeSingle", "btnSalvarCatSingle", "btnCancelarCatSingle", "novaCatMsgSingle", "catSelectSingle");
setupNovaCat("btnNovaCatLote", "novaCatFormLote", "novaCatNomeLote", "btnSalvarCatLote", "btnCancelarCatLote", "novaCatMsgLote", "catSelectLote");

// ─── Bloqueio do formulário durante processamento IA ───
let iaProcessando = false;
function bloquearForm(prefix) {
    iaProcessando = true;
    const overlay = document.getElementById("iaOverlay" + prefix);
    if (!overlay) {
        const container = prefix === "Single" ? document.getElementById("formProduto") : document.getElementById("formLote");
        if (container) {
            container.style.position = "relative";
            const ov = document.createElement("div");
            ov.id = "iaOverlay" + prefix;
            ov.style.cssText = "position:absolute;inset:0;background:rgba(255,255,255,0.85);z-index:50;display:flex;flex-direction:column;align-items:center;justify-content:center;border-radius:18px;";
            ov.innerHTML = \'<div class="text-center"><div class="mb-3"><i class="fas fa-robot fa-3x text-primary fa-bounce"></i></div><div class="fw-bold fs-5 mb-1">' . htmlspecialchars(__('admin.products.js_ai_filling_fields', 'IA preenchendo os campos...'), ENT_QUOTES, 'UTF-8') . '</div><div class="text-muted">' . htmlspecialchars(__('admin.products.js_wait_few_seconds', 'Aguarde, isso leva alguns segundos.'), ENT_QUOTES, 'UTF-8') . '</div></div>\';
            container.appendChild(ov);
        }
    } else { overlay.style.display = "flex"; }
    // Desabilitar botões
    var btns = [document.getElementById("btnSalvarProduto"), document.getElementById("btnVoltarStep2"), document.getElementById("btnSalvarLote"), document.getElementById("btnVoltarStep2Lote")];
    btns.forEach(b => { if (b) { b.disabled = true; b.dataset.iaBlocked = "1"; } });
}
function desbloquearForm(prefix) {
    iaProcessando = false;
    const overlay = document.getElementById("iaOverlay" + prefix);
    if (overlay) overlay.style.display = "none";
    var btns = [document.getElementById("btnSalvarProduto"), document.getElementById("btnVoltarStep2"), document.getElementById("btnSalvarLote"), document.getElementById("btnVoltarStep2Lote")];
    btns.forEach(b => { if (b && b.dataset.iaBlocked === "1") { b.disabled = false; delete b.dataset.iaBlocked; } });
}

// ─── Gravação de áudio + Transcrição + IA ───
function setupMic(btnId, statusId, transcricaoId, iaPrefix, getNome, getPreco, getPeso) {
    const btn = document.getElementById(btnId);
    const status = document.getElementById(statusId);
    const transcricaoInput = document.getElementById(transcricaoId);
    if (!btn) return;
    let mediaRecorder = null, chunks = [], recording = false;
    btn.addEventListener("click", async () => {
        if (recording) { mediaRecorder.stop(); return; }
        try {
            const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
            chunks = [];
            mediaRecorder = new MediaRecorder(stream, { mimeType: MediaRecorder.isTypeSupported("audio/webm") ? "audio/webm" : "" });
            mediaRecorder.ondataavailable = e => { if (e.data.size > 0) chunks.push(e.data); };
            mediaRecorder.onstop = async () => {
                stream.getTracks().forEach(t => t.stop());
                recording = false;
                btn.innerHTML = \'<i class="fas fa-microphone"></i>\';
                btn.classList.remove("btn-danger"); btn.classList.add("btn-outline-danger");
                bloquearForm(iaPrefix);
                status.innerHTML = \'<i class="fas fa-spinner fa-spin me-1"></i>' . htmlspecialchars(__('admin.products.js_transcribing', 'Transcrevendo...'), ENT_QUOTES, 'UTF-8') . '\';
                const blob = new Blob(chunks, { type: mediaRecorder.mimeType || "audio/webm" });
                const fd = new FormData(); fd.append("audio", blob, "audio.webm");
                try {
                    const r = await fetch("/admin/produtos/cadastro-rapido/transcrever-audio", { method: "POST", body: fd });
                    const j = await r.json();
                    if (j.ok && j.text) {
                        transcricaoInput.value = j.text; transcricaoInput.removeAttribute("readonly");
                        status.innerHTML = \'<i class="fas fa-spinner fa-spin me-1"></i>' . htmlspecialchars(__('admin.products.js_transcribed_sending_ai', 'Transcrito! Enviando para IA...'), ENT_QUOTES, 'UTF-8') . '\';
                        await enriquecerIA(iaPrefix, getNome(), j.text, getPreco(), getPeso());
                    } else {
                        status.innerHTML = \'<span class="text-danger">\' + (j.error || "' . htmlspecialchars(__('admin.products.js_error', 'Erro'), ENT_QUOTES, 'UTF-8') . '") + \'</span>\';
                        desbloquearForm(iaPrefix);
                    }
                } catch(e) {
                    status.innerHTML = \'<span class="text-danger">' . htmlspecialchars(__('admin.products.js_connection_error_short', 'Erro de conexão.'), ENT_QUOTES, 'UTF-8') . '</span>\';
                    desbloquearForm(iaPrefix);
                }
            };
            mediaRecorder.start(); recording = true;
            btn.innerHTML = \'<i class="fas fa-stop"></i>\';
            btn.classList.remove("btn-outline-danger"); btn.classList.add("btn-danger");
            status.innerHTML = \'<i class="fas fa-circle text-danger me-1"></i>' . htmlspecialchars(__('admin.products.js_recording_click_stop', 'Gravando... clique para parar'), ENT_QUOTES, 'UTF-8') . '\';
        } catch(e) { status.innerHTML = \'<span class="text-danger">' . htmlspecialchars(__('admin.products.js_mic_permission_denied', 'Permissão de microfone negada.'), ENT_QUOTES, 'UTF-8') . '</span>\'; }
    });
}
async function enriquecerIA(prefix, nome, transcricao, preco, peso) {
    const status = document.getElementById("micStatus" + prefix);
    const fd = new FormData();
    fd.append("nome", nome); fd.append("transcricao", transcricao);
    fd.append("preco", preco); fd.append("peso", peso);
    fd.append("grupo", grupoSelecionado ? grupoSelecionado.nome : "");
    try {
        const r = await fetch("/admin/produtos/cadastro-rapido/enriquecer-ia", { method: "POST", body: fd });
        const j = await r.json();
        if (j.ok && j.dados) {
            const d = j.dados;
            document.getElementById("iaDescricao" + prefix).value = d.descricao || "";
            document.getElementById("iaMarca" + prefix).value = d.marca || "";
            document.getElementById("iaEspecificacoes" + prefix).value = d.especificacoes || "";
            document.getElementById("iaTags" + prefix).value = d.tags || "";
            if (status) status.innerHTML = \'<span class="text-success"><i class="fas fa-magic me-1"></i>' . htmlspecialchars(__('admin.products.js_fields_filled_ai', 'Campos preenchidos pela IA!'), ENT_QUOTES, 'UTF-8') . '</span>\';
        } else { if (status) status.innerHTML = \'<span class="text-warning">\' + (j.error || "' . htmlspecialchars(__('admin.products.js_ai_no_data', 'IA sem dados'), ENT_QUOTES, 'UTF-8') . '") + \'</span>\'; }
    } catch(e) { if (status) status.innerHTML = \'<span class="text-danger">' . htmlspecialchars(__('admin.products.js_error_enriching', 'Erro ao enriquecer.'), ENT_QUOTES, 'UTF-8') . '</span>\'; }
    desbloquearForm(prefix);
}
setupMic("btnMicSingle", "micStatusSingle", "transcricaoSingle", "Single",
    () => document.querySelector(\'#formProduto input[name="name"]\').value,
    () => document.querySelector(\'#formProduto input[name="price"]\').value,
    () => document.querySelector(\'#formProduto input[name="weight"]\').value);
setupMic("btnMicLote", "micStatusLote", "transcricaoLote", "Lote",
    () => "", () => document.getElementById("lotePriceInput").value,
    () => document.getElementById("loteWeightInput").value);
</script>
</body>
</html>';
        exit;
    }

    private function ensureCadastroRapidoAccess(Request $request): bool {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        if (!empty($_SESSION['cadastro_rapido_autorizado'])) {
            return true;
        }

        // Auto-autorizar se veio da tela de grupos (com grupo_id) e está logado como admin/vendedor
        $grupoId = (int) ($request->getParam('grupo_id', 0) ?? 0);
        if ($grupoId > 0) {
            $_SESSION['cadastro_rapido_autorizado'] = true;
            return true;
        }

        $senha = (string) ($request->getParam('senha', '') ?? '');
        if ($request->getMethod() === 'POST' && $senha !== '') {
            if (hash_equals('sonhodafabi', $senha)) {
                $_SESSION['cadastro_rapido_autorizado'] = true;
                return true;
            }
            $this->renderCadastroRapidoSenha('Senha inválida');
            return false;
        }

        $this->renderCadastroRapidoSenha(null);
        return false;
    }

    private function renderCadastroRapidoSenha(?string $error): void {
        $errorHtml = '';
        if (!empty($error)) {
            $errorHtml = '<div class="alert alert-danger" style="border-radius:14px;">' . htmlspecialchars($error, ENT_QUOTES, 'UTF-8') . '</div>';
        }

        echo <<<'HTML'
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Acesso - Cadastro Rápido</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        :root {
            --primary: #0b1f3a;
            --bg: #f6f8fb;
            --radius: 18px;
            --shadow: 0 12px 34px rgba(15, 23, 42, 0.10);
        }
        body { background: var(--bg); }
        .topbar {
            background: radial-gradient(1200px 260px at 50% -60%, rgba(11,31,58,0.18), rgba(11,31,58,0)) ,
                        linear-gradient(180deg, rgba(11,31,58,0.06), rgba(11,31,58,0));
            padding: 16px 0 10px;
        }
        .page-title { color: var(--primary); font-weight: 800; letter-spacing: -0.02em; }
        .subtle { color: rgba(15, 23, 42, 0.62); }
        .glass {
            background: rgba(255,255,255,0.86);
            border: 1px solid rgba(148,163,184,0.24);
            border-radius: var(--radius);
            box-shadow: var(--shadow);
            backdrop-filter: blur(10px);
        }
        .form-control, .btn { border-radius: 14px; }
        .btn-primary { background: var(--primary); border-color: var(--primary); }
        .btn-outline-primary { border-color: rgba(11,31,58,0.35); color: var(--primary); }
    </style>
</head>
<body>
    <div class="topbar">
        <div class="container" style="max-width: 560px;">
            <div class="d-flex align-items-center justify-content-between">
                <a href="/" class="btn btn-outline-secondary btn-sm" style="border-radius: 999px;">
                    <i class="fas fa-arrow-left"></i>
                </a>
                <div class="text-center">
                    <div class="page-title">Acesso ao cadastro rápido</div>
                    <div class="small subtle">Digite a senha para continuar</div>
                </div>
                <span style="width: 40px;"></span>
            </div>
        </div>
    </div>

    <div class="container pb-4" style="max-width: 560px;">
HTML;

        echo $errorHtml;

        echo <<<'HTML'
        <div class="glass p-3 p-sm-4">
            <form method="POST" action="/admin/produtos/cadastro-rapido">
                <div class="mb-3">
                    <label class="form-label fw-semibold">Senha</label>
                    <input type="password" class="form-control form-control-lg" name="senha" required autocomplete="current-password" placeholder="Digite a senha">
                </div>

                <div class="d-grid">
                    <button type="submit" class="btn btn-primary btn-lg">
                        <i class="fas fa-lock-open me-2"></i>Entrar
                    </button>
                </div>

                <div class="small subtle mt-3">Após validar, você poderá acessar e salvar produtos sem login (neste navegador).</div>
            </form>
        </div>
    </div>
</body>
</html>
HTML;

        exit;
    }

    public function uploadFotosVariacao(Request $request, $id = null) {
        $auth = new AuthService();
        $auth->requerPerfis(['admin', 'vendedor', 'suporte', 'representante']);
        $varId = (int) ($id ?? $request->getParam('id'));
        try {
            $pdo = \Config\Database::getConnection();
            $this->requireVariacaoOwnerIfRepresentante($pdo, (int) $varId);
            $pdo->beginTransaction();

            if (!$this->tableExists($pdo, 'produto_variacao_fotos')) {
                throw new \Exception('Tabela produto_variacao_fotos não encontrada');
            }

            $hasLegenda = false;
            try {
                $stCol = $pdo->prepare("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'produto_variacao_fotos' AND column_name = 'legenda'");
                $stCol->execute();
                $hasLegenda = ((int) $stCol->fetchColumn()) > 0;
            } catch (\Throwable $e) {
                $hasLegenda = false;
            }

            $inserted = [];
            if (isset($_FILES['imagens']) && !empty($_FILES['imagens']['name'][0])) {
                $uploadDir = $this->getProdutoUploadsDir();
                $webDir = '/uploads/produtos/';
                $this->ensureDir($uploadDir);

                // ordem base
                $ordBase = 0;
                try {
                    $stMax = $pdo->prepare('SELECT COALESCE(MAX(ordem),0) FROM produto_variacao_fotos WHERE produto_variacao_id = ?');
                    $stMax->execute([$varId]);
                    $ordBase = (int) ($stMax->fetchColumn() ?: 0);
                    $ordBase++;
                } catch (\Exception $e) {
                    $ordBase = 0;
                }

                foreach ($_FILES['imagens']['name'] as $key => $name) {
                    if (($_FILES['imagens']['error'][$key] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) continue;

                    $fileName = preg_replace('/[^A-Za-z0-9\-_\.]/', '', (string) $name);
                    $fileName = time() . '_' . $varId . '_' . $fileName;
                    $filePath = $uploadDir . $fileName;
                    $webPath = $webDir . $fileName;

                    if (!move_uploaded_file($_FILES['imagens']['tmp_name'][$key], $filePath)) {
                        continue;
                    }

                    if ($hasLegenda) {
                        $stmt = $pdo->prepare('INSERT INTO produto_variacao_fotos (produto_variacao_id, nome_arquivo, arquivo_original, legenda, ordem) VALUES (?, ?, ?, ?, ?)');
                        $stmt->execute([$varId, $webPath, $name, null, $ordBase + (int) $key]);
                    } else {
                        $stmt = $pdo->prepare('INSERT INTO produto_variacao_fotos (produto_variacao_id, nome_arquivo, arquivo_original, ordem) VALUES (?, ?, ?, ?)');
                        $stmt->execute([$varId, $webPath, $name, $ordBase + (int) $key]);
                    }
                    $insertId = (int) $pdo->lastInsertId();
                    $inserted[] = ['id' => $insertId, 'url' => Url::absolute($webPath)];
                }
            }

            
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => true, 'fotos' => $inserted]);
            exit;
        } catch (\Exception $e) {
            if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
            http_response_code(400);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'message' => $e->getMessage()]);
            exit;
        }
    }

    public function removerFotoVariacao(Request $request, $id = null) {
        $auth = new AuthService();
        $auth->requerPerfis(['admin', 'vendedor', 'suporte', 'representante']);
        $fotoId = (int) ($id ?? $request->getParam('id'));
        try {
            $pdo = \Config\Database::getConnection();
            if (!$this->tableExists($pdo, 'produto_variacao_fotos')) {
                throw new \Exception('Tabela produto_variacao_fotos não encontrada');
            }

            $stmt = $pdo->prepare('SELECT nome_arquivo, produto_variacao_id FROM produto_variacao_fotos WHERE id = ?');
            $stmt->execute([$fotoId]);
            $foto = $stmt->fetch(\PDO::FETCH_ASSOC);
            if (!$foto) {
                header('Location: ' . ($_SERVER['HTTP_REFERER'] ?? '/admin/produtos'));
                exit;
            }

            $this->requireVariacaoOwnerIfRepresentante($pdo, (int) ($foto['produto_variacao_id'] ?? 0));

            $path = (string) ($foto['nome_arquivo'] ?? '');
            $filePath = $_SERVER['DOCUMENT_ROOT'] . '/' . ltrim($path, '/');
            if ($path !== '' && file_exists($filePath)) {
                @unlink($filePath);
            }

            $stmtD = $pdo->prepare('DELETE FROM produto_variacao_fotos WHERE id = ?');
            $stmtD->execute([$fotoId]);

            header('Location: ' . ($_SERVER['HTTP_REFERER'] ?? '/admin/produtos'));
            exit;
        } catch (\Exception $e) {
            header('Location: ' . ($_SERVER['HTTP_REFERER'] ?? '/admin/produtos'));
            exit;
        }
    }

    public function salvarOrdemFotosVariacao(Request $request, $id = null) {
        $auth = new AuthService();
        $auth->requerPerfis(['admin', 'vendedor', 'suporte', 'representante']);
        $varId = (int) ($id ?? $request->getParam('id'));
        $ordens = $request->getParam('ordens_variacao', []);
        try {
            $pdo = \Config\Database::getConnection();
            $this->requireVariacaoOwnerIfRepresentante($pdo, (int) $varId);
            if (!$this->tableExists($pdo, 'produto_variacao_fotos')) {
                throw new \Exception('Tabela produto_variacao_fotos não encontrada');
            }

            $pdo->beginTransaction();
            if (is_array($ordens)) {
                foreach ($ordens as $fotoId => $ordem) {
                    $fotoId = (int) $fotoId;
                    $ordem = (int) $ordem;
                    if ($fotoId <= 0) continue;
                    $st = $pdo->prepare('UPDATE produto_variacao_fotos SET ordem = ? WHERE id = ? AND produto_variacao_id = ?');
                    $st->execute([$ordem, $fotoId, $varId]);
                }
            }
            $pdo->commit();
            header('Location: ' . ($_SERVER['HTTP_REFERER'] ?? '/admin/produtos'));
            exit;
        } catch (\Exception $e) {
            if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
            header('Location: ' . ($_SERVER['HTTP_REFERER'] ?? '/admin/produtos'));
            exit;
        }
    }

    private function salvarCadastroRapido(Request $request): array {
        $pdo = \Config\Database::getConnection();

        // DDL (CREATE TABLE) faz commit implícito no MySQL, então executar ANTES da transação
        try {
            $pdo->exec("CREATE TABLE IF NOT EXISTS lojas (id INT AUTO_INCREMENT PRIMARY KEY, nome VARCHAR(120) NOT NULL, slug VARCHAR(120) NOT NULL UNIQUE, ativo TINYINT(1) NOT NULL DEFAULT 1, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        } catch (\Throwable $e) {}

        $pdo->beginTransaction();

        $cols = $this->getTableColumns($pdo, 'produtos');

        $name = (string) $request->getParam('name');
        $price = $this->parseMoneyToDb($request->getParam('price'));
        $weight = str_replace([','], ['.'], (string) $request->getParam('weight'));
        $stock = (int) $request->getParam('stock', 999);
        $featured = $request->getParam('featured') ? 1 : 0;

        if (trim($name) === '') {
            throw new \Exception('Nome é obrigatório');
        }

        $data = [];
        if (in_array('name', $cols, true)) {
            $data['name'] = $name;
        } elseif (in_array('nome', $cols, true)) {
            $data['nome'] = $name;
        }

        if (in_array('price', $cols, true)) $data['price'] = $price;
        if (in_array('valor', $cols, true) && !isset($data['price'])) $data['valor'] = $price;

        // Valor promocional (opcional)
        $salePriceRaw = trim((string) $request->getParam('sale_price', ''));
        if ($salePriceRaw !== '') {
            $salePrice = $this->parseMoneyToDb($salePriceRaw);
            if ($salePrice > 0 && in_array('sale_price', $cols, true)) {
                $data['sale_price'] = $salePrice;
            }
        } elseif (in_array('sale_price', $cols, true)) {
            $data['sale_price'] = null;
        }

        // Data limite da promoção (opcional)
        $salePriceExpiresRaw = trim((string) $request->getParam('sale_price_expires', ''));
        if ($salePriceExpiresRaw !== '' && in_array('sale_price_expires', $cols, true)) {
            $dt = \DateTime::createFromFormat('Y-m-d\TH:i', $salePriceExpiresRaw);
            $data['sale_price_expires'] = $dt ? $dt->format('Y-m-d H:i:59') : null;
        } elseif (in_array('sale_price_expires', $cols, true)) {
            $data['sale_price_expires'] = null;
        }

        if (in_array('weight', $cols, true)) $data['weight'] = $weight;
        if (in_array('peso', $cols, true) && !isset($data['weight'])) $data['peso'] = $weight;

        if (in_array('stock', $cols, true)) $data['stock'] = $stock;
        if (in_array('estoque', $cols, true) && !isset($data['stock'])) $data['estoque'] = $stock;

        if (in_array('status', $cols, true)) $data['status'] = 'published';
        if (in_array('active', $cols, true)) $data['active'] = 1;
        if (in_array('ativo', $cols, true) && !isset($data['active'])) $data['ativo'] = 1;
        if (in_array('featured', $cols, true)) $data['featured'] = $featured;

        // Ocultar em todo o site (só pedido manual)
        $oculto = $request->getParam('oculto') ? 1 : 0;
        if (in_array('oculto', $cols, true)) $data['oculto'] = $oculto;

        // Braziliana Outlet
        $outlet = $request->getParam('outlet') ? 1 : 0;
        if (in_array('outlet', $cols, true)) $data['outlet'] = $outlet;

        // Desapego Braziliana
        $desapego = $request->getParam('desapego') ? 1 : 0;
        if (in_array('desapego', $cols, true)) $data['desapego'] = $desapego;
        $desapeguistaId = (int) $request->getParam('desapeguista_id', 0);
        if ($desapeguistaId > 0 && in_array('desapeguista_id', $cols, true)) {
            $data['desapeguista_id'] = $desapeguistaId;
        }

        // Custo = valor do produto
        if ($request->getParam('custo_igual_preco') && in_array('cost_price', $cols, true)) {
            $data['cost_price'] = $price;
        }

        $grupoId = (int) $request->getParam('grupo_compras_id', 0);
        if ($grupoId > 0 && in_array('grupo_compras_id', $cols, true)) {
            $data['grupo_compras_id'] = $grupoId;
            // Auto-associar loja pelo nome do grupo
            if (in_array('loja_id', $cols, true)) {
                try {
                    $stGN2 = $pdo->prepare("SELECT nome FROM grupos_compras WHERE id = ? LIMIT 1");
                    $stGN2->execute([$grupoId]);
                    $gNome2 = trim((string) ($stGN2->fetchColumn() ?: ''));
                    if ($gNome2 !== '') {
                        $stFL2 = $pdo->prepare("SELECT id FROM lojas WHERE LOWER(nome) = LOWER(?) LIMIT 1");
                        $stFL2->execute([$gNome2]);
                        $autoLojaId2 = (int) ($stFL2->fetchColumn() ?: 0);
                        if ($autoLojaId2 <= 0) {
                            $sL2 = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-', $gNome2), '-'));
                            if ($sL2 === '') $sL2 = 'loja-' . time();
                            $chk2 = $pdo->prepare("SELECT id FROM lojas WHERE slug = ? LIMIT 1");
                            $chk2->execute([$sL2]);
                            if ($chk2->fetchColumn()) $sL2 .= '-' . bin2hex(random_bytes(2));
                            $pdo->prepare("INSERT INTO lojas (nome, slug, ativo, created_at) VALUES (?, ?, 1, NOW())")->execute([$gNome2, $sL2]);
                            $autoLojaId2 = (int) $pdo->lastInsertId();
                        }
                        if ($autoLojaId2 > 0) $data['loja_id'] = $autoLojaId2;
                    }
                } catch (\Throwable $e) {}
            }
        } else {
            // Produto para o site (sem grupo): usar loja_id do formulário
            $lojaIdManual = (int) $request->getParam('loja_id', 0);
            if ($lojaIdManual > 0 && in_array('loja_id', $cols, true)) {
                $data['loja_id'] = $lojaIdManual;
            }
        }

        $ncm = trim((string) $request->getParam('ncm', ''));
        if ($ncm !== '') {
            $ncmCol = null;
            foreach (['ncm', 'codigo_ncm', 'ncm_code', 'tariff_code'] as $c) {
                if (in_array($c, $cols, true)) { $ncmCol = $c; break; }
            }
            if ($ncmCol) $data[$ncmCol] = $ncm;
        }

        // Categoria
        $categoriaIdSingle = (int) $request->getParam('categoria_id', 0);
        if ($categoriaIdSingle > 0) {
            foreach (['categoria_id', 'category_id'] as $c) {
                if (in_array($c, $cols, true)) { $data[$c] = $categoriaIdSingle; break; }
            }
        }
        // Campos enriquecidos pela IA
        foreach (['ia_descricao' => ['description','descricao','desc'], 'ia_marca' => ['brand','marca'], 'ia_especificacoes' => ['specifications','especificacoes','specs'], 'ia_tags' => ['tags','keywords']] as $param => $cands) {
            $val = trim((string) ($request->getParam($param) ?? ''));
            if ($val !== '') {
                if ($param === 'ia_tags') {
                    $decoded = json_decode($val, true);
                    if (!is_array($decoded)) {
                        $parts = array_map('trim', explode(',', $val));
                        $parts = array_values(array_filter($parts, fn($p) => $p !== ''));
                        $val = json_encode($parts, JSON_UNESCAPED_UNICODE);
                    }
                }
                foreach ($cands as $c) { if (in_array($c, $cols, true)) { $data[$c] = $val; break; } }
            }
        }

        if (in_array('created_at', $cols, true)) $data['created_at'] = date('Y-m-d H:i:s');
        if (in_array('updated_at', $cols, true)) $data['updated_at'] = date('Y-m-d H:i:s');

        $columnsSql = implode(', ', array_keys($data));
        $placeholders = ':' . implode(', :', array_keys($data));
        $stmt = $pdo->prepare("INSERT INTO produtos ({$columnsSql}) VALUES ({$placeholders})");
        foreach ($data as $k => $v) {
            $stmt->bindValue(':' . $k, $v);
        }
        $stmt->execute();

        $produtoId = (int) $pdo->lastInsertId();
        $fotoWebPath = '';

        if (isset($_FILES['capa']) && !empty($_FILES['capa']['name']) && ($_FILES['capa']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            $uploadDir = $this->getProdutoUploadsDir();
            $webDir = '/uploads/produtos/';
            $this->ensureDir($uploadDir);

            $orig = (string) $_FILES['capa']['name'];
            $fileName = preg_replace('/[^A-Za-z0-9\-_\.]/', '', $orig);
            $fileName = time() . '_' . $fileName;
            $filePath = $uploadDir . $fileName;
            $fotoWebPath = $webDir . $fileName;

            if (move_uploaded_file($_FILES['capa']['tmp_name'], $filePath)) {
                if (in_array('foto_principal', $cols, true)) {
                    $stmtCover = $pdo->prepare('UPDATE produtos SET foto_principal = ? WHERE id = ?');
                    $stmtCover->execute([$fotoWebPath, $produtoId]);
                }
            }
        }

        $pdo->commit();

        return [
            'id' => $produtoId,
            'name' => $name,
            'price' => $price,
            'weight' => $weight,
            'stock' => $stock,
            'featured' => $featured,
            'foto_principal' => $fotoWebPath,
        ];
    }

    private function renderCadastroRapido(?array $created, ?string $error): void {
        $successHtml = '';
        if (!empty($error)) {
            $successHtml = '<div class="alert alert-danger" style="border-radius:14px;">' . htmlspecialchars($error, ENT_QUOTES, 'UTF-8') . '</div>';
        } elseif (is_array($created) && !empty($created['id'])) {
            $id = (int) $created['id'];
            $nome = htmlspecialchars((string) ($created['name'] ?? ''), ENT_QUOTES, 'UTF-8');
            $foto = (string) ($created['foto_principal'] ?? '');
            $valor = htmlspecialchars((string) ($created['price'] ?? ''), ENT_QUOTES, 'UTF-8');
            $peso = htmlspecialchars((string) ($created['weight'] ?? ''), ENT_QUOTES, 'UTF-8');
            $estoque = htmlspecialchars((string) ($created['stock'] ?? ''), ENT_QUOTES, 'UTF-8');
            $destaque = !empty($created['featured']) ? __('admin.products.yes', 'Sim') : __('admin.products.no', 'Não');
            if ($foto === '') {
                $foto = '/uploads/produtos/placeholder.jpg';
            }
            $fotoEsc = htmlspecialchars($foto, ENT_QUOTES, 'UTF-8');
            $link = '/produto/detalhes/' . $id;
            $linkEsc = htmlspecialchars($link, ENT_QUOTES, 'UTF-8');

            $successHtml = '<div class="alert alert-success d-flex align-items-start gap-2" role="alert" style="border-radius: 14px;">'
                . '<i class="fas fa-check-circle mt-1"></i>'
                . '<div><div class="fw-bold">' . __('admin.products.js_product_saved_success', 'Produto salvo com sucesso.') . '</div><div class="small">' . __('admin.products.saved_appears_home', 'Se estiver como destaque, ele deve aparecer na Home.') . '</div></div>'
                . '</div>'
                . '<div class="card border-0 shadow-sm mb-3" style="border-radius: 18px; overflow: hidden;">'
                . '<div class="row g-0">'
                . '<div class="col-4" style="min-height: 92px;"><img src="' . $fotoEsc . '" alt="' . $nome . '" style="width:100%;height:100%;object-fit:cover;min-height:92px;"></div>'
                . '<div class="col-8"><div class="card-body py-3">'
                . '<div class="fw-bold" style="line-height:1.2">' . $nome . '</div>'
                . '<div class="small text-muted">' . __('admin.products.product_link', 'Link do produto') . '</div>'
                . '<div class="small" style="word-break: break-all;"><a href="' . $linkEsc . '" target="_blank">' . $linkEsc . '</a></div>'
                . '<div class="small text-muted mt-2">' . __('admin.products.details', 'Detalhes') . '</div>'
                . '<div class="small">' . __('admin.products.value_usd', 'Valor (USD)') . ': <span class="fw-semibold">$ ' . $valor . '</span></div>'
                . '<div class="small">' . __('admin.products.weight_kg', 'Peso (kg)') . ': <span class="fw-semibold">' . $peso . '</span></div>'
                . '<div class="small">' . __('admin.products.stock', 'Estoque') . ': <span class="fw-semibold">' . $estoque . '</span></div>'
                . '<div class="small">' . __('admin.products.featured_label', 'Destaque') . ': <span class="fw-semibold">' . htmlspecialchars($destaque, ENT_QUOTES, 'UTF-8') . '</span></div>'
                . '<div class="d-grid gap-2 mt-2">'
                . '<a class="btn btn-outline-primary" href="' . $linkEsc . '" target="_blank"><i class="fas fa-external-link-alt me-2"></i>' . __('admin.products.js_open_product', 'Abrir produto') . '</a>'
                . '<a class="btn btn-primary" href="/admin/produtos/cadastro-rapido"><i class="fas fa-plus me-2"></i>' . __('admin.products.new_submission', 'Novo envio') . '</a>'
                . '</div>'
                . '</div></div>'
                . '</div>'
                . '</div>';
        }

        echo <<<'HTML'
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cadastro Rápido - Produtos</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        :root {
            --primary: #0b1f3a;
            --bg: #f6f8fb;
            --radius: 18px;
            --shadow: 0 12px 34px rgba(15, 23, 42, 0.10);
        }
        body { background: var(--bg); }
        .topbar {
            background: radial-gradient(1200px 260px at 50% -60%, rgba(11,31,58,0.18), rgba(11,31,58,0)) ,
                        linear-gradient(180deg, rgba(11,31,58,0.06), rgba(11,31,58,0));
            padding: 16px 0 10px;
        }
        .page-title { color: var(--primary); font-weight: 800; letter-spacing: -0.02em; }
        .subtle { color: rgba(15, 23, 42, 0.62); }
        .glass {
            background: rgba(255,255,255,0.86);
            border: 1px solid rgba(148,163,184,0.24);
            border-radius: var(--radius);
            box-shadow: var(--shadow);
            backdrop-filter: blur(10px);
        }
        .form-control, .input-group-text, .btn { border-radius: 14px; }
        .input-group .input-group-text { border-top-right-radius: 0; border-bottom-right-radius: 0; }
        .input-group .form-control { border-top-left-radius: 0; border-bottom-left-radius: 0; }
        .btn-primary { background: var(--primary); border-color: var(--primary); }
        .btn-outline-primary { border-color: rgba(11,31,58,0.35); color: var(--primary); }
    </style>
</head>
<body>
    <div class="topbar">
        <div class="container" style="max-width: 560px;">
            <div class="d-flex align-items-center justify-content-between">
                <a href="/admin/produtos" class="btn btn-outline-secondary btn-sm" style="border-radius: 999px;">
                    <i class="fas fa-arrow-left"></i>
                </a>
                <div class="text-center">
                    <div class="page-title">Cadastro rápido</div>
                    <div class="small subtle">Mobile-first, envio rápido para Home</div>
                </div>
                <span style="width: 40px;"></span>
            </div>
        </div>
    </div>

    <div class="container pb-4" style="max-width: 560px;">
HTML;

        echo $successHtml;

        echo <<<'HTML'
        <div class="glass p-3 p-sm-4">
            <form method="POST" action="/admin/produtos/cadastro-rapido/salvar" enctype="multipart/form-data">
                <div class="mb-3">
                    <label class="form-label fw-semibold">Foto do produto</label>
                    <input type="file" class="form-control" name="capa" accept="image/*" id="capaInput">
                    <div id="capaPreview" class="mt-3"></div>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-semibold">Nome</label>
                    <input type="text" class="form-control form-control-lg" name="name" required autocomplete="off" placeholder="Ex: iPhone 15 Pro">
                </div>

                <div class="row g-2">
                    <div class="col-6">
                        <label class="form-label fw-semibold">Valor (USD)</label>
                        <div class="input-group input-group-lg">
                            <span class="input-group-text">$</span>
                            <input type="text" class="form-control" name="price" required inputmode="decimal" placeholder="0,00">
                        </div>
                    </div>
                    <div class="col-6">
                        <label class="form-label fw-semibold">Peso (kg)</label>
                        <input type="text" class="form-control form-control-lg" name="weight" required inputmode="decimal" placeholder="0,000">
                    </div>
                </div>

                <div class="mt-3">
                    <label class="form-label fw-semibold">Estoque</label>
                    <input type="number" class="form-control form-control-lg" name="stock" value="999" min="0" step="1">
                    <div class="small subtle mt-1">Pré-preenchido com 999 para garantir disponibilidade.</div>
                </div>

                <div class="form-check form-switch mt-3">
                    <input class="form-check-input" type="checkbox" role="switch" id="featuredSwitch" name="featured" value="1" checked>
                    <label class="form-check-label fw-semibold" for="featuredSwitch">Destaque (aparece na Home)</label>
                </div>

                <div class="form-check form-switch mt-3">
                    <input class="form-check-input" type="checkbox" role="switch" id="ocultoSwitch" name="oculto" value="1">
                    <label class="form-check-label fw-semibold" for="ocultoSwitch">Ocultar em todo o site</label>
                    <div class="small subtle">Se marcado, o produto só aparece para admin/vendedor no pedido manual.</div>
                </div>

                <div class="form-check form-switch mt-3">
                    <input class="form-check-input" type="checkbox" role="switch" id="outletSwitch" name="outlet" value="1">
                    <label class="form-check-label fw-semibold" for="outletSwitch">Braziliana Outlet</label>
                    <div class="small subtle">Se marcado, o produto aparece na página Braziliana Outlet.</div>
                </div>

                <div class="d-grid mt-4">
                    <button type="submit" class="btn btn-primary btn-lg">
                        <i class="fas fa-bolt me-2"></i>Salvar
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        var capaInput = document.getElementById('capaInput');
        if (capaInput) {
            capaInput.addEventListener('change', function(e) {
                const preview = document.getElementById('capaPreview');
                if (!preview) return;
                preview.innerHTML = '';

                const file = (e.target.files || [])[0];
                if (file && file.type && file.type.startsWith('image/')) {
                    const reader = new FileReader();
                    reader.onload = function(ev) {
                        const img = document.createElement('img');
                        img.src = ev.target.result;
                        img.style.width = '100%';
                        img.style.maxHeight = '240px';
                        img.style.objectFit = 'cover';
                        img.style.borderRadius = '16px';
                        img.style.boxShadow = '0 14px 36px rgba(15, 23, 42, 0.14)';
                        preview.appendChild(img);
                    };
                    reader.readAsDataURL(file);
                }
            });
        }
    </script>
</body>
</html>
HTML;

            exit;

        exit;
    }

    public function index(Request $request) {
        $auth = new AuthService();
        $auth->requerPerfis(['admin', 'vendedor', 'suporte', 'representante']);

        $perfil = $this->getSessionPerfil();
        $repId = $this->getSessionUserId();

        $isRepresentante = ($perfil === 'representante');
        $sidebarActive = $isRepresentante ? 'rep_produtos' : 'produtos';

        $pagina = (int) $request->getParam('pagina', 1);
        if ($pagina <= 0) $pagina = 1;
        $limite = 20;
        $offset = ($pagina - 1) * $limite;
        $busca = (string) $request->getParam('busca', '');
        $sort = (string) $request->getParam('sort', 'nome');
        $dir = strtoupper((string) $request->getParam('dir', 'ASC'));
        if ($dir !== 'ASC' && $dir !== 'DESC') {
            $dir = 'ASC';
        }
        $lojaFiltro = (string) $request->getParam('loja_filtro', '');
        // Filtro "Cadastrados em" (produtos mais recentes) — mesmo padrão da tela de Usuários
        $periodo = (string) $request->getParam('periodo', '');
        if (!in_array($periodo, ['hoje', '7d', '30d', 'datas'], true)) $periodo = '';
        $de = trim((string) $request->getParam('de', ''));
        $ate = trim((string) $request->getParam('ate', ''));
        // Filtrando por período sem escolher ordem: mostrar do mais novo para o mais antigo
        if ($periodo !== '' && $request->getParam('sort') === null) {
            $sort = 'cadastro';
            $dir = 'DESC';
        }

        try {
            $pdo = \Config\Database::getConnection();

            $cols = [];
            try {
                $stmtCols = $pdo->query('DESCRIBE produtos');
                $cols = $stmtCols ? ($stmtCols->fetchAll(\PDO::FETCH_ASSOC) ?: []) : [];
            } catch (\Exception $e) {
                $cols = [];
            }
            $colNames = [];
            foreach ($cols as $c) {
                $fn = (string) ($c['Field'] ?? '');
                if ($fn !== '') {
                    $colNames[$fn] = true;
                }
            }

            $createdCol = null;
            foreach (['created_at', 'data_cadastro', 'data_criacao', 'created', 'createdAt', 'cadastrado_em', 'dt_cadastro'] as $cand) {
                if (!empty($colNames[$cand])) {
                    $createdCol = $cand;
                    break;
                }
            }

            $sortMap = [
                'nome' => 'name',
                'sku' => 'sku',
                'peso' => !empty($colNames['weight']) ? 'weight' : (!empty($colNames['peso']) ? 'peso' : 'name'),
                'preco' => !empty($colNames['price']) ? 'price' : (!empty($colNames['preco']) ? 'preco' : (!empty($colNames['valor']) ? 'valor' : 'name')),
                'status' => !empty($colNames['status']) ? 'status' : (!empty($colNames['active']) ? 'active' : 'name'),
                'loja' => !empty($colNames['loja_id']) ? 'loja_id' : (!empty($colNames['loja']) ? 'loja' : 'name'),
                'cadastro' => $createdCol ?: 'id',
                'id' => 'id',
            ];
            $orderKey = isset($sortMap[$sort]) ? $sortMap[$sort] : 'name';
            if (empty($colNames[$orderKey])) {
                $orderKey = 'name';
            }
            $orderBy = "p.{$orderKey} {$dir}";
            if ($orderKey === 'id') {
                $orderBy .= ', p.name ASC';
            } else {
                $orderBy .= ', p.id ASC';
            }

            // Mapa de lojas (id => nome)
            $lojaMap = [];
            try {
                $stmtLj = $pdo->query("SHOW TABLES LIKE 'lojas'");
                if ($stmtLj && $stmtLj->fetchColumn()) {
                    $stmtLojas = $pdo->query("SELECT id, nome FROM lojas ORDER BY nome ASC");
                    if ($stmtLojas) {
                        foreach ($stmtLojas->fetchAll(\PDO::FETCH_ASSOC) as $lj) {
                            $lojaMap[(int) $lj['id']] = (string) $lj['nome'];
                        }
                    }
                }
            } catch (\Exception $e) {}

            // Filtro de status: '' = ativos (padrão), 'inativo' = só inativos, 'todos' = ativos+inativos
            $statusFiltro = (string) $request->getParam('status_filtro', '');

            $params = [];
            $where = ' WHERE 1=1 ';
            // Arquivados têm tela própria: sempre ficam de fora desta listagem.
            $where .= " AND NOT (LOWER(COALESCE(p.status,'')) = 'archived') ";
            if ($statusFiltro === 'inativo') {
                $where .= " AND p.active = 0 ";
            } elseif ($statusFiltro === 'todos') {
                // não filtra por active: mostra ativos e inativos
            } else {
                // padrão: apenas ativos
                $where .= " AND p.active = 1 ";
            }
            if ($perfil === 'representante') {
                if ($repId <= 0) {
                    header('Location: /login');
                    exit;
                }
                $where .= ' AND p.representante_id = :rep_id ';
                $params[':rep_id'] = $repId;
            }
            if (trim($busca) !== '') {
                $where .= ' AND (p.name LIKE :busca OR p.sku LIKE :busca) ';
                $params[':busca'] = '%' . $busca . '%';
            }
            if ($lojaFiltro !== '' && is_numeric($lojaFiltro)) {
                $lojaCol = !empty($colNames['loja_id']) ? 'loja_id' : (!empty($colNames['loja']) ? 'loja' : '');
                if ($lojaCol !== '') {
                    $where .= " AND p.{$lojaCol} = :loja_filtro ";
                    $params[':loja_filtro'] = $lojaFiltro;
                }
            }
            $categoriaFiltro = (string) $request->getParam('categoria', '');
            if ($categoriaFiltro !== '' && is_numeric($categoriaFiltro)) {
                $catCol = !empty($colNames['category_id']) ? 'category_id' : (!empty($colNames['categoria_id']) ? 'categoria_id' : '');
                if ($catCol !== '') {
                    $where .= " AND p.{$catCol} = :categoria_filtro ";
                    $params[':categoria_filtro'] = (int) $categoriaFiltro;
                }
            }
            if (!isset($outletFiltro)) $outletFiltro = (string) ($request->getParam('outlet_filtro', '') ?? '');
            if ($outletFiltro === '1' && !empty($colNames['outlet'])) {
                $where .= " AND p.outlet = 1 ";
            }
            // Filtro por grupo de compra: '' = todos, 'sem' = sem grupo, 'com' = apenas de grupo
            $grupoFiltro = (string) $request->getParam('grupo_filtro', '');
            // Filtro por grupo de compra ('sem' = fora de grupo, 'com' = apenas de grupo).
            if ($grupoFiltro !== '' && !empty($colNames['grupo_compras_id'])) {
                if ($grupoFiltro === 'sem') {
                    $where .= " AND (p.grupo_compras_id IS NULL OR p.grupo_compras_id = 0) ";
                } elseif ($grupoFiltro === 'com') {
                    $where .= " AND (p.grupo_compras_id IS NOT NULL AND p.grupo_compras_id > 0) ";
                }
            }
            // Filtro por visibilidade no site: '' = todos, '1' = ocultos, '0' = visíveis
            $ocultoFiltro = (string) $request->getParam('oculto_filtro', '');
            if ($ocultoFiltro !== '' && !empty($colNames['oculto'])) {
                if ($ocultoFiltro === '1') {
                    $where .= " AND p.oculto = 1 ";
                } elseif ($ocultoFiltro === '0') {
                    $where .= " AND (p.oculto = 0 OR p.oculto IS NULL) ";
                }
            }
            // Filtro por data de cadastro
            if ($periodo !== '' && $createdCol !== null) {
                $cc = 'p.' . $createdCol;
                if ($periodo === 'hoje') {
                    $where .= " AND DATE({$cc}) = CURDATE() ";
                } elseif ($periodo === '7d') {
                    $where .= " AND {$cc} >= (CURDATE() - INTERVAL 6 DAY) ";
                } elseif ($periodo === '30d') {
                    $where .= " AND {$cc} >= (CURDATE() - INTERVAL 29 DAY) ";
                } elseif ($periodo === 'datas') {
                    $dataValida = fn($d) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false;
                    if ($dataValida($de)) { $where .= " AND {$cc} >= :cad_de "; $params[':cad_de'] = $de . ' 00:00:00'; }
                    if ($dataValida($ate)) { $where .= " AND {$cc} <= :cad_ate "; $params[':cad_ate'] = $ate . ' 23:59:59'; }
                }
            }

            // Quando há busca ativa, retornar todos os resultados sem paginação
            $buscaAtiva = (trim($busca) !== '');
            if ($buscaAtiva) {
                $sql = 'SELECT p.* FROM produtos p' . $where . ' ORDER BY ' . $orderBy;
                $stmt = $pdo->prepare($sql);
                foreach ($params as $k => $v) {
                    if ($k === ':rep_id') {
                        $stmt->bindValue($k, (int) $v, \PDO::PARAM_INT);
                    } else {
                        $stmt->bindValue($k, (string) $v);
                    }
                }
                $stmt->execute();
                $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];
                $total = count($rows);
                $totalPaginas = 1;
                $pagina = 1;
            } else {
                $sql = 'SELECT p.* FROM produtos p' . $where . ' ORDER BY ' . $orderBy . ' LIMIT :limite OFFSET :offset';
                $stmt = $pdo->prepare($sql);
                foreach ($params as $k => $v) {
                    if ($k === ':rep_id') {
                        $stmt->bindValue($k, (int) $v, \PDO::PARAM_INT);
                    } else {
                        $stmt->bindValue($k, (string) $v);
                    }
                }
                $stmt->bindValue(':limite', (int) $limite, \PDO::PARAM_INT);
                $stmt->bindValue(':offset', (int) $offset, \PDO::PARAM_INT);
                $stmt->execute();
                $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];

                $sqlTotal = 'SELECT COUNT(*) FROM produtos p' . $where;
                $stmtT = $pdo->prepare($sqlTotal);
                foreach ($params as $k => $v) {
                    if ($k === ':rep_id') {
                        $stmtT->bindValue($k, (int) $v, \PDO::PARAM_INT);
                    } else {
                        $stmtT->bindValue($k, (string) $v);
                    }
                }
                $stmtT->execute();
                $total = (int) ($stmtT->fetchColumn() ?: 0);
                $totalPaginas = (int) ceil($total / $limite);
            }

            $produtos = [];
            foreach ($rows as $r) {
                $id = (int) ($r['id'] ?? 0);
                $img = (string) ($r['foto_principal'] ?? '');
                if ($img === '') {
                    $img = '/uploads/produtos/placeholder.jpg';
                }
                $produtos[] = [
                    'id' => $id,
                    'name' => (string) ($r['name'] ?? ($r['nome'] ?? '')),
                    'sku' => (string) ($r['sku'] ?? ''),

                    'price' => (float) ($r['price'] ?? ($r['preco'] ?? ($r['valor'] ?? 0))),
                    'weight' => $r['weight'] ?? $r['peso'] ?? 0,
                    'active' => (int) ($r['active'] ?? ($r['ativo'] ?? 1)),
                    'imagem' => $img,
                    'loja_id' => (int) ($r['loja_id'] ?? 0),
                    'loja_nome' => '',
                    'cadastrado_em' => $createdCol !== null ? (string) ($r[$createdCol] ?? '') : '',
                ];
            }
            // Resolver nomes de loja
            foreach ($produtos as &$_p) {
                if ($_p['loja_id'] > 0 && isset($lojaMap[$_p['loja_id']])) {
                    $_p['loja_nome'] = $lojaMap[$_p['loja_id']];
                }
            }
            unset($_p);

        } catch (\Exception $e) {
            echo '<div class="alert alert-danger">' . __('admin.products.error_label', 'Erro:') . ' ' . $e->getMessage() . '</div>';
            exit;
        }

        include_once __DIR__ . '/../Views/partials/admin_sidebar.php';

        ob_start();

        $urlNovo = $isRepresentante ? '/admin/produtos/cadastro-representante' : '/admin/produtos/novo';
        $urlCadastroRapido = $isRepresentante ? '/admin/produtos/cadastro-representante' : '/admin/produtos/cadastro-rapido';

        echo '<div class="pt-3">'
            . '<div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center mb-4 border-bottom" style="padding-bottom: 12px;">'
            . '<h1 class="page-title">' . __('admin.products.products', 'Produtos') . ' (' . (int) $total . ')</h1>'
            . '<div class="d-flex gap-2">'
            . '<a href="/admin/produtos/arquivados" class="btn btn-outline-dark"><i class="fas fa-archive"></i> ' . __('admin.products.archived', 'Arquivados') . '</a>'
            . '<a href="' . htmlspecialchars($urlCadastroRapido, ENT_QUOTES, 'UTF-8') . '" class="btn btn-outline-primary"><i class="fas fa-bolt"></i> ' . __('admin.products.quick_add', 'Cadastro rápido') . '</a>'
            . '<a href="' . htmlspecialchars($urlNovo, ENT_QUOTES, 'UTF-8') . '" class="btn btn-primary"><i class="fas fa-plus"></i> ' . __('admin.products.new', 'Novo') . '</a>'
            . '</div>'
            . '</div>';

        echo '<form method="GET" class="row g-3 mb-4">'
            . '<div class="col-md-4">'
            . '<input type="text" class="form-control" name="busca" placeholder="' . htmlspecialchars(__('admin.products.search_product', 'Buscar produto...'), ENT_QUOTES, 'UTF-8') . '" value="' . htmlspecialchars($busca, ENT_QUOTES, 'UTF-8') . '">' 
            . '</div>'
            . '<div class="col-md-2">'
            . '<select class="form-select" name="loja_filtro">'
            . '<option value="">' . __('admin.products.all_stores', 'Todas as lojas') . '</option>';
        foreach ($lojaMap as $_lid => $_lnome) {
            $selLoja = ((string) $lojaFiltro === (string) $_lid) ? ' selected' : '';
            echo '<option value="' . (int) $_lid . '"' . $selLoja . '>' . htmlspecialchars($_lnome, ENT_QUOTES, 'UTF-8') . '</option>';
        }
        echo '</select>'
            . '</div>'
            . '<div class="col-md-1">'
            . '<select class="form-select" name="outlet_filtro">'
            . '<option value="">Outlet</option>'
            . '<option value="1"' . ((isset($outletFiltro) && $outletFiltro === '1') ? ' selected' : '') . '>' . __('admin.products.yes', 'Sim') . '</option>'
            . '</select>'
            . '</div>'
            . '<div class="col-md-2">'
            . '<select class="form-select" name="grupo_filtro">'
            . '<option value="">' . __('admin.products.group_filter_all', 'Grupo de compra: todos') . '</option>'
            . '<option value="sem"' . ($grupoFiltro === 'sem' ? ' selected' : '') . '>' . __('admin.products.group_filter_without', 'Sem grupo de compra') . '</option>'
            . '<option value="com"' . ($grupoFiltro === 'com' ? ' selected' : '') . '>' . __('admin.products.group_filter_with', 'Apenas de grupo de compra') . '</option>'
            . '</select>'
            . '</div>'
            . '<div class="col-md-2">'
            . '<select class="form-select" name="oculto_filtro">'
            . '<option value="">' . __('admin.products.hidden_filter_all', 'Visibilidade: todos') . '</option>'
            . '<option value="0"' . ($ocultoFiltro === '0' ? ' selected' : '') . '>' . __('admin.products.hidden_filter_visible', 'Visíveis no site') . '</option>'
            . '<option value="1"' . ($ocultoFiltro === '1' ? ' selected' : '') . '>' . __('admin.products.hidden_filter_hidden', 'Ocultos no site') . '</option>'
            . '</select>'
            . '</div>'
            . '<div class="col-md-2">'
            . '<select class="form-select" name="status_filtro">'
            . '<option value="">' . __('admin.products.status_filter_active', 'Ativos') . '</option>'
            . '<option value="inativo"' . ($statusFiltro === 'inativo' ? ' selected' : '') . '>' . __('admin.products.status_filter_inactive', 'Inativos') . '</option>'
            . '<option value="todos"' . ($statusFiltro === 'todos' ? ' selected' : '') . '>' . __('admin.products.status_filter_all', 'Ativos + Inativos') . '</option>'
            . '</select>'
            . '</div>'
            . '<div class="col-md-2">'
            . '<select class="form-select" name="sort">'
            . '<option value="nome"' . ($sort === 'nome' ? ' selected' : '') . '>' . __('admin.products.name', 'Nome') . '</option>'
            . '<option value="cadastro"' . ($sort === 'cadastro' ? ' selected' : '') . '>' . __('admin.products.registration', 'Cadastro') . '</option>'
            . '<option value="sku"' . ($sort === 'sku' ? ' selected' : '') . '>SKU</option>'
            . '<option value="peso"' . ($sort === 'peso' ? ' selected' : '') . '>' . __('admin.products.weight', 'Peso') . '</option>'
            . '<option value="loja"' . ($sort === 'loja' ? ' selected' : '') . '>' . __('admin.products.store', 'Loja') . '</option>'
            . '<option value="preco"' . ($sort === 'preco' ? ' selected' : '') . '>' . __('admin.products.price', 'Preço') . '</option>'
            . '<option value="status"' . ($sort === 'status' ? ' selected' : '') . '>Status</option>'
            . '<option value="id"' . ($sort === 'id' ? ' selected' : '') . '>ID</option>'
            . '</select>'
            . '</div>'
            . '<div class="col-md-1">'
            . '<select class="form-select" name="dir">'
            . '<option value="ASC"' . ($dir === 'ASC' ? ' selected' : '') . '>ASC</option>'
            . '<option value="DESC"' . ($dir === 'DESC' ? ' selected' : '') . '>DESC</option>'
            . '</select>'
            . '</div>'
            . '<div class="col-md-3">'
            . '<select class="form-select" name="periodo" onchange="prodPeriodoChange(this)">'
            . '<option value="">' . __('admin.products.period_any', 'Cadastrados: qualquer data') . '</option>'
            . '<option value="hoje"' . ($periodo === 'hoje' ? ' selected' : '') . '>' . __('admin.products.period_today', 'Cadastrados hoje') . '</option>'
            . '<option value="7d"' . ($periodo === '7d' ? ' selected' : '') . '>' . __('admin.products.period_7d', 'Cadastrados nos últimos 7 dias') . '</option>'
            . '<option value="30d"' . ($periodo === '30d' ? ' selected' : '') . '>' . __('admin.products.period_30d', 'Cadastrados nos últimos 30 dias') . '</option>'
            . '<option value="datas"' . ($periodo === 'datas' ? ' selected' : '') . '>' . __('admin.products.period_range', 'Cadastrados entre datas...') . '</option>'
            . '</select>'
            . '</div>'
            . '<div class="col-md-4" id="prod-periodo-datas" style="display:' . ($periodo === 'datas' ? 'flex' : 'none') . ';gap:6px;align-items:center;">'
            . '<input type="date" name="de" class="form-control" value="' . htmlspecialchars($de, ENT_QUOTES, 'UTF-8') . '" title="' . htmlspecialchars(__('admin.products.period_from', 'De'), ENT_QUOTES, 'UTF-8') . '">'
            . '<span class="text-muted small">' . __('admin.products.period_to', 'até') . '</span>'
            . '<input type="date" name="ate" class="form-control" value="' . htmlspecialchars($ate, ENT_QUOTES, 'UTF-8') . '">'
            . '</div>'
            . '<div class="col-md-1">'
            . '<button type="submit" class="btn btn-outline-primary w-100"><i class="fas fa-search"></i></button>'
            . '</div>'
            . '</form>'
            // Ao escolher um período: ordenar por cadastro (mais novo primeiro) e aplicar na hora.
            // "Entre datas" só mostra os campos (aplica no botão de busca).
            . '<script>function prodPeriodoChange(s){var d=document.getElementById("prod-periodo-datas");if(s.value==="datas"){d.style.display="flex";return;}d.style.display="none";if(s.value!==""){var o=s.form.querySelector("select[name=sort]"),r=s.form.querySelector("select[name=dir]");if(o)o.value="cadastro";if(r)r.value="DESC";}s.form.submit();}</script>';

        echo '<div class="table-responsive">'
            . '<form id="formMassa" method="POST" action="/admin/produtos/acoes-massa">'
            . '<div id="barraMassa" class="d-none mb-3 p-3 rounded-3 d-flex align-items-center gap-3 flex-wrap" style="background:rgba(11,31,58,0.06);border:1px solid rgba(11,31,58,0.14);">'
            . '<span class="fw-semibold text-primary"><span id="qtdSelecionados">0</span> ' . __('admin.products.products_selected', 'produto(s) selecionado(s)') . '</span>'
            . '<button type="button" class="btn btn-sm btn-primary" onclick="abrirModalMassa()"><i class="fas fa-edit me-1"></i>' . __('admin.products.mass_edit', 'Editar em massa') . '</button>'
            . '<button type="button" class="btn btn-sm btn-danger" onclick="excluirMassaSelecionados()"><i class="fas fa-trash me-1"></i>' . __('admin.products.mass_delete', 'Excluir selecionados') . '</button>'
            . '<button type="button" class="btn btn-sm btn-outline-secondary" onclick="desmarcarTodos()"><i class="fas fa-times me-1"></i>' . __('admin.products.deselect_all', 'Desmarcar todos') . '</button>'
            . '</div>'
            . '<table class="table table-hover align-middle">'
            . '<thead><tr>'
            . '<th style="width:40px"><input type="checkbox" id="checkTodos" class="form-check-input" title="' . htmlspecialchars(__('admin.products.select_all', 'Selecionar todos'), ENT_QUOTES, 'UTF-8') . '"></th>'
            . '<th style="width:72px">' . __('admin.products.image', 'Imagem') . '</th>'
            . '<th>' . __('admin.products.name', 'Nome') . '</th>'
            . '<th style="width:130px">' . __('admin.products.store', 'Loja') . '</th>'
            . '<th style="width:120px">' . __('admin.products.weight_kg', 'Peso (kg)') . '</th>'
            . '<th style="width:140px">' . __('admin.products.price', 'Preço') . '</th>'
            . '<th style="width:110px">Status</th>'
            . '<th style="width:150px">' . __('admin.products.actions', 'Ações') . '</th>'
            . '</tr></thead><tbody>';

        foreach ($produtos as $produto) {
            $urlEditar = $isRepresentante ? ('/admin/representante/produtos/editar/' . (int) $produto['id']) : ('/admin/produtos/editar/' . (int) $produto['id']);
            $img = htmlspecialchars((string) $produto['imagem'], ENT_QUOTES, 'UTF-8');
            $nome = htmlspecialchars((string) $produto['name'], ENT_QUOTES, 'UTF-8');
            $lojaNome = htmlspecialchars((string) $produto['loja_nome'], ENT_QUOTES, 'UTF-8');
            $pesoRaw = (!empty($produto['weight']) ? $produto['weight'] : (!empty($produto['peso']) ? $produto['peso'] : 0));
            if (is_string($pesoRaw)) $pesoRaw = str_replace(',', '.', trim($pesoRaw));
            $peso = number_format((float) $pesoRaw, 3, '.', ',');
            $preco = '$' . number_format((float) $produto['price'], 2, '.', ',');
            $badge = ((int) $produto['active'] ? 'bg-success' : 'bg-danger');
            $label = ((int) $produto['active'] ? __('admin.products.active', 'Ativo') : __('admin.products.inactive', 'Inativo'));

            echo '<tr>'
                . '<td><input type="checkbox" name="ids[]" value="' . (int) $produto['id'] . '" class="form-check-input check-produto"></td>'
                . '<td><img src="' . $img . '" alt="' . $nome . '" style="width:100px;height:100px;object-fit:cover;border-radius:12px;border:1px solid rgba(0,0,0,0.06);"></td>'
                . '<td><div class="fw-bold" style="font-size: 1.05rem;">' . $nome . '</div><div class="text-muted small">#' . (int) $produto['id'] . '</div>'
                . (($tsCad = ($produto['cadastrado_em'] !== '' ? strtotime($produto['cadastrado_em']) : false)) ? '<div class="text-muted small"><i class="far fa-calendar-plus me-1"></i>' . __('admin.products.registered_on', 'Cadastrado em') . ' ' . date('d/m/Y H:i', $tsCad) . '</div>' : '')
                . '</td>'
                . '<td><span class="text-muted small">' . ($lojaNome !== '' ? $lojaNome : '<em class="text-secondary">—</em>') . '</span></td>'
                . '<td><span class="text-muted small">' . $peso . ' kg</span></td>'
                . '<td><span class="fw-semibold">' . htmlspecialchars($preco, ENT_QUOTES, 'UTF-8') . '</span></td>'
                . '<td><span class="badge ' . $badge . '">' . $label . '</span></td>'
                . '<td>'
                . '<div class="btn-group btn-group-sm" role="group">'
                . '<a href="' . htmlspecialchars($urlEditar, ENT_QUOTES, 'UTF-8') . '" class="btn btn-outline-warning" title="' . htmlspecialchars(__('admin.products.edit', 'Editar'), ENT_QUOTES, 'UTF-8') . '"><i class="fas fa-edit"></i></a>'
                // Duplicar: usa o formulário #formDuplicarProduto (fora do formulário de ações em massa)
                . (!$isRepresentante ? '<button type="submit" form="formDuplicarProduto" formaction="/admin/produtos/duplicar/' . (int) $produto['id'] . '" class="btn btn-outline-primary" title="' . htmlspecialchars(__('admin.products.duplicate', 'Duplicar'), ENT_QUOTES, 'UTF-8') . '" onclick="return confirm(' . htmlspecialchars(json_encode(__('admin.products.confirm_duplicate', 'Duplicar este produto? A cópia é criada como Rascunho/Inativo e abre para edição.')), ENT_QUOTES, 'UTF-8') . ')"><i class="fas fa-copy"></i></button>' : '')
                . '<a href="/admin/produtos/excluir/' . (int) $produto['id'] . '" class="btn btn-outline-danger" title="' . htmlspecialchars(__('admin.products.delete', 'Excluir'), ENT_QUOTES, 'UTF-8') . '" onclick="return confirm(\'' . htmlspecialchars(__('admin.products.confirm_delete_product', 'Tem certeza que deseja excluir este produto?'), ENT_QUOTES, 'UTF-8') . '\')"><i class="fas fa-trash"></i></a>'
                . '</div>'
                . '</td>'
                . '</tr>';
        }

        echo '</tbody></table>'
            . '</form>'
            . '</div>';
        if (!$isRepresentante) {
            echo '<form id="formDuplicarProduto" method="POST" action="/admin/produtos/duplicar/0" style="display:none;">'
                . '<input type="hidden" name="csrf_token" value="' . htmlspecialchars((string) $auth->getCSRFToken(), ENT_QUOTES, 'UTF-8') . '">'
                . '</form>';
        }

        // Modal de ações em massa — buscar categorias e grupos para selects
        $categoriasSelect = [];
        $gruposSelect = [];
        try {
            $pdoModal = \Config\Database::getConnection();
            // Categorias
            try {
                $stCat = $pdoModal->query("SELECT id, nome FROM categorias WHERE 1=1 ORDER BY nome ASC");
                if ($stCat) {
                    foreach ($stCat->fetchAll(\PDO::FETCH_ASSOC) as $c) {
                        $categoriasSelect[] = $c;
                    }
                }
            } catch (\Exception $e) {
                try {
                    $stCat2 = $pdoModal->query("SELECT id, name AS nome FROM categorias ORDER BY name ASC");
                    if ($stCat2) {
                        foreach ($stCat2->fetchAll(\PDO::FETCH_ASSOC) as $c) {
                            $categoriasSelect[] = $c;
                        }
                    }
                } catch (\Exception $e2) {}
            }
            // Grupos de compras
            try {
                $stGrp = $pdoModal->query("SELECT id, nome FROM grupos_compras WHERE ativo=1 ORDER BY nome ASC");
                if ($stGrp) {
                    foreach ($stGrp->fetchAll(\PDO::FETCH_ASSOC) as $g) {
                        $gruposSelect[] = $g;
                    }
                }
            } catch (\Exception $e) {}
        } catch (\Exception $e) {}

        // Gerar options HTML
        $optCategorias = '<option value="">— ' . __('admin.products.do_not_change', 'Não alterar') . ' —</option>';
        foreach ($categoriasSelect as $c) {
            $optCategorias .= '<option value="' . (int)$c['id'] . '">' . htmlspecialchars((string)$c['nome'], ENT_QUOTES, 'UTF-8') . '</option>';
        }
        $optGrupos = '<option value="">— ' . __('admin.products.do_not_change', 'Não alterar') . ' —</option>';
        foreach ($gruposSelect as $g) {
            $optGrupos .= '<option value="' . (int)$g['id'] . '">' . htmlspecialchars((string)$g['nome'], ENT_QUOTES, 'UTF-8') . '</option>';
        }

        echo '
<div class="modal fade" id="modalMassa" tabindex="-1" aria-labelledby="modalMassaLabel" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="modalMassaLabel"><i class="fas fa-edit me-2"></i>' . __('admin.products.mass_edit_title', 'Edição em Massa') . '</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <p class="text-muted small mb-4">' . __('admin.products.mass_edit_help', 'Preencha apenas os campos que deseja alterar. Campos em branco serão ignorados.') . '</p>
        <form id="formMassaModal">
          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label fw-semibold">' . __('admin.products.price_usd', 'Preço (USD)') . '</label>
              <input type="number" step="0.01" min="0" class="form-control" name="massa_preco" placeholder="Ex: 9.99">
            </div>
            <div class="col-md-6">
              <label class="form-label fw-semibold">' . __('admin.products.weight_kg', 'Peso (kg)') . '</label>
              <input type="number" step="0.001" min="0" class="form-control" name="massa_peso" placeholder="Ex: 0.500">
            </div>
            <div class="col-md-6">
              <label class="form-label fw-semibold">' . __('admin.products.stock', 'Estoque') . '</label>
              <input type="number" step="1" min="0" class="form-control" name="massa_estoque" placeholder="Ex: 100">
            </div>
            <div class="col-md-6">
              <label class="form-label fw-semibold">Status</label>
              <select class="form-select" name="massa_status">
                <option value="">— ' . __('admin.products.do_not_change', 'Não alterar') . ' —</option>
                <option value="1">' . __('admin.products.active', 'Ativo') . '</option>
                <option value="0">' . __('admin.products.inactive', 'Inativo') . '</option>
              </select>
            </div>
            <div class="col-md-6">
              <label class="form-label fw-semibold">' . __('admin.products.category', 'Categoria') . '</label>
              <select class="form-select" name="massa_categoria_id">' . $optCategorias . '</select>
            </div>
            <div class="col-md-6">
              <label class="form-label fw-semibold">' . __('admin.products.purchase_group', 'Grupo de Compras') . '</label>
              <select class="form-select" name="massa_grupo_id">' . $optGrupos . '</select>
            </div>
            <div class="col-md-6">
              <label class="form-label fw-semibold">Braziliana Outlet</label>
              <select class="form-select" name="massa_outlet">
                <option value="">— ' . __('admin.products.do_not_change', 'Não alterar') . ' —</option>
                <option value="1">' . __('admin.products.yes', 'Sim') . '</option>
                <option value="0">' . __('admin.products.no', 'Não') . '</option>
              </select>
            </div>
            <div class="col-md-6">
              <label class="form-label fw-semibold">' . __('admin.products.on_demand', 'Venda sob demanda') . '</label>
              <select class="form-select" name="massa_venda_sob_demanda">
                <option value="">— ' . __('admin.products.do_not_change', 'Não alterar') . ' —</option>
                <option value="1">' . __('admin.products.yes', 'Sim') . '</option>
                <option value="0">' . __('admin.products.no', 'Não') . '</option>
              </select>
              <small class="text-muted">' . __('admin.products.on_demand_help', 'Se ativo, o produto fica comprável mesmo sem estoque físico. A compra entra na lista de compras em vez de baixar o inventário.') . '</small>
            </div>
            <div class="col-md-6">
              <label class="form-label fw-semibold">' . __('admin.products.hidden_on_site', 'Ocultar em todo o site') . '</label>
              <select class="form-select" name="massa_oculto">
                <option value="">— ' . __('admin.products.do_not_change', 'Não alterar') . ' —</option>
                <option value="1">' . __('admin.products.yes', 'Sim') . '</option>
                <option value="0">' . __('admin.products.no', 'Não') . '</option>
              </select>
              <small class="text-muted">' . __('admin.products.hidden_on_site_help', 'Se ativo, o produto não aparece para clientes em nenhum lugar do site. Só fica visível para admin/vendedor no pedido manual.') . '</small>
            </div>
          </div>
        </form>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">' . __('admin.products.cancel', 'Cancelar') . '</button>
        <button type="button" class="btn btn-primary" onclick="confirmarMassa()">
          <i class="fas fa-save me-1"></i>' . __('admin.products.save_all_selected', 'Salvar para todos selecionados') . '
        </button>
      </div>
    </div>
  </div>
</div>

<script>
(function() {
    const checkTodos = document.getElementById("checkTodos");
    const barra = document.getElementById("barraMassa");
    const qtdEl = document.getElementById("qtdSelecionados");

    function atualizarBarra() {
        const checks = document.querySelectorAll(".check-produto:checked");
        const n = checks.length;
        qtdEl.textContent = n;
        if (n > 0) {
            barra.classList.remove("d-none");
            barra.classList.add("d-flex");
        } else {
            barra.classList.add("d-none");
            barra.classList.remove("d-flex");
        }
    }

    checkTodos.addEventListener("change", function() {
        document.querySelectorAll(".check-produto").forEach(c => c.checked = this.checked);
        atualizarBarra();
    });

    document.querySelectorAll(".check-produto").forEach(c => {
        c.addEventListener("change", function() {
            const all = document.querySelectorAll(".check-produto");
            checkTodos.checked = [...all].every(x => x.checked);
            atualizarBarra();
        });
    });

    window.desmarcarTodos = function() {
        document.querySelectorAll(".check-produto").forEach(c => c.checked = false);
        checkTodos.checked = false;
        atualizarBarra();
    };

    window.abrirModalMassa = function() {
        const n = document.querySelectorAll(".check-produto:checked").length;
        if (n === 0) return;
        document.getElementById("modalMassaLabel").innerHTML = \'<i class="fas fa-edit me-2"></i>' . htmlspecialchars(__('admin.products.mass_edit_title', 'Edição em Massa'), ENT_QUOTES, 'UTF-8') . ' — \' + n + \' ' . htmlspecialchars(__('admin.products.products_count', 'produto(s)'), ENT_QUOTES, 'UTF-8') . '\';
        // Limpar campos do modal
        document.getElementById("formMassaModal").reset();
        new bootstrap.Modal(document.getElementById("modalMassa")).show();
    };

    window.excluirMassaSelecionados = function() {
        const ids = [...document.querySelectorAll(".check-produto:checked")].map(c => c.value);
        if (ids.length === 0) return;

        const idsPayload = function() {
            const p = new URLSearchParams();
            ids.forEach(id => p.append("ids[]", id));
            return p;
        };

        // Passo 1: verificar quantos podem ser excluídos e quantos têm vendas.
        const verif = idsPayload();
        fetch("/admin/produtos/excluir-massa", {
            method: "POST",
            headers: { "Content-Type": "application/x-www-form-urlencoded", "X-Requested-With": "XMLHttpRequest" },
            body: verif.toString()
        })
        .then(r => r.json())
        .then(res => {
            if (!res.success) {
                alert("' . htmlspecialchars(__('admin.products.js_error_label', 'Erro:'), ENT_QUOTES, 'UTF-8') . ' " + (res.error || ""));
                return;
            }

            const excluiveis = parseInt(res.excluiveis || 0);
            const comVendas = parseInt(res.com_vendas || 0);
            let inativarComVendas = false;

            if (comVendas > 0) {
                // Alguns estão protegidos (já têm pedidos). Perguntar o que fazer.
                const msg = comVendas + " ' . htmlspecialchars(__('admin.products.js_delete_protected', 'produto(s) já possuem pedidos e não podem ser excluídos.'), ENT_QUOTES, 'UTF-8') . '\\n\\n' . htmlspecialchars(__('admin.products.js_delete_inactivate_ask', 'Deseja INATIVAR esses produtos e excluir os demais? (OK = inativar e excluir / Cancelar = excluir apenas os que podem)'), ENT_QUOTES, 'UTF-8') . '";
                inativarComVendas = confirm(msg);
                if (!inativarComVendas && excluiveis === 0) {
                    // Nada a excluir e o usuário não quis inativar.
                    return;
                }
            } else {
                // Todos podem ser excluídos: confirmação simples.
                if (!confirm(excluiveis + " ' . htmlspecialchars(__('admin.products.js_delete_confirm', 'produto(s) serão excluídos permanentemente. Confirmar?'), ENT_QUOTES, 'UTF-8') . '")) {
                    return;
                }
            }

            // Passo 2: executar.
            const exec = idsPayload();
            exec.append("confirmar", "1");
            if (inativarComVendas) exec.append("inativar_com_vendas", "1");

            fetch("/admin/produtos/excluir-massa", {
                method: "POST",
                headers: { "Content-Type": "application/x-www-form-urlencoded", "X-Requested-With": "XMLHttpRequest" },
                body: exec.toString()
            })
            .then(r => r.json())
            .then(res2 => {
                if (!res2.success) {
                    alert("' . htmlspecialchars(__('admin.products.js_error_label', 'Erro:'), ENT_QUOTES, 'UTF-8') . ' " + (res2.error || ""));
                    return;
                }
                let msg = (parseInt(res2.excluidos || 0)) + " ' . htmlspecialchars(__('admin.products.js_deleted_count', 'excluído(s)'), ENT_QUOTES, 'UTF-8') . '";
                if (parseInt(res2.inativados || 0) > 0) {
                    msg += ", " + parseInt(res2.inativados) + " ' . htmlspecialchars(__('admin.products.js_inactivated_count', 'inativado(s)'), ENT_QUOTES, 'UTF-8') . '";
                }
                const toast = document.createElement("div");
                toast.style.cssText = "position:fixed;top:20px;right:20px;z-index:99999;max-width:400px;";
                toast.innerHTML = \'<div class="alert alert-success alert-dismissible fade show shadow"><i class="fas fa-check-circle me-2"></i>\' + msg + \'<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>\';
                document.body.appendChild(toast);
                setTimeout(() => { location.reload(); }, 1500);
            })
            .catch(() => alert("' . htmlspecialchars(__('admin.products.js_server_comm_error', 'Erro de comunicação com o servidor.'), ENT_QUOTES, 'UTF-8') . '"));
        })
        .catch(() => alert("' . htmlspecialchars(__('admin.products.js_server_comm_error', 'Erro de comunicação com o servidor.'), ENT_QUOTES, 'UTF-8') . '"));
    };

    window.confirmarMassa = function() {
        const ids = [...document.querySelectorAll(".check-produto:checked")].map(c => c.value);
        if (ids.length === 0) return;

        const form = document.getElementById("formMassaModal");
        const data = new FormData(form);

        // Verificar se pelo menos um campo foi preenchido (ignora selects em "Não alterar")
        let temAlgo = false;
        for (const [k, v] of data.entries()) {
            if (v !== "") { temAlgo = true; break; }
        }
        if (!temAlgo) {
            alert("' . htmlspecialchars(__('admin.products.js_fill_at_least_one', 'Preencha pelo menos um campo para alterar.'), ENT_QUOTES, 'UTF-8') . '");
            return;
        }

        const payload = new URLSearchParams();
        ids.forEach(id => payload.append("ids[]", id));
        for (const [k, v] of data.entries()) {
            if (v !== "") payload.append(k, v);
        }

        const btn = document.querySelector("#modalMassa .btn-primary");
        btn.disabled = true;
        btn.innerHTML = \'<i class="fas fa-spinner fa-spin me-1"></i>' . htmlspecialchars(__('admin.products.js_saving', 'Salvando...'), ENT_QUOTES, 'UTF-8') . '\';

        fetch("/admin/produtos/acoes-massa", {
            method: "POST",
            headers: { "Content-Type": "application/x-www-form-urlencoded", "X-Requested-With": "XMLHttpRequest" },
            body: payload.toString()
        })
        .then(r => r.json())
        .then(res => {
            bootstrap.Modal.getInstance(document.getElementById("modalMassa")).hide();
            if (res.success) {
                const toast = document.createElement("div");
                toast.style.cssText = "position:fixed;top:20px;right:20px;z-index:99999;max-width:400px;";
                toast.innerHTML = \'<div class="alert alert-success alert-dismissible fade show shadow"><i class="fas fa-check-circle me-2"></i>\' + res.message + \'<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>\';
                document.body.appendChild(toast);
                setTimeout(() => { toast.remove(); location.reload(); }, 2000);
            } else {
                alert("' . htmlspecialchars(__('admin.products.js_error_label', 'Erro:'), ENT_QUOTES, 'UTF-8') . ' " + (res.error || "' . htmlspecialchars(__('admin.products.js_save_failed', 'Falha ao salvar.'), ENT_QUOTES, 'UTF-8') . '"));
                btn.disabled = false;
                btn.innerHTML = \'<i class="fas fa-save me-1"></i>' . htmlspecialchars(__('admin.products.save_all_selected', 'Salvar para todos selecionados'), ENT_QUOTES, 'UTF-8') . '\';
            }
        })
        .catch(() => {
            alert("' . htmlspecialchars(__('admin.products.js_server_comm_error', 'Erro de comunicação com o servidor.'), ENT_QUOTES, 'UTF-8') . '");
            btn.disabled = false;
            btn.innerHTML = \'<i class="fas fa-save me-1"></i>' . htmlspecialchars(__('admin.products.save_all_selected', 'Salvar para todos selecionados'), ENT_QUOTES, 'UTF-8') . '\';
        });
    };
})();
</script>';


        if ($totalPaginas > 1) {
            $base = $isRepresentante ? '/admin/representante/produtos' : '/admin/produtos';
            if (!isset($outletFiltro)) $outletFiltro = '';
            $mkUrl = function(int $p) use ($base, $busca, $sort, $dir, $lojaFiltro, $outletFiltro, $grupoFiltro, $ocultoFiltro, $statusFiltro, $periodo, $de, $ate): string {
                $url = $base . "?pagina={$p}";
                if ($periodo !== '') $url .= "&periodo=" . urlencode($periodo);
                if ($periodo === 'datas' && $de !== '') $url .= "&de=" . urlencode($de);
                if ($periodo === 'datas' && $ate !== '') $url .= "&ate=" . urlencode($ate);
                if (trim($busca) !== '') {
                    $url .= "&busca=" . urlencode($busca);
                }
                if (trim($sort) !== '') {
                    $url .= "&sort=" . urlencode($sort);
                }
                if (trim($dir) !== '') {
                    $url .= "&dir=" . urlencode($dir);
                }
                if (trim($lojaFiltro ?? '') !== '') {
                    $url .= "&loja_filtro=" . urlencode($lojaFiltro);
                }
                if (trim($outletFiltro ?? '') !== '') {
                    $url .= "&outlet_filtro=" . urlencode($outletFiltro);
                }
                if (trim($grupoFiltro ?? '') !== '') {
                    $url .= "&grupo_filtro=" . urlencode($grupoFiltro);
                }
                if (trim($ocultoFiltro ?? '') !== '') {
                    $url .= "&oculto_filtro=" . urlencode($ocultoFiltro);
                }
                if (trim($statusFiltro ?? '') !== '') {
                    $url .= "&status_filtro=" . urlencode($statusFiltro);
                }
                return $url;
            };

            $start = max(1, $pagina - 1);
            $end = min($totalPaginas, $pagina + 1);
            if (($end - $start + 1) < 3) {
                if ($start === 1) {
                    $end = min($totalPaginas, $start + 2);
                } elseif ($end === $totalPaginas) {
                    $start = max(1, $end - 2);
                }
            }

            echo '<nav class="mt-4"><ul class="pagination justify-content-center">';

            $prev = max(1, $pagina - 1);
            $prevDisabled = ($pagina <= 1);
            echo '<li class="page-item ' . ($prevDisabled ? 'disabled' : '') . '">' 
                . '<a class="page-link" href="' . htmlspecialchars($mkUrl($prev), ENT_QUOTES, 'UTF-8') . '" tabindex="-1">' . __('admin.products.previous', 'Anterior') . '</a>'
                . '</li>';

            for ($i = $start; $i <= $end; $i++) {
                echo '<li class="page-item ' . ($i == $pagina ? 'active' : '') . '">' 
                    . '<a class="page-link" href="' . htmlspecialchars($mkUrl($i), ENT_QUOTES, 'UTF-8') . '">' . (int) $i . '</a>'
                    . '</li>';
            }

            $next = min($totalPaginas, $pagina + 1);
            $nextDisabled = ($pagina >= $totalPaginas);
            echo '<li class="page-item ' . ($nextDisabled ? 'disabled' : '') . '">' 
                . '<a class="page-link" href="' . htmlspecialchars($mkUrl($next), ENT_QUOTES, 'UTF-8') . '">' . __('admin.products.next', 'Próximo') . '</a>'
                . '</li>';

            echo '</ul></nav>';
        }

        echo '</div>';

        $content = ob_get_clean();
        $title = __('admin.products.products_page_title', 'Produtos') . ' - Braziliana Admin';
        include __DIR__ . '/../Views/layouts/admin.php';
        exit;
    }

    public function acoesMassa(Request $request) {
        $auth = new AuthService();
        $auth->requerPerfis(['admin', 'vendedor', 'suporte']);

        header('Content-Type: application/json');

        // Usar $_POST diretamente para garantir arrays corretos
        $ids = $_POST['ids'] ?? [];
        if (!is_array($ids) || empty($ids)) {
            echo json_encode(['success' => false, 'error' => __('admin.products.err_no_product_selected', 'Nenhum produto selecionado.')]);
            exit;
        }
        $ids = array_values(array_filter(array_map('intval', $ids), fn($id) => $id > 0));
        if (empty($ids)) {
            echo json_encode(['success' => false, 'error' => __('admin.products.err_invalid_ids', 'IDs inválidos.')]);
            exit;
        }

        $campos = [];
        $params = [];

        $preco = $_POST['massa_preco'] ?? '';
        if ($preco !== '') {
            $campos[] = 'price = ?';
            $params[] = (float) str_replace(',', '.', $preco);
        }

        $peso = $_POST['massa_peso'] ?? '';
        if ($peso !== '') {
            $campos[] = 'weight = ?';
            $params[] = (float) str_replace(',', '.', $peso);
        }

        $estoque = $_POST['massa_estoque'] ?? '';
        if ($estoque !== '') {
            $campos[] = 'stock = ?';
            $params[] = (int) $estoque;
        }

        $status = $_POST['massa_status'] ?? '';
        if ($status !== '') {
            $campos[] = 'active = ?';
            $params[] = (int) $status;
        }

        $categoriaId = $_POST['massa_categoria_id'] ?? '';
        if ($categoriaId !== '') {
            $campos[] = 'category_id = ?';
            $params[] = (int) $categoriaId;
        }

        $grupoId = $_POST['massa_grupo_id'] ?? '';
        if ($grupoId !== '') {
            $campos[] = 'grupo_compras_id = ?';
            $params[] = (int) $grupoId > 0 ? (int) $grupoId : null;
        }

        $outlet = $_POST['massa_outlet'] ?? '';
        if ($outlet !== '') {
            $campos[] = 'outlet = ?';
            $params[] = (int) $outlet;
        }

        $vendaSobDemanda = $_POST['massa_venda_sob_demanda'] ?? '';
        $oculto = $_POST['massa_oculto'] ?? '';

        if (empty($campos) && $vendaSobDemanda === '' && $oculto === '') {
            echo json_encode(['success' => false, 'error' => __('admin.products.err_no_field_update', 'Nenhum campo para atualizar.')]);
            exit;
        }

        try {
            $pdo = \Config\Database::getConnection();
            $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);

            // Só inclui venda_sob_demanda se a coluna existir (migração 224).
            if ($vendaSobDemanda !== '') {
                $temColunaSD = false;
                try {
                    $temColunaSD = (bool) $pdo->query("SHOW COLUMNS FROM produtos LIKE 'venda_sob_demanda'")->fetchColumn();
                } catch (\Exception $e) {}
                if ($temColunaSD) {
                    $campos[] = 'venda_sob_demanda = ?';
                    $params[] = ((int) $vendaSobDemanda === 1 ? 1 : 0);
                }
            }

            // Só inclui oculto se a coluna existir.
            if ($oculto !== '') {
                $temColunaOculto = false;
                try {
                    $temColunaOculto = (bool) $pdo->query("SHOW COLUMNS FROM produtos LIKE 'oculto'")->fetchColumn();
                } catch (\Exception $e) {}
                if ($temColunaOculto) {
                    $campos[] = 'oculto = ?';
                    $params[] = ((int) $oculto === 1 ? 1 : 0);
                }
            }

            if (empty($campos)) {
                echo json_encode(['success' => false, 'error' => __('admin.products.err_no_field_update', 'Nenhum campo para atualizar.')]);
                exit;
            }
            $in = implode(',', array_fill(0, count($ids), '?'));
            $sql = 'UPDATE produtos SET ' . implode(', ', $campos) . ' WHERE id IN (' . $in . ')';
            $stmt = $pdo->prepare($sql);
            $allParams = array_merge($params, $ids);
            $stmt->execute($allParams);
            $affected = $stmt->rowCount();
            echo json_encode(['success' => true, 'message' => __('admin.products.msg_products_updated', '{n} produto(s) atualizado(s) com sucesso.', ['n' => $affected])]);
        } catch (\Exception $e) {
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * Exclusão em massa de produtos.
     *
     * Dois modos:
     *  - Verificação (padrão): separa os produtos que podem ser excluídos (sem
     *    vendas) dos que estão protegidos (já em pedidos) e retorna essa contagem
     *    SEM executar nada. O front usa isso para perguntar ao usuário.
     *  - Execução (confirmar=1): exclui os sem vendas. Se inativar_com_vendas=1,
     *    inativa (active=0) os que têm vendas em vez de deixá-los intactos.
     */
    public function excluirMassa(Request $request) {
        $auth = new AuthService();
        $auth->requerPerfis(['admin', 'vendedor', 'suporte']);

        header('Content-Type: application/json');

        $ids = $_POST['ids'] ?? [];
        if (!is_array($ids)) $ids = [];
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn($id) => $id > 0)));
        if (empty($ids)) {
            echo json_encode(['success' => false, 'error' => __('admin.products.err_no_product_selected', 'Nenhum produto selecionado.')]);
            exit;
        }

        $confirmar = ((string) ($_POST['confirmar'] ?? '')) === '1';
        $inativarComVendas = ((string) ($_POST['inativar_com_vendas'] ?? '')) === '1';

        try {
            $pdo = \Config\Database::getConnection();
            $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);

            // Separar entre "com vendas" (protegidos) e "sem vendas" (excluíveis).
            $comVendas = [];
            $semVendas = [];
            foreach ($ids as $pid) {
                if ($this->produtoTemVendas($pdo, $pid)) {
                    $comVendas[] = $pid;
                } else {
                    $semVendas[] = $pid;
                }
            }

            // Modo verificação: apenas informar, sem executar.
            if (!$confirmar) {
                echo json_encode([
                    'success' => true,
                    'modo' => 'verificacao',
                    'total' => count($ids),
                    'excluiveis' => count($semVendas),
                    'com_vendas' => count($comVendas),
                ]);
                exit;
            }

            // ── Execução ──
            $excluidos = 0;
            $inativados = 0;

            // 1) Excluir os que não têm vendas (apaga fotos do disco + registros).
            foreach ($semVendas as $pid) {
                try {
                    $pdo->beginTransaction();

                    $stmtFotos = $pdo->prepare("SELECT nome_arquivo FROM produto_fotos WHERE produto_id = ?");
                    $stmtFotos->execute([$pid]);
                    foreach ($stmtFotos->fetchAll(\PDO::FETCH_ASSOC) as $foto) {
                        $rel = ltrim((string) ($foto['nome_arquivo'] ?? ''), '/');
                        if ($rel === '') continue;
                        $filePath = ($_SERVER['DOCUMENT_ROOT'] ?? '') . '/' . $rel;
                        if ($filePath !== '/' && file_exists($filePath)) {
                            @unlink($filePath);
                        }
                    }

                    $pdo->prepare("DELETE FROM produto_fotos WHERE produto_id = ?")->execute([$pid]);
                    $pdo->prepare("DELETE FROM produtos WHERE id = ?")->execute([$pid]);

                    $pdo->commit();
                    $excluidos++;
                } catch (\Exception $e) {
                    if ($pdo->inTransaction()) $pdo->rollBack();
                    // Segue para os próximos; não aborta o lote inteiro.
                }
            }

            // 2) Inativar os com vendas, se o usuário concordou.
            if ($inativarComVendas && !empty($comVendas)) {
                try {
                    $in = implode(',', array_fill(0, count($comVendas), '?'));
                    $stInat = $pdo->prepare("UPDATE produtos SET active = 0 WHERE id IN ($in)");
                    $stInat->execute($comVendas);
                    $inativados = $stInat->rowCount();
                } catch (\Exception $e) {}
            }

            echo json_encode([
                'success' => true,
                'modo' => 'execucao',
                'excluidos' => $excluidos,
                'inativados' => $inativados,
                'com_vendas_mantidos' => $inativarComVendas ? 0 : count($comVendas),
            ]);
        } catch (\Exception $e) {
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    public function arquivados(Request $request) {
        $auth = new AuthService();
        $auth->requerPerfis(['admin', 'vendedor', 'suporte', 'representante']);

        $perfil = $this->getSessionPerfil();
        $repId = $this->getSessionUserId();

        $isRepresentante = ($perfil === 'representante');
        $sidebarActive = $isRepresentante ? 'rep_produtos' : 'produtos';

        $pagina = (int) $request->getParam('pagina', 1);
        if ($pagina <= 0) $pagina = 1;
        $limite = 20;
        $offset = ($pagina - 1) * $limite;
        $busca = (string) $request->getParam('busca', '');
        $sort = (string) $request->getParam('sort', 'nome');
        $dir = strtoupper((string) $request->getParam('dir', 'ASC'));
        if ($dir !== 'ASC' && $dir !== 'DESC') {
            $dir = 'ASC';
        }
        $lojaFiltro = (string) $request->getParam('loja_filtro', '');

        try {
            $pdo = \Config\Database::getConnection();

            $cols = [];
            try {
                $stmtCols = $pdo->query('DESCRIBE produtos');
                $cols = $stmtCols ? ($stmtCols->fetchAll(\PDO::FETCH_ASSOC) ?: []) : [];
            } catch (\Exception $e) {
                $cols = [];
            }
            $colNames = [];
            foreach ($cols as $c) {
                $fn = (string) ($c['Field'] ?? '');
                if ($fn !== '') {
                    $colNames[$fn] = true;
                }
            }

            $createdCol = null;
            foreach (['created_at', 'data_cadastro', 'data_criacao', 'created', 'createdAt', 'cadastrado_em', 'dt_cadastro'] as $cand) {
                if (!empty($colNames[$cand])) {
                    $createdCol = $cand;
                    break;
                }
            }

            $sortMap = [
                'nome' => 'name',
                'sku' => 'sku',
                'peso' => !empty($colNames['weight']) ? 'weight' : (!empty($colNames['peso']) ? 'peso' : 'name'),
                'preco' => !empty($colNames['price']) ? 'price' : (!empty($colNames['preco']) ? 'preco' : (!empty($colNames['valor']) ? 'valor' : 'name')),
                'status' => !empty($colNames['status']) ? 'status' : (!empty($colNames['active']) ? 'active' : 'name'),
                'loja' => !empty($colNames['loja_id']) ? 'loja_id' : (!empty($colNames['loja']) ? 'loja' : 'name'),
                'cadastro' => $createdCol ?: 'id',
                'id' => 'id',
            ];
            $orderKey = isset($sortMap[$sort]) ? $sortMap[$sort] : 'name';
            if (empty($colNames[$orderKey])) {
                $orderKey = 'name';
            }
            $orderBy = "p.{$orderKey} {$dir}";
            if ($orderKey === 'id') {
                $orderBy .= ', p.name ASC';
            } else {
                $orderBy .= ', p.id ASC';
            }

            // Mapa de lojas (id => nome)
            $lojaMap = [];
            try {
                $stmtLj = $pdo->query("SHOW TABLES LIKE 'lojas'");
                if ($stmtLj && $stmtLj->fetchColumn()) {
                    $stmtLojas = $pdo->query("SELECT id, nome FROM lojas ORDER BY nome ASC");
                    if ($stmtLojas) {
                        foreach ($stmtLojas->fetchAll(\PDO::FETCH_ASSOC) as $lj) {
                            $lojaMap[(int) $lj['id']] = (string) $lj['nome'];
                        }
                    }
                }
            } catch (\Exception $e) {}

            $params = [];
            $where = ' WHERE (LOWER(COALESCE(p.status,\'\')) = \'archived\' OR p.active = 0) ';
            if ($perfil === 'representante') {
                if ($repId <= 0) {
                    header('Location: /login');
                    exit;
                }
                $where .= ' AND p.representante_id = :rep_id ';
                $params[':rep_id'] = $repId;
            }
            if (trim($busca) !== '') {
                $where .= ' AND (p.name LIKE :busca OR p.sku LIKE :busca) ';
                $params[':busca'] = '%' . $busca . '%';
            }
            if ($lojaFiltro !== '' && is_numeric($lojaFiltro)) {
                $lojaCol = !empty($colNames['loja_id']) ? 'loja_id' : (!empty($colNames['loja']) ? 'loja' : '');
                if ($lojaCol !== '') {
                    $where .= " AND p.{$lojaCol} = :loja_filtro ";
                    $params[':loja_filtro'] = $lojaFiltro;
                }
            }

            $sql = 'SELECT p.* FROM produtos p' . $where . ' ORDER BY ' . $orderBy . ' LIMIT :limite OFFSET :offset';
            $stmt = $pdo->prepare($sql);
            foreach ($params as $k => $v) {
                if ($k === ':rep_id') {
                    $stmt->bindValue($k, (int) $v, \PDO::PARAM_INT);
                } else {
                    $stmt->bindValue($k, (string) $v);
                }
            }
            $stmt->bindValue(':limite', (int) $limite, \PDO::PARAM_INT);
            $stmt->bindValue(':offset', (int) $offset, \PDO::PARAM_INT);
            $stmt->execute();
            $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];

            $sqlTotal = 'SELECT COUNT(*) FROM produtos p' . $where;
            $stmtT = $pdo->prepare($sqlTotal);
            foreach ($params as $k => $v) {
                if ($k === ':rep_id') {
                    $stmtT->bindValue($k, (int) $v, \PDO::PARAM_INT);
                } else {
                    $stmtT->bindValue($k, (string) $v);
                }
            }
            $stmtT->execute();
            $total = (int) ($stmtT->fetchColumn() ?: 0);
            $totalPaginas = (int) ceil($total / $limite);

            $produtos = [];
            foreach ($rows as $r) {
                $id = (int) ($r['id'] ?? 0);
                $img = (string) ($r['foto_principal'] ?? '');
                if ($img === '') {
                    $img = '/uploads/produtos/placeholder.jpg';
                }
                $produtos[] = [
                    'id' => $id,
                    'name' => (string) ($r['name'] ?? ($r['nome'] ?? '')),
                    'sku' => (string) ($r['sku'] ?? ''),
                    'price' => (float) ($r['price'] ?? ($r['preco'] ?? ($r['valor'] ?? 0))),
                    'weight' => $r['weight'] ?? $r['peso'] ?? 0,
                    'active' => (int) ($r['active'] ?? ($r['ativo'] ?? 1)),
                    'imagem' => $img,
                    'loja_id' => (int) ($r['loja_id'] ?? 0),
                    'loja_nome' => '',
                ];
            }
            // Resolver nomes de loja
            foreach ($produtos as &$_p) {
                if ($_p['loja_id'] > 0 && isset($lojaMap[$_p['loja_id']])) {
                    $_p['loja_nome'] = $lojaMap[$_p['loja_id']];
                }
            }
            unset($_p);
        } catch (\Exception $e) {
            echo '<div class="alert alert-danger">' . __('admin.products.error_label', 'Erro:') . ' ' . $e->getMessage() . '</div>';
            exit;
        }

        include_once __DIR__ . '/../Views/partials/admin_sidebar.php';

        ob_start();

        $urlNovo = $isRepresentante ? '/admin/produtos/cadastro-representante' : '/admin/produtos/novo';
        $urlCadastroRapido = $isRepresentante ? '/admin/produtos/cadastro-representante' : '/admin/produtos/cadastro-rapido';

        echo '<div class="pt-3">'
            . '<div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center mb-4 border-bottom" style="padding-bottom: 12px;">'
            . '<h1 class="page-title">' . __('admin.products.archived', 'Arquivados') . ' (' . (int) $total . ')</h1>'
            . '<div class="d-flex gap-2">'
            . '<a href="/admin/produtos" class="btn btn-outline-secondary"><i class="fas fa-arrow-left"></i> ' . __('admin.products.back', 'Voltar') . '</a>'
            . '<a href="' . htmlspecialchars($urlCadastroRapido, ENT_QUOTES, 'UTF-8') . '" class="btn btn-outline-primary"><i class="fas fa-bolt"></i> ' . __('admin.products.quick_add', 'Cadastro rápido') . '</a>'
            . '<a href="' . htmlspecialchars($urlNovo, ENT_QUOTES, 'UTF-8') . '" class="btn btn-primary"><i class="fas fa-plus"></i> ' . __('admin.products.new', 'Novo') . '</a>'
            . '</div>'
            . '</div>';

        echo '<form method="GET" class="row g-3 mb-4">'
            . '<div class="col-md-5">'
            . '<input type="text" class="form-control" name="busca" placeholder="' . htmlspecialchars(__('admin.products.search_product', 'Buscar produto...'), ENT_QUOTES, 'UTF-8') . '" value="' . htmlspecialchars($busca, ENT_QUOTES, 'UTF-8') . '">' 
            . '</div>'
            . '<div class="col-md-2">'
            . '<select class="form-select" name="loja_filtro">'
            . '<option value="">' . __('admin.products.all_stores', 'Todas as lojas') . '</option>';
        foreach ($lojaMap as $_lid => $_lnome) {
            $selLoja = ((string) $lojaFiltro === (string) $_lid) ? ' selected' : '';
            echo '<option value="' . (int) $_lid . '"' . $selLoja . '>' . htmlspecialchars($_lnome, ENT_QUOTES, 'UTF-8') . '</option>';
        }
        echo '</select>'
            . '</div>'
            . '<div class="col-md-2">'
            . '<select class="form-select" name="sort">'
            . '<option value="nome"' . ($sort === 'nome' ? ' selected' : '') . '>' . __('admin.products.name', 'Nome') . '</option>'
            . '<option value="cadastro"' . ($sort === 'cadastro' ? ' selected' : '') . '>' . __('admin.products.registration', 'Cadastro') . '</option>'
            . '<option value="sku"' . ($sort === 'sku' ? ' selected' : '') . '>SKU</option>'
            . '<option value="peso"' . ($sort === 'peso' ? ' selected' : '') . '>' . __('admin.products.weight', 'Peso') . '</option>'
            . '<option value="loja"' . ($sort === 'loja' ? ' selected' : '') . '>' . __('admin.products.store', 'Loja') . '</option>'
            . '<option value="preco"' . ($sort === 'preco' ? ' selected' : '') . '>' . __('admin.products.price', 'Preço') . '</option>'
            . '<option value="status"' . ($sort === 'status' ? ' selected' : '') . '>Status</option>'
            . '<option value="id"' . ($sort === 'id' ? ' selected' : '') . '>ID</option>'
            . '</select>'
            . '</div>'
            . '<div class="col-md-1">'
            . '<select class="form-select" name="dir">'
            . '<option value="ASC"' . ($dir === 'ASC' ? ' selected' : '') . '>ASC</option>'
            . '<option value="DESC"' . ($dir === 'DESC' ? ' selected' : '') . '>DESC</option>'
            . '</select>'
            . '</div>'
            . '<div class="col-md-1">'
            . '<button type="submit" class="btn btn-outline-primary w-100"><i class="fas fa-search"></i></button>'
            . '</div>'
            . '</form>';

        echo '<div class="table-responsive">'
            . '<table class="table table-hover align-middle">'
            . '<thead><tr>'
            . '<th style="width:72px">' . __('admin.products.image', 'Imagem') . '</th>'
            . '<th>' . __('admin.products.name', 'Nome') . '</th>'
            . '<th style="width:130px">' . __('admin.products.store', 'Loja') . '</th>'
            . '<th style="width:120px">' . __('admin.products.weight_kg', 'Peso (kg)') . '</th>'
            . '<th style="width:140px">' . __('admin.products.price', 'Preço') . '</th>'
            . '<th style="width:110px">Status</th>'
            . '<th style="width:90px">' . __('admin.products.actions', 'Ações') . '</th>'
            . '</tr></thead><tbody>';

        foreach ($produtos as $produto) {
            $urlEditar = $isRepresentante ? ('/admin/representante/produtos/editar/' . (int) $produto['id']) : ('/admin/produtos/editar/' . (int) $produto['id']);
            $img = htmlspecialchars((string) $produto['imagem'], ENT_QUOTES, 'UTF-8');
            $nome = htmlspecialchars((string) $produto['name'], ENT_QUOTES, 'UTF-8');
            $lojaNome = htmlspecialchars((string) $produto['loja_nome'], ENT_QUOTES, 'UTF-8');
            $pesoRaw = (!empty($produto['weight']) ? $produto['weight'] : (!empty($produto['peso']) ? $produto['peso'] : 0));
            if (is_string($pesoRaw)) $pesoRaw = str_replace(',', '.', trim($pesoRaw));
            $peso = number_format((float) $pesoRaw, 3, '.', ',');
            $preco = '$' . number_format((float) $produto['price'], 2, '.', ',');
            $badge = ((int) $produto['active'] ? 'bg-success' : 'bg-danger');
            $label = ((int) $produto['active'] ? __('admin.products.active', 'Ativo') : __('admin.products.inactive', 'Inativo'));

            echo '<tr>'
                . '<td><img src="' . $img . '" alt="' . $nome . '" style="width:100px;height:100px;object-fit:cover;border-radius:12px;border:1px solid rgba(0,0,0,0.06);"></td>'
                . '<td><div class="fw-bold" style="font-size: 1.05rem;">' . $nome . '</div><div class="text-muted small">#' . (int) $produto['id'] . '</div></td>'
                . '<td><span class="text-muted small">' . ($lojaNome !== '' ? $lojaNome : '<em class="text-secondary">—</em>') . '</span></td>'
                . '<td><span class="text-muted small">' . $peso . ' kg</span></td>'
                . '<td><span class="fw-semibold">' . htmlspecialchars($preco, ENT_QUOTES, 'UTF-8') . '</span></td>'
                . '<td><span class="badge ' . $badge . '">' . $label . '</span></td>'
                . '<td>'
                . '<a href="' . htmlspecialchars($urlEditar, ENT_QUOTES, 'UTF-8') . '" class="btn btn-sm btn-outline-warning" title="' . htmlspecialchars(__('admin.products.edit', 'Editar'), ENT_QUOTES, 'UTF-8') . '"><i class="fas fa-edit"></i></a>'
                . '</td>'
                . '</tr>';
        }

        echo '</tbody></table></div>';

        if ($totalPaginas > 1) {
            $base = $isRepresentante ? '/admin/representante/produtos/arquivados' : '/admin/produtos/arquivados';
            $mkUrl = function(int $p) use ($base, $busca, $sort, $dir, $lojaFiltro): string {
                $url = $base . "?pagina={$p}";
                if (trim($busca) !== '') {
                    $url .= "&busca=" . urlencode($busca);
                }
                if (trim($sort) !== '') {
                    $url .= "&sort=" . urlencode($sort);
                }
                if (trim($dir) !== '') {
                    $url .= "&dir=" . urlencode($dir);
                }
                if (trim($lojaFiltro) !== '') {
                    $url .= "&loja_filtro=" . urlencode($lojaFiltro);
                }
                return $url;
            };

            $start = max(1, $pagina - 1);
            $end = min($totalPaginas, $pagina + 1);
            if (($end - $start + 1) < 3) {
                if ($start === 1) {
                    $end = min($totalPaginas, $start + 2);
                } elseif ($end === $totalPaginas) {
                    $start = max(1, $end - 2);
                }
            }

            echo '<nav class="mt-4"><ul class="pagination justify-content-center">';

            $prev = max(1, $pagina - 1);
            $prevDisabled = ($pagina <= 1);
            echo '<li class="page-item ' . ($prevDisabled ? 'disabled' : '') . '">' 
                . '<a class="page-link" href="' . htmlspecialchars($mkUrl($prev), ENT_QUOTES, 'UTF-8') . '" tabindex="-1">' . __('admin.products.previous', 'Anterior') . '</a>'
                . '</li>';

            for ($i = $start; $i <= $end; $i++) {
                echo '<li class="page-item ' . ($i == $pagina ? 'active' : '') . '">' 
                    . '<a class="page-link" href="' . htmlspecialchars($mkUrl($i), ENT_QUOTES, 'UTF-8') . '">' . (int) $i . '</a>'
                    . '</li>';
            }

            $next = min($totalPaginas, $pagina + 1);
            $nextDisabled = ($pagina >= $totalPaginas);
            echo '<li class="page-item ' . ($nextDisabled ? 'disabled' : '') . '">' 
                . '<a class="page-link" href="' . htmlspecialchars($mkUrl($next), ENT_QUOTES, 'UTF-8') . '">' . __('admin.products.next', 'Próximo') . '</a>'
                . '</li>';

            echo '</ul></nav>';
        }

        echo '</div>';

        $content = ob_get_clean();
        $title = __('admin.products.archived_page_title', 'Produtos Arquivados') . ' - Braziliana Admin';
        include __DIR__ . '/../Views/layouts/admin.php';
        exit;
    }

    private function getProdutosImportJS(): string {
        return <<<'JS'
<script>
document.addEventListener('DOMContentLoaded', function(){
    const btn = document.getElementById('btnImportarProdutosCsv');
    const fileInput = document.getElementById('produtos_import_csv');
    const wrap = document.getElementById('produtosImportProgressWrap');
    const bar = document.getElementById('produtosImportProgressBar');
    const percentEl = document.getElementById('produtosImportProgressPercent');
    const labelEl = document.getElementById('produtosImportProgressLabel');
    const statsEl = document.getElementById('produtosImportProgressStats');

    if (!btn || !fileInput || !wrap || !bar || !percentEl || !labelEl || !statsEl) return;

    let running = false;

    function setProgress(processed, total, okCount, failCount, label){
        const t = (typeof total === 'number' && total > 0) ? total : 0;
        const p = (typeof processed === 'number' && processed > 0) ? processed : 0;
        let pct = (t > 0) ? Math.floor((p / t) * 100) : 0;
        if (pct < 0) pct = 0;
        if (pct > 100) pct = 100;
        bar.style.width = pct + '%';
        bar.textContent = pct + '%';
        percentEl.textContent = pct + '%';
        labelEl.textContent = label || 'Processando...';
        statsEl.textContent = 'Processados: ' + p + ' / ' + t + ' | OK: ' + (okCount||0) + ' | Falhas: ' + (failCount||0);
    }

    async function iniciarImportacao(file){
        const fd = new FormData();
        fd.append('produtos_import_csv', file);
        const resp = await fetch('/admin/produtos/importar/iniciar', { method: 'POST', body: fd });
        const json = await resp.json().catch(() => null);
        if (!resp.ok || !json || !json.ok) {
            throw new Error((json && json.error) ? json.error : 'Falha ao iniciar a importação.');
        }
        return json;
    }

    async function processarLote(token, batchSize){
        const fd = new URLSearchParams();
        fd.set('token', token);
        fd.set('batch', String(batchSize || 200));
        const resp = await fetch('/admin/produtos/importar/processar', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
            body: fd.toString()
        });
        const json = await resp.json().catch(() => null);
        if (!resp.ok || !json || !json.ok) {
            throw new Error((json && json.error) ? json.error : 'Falha ao processar lote.');
        }
        return json;
    }

    btn.addEventListener('click', async function(){
        if (running) return;
        const file = fileInput.files && fileInput.files[0];
        if (!file) {
            alert('Selecione um arquivo CSV primeiro.');
            return;
        }

        running = true;
        btn.disabled = true;
        wrap.style.display = '';
        setProgress(0, 0, 0, 0, 'Enviando arquivo...');

        try {
            const init = await iniciarImportacao(file);
            const token = init.token;
            const total = init.total || 0;
            let last = init;

            setProgress(0, total, 0, 0, 'Importação iniciada...');

            while (!last.done) {
                last = await processarLote(token, 200);
                setProgress(last.processed || 0, last.total || total, last.okCount || 0, last.failCount || 0, 'Processando em lotes...');
            }

            setProgress(last.processed || total, last.total || total, last.okCount || 0, last.failCount || 0, 'Finalizado');
        } catch (e) {
            alert(e && e.message ? e.message : 'Erro na importação.');
            labelEl.textContent = 'Erro';
        } finally {
            running = false;
            btn.disabled = false;
        }
    });
});
</script>
JS;
    }
    public function novo(Request $request) {
        $auth = new AuthService();
        $auth->requerPerfis(['admin', 'vendedor', 'suporte', 'representante']);
        // Buscar categorias
        try {
            $pdo = \Config\Database::getConnection();
            $stmtCats = $pdo->query("SELECT * FROM categorias ORDER BY name ASC");
            $categorias = $stmtCats->fetchAll(\PDO::FETCH_ASSOC);
        } catch (\Exception $e) {
            $categorias = [];
        }

        $lojas = $this->fetchLojasSafe();
        $ncmOptions = $this->getNcmOptions();

        // Strings traduzidas (heredoc nao permite chamar funcoes, entao pre-calculamos)
        $tNewProduct   = __('admin.products_new.title', 'Novo Produto');
        $tBack         = __('admin.products_new.back', 'Voltar');
        $tVariationsHint = __('admin.products_new.save_first_hint', 'Para cadastrar variações (cor/tamanho etc.), primeiro salve o produto. Depois entre em <strong>Editar</strong> e use a seção <strong>Variações</strong>.');
        $tName         = __('admin.products_new.label_name_simple', 'Nome');
        $tSku          = __('admin.products_new.label_sku_simple', 'SKU');
        $tStore        = __('admin.products_new.label_store', 'Loja');
        $tSearchStore  = __('admin.products_new.search_store', 'Pesquisar loja...');
        $tSelect       = __('admin.products_new.select_placeholder', 'Selecione...');
        $tStoreHelp    = __('admin.products_new.store_help', 'Selecione a loja onde este produto está disponível');
        $tNcm          = __('admin.products_new.label_ncm', 'NCM');
        $tSearchNcm    = __('admin.products_new.search_ncm', 'Pesquisar NCM...');
        $tOptional     = __('admin.products_new.optional', 'Opcional');
        $tShortDesc    = __('admin.products_new.label_short_description', 'Descrição Curta');
        $tFullDesc     = __('admin.products_new.label_full_description', 'Descrição Completa');
        $tCategory     = __('admin.products_new.label_category', 'Categoria');
        $tCoverPhoto   = __('admin.products_new.label_cover_photo', 'Foto de Capa');
        $tGallery      = __('admin.products_new.label_gallery_simple', 'Galeria de Fotos');
        $tPrice        = __('admin.products_new.label_price', 'Preço (USD)');
        $tCostPrice    = __('admin.products_new.label_cost_price', 'Preço de Custo (USD)');
        $tSalePrice    = __('admin.products_new.label_sale_price_usd', 'Preço Promocional (USD)');
        $tPromoDeadline = __('admin.products_new.label_promo_deadline', 'Data Limite da Promoção');
        $tPromoDeadlineHelp = __('admin.products_new.promo_deadline_help', 'Após essa data, o preço volta ao valor normal automaticamente.');
        $tWeight       = __('admin.products_new.label_weight', 'Peso (kg)');
        $tStock        = __('admin.products_new.label_stock', 'Estoque');
        $tMinStock     = __('admin.products_new.label_min_stock', 'Estoque Mínimo');
        $tStatus       = __('admin.products_new.label_status', 'Status');
        $tStatusDraft  = __('admin.products_new.status_draft', 'Rascunho');
        $tStatusPublished = __('admin.products_new.status_published', 'Publicado');
        $tStatusArchived = __('admin.products_new.status_archived', 'Arquivado');
        $tActive       = __('admin.products_new.label_active', 'Ativo');
        $tActiveOn     = __('admin.products_new.active_yes', 'Ativo');
        $tActiveOff    = __('admin.products_new.active_no', 'Inativo');
        $tFeatured     = __('admin.products_new.label_featured', 'Destaque');
        $tClubActive   = __('admin.products_new.label_club_active', 'Clube Ativo');
        $tEligibleFree = __('admin.products_new.label_eligible_free', 'Elegível para Oferta Gratuita');
        $tEligibleFreeHelp = __('admin.products_new.eligible_free_help', 'Se ativo, este produto poderá ser oferecido gratuitamente no carrinho');
        $tHideSite     = __('admin.products_new.label_hide_site', 'Ocultar em todo o site');
        $tHideSiteHelp = __('admin.products_new.hide_site_help_full', 'Se ativo, o produto não aparece para clientes em nenhum lugar do site. Só fica visível para admin/vendedor no pedido manual.');
        $tOutlet       = __('admin.products_new.label_outlet', 'Braziliana Outlet');
        $tOutletHelp   = __('admin.products_new.outlet_help', 'Se ativo, o produto aparece na página Braziliana Outlet.');
        $tLocalTax     = __('admin.products_new.label_local_tax', 'Imposto Local (%)');
        $tLocalTaxHelp = __('admin.products_new.local_tax_help', 'Percentual de imposto local cobrado sobre este produto (ex: sales tax EUA). Funciona igual ao imposto local do grupo de compras.');
        $tYes          = __('admin.products_new.yes', 'Sim');
        $tNo           = __('admin.products_new.no', 'Não');
        $tSave         = __('common.save', 'Salvar');

        ob_start();

        echo <<<HTML
                <div class="pt-3">
                <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center mb-4 border-bottom" style="padding-bottom: 12px;">
                    <h1 class="page-title">{$tNewProduct}</h1>
                    <a href="/admin/produtos" class="btn btn-secondary"><i class="fas fa-arrow-left"></i> {$tBack}</a>
                </div>

                <div class="alert alert-info">
                    {$tVariationsHint}
                </div>
                
                <form method="POST" action="/admin/produtos/salvar" enctype="multipart/form-data">
                    <div class="row">
                        <div class="col-md-8">
                            <div class="card mb-4">
                                <div class="card-body">
                                    <div class="mb-3">
                                        <label class="form-label">{$tName} *</label>
                                        <input type="text" class="form-control" name="name" required>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">{$tSku}</label>
                                        <input type="text" class="form-control" name="sku">
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">{$tStore} *</label>
                                        <input type="text" class="form-control mb-2" id="lojaSearch" placeholder="{$tSearchStore}">
                                        <select class="form-select" name="loja" id="lojaSelect" required>
                                            <option value="">{$tSelect}</option>
HTML;

        if (!empty($lojas)) {
            foreach ($lojas as $l) {
                echo '<option value="' . htmlspecialchars($l['id']) . '">' . htmlspecialchars($l['nome']) . '</option>';
            }
        } else {
            echo '<option value="sams">Sams</option>';
            echo '<option value="costco">Costco</option>';
            echo '<option value="outro">Outro</option>';
        }

        echo <<<HTML
                                        </select>
                                        <small class="text-muted">{$tStoreHelp}</small>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">{$tNcm}</label>
                                        <input type="text" class="form-control" id="ncmSearch" placeholder="{$tSearchNcm}">
                                        <select class="form-select mt-2" name="ncm" id="ncmSelect">
                                            <option value="">{$tSelect}</option>
HTML;

        foreach ($ncmOptions as $code => $label) {
            echo '<option value="' . htmlspecialchars($code) . '">' . htmlspecialchars($code . ' - ' . $label) . '</option>';
        }

        echo <<<HTML
                                        </select>
                                        <small class="text-muted">{$tOptional}</small>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">{$tShortDesc}</label>
                                        <textarea class="form-control" name="short_description" rows="3"></textarea>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">{$tFullDesc}</label>
                                        <textarea class="form-control" name="description" rows="5"></textarea>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">{$tCategory}</label>
                                        <select class="form-select" name="category_id">
                                            <option value="">{$tSelect}</option>
HTML;

        foreach ($categorias as $cat) {
            $catName = $cat['name'] ?? $cat['nome'] ?? '';
            echo '<option value="' . $cat['id'] . '">' . htmlspecialchars($catName) . '</option>';
        }

        echo <<<HTML
                                        </select>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">{$tCoverPhoto}</label>
                                        <input type="file" class="form-control" name="capa" accept="image/*" id="capaInput">
                                        <div id="capaPreview" class="row mt-3"></div>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">{$tGallery}</label>
                                        <input type="file" class="form-control" name="imagens[]" multiple accept="image/*" id="imagensInput">
                                        <div id="imagePreview" class="row mt-3"></div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="card mb-4">
                                <div class="card-body">
                                    <div class="mb-3">
                                        <label class="form-label">{$tPrice} *</label>
                                        <div class="input-group">
                                            <span class="input-group-text">$</span>
                                            <input type="text" class="form-control" name="price" required>
                                        </div>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">{$tCostPrice}</label>
                                        <div class="input-group">
                                            <span class="input-group-text">$</span>
                                            <input type="text" class="form-control" name="cost_price">
                                        </div>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">{$tSalePrice}</label>
                                        <div class="input-group">
                                            <span class="input-group-text">$</span>
                                            <input type="text" class="form-control" name="sale_price">
                                        </div>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">{$tPromoDeadline} <span class="text-muted small">{$tOptional}</span></label>
                                        <input type="datetime-local" class="form-control" name="sale_price_expires">
                                        <small class="text-muted">{$tPromoDeadlineHelp}</small>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">{$tWeight}</label>
                                        <input type="text" class="form-control" name="weight">
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">{$tStock}</label>
                                        <input type="number" class="form-control" name="stock">
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">{$tMinStock}</label>
                                        <input type="number" class="form-control" name="min_stock">
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">{$tStatus}</label>
                                        <select class="form-select" name="status">
                                            <option value="draft">{$tStatusDraft}</option>
                                            <option value="published" selected>{$tStatusPublished}</option>
                                            <option value="archived">{$tStatusArchived}</option>
                                        </select>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">{$tActive}</label>
                                        <select class="form-select" name="active">
                                            <option value="1" selected>{$tActiveOn}</option>
                                            <option value="0">{$tActiveOff}</option>
                                        </select>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">{$tFeatured}</label>
                                        <select class="form-select" name="featured">
                                            <option value="0" selected>{$tNo}</option>
                                            <option value="1">{$tYes}</option>
                                        </select>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">{$tClubActive}</label>
                                        <select class="form-select" name="clube_ativo">
                                            <option value="0" selected>{$tNo}</option>
                                            <option value="1">{$tYes}</option>
                                        </select>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">{$tEligibleFree}</label>
                                        <select class="form-select" name="elegivel_oferta_gratis">
                                            <option value="0" selected>{$tNo}</option>
                                            <option value="1">{$tYes}</option>
                                        </select>
                                        <small class="text-muted">{$tEligibleFreeHelp}</small>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">{$tHideSite}</label>
                                        <select class="form-select" name="oculto">
                                            <option value="0" selected>{$tNo}</option>
                                            <option value="1">{$tYes}</option>
                                        </select>
                                        <small class="text-muted">{$tHideSiteHelp}</small>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">{$tOutlet}</label>
                                        <select class="form-select" name="outlet">
                                            <option value="0" selected>{$tNo}</option>
                                            <option value="1">{$tYes}</option>
                                        </select>
                                        <small class="text-muted">{$tOutletHelp}</small>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">{$tLocalTax}</label>
                                        <div class="input-group">
                                            <input type="text" class="form-control" name="imposto_local_percent" value="0" placeholder="Ex: 8">
                                            <span class="input-group-text">%</span>
                                        </div>
                                        <small class="text-muted">{$tLocalTaxHelp}</small>
                                    </div>

                                    <button type="submit" class="btn btn-primary w-100"><i class="fas fa-save"></i> {$tSave}</button>
                                </div>
                            </div>
                        </div>
                    </div>
                </form>
    <script>
        // Preview de capa ao selecionar
        var capaInput = document.getElementById('capaInput');
        if (capaInput) {
            capaInput.addEventListener('change', function(e) {
                const preview = document.getElementById('capaPreview');
                if (!preview) return;
                preview.innerHTML = '';

                const file = (e.target.files || [])[0];
                if (file && file.type.startsWith('image/')) {
                    const reader = new FileReader();
                    reader.onload = function(ev) {
                        const div = document.createElement('div');
                        div.className = 'col-md-4 mb-2';
                        div.innerHTML = '<img src="' + ev.target.result + '" class="img-thumbnail" style="width: 100%; height: 200px; object-fit: cover;">';
                        preview.appendChild(div);
                    };
                    reader.readAsDataURL(file);
                }
            });
        }

        // Preview de imagens ao selecionar
        var imagensInput = document.getElementById('imagensInput');
        if (imagensInput) {
            imagensInput.addEventListener('change', function(e) {
                const preview = document.getElementById('imagePreview');
                if (!preview) return;
                preview.innerHTML = '';

                Array.from(e.target.files || []).forEach((file) => {
                    if (!file.type || !file.type.startsWith('image/')) return;
                    const reader = new FileReader();
                    reader.onload = function(ev) {
                        const div = document.createElement('div');
                        div.className = 'col-md-3 mb-2';
                        div.innerHTML = '<img src="' + ev.target.result + '" class="img-thumbnail" style="width: 100%; height: 150px; object-fit: cover;">';
                        preview.appendChild(div);
                    };
                    reader.readAsDataURL(file);
                });
            });
        }

        // Busca no select de NCM
        (function() {
            const input = document.getElementById('ncmSearch');
            const select = document.getElementById('ncmSelect');
            if (!input || !select) return;

            input.addEventListener('input', function() {
                const q = (input.value || '').toLowerCase().trim();
                let firstVisible = null;
                Array.from(select.options).forEach((opt) => {
                    if (opt.value === '') { opt.hidden = q !== ''; return; }
                    const text = (opt.text || '').toLowerCase();
                    const visible = q === '' || text.includes(q);
                    opt.hidden = !visible;
                    if (visible && !firstVisible) firstVisible = opt;
                });
                if (q !== '' && firstVisible) {
                    select.value = firstVisible.value;
                } else if (q === '') {
                    select.value = '';
                }
            });
        })();

        // Busca no select de Loja
        (function() {
            const input = document.getElementById('lojaSearch');
            const select = document.getElementById('lojaSelect');
            if (!input || !select) return;

            input.addEventListener('input', function() {
                const q = (input.value || '').toLowerCase().trim();
                let firstVisible = null;
                Array.from(select.options).forEach((opt) => {
                    if (opt.value === '') { opt.hidden = q !== ''; return; }
                    const text = (opt.text || '').toLowerCase();
                    const visible = q === '' || text.includes(q);
                    opt.hidden = !visible;
                    if (visible && !firstVisible) firstVisible = opt;
                });
                if (q !== '' && firstVisible) {
                    select.value = firstVisible.value;
                } else if (q === '') {
                    select.value = '';
                }
            });
        })();
    </script>
HTML;

        echo '</div>';

        $content = ob_get_clean();
        $title = __('admin.products_new.page_title', 'Novo Produto - Braziliana Admin');
        include __DIR__ . '/../Views/layouts/admin.php';
        exit;
    }
    
    /**
     * Cadastro de produto ENXUTO e à prova de travamento.
     *
     * Criado para destravar o cadastro de produto do admin, que estava dando
     * ERR_HTTP2_PING_FAILED (worker preso). Este método é deliberadamente mínimo:
     *  - fecha o lock de sessão cedo;
     *  - NÃO faz introspecção de schema pesada nem transação longa;
     *  - faz UM INSERT com as colunas essenciais;
     *  - processa UMA imagem (capa) e a galeria APÓS gravar o produto;
     *  - sempre consome/deixa o corpo do upload ser lido antes de redirecionar.
     */
    public function salvar(Request $request) {
        // Marca de versão: se esta linha aparecer no error_log, o código NOVO está ativo.
        // Se aparecer "Nenhuma imagem enviada" (texto antigo), o servidor está com OPcache/deploy velho.
        error_log('[ADMIN-PRODUTO][salvar] v2-enxuto INICIO ' . date('H:i:s'));

        $auth = new AuthService();
        $auth->requerPerfis(['admin', 'vendedor', 'suporte', 'representante']);

        // Perfil lido antes de liberar a sessão.
        $perfil = $this->getSessionPerfil();
        $repId = $this->getSessionUserId();
        $repEmail = $this->getSessionUserEmail();

        // Libera o lock de sessão imediatamente (a partir daqui é só banco/arquivo).
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        try {
            error_log('[ADMIN-PRODUTO][salvar] getConnection');
            $pdo = \Config\Database::getConnection();
            // Se herdou transação órfã de outro fluxo no mesmo worker, encerra.
            if ($pdo->inTransaction()) {
                try { $pdo->rollBack(); } catch (\Throwable $e) {}
            }

            // Timeout curto de espera por lock: se a tabela produtos estiver presa
            // por uma transação órfã (ex.: sequela da invasão), falhamos rápido com
            // erro claro em vez de o worker travar até o cliente cair (ERR_HTTP2_PING_FAILED).
            try { $pdo->exec('SET SESSION innodb_lock_wait_timeout = 5'); } catch (\Throwable $e) {}
            try { $pdo->exec('SET SESSION lock_wait_timeout = 5'); } catch (\Throwable $e) {}

            error_log('[ADMIN-PRODUTO][salvar] antes SHOW COLUMNS');
            // Detecta colunas UMA vez (fora de qualquer transação).
            $cols = $this->getTableColumns($pdo, 'produtos');
            error_log('[ADMIN-PRODUTO][salvar] depois SHOW COLUMNS: ' . count($cols) . ' cols');
            $has = function (string $c) use ($cols): bool { return in_array($c, $cols, true); };

            $nome = trim((string) $request->getParam('name'));
            if ($nome === '') {
                throw new \Exception('Informe o nome do produto.');
            }

            $price = $this->parseMoneyToDb($request->getParam('price'));
            $costPrice = $this->parseMoneyToDb($request->getParam('cost_price'));
            $salePrice = $this->parseMoneyToDb($request->getParam('sale_price'));
            $weight = $this->parseMoneyToDb($request->getParam('weight'));

            if ($perfil === 'representante' && trim((string) $costPrice) === '') {
                throw new \Exception('Preço de custo (USD) é obrigatório para representante.');
            }

            // Loja: resolve slug antes (sem transação).
            $lojaParam = $request->getParam('loja');
            $lojaId = is_numeric($lojaParam) ? (int) $lojaParam : 0;
            $lojaSlug = null;
            if ($lojaId > 0 && $has('loja')) {
                try {
                    $stmtL = $pdo->prepare('SELECT slug FROM lojas WHERE id = ? LIMIT 1');
                    $stmtL->execute([$lojaId]);
                    $lojaSlug = $stmtL->fetchColumn();
                } catch (\Throwable $e) {}
            }

            // Categoria (opcional): valida sem transação.
            $categoryId = null;
            $categoryParam = $request->getParam('category_id');
            if (!empty($categoryParam) && is_numeric($categoryParam)) {
                try {
                    $stmtCat = $pdo->prepare('SELECT id FROM categorias WHERE id = ? LIMIT 1');
                    $stmtCat->execute([(int) $categoryParam]);
                    if ($stmtCat->fetch()) {
                        $categoryId = (int) $categoryParam;
                    }
                } catch (\Throwable $e) {}
            }

            // Monta os dados só com colunas existentes.
            $data = [];
            if ($has('name')) $data['name'] = $nome; elseif ($has('nome')) $data['nome'] = $nome;
            if ($has('sku')) { $sku = trim((string) $request->getParam('sku')); $data['sku'] = $sku !== '' ? $sku : null; }
            if ($has('loja_id') && $lojaId > 0) $data['loja_id'] = $lojaId;
            if ($has('loja')) $data['loja'] = ($lojaSlug !== null && $lojaSlug !== false && (string) $lojaSlug !== '') ? (string) $lojaSlug : $lojaParam;
            if ($has('ncm')) $data['ncm'] = $request->getParam('ncm');
            if ($has('short_description')) $data['short_description'] = $request->getParam('short_description');
            if ($has('description')) $data['description'] = $request->getParam('description');
            if ($has('category_id')) $data['category_id'] = $categoryId; elseif ($has('categoria_id')) $data['categoria_id'] = $categoryId;
            if ($has('price')) $data['price'] = $price;
            if ($has('cost_price') && $costPrice !== '') $data['cost_price'] = $costPrice;
            if ($has('sale_price') && $salePrice !== '') $data['sale_price'] = $salePrice;
            if ($has('weight')) $data['weight'] = $weight;
            if ($has('stock')) $data['stock'] = (int) ($request->getParam('stock') ?: 0);
            if ($has('min_stock')) $data['min_stock'] = (int) ($request->getParam('min_stock') ?: 0);
            if ($has('status')) $data['status'] = $request->getParam('status') ?: 'published';
            if ($has('active')) $data['active'] = (int) ($request->getParam('active') ?: 1);
            if ($has('status') && $has('active') && strtolower(trim((string) ($data['status'] ?? ''))) === 'archived') {
                $data['active'] = 0;
            }
            if ($has('featured')) $data['featured'] = (int) ($request->getParam('featured') ?: 0);
            if ($has('oculto')) $data['oculto'] = (int) ($request->getParam('oculto') ?: 0);
            if ($has('outlet')) $data['outlet'] = (int) ($request->getParam('outlet') ?: 0);
            if ($has('venda_sob_demanda')) $data['venda_sob_demanda'] = (int) ($request->getParam('venda_sob_demanda') ?: 0);
            if ($has('imposto_local_percent')) {
                $il = (float) str_replace(',', '.', (string) ($request->getParam('imposto_local_percent') ?: '0'));
                $data['imposto_local_percent'] = max(0, min(99, $il));
            }
            if ($perfil === 'representante') {
                if ($has('moeda')) $data['moeda'] = 'USD';
                if ($has('currency')) $data['currency'] = 'USD';
                if ($has('representante_id')) $data['representante_id'] = $repId > 0 ? $repId : null;
                if ($has('representante_email')) $data['representante_email'] = $repEmail !== '' ? $repEmail : null;
            }
            if ($has('created_at')) $data['created_at'] = date('Y-m-d H:i:s');
            if ($has('updated_at')) $data['updated_at'] = date('Y-m-d H:i:s');

            // INSERT único (sem transação — é uma escrita atômica só).
            $columnsSql = implode(', ', array_keys($data));
            $placeholders = ':' . implode(', :', array_keys($data));
            $stmt = $pdo->prepare("INSERT INTO produtos ({$columnsSql}) VALUES ({$placeholders})");
            foreach ($data as $k => $v) {
                $stmt->bindValue(':' . $k, $v);
            }
            error_log('[ADMIN-PRODUTO][salvar] antes INSERT');
            $stmt->execute();
            $produto_id = (int) $pdo->lastInsertId();
            error_log('[ADMIN-PRODUTO][salvar] depois INSERT id=' . $produto_id);

            // Fotos DEPOIS de gravar o produto (consome o corpo do upload antes de sair).
            $this->processarUploadsProduto($pdo, $produto_id, $cols);

            // Redirect de sucesso. Limpa qualquer buffer pendente para não deixar
            // a resposta "presa" (que pode causar reset/ERR_HTTP2_PING_FAILED em POST).
            while (ob_get_level() > 0) { @ob_end_clean(); }
            $destino = ($perfil === 'representante')
                ? '/admin/representante/produtos?success=1'
                : '/admin/produtos?success=1';
            header('Location: ' . $destino, true, 303);
            header('Content-Length: 0');
            if (function_exists('fastcgi_finish_request')) {
                fastcgi_finish_request();
            }
            exit;
        } catch (\Throwable $e) {
            error_log('[ADMIN-PRODUTO][salvar] ' . $e->getMessage());
            echo '<div class="alert alert-danger">' . __('admin.products.error_label', 'Erro:') . ' ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . '</div>';
            exit;
        }
    }

    /** Processa capa + galeria de um produto. Isolado e tolerante a falhas. */
    private function processarUploadsProduto(\PDO $pdo, int $produtoId, array $cols): void {
        if ($produtoId <= 0) return;

        // Capa
        if (isset($_FILES['capa']) && !empty($_FILES['capa']['name']) && (($_FILES['capa']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK)) {
            try {
                $uploadDir = $this->getProdutoUploadsDir();
                $this->ensureDir($uploadDir);
                $name = (string) $_FILES['capa']['name'];
                $fileName = time() . '_' . preg_replace('/[^A-Za-z0-9\-_\.]/', '', $name);
                if (move_uploaded_file($_FILES['capa']['tmp_name'], $uploadDir . $fileName)) {
                    if (in_array('foto_principal', $cols, true)) {
                        $pdo->prepare('UPDATE produtos SET foto_principal = ? WHERE id = ?')
                            ->execute(['/uploads/produtos/' . $fileName, $produtoId]);
                    }
                }
            } catch (\Throwable $e) {
                error_log('[ADMIN-PRODUTO][capa] ' . $e->getMessage());
            }
        }

        // Galeria
        if (isset($_FILES['imagens']) && !empty($_FILES['imagens']['name'][0])) {
            try {
                $uploadDir = $this->getProdutoUploadsDir();
                $this->ensureDir($uploadDir);
                $stmt = $pdo->prepare("INSERT INTO produto_fotos (produto_id, nome_arquivo, arquivo_original, principal, ordem, created_at, updated_at) VALUES (?, ?, ?, 0, ?, NOW(), NOW())");
                foreach ($_FILES['imagens']['name'] as $key => $name) {
                    if (($_FILES['imagens']['error'][$key] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) continue;
                    $fileName = time() . '_' . $key . '_' . preg_replace('/[^A-Za-z0-9\-_\.]/', '', (string) $name);
                    if (move_uploaded_file($_FILES['imagens']['tmp_name'][$key], $uploadDir . $fileName)) {
                        $stmt->execute([$produtoId, '/uploads/produtos/' . $fileName, (string) $name, (int) $key]);
                    }
                }
            } catch (\Throwable $e) {
                error_log('[ADMIN-PRODUTO][galeria] ' . $e->getMessage());
            }
        }
    }

    public function salvarLegado(Request $request) {
        $auth = new AuthService();
        $auth->requerPerfis(['admin', 'vendedor', 'suporte', 'representante']);

        // Ler os dados de sessão ANTES de fechar o lock.
        $perfil = $this->getSessionPerfil();
        $repId = $this->getSessionUserId();
        $repEmail = $this->getSessionUserEmail();

        // Liberar o lock da sessão: a partir daqui só há trabalho de banco/upload,
        // que pode demorar. Manter o lock preso trava qualquer outra aba do mesmo
        // usuário (mesmo cookie) em session_start, deixando o painel "lento".
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        try {
            // Reusar a conexão singleton em vez de abrir uma nova conexão MySQL
            // a cada request (o que esgota max_connections sob carga).
            $pdo = \Config\Database::getConnection();

            // IMPORTANTE: toda introspecção de schema (SHOW TABLES/DESCRIBE) e as
            // leituras de apoio são feitas ANTES de abrir a transação. Comandos DDL
            // como SHOW/DESCRIBE não podem rodar no meio de uma transação de negócio
            // porque causam COMMIT IMPLÍCITO no MySQL — o que quebrava o pareamento
            // begin/commit e deixava o INSERT preso em lock (travava o cadastro).
            $cols = $this->getTableColumns($pdo, 'produtos');

            $price = $this->parseMoneyToDb($request->getParam('price'));
            $costPrice = $this->parseMoneyToDb($request->getParam('cost_price'));
            $salePrice = $this->parseMoneyToDb($request->getParam('sale_price'));

            if ($perfil === 'representante' && trim((string) $costPrice) === '') {
                throw new \Exception('Preço de custo (USD) é obrigatório para representante.');
            }

            // Validar categoria se fornecida (antes da transação)
            $categoryParam = $request->getParam('category_id');
            $categoryId = null;
            if (!empty($categoryParam)) {
                $stmtCat = $pdo->prepare("SELECT id FROM categorias WHERE id = ?");
                $stmtCat->execute([$categoryParam]);
                if (!$stmtCat->fetch()) {
                    throw new \Exception("Categoria selecionada não existe");
                }
                $categoryId = $categoryParam;
            }

            // Resolver slug da loja (SHOW TABLES/SELECT) antes da transação
            $lojaParam = $request->getParam('loja');
            $lojaId = is_numeric($lojaParam) ? (int) $lojaParam : 0;
            $lojaSlugResolved = null;
            if ($lojaId > 0 && in_array('loja', $cols, true)) {
                try {
                    $stmtT = $pdo->query("SHOW TABLES LIKE 'lojas'");
                    if ($stmtT && $stmtT->fetchColumn()) {
                        $stmtL = $pdo->prepare('SELECT slug FROM lojas WHERE id = :id LIMIT 1');
                        $stmtL->execute([':id' => $lojaId]);
                        $lojaSlugResolved = $stmtL->fetchColumn();
                    }
                } catch (\Exception $e) {
                }
            }

            // A partir daqui, apenas montagem de dados em memória + INSERT.
            $data = [];
            if (in_array('name', $cols, true)) {
                $data['name'] = $request->getParam('name');
            } elseif (in_array('nome', $cols, true)) {
                $data['nome'] = $request->getParam('name');
            }

            if (in_array('sku', $cols, true)) {
                $skuVal = trim((string) $request->getParam('sku'));
                $data['sku'] = ($skuVal !== '') ? $skuVal : null;
            }
            if (in_array('loja_id', $cols, true) && $lojaId > 0) {
                $data['loja_id'] = $lojaId;
            }
            if (in_array('loja', $cols, true)) {
                if ($lojaSlugResolved !== null && $lojaSlugResolved !== false && (string) $lojaSlugResolved !== '') {
                    $data['loja'] = (string) $lojaSlugResolved;
                } else {
                    $data['loja'] = $lojaParam;
                }
            }
            if (in_array('ncm', $cols, true)) $data['ncm'] = $request->getParam('ncm');
            if (in_array('short_description', $cols, true)) $data['short_description'] = $request->getParam('short_description');
            if (in_array('description', $cols, true)) $data['description'] = $request->getParam('description');

            if (in_array('category_id', $cols, true)) {
                $data['category_id'] = $categoryId;
            } elseif (in_array('categoria_id', $cols, true)) {
                $data['categoria_id'] = $categoryId;
            }

            if (in_array('price', $cols, true)) $data['price'] = $price;
            if (in_array('cost_price', $cols, true) && $costPrice !== '') $data['cost_price'] = $costPrice;
            if (in_array('sale_price', $cols, true) && $salePrice !== '') $data['sale_price'] = $salePrice;

            if ($perfil === 'representante') {
                if (in_array('moeda', $cols, true)) $data['moeda'] = 'USD';
                if (in_array('currency', $cols, true)) $data['currency'] = 'USD';
                if (in_array('representante_id', $cols, true)) $data['representante_id'] = ($repId > 0 ? $repId : null);
                if (in_array('representante_email', $cols, true)) $data['representante_email'] = ($repEmail !== '' ? $repEmail : null);
            }

            if (in_array('weight', $cols, true)) $data['weight'] = $this->parseMoneyToDb($request->getParam('weight'));
            if (in_array('stock', $cols, true)) $data['stock'] = $request->getParam('stock') ?: 0;
            if (in_array('min_stock', $cols, true)) $data['min_stock'] = $request->getParam('min_stock') ?: 0;

            if (in_array('status', $cols, true)) $data['status'] = $request->getParam('status') ?: 'published';
            if (in_array('active', $cols, true)) $data['active'] = $request->getParam('active') ?: 1;
            if (in_array('status', $cols, true) && in_array('active', $cols, true)) {
                if (strtolower(trim((string) ($data['status'] ?? ''))) === 'archived') {
                    $data['active'] = 0;
                }
            }
            if (in_array('featured', $cols, true)) $data['featured'] = $request->getParam('featured') ?: 0;
            if (in_array('clube_ativo', $cols, true)) $data['clube_ativo'] = $request->getParam('clube_ativo') ?: 0;
            if (in_array('elegivel_oferta_gratis', $cols, true)) $data['elegivel_oferta_gratis'] = $request->getParam('elegivel_oferta_gratis') ?: 0;
            if (in_array('oculto', $cols, true)) $data['oculto'] = (int) ($request->getParam('oculto') ?: 0);
            if (in_array('outlet', $cols, true)) $data['outlet'] = (int) ($request->getParam('outlet') ?: 0);
            if (in_array('venda_sob_demanda', $cols, true)) $data['venda_sob_demanda'] = (int) ($request->getParam('venda_sob_demanda') ?: 0);
            if (in_array('imposto_local_percent', $cols, true)) {
                $impostoLocalVal = (float) str_replace(',', '.', (string) ($request->getParam('imposto_local_percent') ?: '0'));
                if ($impostoLocalVal < 0) $impostoLocalVal = 0;
                if ($impostoLocalVal > 99) $impostoLocalVal = 99;
                $data['imposto_local_percent'] = $impostoLocalVal;
            }

            if (in_array('created_at', $cols, true) && empty($data['created_at'])) {
                $data['created_at'] = date('Y-m-d H:i:s');
            }
            if (in_array('updated_at', $cols, true) && empty($data['updated_at'])) {
                $data['updated_at'] = date('Y-m-d H:i:s');
            }

            $columnsSql = implode(', ', array_keys($data));
            $placeholders = ':' . implode(', :', array_keys($data));

            // Blindagem: se a conexão singleton chegou aqui com uma transação órfã
            // (aberta e não finalizada por outro fluxo no mesmo worker), encerra antes
            // de iniciar a nossa — senão beginTransaction() falharia ou herdaríamos locks.
            if ($pdo->inTransaction()) {
                try { $pdo->rollBack(); } catch (\Throwable $e) {}
            }

            // Transação curta: abre imediatamente antes do INSERT e fecha logo depois.
            // Nenhum SHOW/DESCRIBE/DDL entre begin e commit (evita commit implícito e lock preso).
            $pdo->beginTransaction();

            $stmt = $pdo->prepare("INSERT INTO produtos ({$columnsSql}) VALUES ({$placeholders})");
            foreach ($data as $k => $v) {
                $stmt->bindValue(':' . $k, $v);
            }
            $stmt->execute();
            
            $produto_id = $pdo->lastInsertId();

            // Commit ANTES dos uploads: o INSERT do produto é rápido; os uploads de
            // imagem (move_uploaded_file) podem demorar e não devem manter a transação
            // aberta segurando locks no MySQL — sob servidor carregado isso "trava" o
            // cadastro. Persistimos o produto já e tratamos as fotos fora da transação.
            $pdo->commit();

            // Processar foto de capa (fora da transação)
            if (isset($_FILES['capa']) && !empty($_FILES['capa']['name']) && ($_FILES['capa']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
                try {
                    $uploadDir = $this->getProdutoUploadsDir();
                    $webDir = '/uploads/produtos/';
                    $this->ensureDir($uploadDir);

                    $name = $_FILES['capa']['name'];
                    $fileName = preg_replace('/[^A-Za-z0-9\-_\.]/', '', $name);
                    $fileName = time() . '_' . $fileName;
                    $filePath = $uploadDir . $fileName;
                    $webPath = $webDir . $fileName;

                    if (move_uploaded_file($_FILES['capa']['tmp_name'], $filePath)) {
                        if (in_array('foto_principal', $cols, true)) {
                            $stmtCover = $pdo->prepare('UPDATE produtos SET foto_principal = ? WHERE id = ?');
                            $stmtCover->execute([$webPath, $produto_id]);
                        }
                    }
                } catch (\Throwable $e) {
                    error_log('[ADMIN-PRODUTO] Erro ao processar capa: ' . $e->getMessage());
                }
            }
            
            // Processar galeria de imagens (fora da transação)
            if (isset($_FILES['imagens']) && !empty($_FILES['imagens']['name'][0])) {
                try {
                    $uploadDir = $this->getProdutoUploadsDir();
                    $webDir = '/uploads/produtos/';
                    $this->ensureDir($uploadDir);

                    foreach ($_FILES['imagens']['name'] as $key => $name) {
                        if ($_FILES['imagens']['error'][$key] === UPLOAD_ERR_OK) {
                            // Limpar nome do arquivo
                            $fileName = preg_replace('/[^A-Za-z0-9\-_\.]/', '', $name);
                            $fileName = time() . '_' . $fileName;

                            $filePath = $uploadDir . $fileName;
                            $webPath = $webDir . $fileName;

                            if (move_uploaded_file($_FILES['imagens']['tmp_name'][$key], $filePath)) {
                                $stmt = $pdo->prepare("
                                    INSERT INTO produto_fotos (produto_id, nome_arquivo, arquivo_original, principal, ordem, created_at, updated_at)
                                    VALUES (?, ?, ?, ?, ?, NOW(), NOW())
                                ");
                                $stmt->execute([
                                    $produto_id,
                                    $webPath,
                                    $name,
                                    0,
                                    $key
                                ]);
                            } else {
                                error_log('[ADMIN-PRODUTO] Erro ao mover foto: ' . $name);
                            }
                        }
                    }
                } catch (\Throwable $e) {
                    error_log('[ADMIN-PRODUTO] Erro ao processar galeria: ' . $e->getMessage());
                }
            }

            if ($perfil === 'representante') {
                header('Location: /admin/representante/produtos?success=1');
            } else {
                header('Location: /admin/produtos?success=1');
            }
            exit;
            
        } catch (\Exception $e) {
            if (isset($pdo) && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            echo '<div class="alert alert-danger">' . __('admin.products.error_label', 'Erro:') . ' ' . $e->getMessage() . '</div>';
            exit;
        }
    }
    
    public function editar(Request $request) {
        $auth = new AuthService();
        $auth->requerPerfis(['admin', 'vendedor', 'suporte', 'representante']);
        $id = (int) $request->getParam('id');

        try {
            $pdo = \Config\Database::getConnection();

            $this->requireProdutoOwnerIfRepresentante($pdo, (int) $id);

            $stmtProduto = $pdo->prepare('SELECT * FROM produtos WHERE id = ?');
            $stmtProduto->execute([$id]);
            $produto = $stmtProduto->fetch(\PDO::FETCH_ASSOC);
            if (!$produto) {
                throw new \Exception('Produto não encontrado');
            }

            $stmtCat = $pdo->query('SELECT * FROM categorias ORDER BY name ASC');
            $categorias = $stmtCat->fetchAll(\PDO::FETCH_ASSOC);

            $stmtFotos = $pdo->prepare('SELECT * FROM produto_fotos WHERE produto_id = ? ORDER BY principal DESC, id ASC');
            $stmtFotos->execute([$id]);
            $fotos = $stmtFotos->fetchAll(\PDO::FETCH_ASSOC);

            $lojas = $this->fetchLojasSafe();
            $ncmOptions = $this->getNcmOptions();

            $variacoesSchemaOk = $this->tableExists($pdo, 'variacao_tipos')
                && $this->tableExists($pdo, 'variacao_opcoes')
                && $this->tableExists($pdo, 'produto_atributos')
                && $this->tableExists($pdo, 'produto_variacoes')
                && $this->tableExists($pdo, 'produto_variacao_itens');

            $variacaoTipos = $variacoesSchemaOk ? $this->getVariacaoTipos($pdo) : [];
            $variacaoOpcoesPorTipo = $variacoesSchemaOk ? $this->getVariacaoOpcoesPorTipo($pdo) : [];
            $produtoTipoIds = $variacoesSchemaOk ? $this->getProdutoAtributos($pdo, (int) $id) : [];
            $produtoOpcoesPorTipo = $variacoesSchemaOk ? $this->getProdutoOpcoesUsadasPorTipo($pdo, (int) $id) : [];
            $produtoVariacoes = $variacoesSchemaOk ? $this->getProdutoVariacoesComDescricao($pdo, (int) $id) : [];

            $fotosPorVariacao = [];
            if ($variacoesSchemaOk && $this->tableExists($pdo, 'produto_variacao_fotos') && !empty($produtoVariacoes)) {
                $varIds = [];
                foreach ($produtoVariacoes as $vv) {
                    $vId = (int) ($vv['id'] ?? 0);
                    if ($vId > 0) $varIds[] = $vId;
                }
                $varIds = array_values(array_unique($varIds));
                if (!empty($varIds)) {
                    $in = implode(',', array_fill(0, count($varIds), '?'));
                    $sql = 'SELECT * FROM produto_variacao_fotos WHERE produto_variacao_id IN (' . $in . ') ORDER BY produto_variacao_id ASC, ordem ASC, id ASC';
                    $st = $pdo->prepare($sql);
                    $st->execute($varIds);
                    $rows = $st->fetchAll(\PDO::FETCH_ASSOC) ?: [];
                    foreach ($rows as $r) {
                        $pvId = (int) ($r['produto_variacao_id'] ?? 0);
                        if ($pvId <= 0) continue;
                        if (!isset($fotosPorVariacao[$pvId])) $fotosPorVariacao[$pvId] = [];
                        $webPath = $this->normalizeUploadsWebPath((string) ($r['nome_arquivo'] ?? ''));
                        $filePath = !empty($webPath) ? $this->resolveUploadsPublicPath($webPath) : null;
                        $url = (!empty($webPath) && !empty($filePath)) ? Url::absolute($webPath) : Url::absolute('/uploads/produtos/placeholder.jpg');
                        $fotosPorVariacao[$pvId][] = [
                            'id' => (int) ($r['id'] ?? 0),
                            'nome_arquivo' => $webPath,
                            'url' => $url,
                            'ordem' => (int) ($r['ordem'] ?? 0),
                        ];
                    }
                }
            }
        } catch (\Exception $e) {
            echo '<div class="alert alert-danger">' . __('admin.products.error_label', 'Erro:') . ' ' . $e->getMessage() . '</div>';
            exit;
        }

        include_once __DIR__ . '/../Views/partials/admin_sidebar.php';

        // O editor legado é montado inline neste controller. Este catálogo atende tanto
        // os textos estáticos quanto os elementos criados pelos scripts de imagens/brindes.
        $editorTranslations = [
            'Editar Produto' => __('admin.product_editor.title', 'Editar Produto'),
            'Voltar' => __('admin.product_editor.back', 'Voltar'),
            'Nome *' => __('admin.product_editor.name_required', 'Nome *'),
            'Loja *' => __('admin.product_editor.store_required', 'Loja *'),
            'Pesquisar loja...' => __('admin.product_editor.search_store', 'Pesquisar loja...'),
            'Selecione...' => __('admin.product_editor.select', 'Selecione...'),
            'Selecione a loja onde este produto está disponível' => __('admin.product_editor.store_help', 'Selecione a loja onde este produto está disponível'),
            'NCM' => __('admin.product_editor.ncm', 'NCM'),
            'Pesquisar NCM...' => __('admin.product_editor.search_ncm', 'Pesquisar NCM...'),
            'Opcional' => __('admin.product_editor.optional', 'Opcional'),
            'Descrição Curta' => __('admin.product_editor.short_description', 'Descrição Curta'),
            'Descrição Completa' => __('admin.product_editor.full_description', 'Descrição Completa'),
            'Categoria' => __('admin.product_editor.category', 'Categoria'),
            'Foto de Capa' => __('admin.product_editor.cover_photo', 'Foto de Capa'),
            'Capa' => __('admin.product_editor.cover', 'Capa'),
            'Sem capa' => __('admin.product_editor.no_cover', 'Sem capa'),
            'Escolher arquivo' => __('admin.product_editor.file_choose', 'Escolher arquivo'),
            'Nenhum arquivo selecionado' => __('admin.product_editor.file_none_selected', 'Nenhum arquivo selecionado'),
            '{n} arquivos selecionados' => __('admin.product_editor.file_selected_count', '{n} arquivos selecionados'),
            'Enviar capa' => __('admin.product_editor.send_cover', 'Enviar capa'),
            'Remover capa' => __('admin.product_editor.remove_cover', 'Remover capa'),
            'A foto de capa é usada como imagem principal do produto' => __('admin.product_editor.cover_help', 'A foto de capa é usada como imagem principal do produto'),
            'Galeria de Fotos' => __('admin.product_editor.photo_gallery', 'Galeria de Fotos'),
            'Foto' => __('admin.product_editor.photo', 'Foto'),
            'Remover' => __('admin.product_editor.remove', 'Remover'),
            'Enviar fotos' => __('admin.product_editor.send_photos', 'Enviar fotos'),
            'Salvar ordem' => __('admin.product_editor.save_order', 'Salvar ordem'),
            'Variações' => __('admin.product_editor.variations', 'Variações'),
            'Desmarcar todas as opções' => __('admin.product_editor.clear_options', 'Desmarcar todas as opções'),
            'Salvar atributos/opções' => __('admin.product_editor.save_attributes', 'Salvar atributos/opções'),
            'Gerar todas' => __('admin.product_editor.generate_all', 'Gerar todas'),
            'Apagar e gerar' => __('admin.product_editor.replace_and_generate', 'Apagar e gerar'),
            'Apagar todas' => __('admin.product_editor.delete_all', 'Apagar todas'),
            'Variações cadastradas' => __('admin.product_editor.registered_variations', 'Variações cadastradas'),
            'Estoque' => __('admin.product_editor.stock', 'Estoque'),
            'Preço variação' => __('admin.product_editor.variation_price', 'Preço variação'),
            'Criar individual' => __('admin.product_editor.create_individual', 'Criar individual'),
            'Nenhuma variação criada ainda.' => __('admin.product_editor.no_variations', 'Nenhuma variação criada ainda.'),
            'Variação' => __('admin.product_editor.variation', 'Variação'),
            'Preço (override)' => __('admin.product_editor.price_override', 'Preço (override)'),
            'Ativa' => __('admin.product_editor.active_female', 'Ativa'),
            'Salvar variações' => __('admin.product_editor.save_variations', 'Salvar variações'),
            'Galeria por variação (SKU)' => __('admin.product_editor.variation_gallery', 'Galeria por variação (SKU)'),
            'Para habilitar variações, rode a migration 061_create_produto_variacoes_schema.sql no banco.' => __('admin.product_editor.variations_migration', 'Para habilitar variações, rode a migration 061_create_produto_variacoes_schema.sql no banco.'),
            'Use atributos e opções para gerar variações simples ou compostas. Você pode gerar todas, apagar e também criar variações individuais.' => __('admin.product_editor.variations_help', 'Use atributos e opções para gerar variações simples ou compostas. Você pode gerar todas, apagar e também criar variações individuais.'),
            'Preço (USD) *' => __('admin.product_editor.price_usd_required', 'Preço (USD) *'),
            'Preço de Custo (USD)' => __('admin.product_editor.cost_price_usd', 'Preço de Custo (USD)'),
            'Preço Promocional (USD)' => __('admin.product_editor.sale_price_usd', 'Preço Promocional (USD)'),
            'Data Limite da Promoção' => __('admin.product_editor.sale_end_date', 'Data Limite da Promoção'),
            'Após essa data, o preço volta ao valor normal automaticamente.' => __('admin.product_editor.sale_end_help', 'Após essa data, o preço volta ao valor normal automaticamente.'),
            'Estoque Mínimo' => __('admin.product_editor.min_stock', 'Estoque Mínimo'),
            'Peso (kg)' => __('admin.product_editor.weight_kg', 'Peso (kg)'),
            'Status' => __('admin.product_editor.status', 'Status'),
            'Rascunho' => __('admin.product_editor.status_draft', 'Rascunho'),
            'Publicado' => __('admin.product_editor.status_published', 'Publicado'),
            'Arquivado' => __('admin.product_editor.status_archived', 'Arquivado'),
            'Ativo' => __('admin.product_editor.active', 'Ativo'),
            'Inativo' => __('admin.product_editor.inactive', 'Inativo'),
            'Destaque' => __('admin.product_editor.featured', 'Destaque'),
            'Sim' => __('admin.product_editor.yes', 'Sim'),
            'Não' => __('admin.product_editor.no', 'Não'),
            'Clube Ativo' => __('admin.product_editor.club_active', 'Clube Ativo'),
            'Elegível para Oferta Gratuita' => __('admin.product_editor.free_offer_eligible', 'Elegível para Oferta Gratuita'),
            'Se ativo, este produto poderá ser oferecido gratuitamente no carrinho' => __('admin.product_editor.free_offer_help', 'Se ativo, este produto poderá ser oferecido gratuitamente no carrinho'),
            'Ocultar em todo o site' => __('admin.product_editor.hide_from_site', 'Ocultar em todo o site'),
            'Se ativo, o produto não aparece para clientes em nenhum lugar do site. Só fica visível para admin/vendedor no pedido manual.' => __('admin.product_editor.hide_from_site_help', 'Se ativo, o produto não aparece para clientes em nenhum lugar do site. Só fica visível para admin/vendedor no pedido manual.'),
            'Braziliana Outlet' => __('admin.product_editor.outlet', 'Braziliana Outlet'),
            'Se ativo, o produto aparece na página Braziliana Outlet.' => __('admin.product_editor.outlet_help', 'Se ativo, o produto aparece na página Braziliana Outlet.'),
            'Imposto Local (%)' => __('admin.product_editor.local_tax', 'Imposto Local (%)'),
            'Percentual de imposto local cobrado sobre este produto (ex: sales tax EUA). Funciona igual ao imposto local do grupo de compras.' => __('admin.product_editor.local_tax_help', 'Percentual de imposto local cobrado sobre este produto (ex: sales tax EUA). Funciona igual ao imposto local do grupo de compras.'),
            'Brinde Vinculado' => __('admin.product_editor.linked_gift', 'Brinde Vinculado'),
            'Quando este produto for adicionado ao carrinho, o brinde será incluído automaticamente (preço $0, taxa e impostos normais — impostos BR devolvidos na carteira).' => __('admin.product_editor.linked_gift_help', 'Quando este produto for adicionado ao carrinho, o brinde será incluído automaticamente (preço $0, taxa e impostos normais — impostos BR devolvidos na carteira).'),
            'Buscar produto para brinde...' => __('admin.product_editor.search_gift', 'Buscar produto para brinde...'),
            'Início' => __('admin.product_editor.start_date', 'Início'),
            'Fim' => __('admin.product_editor.end_date', 'Fim'),
            'Salvar Brinde' => __('admin.product_editor.save_gift', 'Salvar Brinde'),
            'Salvar Alterações' => __('admin.product_editor.save_changes', 'Salvar Alterações'),
            'Nenhum brinde configurado.' => __('admin.product_editor.no_gift', 'Nenhum brinde configurado.'),
            'até' => __('admin.product_editor.until', 'até'),
            'Erro ao carregar brindes.' => __('admin.product_editor.error_load_gifts', 'Erro ao carregar brindes.'),
            'Nenhum produto encontrado.' => __('admin.product_editor.no_products_found', 'Nenhum produto encontrado.'),
            'Produto #' => __('admin.product_editor.product_number_prefix', 'Produto #'),
            'Promoção' => __('admin.product_editor.promotion', 'Promoção'),
            'Erro:' => __('admin.product_editor.error_prefix', 'Erro:'),
            'Ex: 19,90' => __('admin.product_editor.example_variation_price', 'Ex: 19,90'),
            'Ex: 8' => __('admin.product_editor.example_local_tax', 'Ex: 8'),
            'Falha no upload' => __('admin.product_editor.upload_failed', 'Falha no upload'),
            'Erro ao enviar capa' => __('admin.product_editor.error_send_cover', 'Erro ao enviar capa'),
            'Falha ao remover capa' => __('admin.product_editor.remove_cover_failed', 'Falha ao remover capa'),
            'Erro ao remover capa' => __('admin.product_editor.error_remove_cover', 'Erro ao remover capa'),
            'Erro ao enviar fotos' => __('admin.product_editor.error_send_photos', 'Erro ao enviar fotos'),
            'Erro ao enviar fotos da variação' => __('admin.product_editor.error_send_variation_photos', 'Erro ao enviar fotos da variação'),
            'Erro ao salvar' => __('admin.product_editor.error_saving', 'Erro ao salvar'),
            'Erro de conexão' => __('admin.product_editor.connection_error', 'Erro de conexão'),
            'Remover esta foto?' => __('admin.product_editor.confirm_remove_photo', 'Remover esta foto?'),
            'Remover esta foto da variação?' => __('admin.product_editor.confirm_remove_variation_photo', 'Remover esta foto da variação?'),
            'Remover a foto de capa deste produto?' => __('admin.product_editor.confirm_remove_cover', 'Remover a foto de capa deste produto?'),
            'Remover este brinde?' => __('admin.product_editor.confirm_remove_gift', 'Remover este brinde?'),
            'Selecione um produto brinde' => __('admin.product_editor.select_gift_product', 'Selecione um produto brinde'),
            'Informe data de início e fim' => __('admin.product_editor.enter_start_end_dates', 'Informe data de início e fim'),
            'Gerar variações com base nas opções selecionadas?' => __('admin.product_editor.confirm_generate_variations', 'Gerar variações com base nas opções selecionadas?'),
            'Isso vai apagar e recriar as variações. Continuar?' => __('admin.product_editor.confirm_replace_variations', 'Isso vai apagar e recriar as variações. Continuar?'),
            'Apagar todas as variações deste produto?' => __('admin.product_editor.confirm_delete_variations', 'Apagar todas as variações deste produto?'),
        ];

        if ($request->getParam('debug_loja')) {
            echo '<pre style="padding:12px;background:#fff;border:1px solid #ddd;max-width:100%;overflow:auto">';
            var_dump([
                'produto_id' => $id,
                'produto_loja' => $produto['loja'] ?? null,
                'lojas_0' => $lojas[0] ?? null,
            ]);
            echo '</pre>';
        }

        echo '<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Editar Produto - Braziliana Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
    #secao-variacoes,.variacoes-wrap{display:none!important;}
    .product-editor-file-input{position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap;border:0;}
    .product-editor-file-picker{display:flex;flex:1 1 260px;align-items:center;gap:.75rem;min-width:0;}
    .product-editor-file-picker__button{flex:0 0 auto;}
    .product-editor-file-picker__name{min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;}
    </style>
    <script>document.addEventListener("DOMContentLoaded",function(){
        // Esconder o div.mb-3 que contém label "Variações"
        document.querySelectorAll("label.form-label").forEach(function(el){
            if((el.textContent||"").trim()==="Variações"){
                var parent=el.closest(".mb-3");
                if(parent)parent.style.display="none";
            }
        });
        // Esconder card com tipo_ids[] (fallback)
        var ti=document.querySelector("input[name=\\"tipo_ids[]\\"]");
        if(ti){var c=ti.closest(".card")||ti.closest(".mb-3");if(c)c.style.display="none";}
        // Esconder botões de gerar/apagar variações
        document.querySelectorAll("button[formaction*=\\"variacoes\\"]").forEach(function(el){
            var p=el.closest(".d-flex")||el.closest(".mb-3");
            if(p)p.style.display="none";
        });
        // Esconder cards "Variações cadastradas" e "Galeria por variação"
        document.querySelectorAll(".card-header strong").forEach(function(el){
            var t=(el.textContent||"").trim();
            if(t.indexOf("Variações")>-1||t.indexOf("variação")>-1||t.indexOf("Galeria por variação")>-1){
                var card=el.closest(".card");
                if(card)card.style.display="none";
            }
        });
        // Esconder alert sobre variações
        document.querySelectorAll(".alert-info").forEach(function(el){
            if((el.textContent||"").indexOf("atributos e opções para gerar variações")>-1||(el.textContent||"").indexOf("cadastrar variações")>-1)el.style.display="none";
        });
    });</script>';

        renderAdminSidebarStyles();

        echo '</head>
<body>
    <div class="container-fluid">
        <div class="row">';

        renderAdminSidebar('produtos');

        $fotoCapa = $produto['foto_principal'] ?? null;
        $fotoCapaPath = null;
        $fotoCapaUrl = null;
        if (!empty($fotoCapa)) {
            $fotoCapaWeb = $this->normalizeUploadsWebPath((string) $fotoCapa);
            if (!empty($fotoCapaWeb)) {
                $fotoCapaPath = $this->resolveUploadsPublicPath((string) $fotoCapaWeb);
                if (!empty($fotoCapaPath)) {
                    $fotoCapaUrl = Url::absolute((string) $fotoCapaWeb);
                }
            }
        }

        $debugSuffix = $request->getParam('debug_loja') ? '?debug_loja=1' : '';

        // Duplicar (não disponível para representante) + aviso quando esta página é uma cópia recém-criada
        $podeDuplicar = ($this->getSessionPerfil() !== 'representante');
        $btnDuplicarHtml = '';
        if ($podeDuplicar) {
            $btnDuplicarHtml = '<form method="POST" action="/admin/produtos/duplicar/' . (int) $id . '" class="d-inline m-0" onsubmit="return confirm(' . htmlspecialchars(json_encode(__('admin.products.confirm_duplicate', 'Duplicar este produto? A cópia é criada como Rascunho/Inativo e abre para edição.')), ENT_QUOTES, 'UTF-8') . ')">'
                . '<input type="hidden" name="csrf_token" value="' . htmlspecialchars((string) $auth->getCSRFToken(), ENT_QUOTES, 'UTF-8') . '">'
                . '<button type="submit" class="btn btn-outline-primary"><i class="fas fa-copy"></i> ' . __('admin.products.duplicate', 'Duplicar') . '</button>'
                . '</form>';
        }
        $duplicadoDe = (int) $request->getParam('duplicado', 0);
        $avisoDuplicadoHtml = '';
        if ($duplicadoDe > 0) {
            $avisoDuplicadoHtml = '<div class="alert alert-info"><i class="fas fa-copy me-1"></i>'
                . htmlspecialchars(__('admin.products.duplicated_notice', 'Esta é uma cópia do produto #{id}, com fotos, variações e demais dados. Ela está como Rascunho e Inativa, então não aparece no site. Ajuste o que precisar (nome, SKU...), mude Status para Publicado e Ativo para Ativo e salve.', ['id' => $duplicadoDe]), ENT_QUOTES, 'UTF-8')
                . ' <a href="/admin/produtos/editar/' . $duplicadoDe . '" class="alert-link">' . __('admin.products.see_original', 'Ver original') . '</a></div>';
        }

        echo '<main class="col-md-9 ms-sm-auto col-lg-10 px-md-4">
                <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom gap-2">
                    <h1 class="page-title">Editar Produto</h1>
                    <div class="d-flex gap-2 flex-wrap">' . $btnDuplicarHtml . '<a href="/admin/produtos" class="btn btn-secondary"><i class="fas fa-arrow-left"></i> Voltar</a></div>
                </div>
                ' . $avisoDuplicadoHtml . '

                <form method="POST" action="/admin/produtos/atualizar/' . $id . $debugSuffix . '" enctype="multipart/form-data">
                    <div class="row">
                        <div class="col-md-8">
                            <div class="card mb-4">
                                <div class="card-body">
                                    <div class="mb-3">
                                        <label class="form-label">Nome *</label>
                                        <input type="text" class="form-control" name="name" value="' . htmlspecialchars((string) ($produto['name'] ?? '')) . '" required>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">SKU</label>
                                        <input type="text" class="form-control" name="sku" value="' . htmlspecialchars((string) ($produto['sku'] ?? '')) . '">
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Loja *</label>
                                        <input type="text" class="form-control mb-2" id="lojaSearch" placeholder="Pesquisar loja...">
                                        <select class="form-select" name="loja" id="lojaSelect" required>
                                            <option value="">Selecione...</option>';

        if (!empty($lojas)) {
            $produtoLojaId = (int) ($produto['loja_id'] ?? 0);
            $produtoLoja = trim((string) ($produto['loja'] ?? ''));
            $produtoLojaNorm = strtolower($produtoLoja);
            foreach ($lojas as $l) {
                $lojaSlug = (string) ($l['slug'] ?? '');
                $lojaId = (string) ($l['id'] ?? '');
                $lojaNome = (string) ($l['nome'] ?? '');

                $lojaSlugNorm = strtolower(trim($lojaSlug));
                $lojaIdNorm = strtolower(trim($lojaId));
                $lojaNomeNorm = strtolower(trim($lojaNome));

                $selected = ($produtoLojaId > 0 && (string) $produtoLojaId === (string) $l['id']) ? 'selected' : '';
                if ($selected === '') {
                    $selected = ($produtoLojaNorm !== '' && (
                        $produtoLojaNorm === $lojaSlugNorm ||
                        $produtoLojaNorm === $lojaIdNorm ||
                        $produtoLojaNorm === $lojaNomeNorm
                    )) ? 'selected' : '';
                }
                echo '<option value="' . htmlspecialchars($l['id']) . '" ' . $selected . '>' . htmlspecialchars($l['nome']) . '</option>';
            }
        } else {
            echo '<option value="sams" ' . (($produto['loja'] ?? '') === 'sams' ? 'selected' : '') . '>Sams</option>';
            echo '<option value="costco" ' . (($produto['loja'] ?? '') === 'costco' ? 'selected' : '') . '>Costco</option>';
            echo '<option value="outro" ' . (($produto['loja'] ?? '') === 'outro' ? 'selected' : '') . '>Outro</option>';
        }

        echo '</select>
                                        <small class="text-muted">Selecione a loja onde este produto está disponível</small>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">NCM</label>
                                        <input type="text" class="form-control" id="ncmSearch" placeholder="Pesquisar NCM...">
                                        <select class="form-select mt-2" name="ncm" id="ncmSelect">
                                            <option value="">Selecione...</option>';

        $currentNcm = preg_replace('/\D+/', '', (string) ($produto['ncm'] ?? ''));
        foreach ($ncmOptions as $code => $label) {
            $selected = ($currentNcm !== '' && $currentNcm === (string) $code) ? 'selected' : '';
            echo '<option value="' . htmlspecialchars($code) . '" ' . $selected . '>' . htmlspecialchars($code . ' - ' . $label) . '</option>';
        }

        echo '                        </select>
                                        <small class="text-muted">Opcional</small>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Descrição Curta</label>
                                        <textarea class="form-control" name="short_description" rows="3">' . htmlspecialchars($produto['short_description'] ?? '') . '</textarea>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Descrição Completa</label>
                                        <textarea class="form-control" name="description" rows="5">' . htmlspecialchars($produto['description'] ?? '') . '</textarea>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Categoria</label>
                                        <select class="form-select" name="category_id">
                                            <option value="">Selecione...</option>';

        foreach ($categorias as $cat) {
            $selected = ((string) ($cat['id'] ?? '') === (string) ($produto['category_id'] ?? '')) ? 'selected' : '';
            echo '<option value="' . (int) $cat['id'] . '" ' . $selected . '>' . htmlspecialchars($cat['name']) . '</option>';
        }

        echo '                        </select>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Foto de Capa</label>
                                        <div class="row mb-3">';

        if (!empty($fotoCapaUrl)) {
            echo '<div class="col-6 col-md-3 mb-2">
                    <a id="capaLink" href="' . $fotoCapaUrl . '" target="_blank">
                        <img id="capaImg" data-placeholder="' . Url::absolute('/uploads/produtos/placeholder.jpg') . '" src="' . $fotoCapaUrl . '" alt="Capa" class="img-thumbnail" style="width: 100%; height: 140px; object-fit: cover;">
                    </a>
                </div>';
        } else {
            echo '<div class="col-6 col-md-3 mb-2">
                    <a id="capaLink" href="' . Url::absolute('/uploads/produtos/placeholder.jpg') . '" target="_blank">
                        <img id="capaImg" data-placeholder="' . Url::absolute('/uploads/produtos/placeholder.jpg') . '" src="' . Url::absolute('/uploads/produtos/placeholder.jpg') . '" alt="Sem capa" class="img-thumbnail" style="width: 100%; height: 140px; object-fit: cover;">
                    </a>
                </div>';
        }

        echo '</div>
                                        <div class="d-flex gap-2 align-items-center">
                                            <input id="capaFile" type="file" class="form-control" name="capa" accept="image/*">
                                            <button type="button" id="btnUploadCapa" class="btn btn-outline-primary" data-url="/admin/produtos/upload-capa/' . (int) $id . '">Enviar capa</button>
                                            <button type="button" id="btnRemoverCapa" class="btn btn-outline-danger" data-url="/admin/produtos/remover-capa/' . (int) $id . '" ' . (!empty($fotoCapaUrl) ? '' : 'disabled') . '>Remover capa</button>
                                        </div>
                                        <small class="text-muted">A foto de capa é usada como imagem principal do produto</small>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Galeria de Fotos</label>
                                        <div id="galeriaRow" class="row mb-3">';

        foreach ($fotos as $foto) {
            $webPath = $this->normalizeUploadsWebPath((string) ($foto['nome_arquivo'] ?? ''));
            $filePath = !empty($webPath) ? $this->resolveUploadsPublicPath($webPath) : null;
            $imageUrl = (!empty($webPath) && !empty($filePath)) ? Url::absolute($webPath) : Url::absolute('/uploads/produtos/placeholder.jpg');
            $fotoId = (int) ($foto['id'] ?? 0);
            $ordem = (int) ($foto['ordem'] ?? 0);
            echo '<div class="col-6 col-md-2 mb-2">
                    <a href="' . $imageUrl . '" target="_blank">
                        <img src="' . $imageUrl . '" alt="Foto" class="img-thumbnail" style="width: 100%; height: 100px; object-fit: cover;">
                    </a>
                    <div class="mt-2">
                        <input type="number" class="form-control form-control-sm" name="ordens[' . $fotoId . ']" value="' . $ordem . '" min="0">
                    </div>
                    <div class="mt-2">
                        <button type="submit" class="btn btn-sm btn-outline-danger w-100" formaction="/admin/produtos/remover-foto/' . $fotoId . '" formmethod="POST" formnovalidate onclick="return confirm(\'Remover esta foto?\')">Remover</button>
                    </div>
                </div>';
        }

        echo '                        </div>
                                        <div class="d-flex gap-2 align-items-center">
                                            <input id="galeriaFiles" type="file" class="form-control" name="imagens[]" multiple accept="image/*">
                                            <button type="button" id="btnUploadGaleria" class="btn btn-outline-primary" data-url="/admin/produtos/upload-galeria/' . (int) $id . '">Enviar fotos</button>
                                            <button type="submit" class="btn btn-outline-primary" formaction="/admin/produtos/galeria/ordem/' . (int) $id . '" formmethod="POST" formnovalidate>Salvar ordem</button>
                                        </div>
                                    </div>

                                    <div class="mb-3">
                                        <label class="form-label">Variações</label>';

        if (empty($variacoesSchemaOk)) {
            echo '<div class="alert alert-warning mb-0">Para habilitar variações, rode a migration <strong>061_create_produto_variacoes_schema.sql</strong> no banco.</div>';
        } else {
            echo '<div class="alert alert-info">Use atributos e opções para gerar variações simples ou compostas. Você pode gerar todas, apagar e também criar variações individuais.</div>';

            echo '<div class="card mb-3">
                    <div class="card-body">
                        <div>
                            <div class="row g-2">';

            foreach ($variacaoTipos as $t) {
                $tid = (int) ($t['id'] ?? 0);
                $tnome = (string) ($t['nome'] ?? '');
                $checked = in_array($tid, $produtoTipoIds, true) ? 'checked' : '';

                echo '<div class="col-12">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="tipo_ids[]" value="' . $tid . '" id="tipo_' . $tid . '" ' . $checked . '>
                            <label class="form-check-label" for="tipo_' . $tid . '">' . htmlspecialchars($tnome, ENT_QUOTES, 'UTF-8') . '</label>
                        </div>
                      </div>';

                $opcoes = $variacaoOpcoesPorTipo[$tid] ?? [];
                if (!empty($opcoes)) {
                    echo '<div class="col-12 ms-4">
                            <div class="row g-2">';
                    foreach ($opcoes as $o) {
                        $oid = (int) ($o['id'] ?? 0);
                        $ovalor = (string) ($o['valor'] ?? '');
                        $oChecked = (!empty($produtoOpcoesPorTipo[$tid]) && in_array($oid, $produtoOpcoesPorTipo[$tid], true)) ? 'checked' : '';
                        echo '<div class="col-6 col-md-4">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="opcoes[' . $tid . '][]" value="' . $oid . '" id="opt_' . $tid . '_' . $oid . '" ' . $oChecked . '>
                                    <label class="form-check-label" for="opt_' . $tid . '_' . $oid . '">' . htmlspecialchars($ovalor, ENT_QUOTES, 'UTF-8') . '</label>
                                </div>
                              </div>';
                    }
                    echo '      </div>
                          </div>';
                }
            }

            echo '          <div class="col-12">
                                <div class="d-flex flex-wrap gap-2">
                                    <button type="button" class="btn btn-outline-secondary" id="btnDesmarcarOpcoes"><i class="fas fa-eraser"></i> Desmarcar todas as opções</button>
                                    <button type="submit" class="btn btn-outline-primary" formaction="/admin/produtos/' . (int) $id . '/variacoes/atributos" formmethod="POST" formnovalidate>Salvar atributos/opções</button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>';

            echo '<div class="d-flex flex-wrap gap-2 mb-3">
                    <button type="submit" class="btn btn-primary" name="replace" value="0" formaction="/admin/produtos/' . (int) $id . '/variacoes/gerar" formmethod="POST" formnovalidate onclick="return confirm(\'Gerar variações com base nas opções selecionadas?\')"><i class="fas fa-cogs"></i> Gerar todas</button>
                    <button type="submit" class="btn btn-outline-primary" name="replace" value="1" formaction="/admin/produtos/' . (int) $id . '/variacoes/gerar" formmethod="POST" formnovalidate onclick="return confirm(\'Isso vai apagar e recriar as variações. Continuar?\')"><i class="fas fa-redo"></i> Apagar e gerar</button>
                    <button type="submit" class="btn btn-outline-danger" formaction="/admin/produtos/' . (int) $id . '/variacoes/apagar" formmethod="POST" formnovalidate onclick="return confirm(\'Apagar todas as variações deste produto?\')"><i class="fas fa-trash"></i> Apagar todas</button>
                  </div>';

            echo '<div class="card">
                    <div class="card-header bg-white d-flex justify-content-between align-items-center">
                        <strong>Variações cadastradas</strong>
                        <div class="d-flex gap-2">
                            <input type="number" name="stock" class="form-control form-control-sm" style="width:120px" placeholder="Estoque" value="0" min="0">
                            <input type="text" name="price_override" class="form-control form-control-sm" style="width:160px" placeholder="Preço variação">
                            <button class="btn btn-sm btn-outline-primary" type="submit" formaction="/admin/produtos/' . (int) $id . '/variacoes/criar" formmethod="POST" formnovalidate><i class="fas fa-plus"></i> Criar individual</button>
                        </div>
                    </div>
                    <div class="card-body">';

            if (empty($produtoVariacoes)) {
                echo '<div class="text-muted">Nenhuma variação criada ainda.</div>';
            } else {
                echo '<div class="table-responsive">
                        <table class="table table-sm align-middle">
                            <thead>
                                <tr>
                                    <th>Variação</th>
                                    <th style="width:180px">Preço (override)</th>
                                    <th style="width:140px">Estoque</th>
                                    <th style="width:140px">Ativa</th>
                                </tr>
                            </thead>
                            <tbody>';
                foreach ($produtoVariacoes as $v) {
                    $vId = (int) ($v['id'] ?? 0);
                    $desc = (string) ($v['descricao'] ?? '');
                    $priceOv = $v['price_override'] ?? null;
                    $stockV = (int) ($v['stock'] ?? 0);
                    $ativoV = (int) ($v['ativo'] ?? 0);
                    $priceUi = ($priceOv === null || $priceOv === '') ? '' : (string) $priceOv;
                    echo '<tr>
                            <td>
                                <div class="fw-semibold">#' . $vId . '</div>
                                <div class="text-muted small">' . htmlspecialchars($desc, ENT_QUOTES, 'UTF-8') . '</div>
                            </td>
                            <td><input type="text" class="form-control form-control-sm" name="variacao_price_override[' . $vId . ']" value="' . htmlspecialchars($priceUi, ENT_QUOTES, 'UTF-8') . '" placeholder="Ex: 19,90"></td>
                            <td><input type="number" class="form-control form-control-sm" name="variacao_stock[' . $vId . ']" value="' . (int) $stockV . '" min="0"></td>
                            <td class="text-center"><input type="hidden" name="variacao_ativo[' . $vId . ']" value="0"><input type="checkbox" class="form-check-input" name="variacao_ativo[' . $vId . ']" value="1" ' . ($ativoV ? 'checked' : '') . '></td>
                          </tr>';
                }
                echo '      </tbody>
                        </table>
                    </div>';

                echo '<div class="d-flex justify-content-end mt-2">
                        <button type="submit" class="btn btn-outline-primary" formaction="/admin/produtos/' . (int) $id . '/variacoes/salvar" formmethod="POST" formnovalidate><i class="fas fa-save"></i> Salvar variações</button>
                      </div>';
            }

            echo '      </div>
                </div>';

            echo '<div class="card mt-3">
                    <div class="card-header bg-white">
                        <strong>Galeria por variação (SKU)</strong>
                        <div class="text-muted small">Cada variação pode ter sua própria galeria. Essas fotos serão exibidas na página do produto quando o cliente selecionar a variação.</div>
                    </div>
                    <div class="card-body">';

            if (empty($produtoVariacoes)) {
                echo '<div class="text-muted">Nenhuma variação criada ainda.</div>';
            } else {
                echo '<div class="accordion" id="accVarFotos">';
                foreach ($produtoVariacoes as $idx => $v) {
                    $vId = (int) ($v['id'] ?? 0);
                    if ($vId <= 0) continue;
                    $desc = (string) ($v['descricao'] ?? '');
                    $headingId = 'varFotosHeading_' . $vId;
                    $collapseId = 'varFotosCollapse_' . $vId;

                    echo '<div class="accordion-item">
                            <h2 class="accordion-header" id="' . $headingId . '">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#' . $collapseId . '" aria-expanded="false" aria-controls="' . $collapseId . '">
                                    <span class="fw-semibold">#' . $vId . '</span>
                                    <span class="text-muted ms-2 small">' . htmlspecialchars($desc, ENT_QUOTES, 'UTF-8') . '</span>
                                </button>
                            </h2>
                            <div id="' . $collapseId . '" class="accordion-collapse collapse" aria-labelledby="' . $headingId . '" data-bs-parent="#accVarFotos">
                                <div class="accordion-body">';

                    echo '<div id="varGaleriaRow_' . $vId . '" class="row mb-3">';
                    $fotosV = $fotosPorVariacao[$vId] ?? [];
                    foreach ($fotosV as $foto) {
                        $fotoId = (int) ($foto['id'] ?? 0);
                        $url = (string) ($foto['url'] ?? '');
                        $ordem = (int) ($foto['ordem'] ?? 0);
                        echo '<div class="col-6 col-md-2 mb-2">
                                <a href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '" target="_blank">
                                    <img src="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '" alt="Foto" class="img-thumbnail" style="width: 100%; height: 100px; object-fit: cover;">
                                </a>
                                <div class="mt-2">
                                    <input type="number" class="form-control form-control-sm" name="ordens_variacao[' . $fotoId . ']" value="' . $ordem . '" min="0">
                                </div>
                                <div class="mt-2">
                                    <button type="submit" class="btn btn-sm btn-outline-danger w-100" formaction="/admin/produtos/variacoes/fotos/remover/' . $fotoId . '" formmethod="POST" formnovalidate onclick="return confirm(\'Remover esta foto da variação?\')">Remover</button>
                                </div>
                              </div>';
                    }
                    echo '</div>';

                    echo '<div class="d-flex gap-2 align-items-center flex-wrap">
                            <input id="varGaleriaFiles_' . $vId . '" type="file" class="form-control" style="max-width: 520px;" multiple accept="image/*">
                            <button type="button" class="btn btn-outline-primary btnUploadVarGaleria" data-var-id="' . $vId . '" data-url="/admin/produtos/variacoes/' . $vId . '/fotos/upload">Enviar fotos</button>
                            <button type="submit" class="btn btn-outline-primary" formaction="/admin/produtos/variacoes/' . $vId . '/fotos/ordem" formmethod="POST" formnovalidate>Salvar ordem</button>
                          </div>';

                    echo '            </div>
                            </div>
                        </div>';
                }
                echo '</div>';
            }

            echo '    </div>
                </div>';
        }

        echo '                        </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="card mb-4">
                                <div class="card-body">
                                    <div class="mb-3">
                                        <label class="form-label">Preço (USD) *</label>
                                        <div class="input-group">
                                            <span class="input-group-text">$</span>
                                            <input type="text" class="form-control" name="price" value="' . htmlspecialchars($produto['price'] ?? '') . '" required>
                                        </div>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Preço de Custo (USD)</label>
                                        <div class="input-group">
                                            <span class="input-group-text">$</span>
                                            <input type="text" class="form-control" name="cost_price" value="' . htmlspecialchars($produto['cost_price'] ?? '') . '">
                                        </div>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Preço Promocional (USD)</label>
                                        <div class="input-group">
                                            <span class="input-group-text">$</span>
                                            <input type="text" class="form-control" name="sale_price" value="' . htmlspecialchars($produto['sale_price'] ?? '') . '">
                                        </div>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Data Limite da Promoção <span class="text-muted small">Opcional</span></label>
                                        <input type="datetime-local" class="form-control" name="sale_price_expires" value="' . (!empty($produto['sale_price_expires']) ? htmlspecialchars(date('Y-m-d\TH:i', strtotime($produto['sale_price_expires']))) : '') . '">
                                        <small class="text-muted">Após essa data, o preço volta ao valor normal automaticamente.</small>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Estoque</label>
                                        <input type="number" class="form-control" name="stock" value="' . htmlspecialchars($produto['stock'] ?? 0) . '">
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Estoque Mínimo</label>
                                        <input type="number" class="form-control" name="min_stock" value="' . htmlspecialchars($produto['min_stock'] ?? 0) . '">
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Peso (kg)</label>
                                        <input type="text" class="form-control" name="weight" value="' . htmlspecialchars($produto['weight'] ?? 0) . '">
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Status</label>
                                        <select class="form-select" name="status">
                                            <option value="draft" ' . (($produto['status'] ?? '') === 'draft' ? 'selected' : '') . '>Rascunho</option>
                                            <option value="published" ' . (($produto['status'] ?? '') === 'published' ? 'selected' : '') . '>Publicado</option>
                                            <option value="archived" ' . (($produto['status'] ?? '') === 'archived' ? 'selected' : '') . '>Arquivado</option>
                                        </select>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Ativo</label>
                                        <select class="form-select" name="active">
                                            <option value="1" ' . (!empty($produto['active']) ? 'selected' : '') . '>Ativo</option>
                                            <option value="0" ' . (empty($produto['active']) ? 'selected' : '') . '>Inativo</option>
                                        </select>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Destaque</label>
                                        <select class="form-select" name="featured">
                                            <option value="1" ' . (!empty($produto['featured']) ? 'selected' : '') . '>Sim</option>
                                            <option value="0" ' . (empty($produto['featured']) ? 'selected' : '') . '>Não</option>
                                        </select>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Clube Ativo</label>
                                        <select class="form-select" name="clube_ativo">
                                            <option value="1" ' . (!empty($produto['clube_ativo']) ? 'selected' : '') . '>Sim</option>
                                            <option value="0" ' . (empty($produto['clube_ativo']) ? 'selected' : '') . '>Não</option>
                                        </select>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Elegível para Oferta Gratuita</label>
                                        <select class="form-select" name="elegivel_oferta_gratis">
                                            <option value="1" ' . (!empty($produto['elegivel_oferta_gratis']) ? 'selected' : '') . '>Sim</option>
                                            <option value="0" ' . (empty($produto['elegivel_oferta_gratis']) ? 'selected' : '') . '>Não</option>
                                        </select>
                                        <small class="text-muted">Se ativo, este produto poderá ser oferecido gratuitamente no carrinho</small>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Ocultar em todo o site</label>
                                        <select class="form-select" name="oculto">
                                            <option value="0" ' . (empty($produto['oculto']) ? 'selected' : '') . '>Não</option>
                                            <option value="1" ' . (!empty($produto['oculto']) ? 'selected' : '') . '>Sim</option>
                                        </select>
                                        <small class="text-muted">Se ativo, o produto não aparece para clientes em nenhum lugar do site. Só fica visível para admin/vendedor no pedido manual.</small>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Braziliana Outlet</label>
                                        <select class="form-select" name="outlet">
                                            <option value="0" ' . (empty($produto['outlet']) ? 'selected' : '') . '>Não</option>
                                            <option value="1" ' . (!empty($produto['outlet']) ? 'selected' : '') . '>Sim</option>
                                        </select>
                                        <small class="text-muted">Se ativo, o produto aparece na página Braziliana Outlet.</small>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Venda sob demanda</label>
                                        <select class="form-select" name="venda_sob_demanda">
                                            <option value="0" ' . (empty($produto['venda_sob_demanda']) ? 'selected' : '') . '>Não</option>
                                            <option value="1" ' . (!empty($produto['venda_sob_demanda']) ? 'selected' : '') . '>Sim</option>
                                        </select>
                                        <small class="text-muted">Se ativo, o produto fica comprável no site mesmo sem estoque físico. A compra do cliente NÃO baixa o estoque do inventário: ela entra direto na lista de compras para ser adquirida do fornecedor.</small>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Imposto Local (%)</label>
                                        <div class="input-group">
                                            <input type="text" class="form-control" name="imposto_local_percent" value="' . htmlspecialchars((string) ($produto['imposto_local_percent'] ?? '0')) . '" placeholder="Ex: 8">
                                            <span class="input-group-text">%</span>
                                        </div>
                                        <small class="text-muted">Percentual de imposto local cobrado sobre este produto (ex: sales tax EUA). Funciona igual ao imposto local do grupo de compras.</small>
                                    </div>

                                    <!-- Brinde Vinculado -->
                                    <div class="mb-3 border-top pt-3">
                                        <label class="form-label fw-bold"><i class="fas fa-gift me-1 text-success"></i>Brinde Vinculado</label>
                                        <small class="text-muted d-block mb-2">Quando este produto for adicionado ao carrinho, o brinde será incluído automaticamente (preço $0, taxa e impostos normais — impostos BR devolvidos na carteira).</small>
                                        <div id="brindeAtualBox"></div>
                                        <div class="input-group input-group-sm mb-2">
                                            <input type="text" class="form-control" id="brindeBusca" placeholder="Buscar produto para brinde...">
                                            <button type="button" class="btn btn-outline-primary" id="brindeBuscarBtn"><i class="fas fa-search"></i></button>
                                        </div>
                                        <div id="brindeResultados" style="max-height:350px;overflow-y:auto;display:none;" class="border rounded mb-2"></div>
                                        <div class="row g-2" id="brindeCampos" style="display:none;">
                                            <input type="hidden" name="brinde_produto_id" id="brindeProdutoId" value="">
                                            <div class="col-6">
                                                <label class="form-label small">Início</label>
                                                <input type="datetime-local" class="form-control form-control-sm" name="brinde_data_inicio" id="brindeDataInicio">
                                            </div>
                                            <div class="col-6">
                                                <label class="form-label small">Fim</label>
                                                <input type="datetime-local" class="form-control form-control-sm" name="brinde_data_fim" id="brindeDataFim">
                                            </div>
                                            <div class="col-12">
                                                <button type="button" class="btn btn-success btn-sm w-100" id="brindeSalvarBtn"><i class="fas fa-check me-1"></i>Salvar Brinde</button>
                                            </div>
                                        </div>
                                    </div>

                                    <button type="submit" class="btn btn-primary w-100"><i class="fas fa-save"></i> Salvar Alterações</button>
                                </div>
                            </div>
                        </div>
                    </div>
                </form>
            </main>
        </div>
    </div>
    ';

        renderAdminScripts();

        echo '<script>window.PRODUCT_EDITOR_I18N = ' . json_encode($editorTranslations, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . ';window.PRODUCT_EDITOR_LOCALE = ' . json_encode(\App\Core\I18n::getLocaleHtml()) . ';</script>';
        echo '<script>const BRINDE_PRODUTO_ID = ' . (int) $id . ';</script>';

        echo <<<'HTMLSCRIPT'
<script>
        // Busca no select de NCM
        (function() {
            const input = document.getElementById("ncmSearch");
            const select = document.getElementById("ncmSelect");
            if (!input || !select) return;

            input.addEventListener("input", function() {
                const q = (input.value || "").toLowerCase().trim();
                let firstVisible = null;
                Array.from(select.options).forEach((opt) => {
                    if (opt.value === "") { opt.hidden = q !== ""; return; }
                    const text = (opt.text || "").toLowerCase();
                    const visible = q === "" || text.includes(q);
                    opt.hidden = !visible;
                    if (visible && !firstVisible) firstVisible = opt;
                });
                if (q !== "" && firstVisible) {
                    select.value = firstVisible.value;
                } else if (q === "") {
                    select.value = "";
                }
            });
        })();

        // Busca no select de Loja
        (function() {
            const input = document.getElementById("lojaSearch");
            const select = document.getElementById("lojaSelect");
            if (!input || !select) return;

            input.addEventListener("input", function() {
                const q = (input.value || "").toLowerCase().trim();
                let firstVisible = null;
                Array.from(select.options).forEach((opt) => {
                    if (opt.value === "") { opt.hidden = q !== ""; return; }
                    const text = (opt.text || "").toLowerCase();
                    const visible = q === "" || text.includes(q);
                    opt.hidden = !visible;
                    if (visible && !firstVisible) firstVisible = opt;
                });
                if (q !== "" && firstVisible) {
                    select.value = firstVisible.value;
                } else if (q === "") {
                    select.value = "";
                }
            });
        })();

        (function() {
            const btnCapa = document.getElementById('btnUploadCapa');
            const capaFile = document.getElementById('capaFile');
            const capaImg = document.getElementById('capaImg');

            const btnGaleria = document.getElementById('btnUploadGaleria');
            const galeriaFiles = document.getElementById('galeriaFiles');
            const galeriaRow = document.getElementById('galeriaRow');

            async function postFormData(url, formData) {
                const res = await fetch(url, {
                    method: 'POST',
                    body: formData,
                    headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
                });
                const text = await res.text();
                let data;
                try { data = JSON.parse(text); } catch (e) { data = { ok: false, message: text }; }
                if (!res.ok || !data || data.ok !== true) {
                    throw new Error((data && data.message) ? data.message : 'Falha no upload');
                }
                return data;
            }

            if (btnCapa && capaFile && capaImg) {
                btnCapa.addEventListener('click', async function() {
                    if (!capaFile.files || !capaFile.files[0]) return;
                    const url = btnCapa.getAttribute('data-url');
                    const fd = new FormData();
                    fd.append('capa', capaFile.files[0]);
                    btnCapa.disabled = true;
                    try {
                        const data = await postFormData(url, fd);
                        if (data && data.url) {
                            capaImg.src = data.url;
                            const parentLink = document.getElementById('capaLink') || capaImg.closest('a');
                            if (parentLink) parentLink.href = data.url;
                            const btnRemoverCapa = document.getElementById('btnRemoverCapa');
                            if (btnRemoverCapa) btnRemoverCapa.disabled = false;
                        }
                        capaFile.value = '';
                        capaFile.dispatchEvent(new Event('change'));
                    } catch (e) {
                        alert(e.message || 'Erro ao enviar capa');
                    } finally {
                        btnCapa.disabled = false;
                    }
                });
            }

            const btnRemoverCapa = document.getElementById('btnRemoverCapa');
            if (btnRemoverCapa && capaImg) {
                btnRemoverCapa.addEventListener('click', async function() {
                    try {
                        if (btnRemoverCapa.disabled) return;
                        if (!confirm('Remover a foto de capa deste produto?')) return;
                        const url = btnRemoverCapa.getAttribute('data-url');
                        if (!url) return;
                        btnRemoverCapa.disabled = true;
                        const res = await fetch(url, {
                            method: 'POST',
                            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
                        });
                        const text = await res.text();
                        let data;
                        try { data = JSON.parse(text); } catch (e) { data = { ok: false, message: text }; }
                        if (!res.ok || !data || data.ok !== true) {
                            throw new Error((data && data.message) ? data.message : 'Falha ao remover capa');
                        }

                        const placeholder = capaImg.getAttribute('data-placeholder') || '/uploads/produtos/placeholder.jpg';
                        capaImg.src = placeholder;
                        const parentLink = document.getElementById('capaLink') || capaImg.closest('a');
                        if (parentLink) {
                            parentLink.href = placeholder;
                        }
                    } catch (e) {
                        alert(e.message || 'Erro ao remover capa');
                        btnRemoverCapa.disabled = false;
                    }
                });
            }

            if (btnGaleria && galeriaFiles && galeriaRow) {
                btnGaleria.addEventListener('click', async function() {
                    if (!galeriaFiles.files || galeriaFiles.files.length === 0) return;
                    const url = btnGaleria.getAttribute('data-url');
                    const fd = new FormData();
                    for (const f of galeriaFiles.files) fd.append('imagens[]', f);
                    btnGaleria.disabled = true;
                    try {
                        const data = await postFormData(url, fd);
                        const fotos = (data && data.fotos) ? data.fotos : [];
                        fotos.forEach(function(item) {
                            const col = document.createElement('div');
                            col.className = 'col-6 col-md-2 mb-2';
                            const fotoId = item && item.id ? item.id : 0;
                            const url = item && item.url ? item.url : '';
                            col.innerHTML =
                                '<a href="' + url + '" target="_blank">' +
                                '<img src="' + url + '" alt="Foto" class="img-thumbnail" style="width: 100%; height: 100px; object-fit: cover;">' +
                                '</a>' +
                                '<div class="mt-2">' +
                                '<input type="number" class="form-control form-control-sm" name="ordens[' + fotoId + ']" value="0" min="0">' +
                                '</div>' +
                                '<div class="mt-2">' +
                                '<button type="submit" class="btn btn-sm btn-outline-danger w-100" formaction="/admin/produtos/remover-foto/' + fotoId + '" formmethod="POST" formnovalidate onclick="return confirm(\'Remover esta foto?\')">Remover</button>' +
                                '</div>';
                            galeriaRow.appendChild(col);
                        });
                        galeriaFiles.value = '';
                        galeriaFiles.dispatchEvent(new Event('change'));
                    } catch (e) {
                        alert(e.message || 'Erro ao enviar fotos');
                    } finally {
                        btnGaleria.disabled = false;
                    }
                });
            }

            const btnDesmarcarOpcoes = document.getElementById('btnDesmarcarOpcoes');
            if (btnDesmarcarOpcoes) {
                btnDesmarcarOpcoes.addEventListener('click', function() {
                    try {
                        const form = btnDesmarcarOpcoes.closest('form') || document;
                        const checks = form.querySelectorAll('input[type="checkbox"]');
                        checks.forEach((el) => {
                            const name = (el.getAttribute('name') || '');
                            const id = (el.getAttribute('id') || '');
                            const isTipo = (name === 'tipo_ids[]') || (id.startsWith('tipo_'));
                            const isOpcao = name.startsWith('opcoes[');
                            const isVariacaoAtiva = name.startsWith('variacao_ativo[');
                            if (isTipo || isOpcao || isVariacaoAtiva) {
                                el.checked = false;
                            }
                        });
                    } catch (e) {
                    }
                });
            }

            // Upload de galeria por variação
            document.querySelectorAll('.btnUploadVarGaleria').forEach((btn) => {
                btn.addEventListener('click', async function() {
                    const varId = btn.getAttribute('data-var-id');
                    const input = document.getElementById('varGaleriaFiles_' + varId);
                    const row = document.getElementById('varGaleriaRow_' + varId);
                    if (!varId || !input || !row) return;
                    if (!input.files || input.files.length === 0) return;
                    const url = btn.getAttribute('data-url');
                    const fd = new FormData();
                    for (const f of input.files) fd.append('imagens[]', f);
                    btn.disabled = true;
                    try {
                        const data = await postFormData(url, fd);
                        const fotos = (data && data.fotos) ? data.fotos : [];
                        fotos.forEach(function(item) {
                            const col = document.createElement('div');
                            col.className = 'col-6 col-md-2 mb-2';
                            const fotoId = item && item.id ? item.id : 0;
                            const url = item && item.url ? item.url : '';
                            col.innerHTML =
                                '<a href="' + url + '" target="_blank">' +
                                '<img src="' + url + '" alt="Foto" class="img-thumbnail" style="width: 100%; height: 100px; object-fit: cover;">' +
                                '</a>' +
                                '<div class="mt-2">' +
                                '<input type="number" class="form-control form-control-sm" name="ordens_variacao[' + fotoId + ']" value="0" min="0">' +
                                '</div>' +
                                '<div class="mt-2">' +
                                '<button type="submit" class="btn btn-sm btn-outline-danger w-100" formaction="/admin/produtos/variacoes/fotos/remover/' + fotoId + '" formmethod="POST" formnovalidate onclick="return confirm(\'Remover esta foto da variação?\')">Remover</button>' +
                                '</div>';
                            row.appendChild(col);
                        });
                        input.value = '';
                        input.dispatchEvent(new Event('change'));
                    } catch (e) {
                        alert(e.message || 'Erro ao enviar fotos da variação');
                    } finally {
                        btn.disabled = false;
                    }
                });
            });
        })();

        // ─── Brinde Vinculado ───
        (function() {
            const produtoId = BRINDE_PRODUTO_ID;
            const box = document.getElementById('brindeAtualBox');
            const busca = document.getElementById('brindeBusca');
            const buscaBtn = document.getElementById('brindeBuscarBtn');
            const resultados = document.getElementById('brindeResultados');
            const campos = document.getElementById('brindeCampos');
            const prodIdInput = document.getElementById('brindeProdutoId');
            const salvarBtn = document.getElementById('brindeSalvarBtn');

            // Carregar brinde atual
            function carregarBrindeAtual() {
                fetch('/admin/produtos/brindes/listar?produto_id=' + produtoId)
                    .then(r => r.json())
                    .then(data => {
                        if (!data.success || !data.brindes || data.brindes.length === 0) {
                            box.innerHTML = '<div class="text-muted small mb-2">Nenhum brinde configurado.</div>';
                            return;
                        }
                        let html = '';
                        data.brindes.forEach(b => {
                            const ativo = b.ativo_agora ? '<span class="badge bg-success">Ativo</span>' : '<span class="badge bg-secondary">Inativo</span>';
                            html += '<div class="d-flex align-items-center justify-content-between border rounded p-2 mb-2 bg-light">'
                                + '<div><strong>' + (b.brinde_nome || 'Produto #' + b.brinde_produto_id) + '</strong> ' + ativo
                                + '<br><small class="text-muted">' + (b.data_inicio || '') + ' até ' + (b.data_fim || '') + '</small></div>'
                                + '<button type="button" class="btn btn-outline-danger btn-sm" onclick="removerBrinde(' + b.id + ')"><i class="fas fa-trash"></i></button>'
                                + '</div>';
                        });
                        box.innerHTML = html;
                    })
                    .catch(() => { box.innerHTML = '<div class="text-muted small">Erro ao carregar brindes.</div>'; });
            }
            carregarBrindeAtual();

            window.removerBrinde = function(brindeId) {
                if (!confirm('Remover este brinde?')) return;
                fetch('/admin/produtos/brindes/remover', { method: 'POST', headers: {'Content-Type':'application/json'}, body: JSON.stringify({id: brindeId}) })
                    .then(r => r.json())
                    .then(data => { if (data.success) carregarBrindeAtual(); else alert(data.error || 'Erro'); })
                    .catch(() => alert('Erro de conexão'));
            };

            // Buscar produtos
            function buscarProdutos() {
                const q = (busca.value || '').trim();
                if (q.length < 2) { resultados.style.display = 'none'; return; }
                fetch('/admin/produtos/busca-ajax?q=' + encodeURIComponent(q) + '&limit=20')
                    .then(r => { if (!r.ok) throw new Error('HTTP ' + r.status); return r.json(); })
                    .then(data => {
                        if (!data.success || !data.produtos || data.produtos.length === 0) {
                            resultados.innerHTML = '<div class="p-2 text-muted small">Nenhum produto encontrado.</div>';
                            resultados.style.display = '';
                            return;
                        }
                        let html = '';
                        data.produtos.forEach(p => {
                            if (p.id == produtoId) return; // Não pode ser brinde de si mesmo
                            const foto = p.foto ? '<img src="' + p.foto + '" style="width:36px;height:36px;object-fit:cover;border-radius:4px;margin-right:8px;" onerror="this.style.display=\'none\'">' : '';
                            const promo = p.em_promocao ? ' <span class="badge bg-danger" style="font-size:10px;">Promoção</span>' : '';
                            const precoTxt = p.em_promocao
                                ? '<span class="text-decoration-line-through text-muted">$' + Number(p.price).toFixed(2) + '</span> <span class="text-danger fw-bold">$' + Number(p.sale_price).toFixed(2) + '</span>'
                                : (p.price ? '$' + Number(p.price).toFixed(2) : '');
                            html += '<div class="p-2 border-bottom brinde-resultado-item d-flex align-items-center" style="cursor:pointer;" data-id="' + p.id + '" data-nome="' + (p.nome || p.name || '').replace(/"/g,'&quot;') + '">'
                                + foto
                                + '<div><strong>' + (p.nome || p.name || 'Produto #' + p.id) + '</strong>' + promo
                                + (p.sku ? '<br><small class="text-muted">' + p.sku + '</small>' : '')
                                + ' — ' + precoTxt
                                + '</div></div>';
                        });
                        if (html === '') html = '<div class="p-2 text-muted small">Nenhum produto encontrado.</div>';
                        resultados.innerHTML = html;
                        resultados.style.display = '';
                    })
                    .catch(err => {
                        resultados.innerHTML = '<div class="p-2 text-danger small">Erro: ' + err.message + '</div>';
                        resultados.style.display = '';
                    });
            }

            if (buscaBtn) buscaBtn.addEventListener('click', buscarProdutos);
            if (busca) busca.addEventListener('keydown', function(e) { if (e.key === 'Enter') { e.preventDefault(); buscarProdutos(); } });

            // Selecionar produto brinde
            resultados.addEventListener('click', function(e) {
                const item = e.target.closest('.brinde-resultado-item');
                if (!item) return;
                const pid = item.getAttribute('data-id');
                const nome = item.getAttribute('data-nome');
                prodIdInput.value = pid;
                busca.value = nome;
                resultados.style.display = 'none';
                campos.style.display = '';
            });

            // Salvar brinde
            if (salvarBtn) salvarBtn.addEventListener('click', function() {
                const brindeId = prodIdInput.value;
                const inicio = document.getElementById('brindeDataInicio').value;
                const fim = document.getElementById('brindeDataFim').value;
                if (!brindeId) { alert('Selecione um produto brinde'); return; }
                if (!inicio || !fim) { alert('Informe data de início e fim'); return; }

                salvarBtn.disabled = true;
                fetch('/admin/produtos/brindes/salvar', {
                    method: 'POST',
                    headers: {'Content-Type':'application/json'},
                    body: JSON.stringify({ produto_id: produtoId, brinde_produto_id: parseInt(brindeId), data_inicio: inicio, data_fim: fim })
                })
                .then(r => r.json())
                .then(data => {
                    if (data.success) {
                        carregarBrindeAtual();
                        prodIdInput.value = '';
                        busca.value = '';
                        document.getElementById('brindeDataInicio').value = '';
                        document.getElementById('brindeDataFim').value = '';
                        campos.style.display = 'none';
                    } else { alert(data.error || 'Erro ao salvar'); }
                })
                .catch(() => alert('Erro de conexão'))
                .finally(() => { salvarBtn.disabled = false; });
            });
        })();
        // Traduz também os textos adicionados dinamicamente pelos scripts de galeria e brindes.
        (function() {
            const translations = window.PRODUCT_EDITOR_I18N || {};
            const sources = Object.keys(translations).sort((a, b) => b.length - a.length);
            if (sources.length === 0) return;

            const translate = function(value) {
                let text = String(value || '');
                sources.forEach(function(source) {
                    if (text.indexOf(source) !== -1) {
                        text = text.split(source).join(translations[source]);
                    }
                });
                return text;
            };

            const translateTextNode = function(node) {
                const original = node.nodeValue;
                const translated = translate(original);
                if (translated !== original) node.nodeValue = translated;
            };

            const translateElement = function(element) {
                if (!element || element.nodeType !== Node.ELEMENT_NODE) return;
                ['placeholder', 'title', 'alt', 'aria-label'].forEach(function(attribute) {
                    if (element.hasAttribute(attribute)) {
                        const original = element.getAttribute(attribute);
                        const translated = translate(original);
                        if (translated !== original) element.setAttribute(attribute, translated);
                    }
                });
            };

            const applyTranslations = function(root) {
                const scope = root && root.nodeType === Node.ELEMENT_NODE ? root : document.body;
                if (!scope) return;
                translateElement(scope);
                scope.querySelectorAll('*').forEach(translateElement);
                const walker = document.createTreeWalker(scope, NodeFilter.SHOW_TEXT);
                let node;
                while ((node = walker.nextNode())) {
                    const parent = node.parentElement;
                    if (!parent || ['SCRIPT', 'STYLE', 'TEXTAREA'].includes(parent.tagName)) continue;
                    translateTextNode(node);
                }
            };

            const nativeAlert = window.alert;
            const nativeConfirm = window.confirm;
            window.alert = function(message) { return nativeAlert.call(window, translate(message)); };
            window.confirm = function(message) { return nativeConfirm.call(window, translate(message)); };

            document.documentElement.lang = window.PRODUCT_EDITOR_LOCALE || 'pt-BR';
            document.title = translate('Editar Produto') + ' - Braziliana Admin';

            const filePickerLabels = {
                choose: translations['Escolher arquivo'] || 'Escolher arquivo',
                empty: translations['Nenhum arquivo selecionado'] || 'Nenhum arquivo selecionado',
                multiple: translations['{n} arquivos selecionados'] || '{n} arquivos selecionados'
            };
            const fileInputSelector = '#capaFile, #galeriaFiles, [id^="varGaleriaFiles_"]';

            const updateFilePicker = function(input, nameElement) {
                const fileCount = input.files ? input.files.length : 0;
                let label = filePickerLabels.empty;
                if (fileCount === 1) {
                    label = input.files[0].name;
                } else if (fileCount > 1) {
                    label = filePickerLabels.multiple.replace('{n}', fileCount);
                }
                nameElement.textContent = label;
                nameElement.title = label;
            };

            const enhanceFileInput = function(input) {
                if (!input || input.dataset.productEditorFilePicker === 'true') return;
                input.dataset.productEditorFilePicker = 'true';
                input.classList.add('product-editor-file-input');
                input.setAttribute('tabindex', '-1');
                input.setAttribute('aria-label', filePickerLabels.choose);

                const picker = document.createElement('div');
                picker.className = 'product-editor-file-picker';
                if (input.style.maxWidth) picker.style.maxWidth = input.style.maxWidth;

                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'btn btn-outline-secondary product-editor-file-picker__button';
                button.textContent = filePickerLabels.choose;
                button.setAttribute('aria-controls', input.id);

                const nameElement = document.createElement('span');
                nameElement.className = 'text-muted product-editor-file-picker__name';
                nameElement.setAttribute('aria-live', 'polite');

                picker.append(button, nameElement);
                input.insertAdjacentElement('afterend', picker);
                button.addEventListener('click', function() { input.click(); });
                input.addEventListener('change', function() { updateFilePicker(input, nameElement); });
                updateFilePicker(input, nameElement);
            };

            const enhanceFileInputs = function(root) {
                if (!root || root.nodeType !== Node.ELEMENT_NODE) return;
                if (root.matches(fileInputSelector)) enhanceFileInput(root);
                root.querySelectorAll(fileInputSelector).forEach(enhanceFileInput);
            };

            applyTranslations(document.body);
            enhanceFileInputs(document.body);

            if (typeof MutationObserver !== 'undefined') {
                const observer = new MutationObserver(function(records) {
                    records.forEach(function(record) {
                        record.addedNodes.forEach(function(node) {
                            if (node.nodeType === Node.ELEMENT_NODE) {
                                applyTranslations(node);
                                enhanceFileInputs(node);
                            }
                            if (node.nodeType === Node.TEXT_NODE) translateTextNode(node);
                        });
                    });
                });
                observer.observe(document.body, { childList: true, subtree: true });
            }
        })();
</script>
HTMLSCRIPT;

        echo '
</body>
</html>';
        exit;
    }
    
    public function atualizar(Request $request, $id = null) {
        $auth = new AuthService();
        $auth->requerPerfis(['admin', 'vendedor', 'suporte', 'representante']);
        $id = $id ?? $request->getParam('id');
        try {
            $pdo = \Config\Database::getConnection();
            $pdo->beginTransaction();
            $cols = $this->getTableColumns($pdo, 'produtos');

            $usuarioLogado = $auth->getUsuarioLogado();
            $audUsuarioId = (int) ($usuarioLogado['id'] ?? 0);
            $oldRow = [];
            try {
                $stOld = $pdo->prepare('SELECT * FROM produtos WHERE id = ? LIMIT 1');
                $stOld->execute([(int) $id]);
                $oldRow = $stOld->fetch(\PDO::FETCH_ASSOC) ?: [];
            } catch (\Throwable $e) {
                $oldRow = [];
            }

            $perfil = $this->getSessionPerfil();
            $repId = $this->getSessionUserId();
            $repEmail = $this->getSessionUserEmail();

            $this->requireProdutoOwnerIfRepresentante($pdo, (int) $id);
            
            $price = $this->parseMoneyToDb($request->getParam('price'));
            $costPrice = $this->parseMoneyToDb($request->getParam('cost_price'));
            $salePrice = $this->parseMoneyToDb($request->getParam('sale_price'));

            if ($perfil === 'representante' && trim((string) $costPrice) === '') {
                throw new \Exception('Preço de custo (USD) é obrigatório para representante.');
            }
            
            // Validar categoria se fornecida
            $categoryId = $request->getParam('category_id');
            if (!empty($categoryId)) {
                $stmtCat = $pdo->prepare("SELECT id FROM categorias WHERE id = ?");
                $stmtCat->execute([$categoryId]);
                if (!$stmtCat->fetch()) {
                    throw new \Exception("Categoria selecionada não existe");
                }
            } else {
                $categoryId = null;
            }
            
            $lojaParam = $request->getParam('loja');
            $lojaId = is_numeric($lojaParam) ? (int) $lojaParam : 0;
            $lojaSlug = $lojaParam;
            if ($lojaId > 0) {
                try {
                    $stmtT = $pdo->query("SHOW TABLES LIKE 'lojas'");
                    if ($stmtT && $stmtT->fetchColumn()) {
                        $stmtL = $pdo->prepare('SELECT slug FROM lojas WHERE id = :id LIMIT 1');
                        $stmtL->execute([':id' => $lojaId]);
                        $tmpSlug = $stmtL->fetchColumn();
                        if ($tmpSlug !== false && (string) $tmpSlug !== '') {
                            $lojaSlug = (string) $tmpSlug;
                        }
                    }
                } catch (\Exception $e) {
                }
            }

            $skuVal = trim((string) $request->getParam('sku'));
            $skuVal = ($skuVal !== '') ? $skuVal : null;

            $stmt = $pdo->prepare("
                UPDATE produtos SET 
                    name = ?, sku = ?, loja = ?, ncm = ?, description = ?, short_description = ?, category_id = ?, 
                    price = ?, cost_price = ?, sale_price = ?, stock = ?, min_stock = ?, weight = ?, 
                    status = ?, active = ?, featured = ?, updated_at = NOW()
                WHERE id = ?
            ");
            
            $stmt->execute([
                $request->getParam('name'),
                $skuVal,
                $lojaSlug,
                $request->getParam('ncm'),
                $request->getParam('description'),
                $request->getParam('short_description'),
                $categoryId,
                $price,
                $costPrice,
                $salePrice,
                $request->getParam('stock') ?: 0,
                $request->getParam('min_stock') ?: 0,
                $this->parseMoneyToDb($request->getParam('weight')),
                $request->getParam('status'),
                (strtolower(trim((string) $request->getParam('status'))) === 'archived' ? 0 : ($request->getParam('active') ?: 0)),
                $request->getParam('featured') ?: 0,
                $id
            ]);

            if (in_array('loja_id', $cols, true) && $lojaId > 0) {
                $stmtLojaId = $pdo->prepare('UPDATE produtos SET loja_id = ? WHERE id = ?');
                $stmtLojaId->execute([$lojaId, $id]);
            }

            if (in_array('clube_ativo', $cols, true)) {
                $stmtClube = $pdo->prepare('UPDATE produtos SET clube_ativo = ? WHERE id = ?');
                $stmtClube->execute([(int) ($request->getParam('clube_ativo') ?: 0), (int) $id]);
            }

            if (in_array('elegivel_oferta_gratis', $cols, true)) {
                $stmtOferta = $pdo->prepare('UPDATE produtos SET elegivel_oferta_gratis = ? WHERE id = ?');
                $stmtOferta->execute([(int) ($request->getParam('elegivel_oferta_gratis') ?: 0), (int) $id]);
            }

            if (in_array('sale_price_expires', $cols, true)) {
                $salePriceExpiresRaw = trim((string) $request->getParam('sale_price_expires', ''));
                $salePriceExpiresVal = null;
                if ($salePriceExpiresRaw !== '') {
                    $dt = \DateTime::createFromFormat('Y-m-d\TH:i', $salePriceExpiresRaw);
                    if ($dt) $salePriceExpiresVal = $dt->format('Y-m-d H:i:59');
                }
                $stmtExpires = $pdo->prepare('UPDATE produtos SET sale_price_expires = ? WHERE id = ?');
                $stmtExpires->execute([$salePriceExpiresVal, (int) $id]);
            }

            if (in_array('oculto', $cols, true)) {
                $stmtOculto = $pdo->prepare('UPDATE produtos SET oculto = ? WHERE id = ?');
                $stmtOculto->execute([(int) ($request->getParam('oculto') ?: 0), (int) $id]);
            }

            if (in_array('outlet', $cols, true)) {
                $stmtOutlet = $pdo->prepare('UPDATE produtos SET outlet = ? WHERE id = ?');
                $stmtOutlet->execute([(int) ($request->getParam('outlet') ?: 0), (int) $id]);
            }

            if (in_array('venda_sob_demanda', $cols, true)) {
                $stmtSobDemanda = $pdo->prepare('UPDATE produtos SET venda_sob_demanda = ? WHERE id = ?');
                $stmtSobDemanda->execute([(int) ($request->getParam('venda_sob_demanda') ?: 0), (int) $id]);
            }

            if (in_array('imposto_local_percent', $cols, true)) {
                $impostoLocalVal = (float) str_replace(',', '.', (string) ($request->getParam('imposto_local_percent') ?: '0'));
                if ($impostoLocalVal < 0) $impostoLocalVal = 0;
                if ($impostoLocalVal > 99) $impostoLocalVal = 99;
                $stmtImpLocal = $pdo->prepare('UPDATE produtos SET imposto_local_percent = ? WHERE id = ?');
                $stmtImpLocal->execute([$impostoLocalVal, (int) $id]);
            }

            if ($perfil === 'representante') {
                if (in_array('moeda', $cols, true)) {
                    $pdo->prepare('UPDATE produtos SET moeda = ? WHERE id = ?')->execute(['USD', (int) $id]);
                }
                if (in_array('currency', $cols, true)) {
                    $pdo->prepare('UPDATE produtos SET currency = ? WHERE id = ?')->execute(['USD', (int) $id]);
                }
                if (in_array('representante_id', $cols, true)) {
                    $pdo->prepare('UPDATE produtos SET representante_id = ? WHERE id = ?')->execute([(int) $repId, (int) $id]);
                }
                if (in_array('representante_email', $cols, true)) {
                    $pdo->prepare('UPDATE produtos SET representante_email = ? WHERE id = ?')->execute([(string) $repEmail, (int) $id]);
                }
            }

            $rowsUpdated = $stmt->rowCount();
            $stmtWarnings = $pdo->query('SHOW WARNINGS');
            $warnings = $stmtWarnings ? $stmtWarnings->fetchAll(\PDO::FETCH_ASSOC) : [];

            // Atualizar foto de capa (se enviada)
            if (isset($_FILES['capa']) && !empty($_FILES['capa']['name']) && ($_FILES['capa']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
                $uploadDir = $this->getProdutoUploadsDir();
                $webDir = '/uploads/produtos/';
                $this->ensureDir($uploadDir);

                $name = $_FILES['capa']['name'];
                $fileName = preg_replace('/[^A-Za-z0-9\-_\.]/', '', $name);
                $fileName = time() . '_' . $fileName;
                $filePath = $uploadDir . $fileName;
                $webPath = $webDir . $fileName;

                if (move_uploaded_file($_FILES['capa']['tmp_name'], $filePath)) {
                    $stmtCover = $pdo->prepare('UPDATE produtos SET foto_principal = ? WHERE id = ?');
                    $stmtCover->execute([$webPath, $id]);
                }
            }
            
            // Processar novas imagens
            if (isset($_FILES['imagens'])) {
                $uploadDir = $this->getProdutoUploadsDir();
                $webDir = '/uploads/produtos/';
                $this->ensureDir($uploadDir);
                
                foreach ($_FILES['imagens']['name'] as $key => $name) {
                    if ($_FILES['imagens']['error'][$key] === 0) {
                        // Limpar nome do arquivo
                        $fileName = preg_replace('/[^A-Za-z0-9\-_\.]/', '', $name);
                        $fileName = time() . '_' . $fileName;
                        
                        $filePath = $uploadDir . $fileName;
                        $webPath = $webDir . $fileName;
                        
                        if (move_uploaded_file($_FILES['imagens']['tmp_name'][$key], $filePath)) {
                            $stmt = $pdo->prepare("
                                INSERT INTO produto_fotos (produto_id, nome_arquivo, arquivo_original, principal, ordem)
                                VALUES (?, ?, ?, ?, ?)
                            ");
                            $stmt->execute([
                                $id,
                                $webPath,
                                $name,
                                0, // Galeria: não é principal
                                $key
                            ]);
                        }
                    }
                }
            }
            
            $pdo->commit();

            // Auditoria: registrar diferenças principais (não bloquear o fluxo)
            try {
                $newRow = [];
                try {
                    $stNew = $pdo->prepare('SELECT * FROM produtos WHERE id = ? LIMIT 1');
                    $stNew->execute([(int) $id]);
                    $newRow = $stNew->fetch(\PDO::FETCH_ASSOC) ?: [];
                } catch (\Throwable $e) {
                    $newRow = [];
                }

                $keys = ['name','sku','loja','ncm','description','short_description','category_id','price','cost_price','sale_price','stock','min_stock','weight','status','active','featured','foto_principal','loja_id','clube_ativo','moeda','currency','representante_id','representante_email','oculto','outlet','venda_sob_demanda'];
                $oldPick = [];
                $newPick = [];
                foreach ($keys as $k) {
                    if (is_array($oldRow) && array_key_exists($k, $oldRow)) $oldPick[$k] = $oldRow[$k];
                    if (is_array($newRow) && array_key_exists($k, $newRow)) $newPick[$k] = $newRow[$k];
                }

                $auth->registrarLogAuditoria($audUsuarioId > 0 ? $audUsuarioId : null, 'produto_atualizado', 'produtos', (int) $id, $oldPick, $newPick);
            } catch (\Throwable $e) {
            }

            if ($request->getParam('debug_loja')) {
                $stmtCol = $pdo->query("SHOW COLUMNS FROM produtos LIKE 'loja'");
                $colInfo = $stmtCol ? $stmtCol->fetch(\PDO::FETCH_ASSOC) : null;

                $stmtCheck = $pdo->prepare('SELECT loja FROM produtos WHERE id = ?');
                $stmtCheck->execute([$id]);
                $dbRow = $stmtCheck->fetch(\PDO::FETCH_ASSOC);

                echo '<pre style="padding:12px;background:#fff;border:1px solid #ddd;max-width:100%;overflow:auto">';
                var_dump([
                    'produto_id' => (int) $id,
                    'loja_post' => $request->getParam('loja'),
                    'update_rowCount' => (int) $rowsUpdated,
                    'loja_db' => $dbRow['loja'] ?? null,
                    'loja_column' => $colInfo,
                    'sql_warnings' => $warnings,
                ]);
                echo '</pre>';
                exit;
            }

            if ($perfil === 'representante') {
                header('Location: /admin/representante/produtos?success=2');
            } else {
                header('Location: /admin/produtos?success=2');
            }
            exit;
            
        } catch (\Exception $e) {
            if (isset($pdo)) $pdo->rollBack();
            echo '<div class="alert alert-danger">' . __('admin.products.error_label', 'Erro:') . ' ' . $e->getMessage() . '</div>';
            exit;
        }
    }

    public function salvarAtributosVariacoes(Request $request, $id = null) {
        $auth = new AuthService();
        $auth->requerPerfis(['admin', 'vendedor', 'suporte', 'representante']);
        $produtoId = (int) ($id ?? $request->getParam('id'));
        if ($produtoId <= 0) {
            header('Location: /admin/produtos');
            exit;
        }

        $tipoIds = $request->getParam('tipo_ids', []);
        if (!is_array($tipoIds)) $tipoIds = [];
        $tipoIds = array_values(array_unique(array_map('intval', $tipoIds)));

        $opcoes = $request->getParam('opcoes', []);
        if (!is_array($opcoes)) $opcoes = [];

        try {
            $pdo = \Config\Database::getConnection();

            $this->requireProdutoOwnerIfRepresentante($pdo, (int) $produtoId);
            if (!$this->tableExists($pdo, 'produto_atributos')) {
                $_SESSION['message'] = __('admin.products.flash_variation_tables_not_found', 'Tabelas de variações não encontradas. Rode a migration 061.');
                $_SESSION['message_type'] = 'warning';
                header('Location: /admin/produtos/editar/' . $produtoId);
                exit;
            }

            $pdo->beginTransaction();
            $stmtDel = $pdo->prepare('DELETE FROM produto_atributos WHERE produto_id = :pid');
            $stmtDel->execute([':pid' => $produtoId]);

            if ($this->tableExists($pdo, 'produto_atributo_opcoes')) {
                $pdo->prepare('DELETE FROM produto_atributo_opcoes WHERE produto_id = :pid')->execute([':pid' => $produtoId]);
            }

            if (!empty($tipoIds)) {
                $stmtIns = $pdo->prepare('INSERT INTO produto_atributos (produto_id, tipo_id, created_at, updated_at) VALUES (:pid, :tid, NOW(), NOW())');
                foreach ($tipoIds as $tid) {
                    if ($tid <= 0) continue;
                    $stmtIns->execute([':pid' => $produtoId, ':tid' => $tid]);
                }
            }

            if ($this->tableExists($pdo, 'produto_atributo_opcoes') && !empty($opcoes)) {
                $stmtInsOp = $pdo->prepare('INSERT IGNORE INTO produto_atributo_opcoes (produto_id, tipo_id, opcao_id, created_at) VALUES (:pid, :tid, :oid, NOW())');
                foreach ($opcoes as $tid => $list) {
                    $tid = (int) $tid;
                    if ($tid <= 0) continue;
                    if (!is_array($list)) continue;
                    foreach ($list as $oid) {
                        $oid = (int) $oid;
                        if ($oid <= 0) continue;
                        $stmtInsOp->execute([':pid' => $produtoId, ':tid' => $tid, ':oid' => $oid]);
                    }
                }
            }

            $pdo->commit();
            $_SESSION['message'] = __('admin.products.flash_attributes_saved', 'Atributos/Opções salvos.');
            $_SESSION['message_type'] = 'success';
        } catch (\Exception $e) {
            if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
            $_SESSION['message'] = __('admin.products.flash_error_save_attributes', 'Erro ao salvar atributos.');
            $_SESSION['message_type'] = 'danger';
        }

        header('Location: /admin/produtos/editar/' . $produtoId);
        exit;
    }

    public function salvarVariacoes(Request $request, $id = null) {
        $auth = new AuthService();
        $auth->requerPerfis(['admin', 'vendedor', 'suporte', 'representante']);
        $produtoId = (int) ($id ?? $request->getParam('id'));
        if ($produtoId <= 0) {
            header('Location: /admin/produtos');
            exit;
        }

        $stocks = $request->getParam('variacao_stock', []);
        if (!is_array($stocks)) $stocks = [];

        $prices = $request->getParam('variacao_price_override', []);
        if (!is_array($prices)) $prices = [];

        $ativos = $request->getParam('variacao_ativo', []);
        if (!is_array($ativos)) $ativos = [];

        try {
            $pdo = \Config\Database::getConnection();
            $this->requireProdutoOwnerIfRepresentante($pdo, (int) $produtoId);
            if (!$this->tableExists($pdo, 'produto_variacoes')) {
                throw new \Exception('Tabelas de variações não encontradas');
            }

            $pdo->beginTransaction();
            $stmt = $pdo->prepare('UPDATE produto_variacoes SET stock = :st, price_override = :po, ativo = :at, updated_at = NOW() WHERE id = :vid AND produto_id = :pid');

            $varIds = [];
            foreach ($stocks as $k => $_) {
                $vid = (int) $k;
                if ($vid > 0) $varIds[$vid] = true;
            }
            foreach ($prices as $k => $_) {
                $vid = (int) $k;
                if ($vid > 0) $varIds[$vid] = true;
            }
            foreach ($ativos as $k => $_) {
                $vid = (int) $k;
                if ($vid > 0) $varIds[$vid] = true;
            }

            foreach (array_keys($varIds) as $vid) {
                $stock = (int) ($stocks[$vid] ?? 0);
                $poRaw = trim((string) ($prices[$vid] ?? ''));
                $po = ($poRaw !== '') ? $this->parseMoneyToDb($poRaw) : null;

                $ativo = 0;
                if (array_key_exists($vid, $ativos)) {
                    $ativo = ((string) $ativos[$vid] === '1' || (int) $ativos[$vid] === 1) ? 1 : 0;
                }

                $stmt->bindValue(':st', $stock, \PDO::PARAM_INT);
                if ($po === null) {
                    $stmt->bindValue(':po', null, \PDO::PARAM_NULL);
                } else {
                    $stmt->bindValue(':po', $po);
                }
                $stmt->bindValue(':at', $ativo, \PDO::PARAM_INT);
                $stmt->bindValue(':vid', $vid, \PDO::PARAM_INT);
                $stmt->bindValue(':pid', $produtoId, \PDO::PARAM_INT);
                $stmt->execute();
            }

            $pdo->commit();
            $_SESSION['message'] = __('admin.products.flash_variations_updated', 'Variações atualizadas.');
            $_SESSION['message_type'] = 'success';
        } catch (\Exception $e) {
            if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
            $_SESSION['message'] = __('admin.products.flash_error_update_variations', 'Erro ao atualizar variações.');
            $_SESSION['message_type'] = 'danger';
        }

        header('Location: /admin/produtos/editar/' . $produtoId);
        exit;
    }

    public function apagarVariacoes(Request $request, $id = null) {
        $auth = new AuthService();
        $auth->requerPerfis(['admin', 'vendedor', 'suporte', 'representante']);
        $produtoId = (int) ($id ?? $request->getParam('id'));
        try {
            $pdo = \Config\Database::getConnection();
            $this->requireProdutoOwnerIfRepresentante($pdo, (int) $produtoId);
            $pdo->beginTransaction();

            if (!$this->tableExists($pdo, 'produto_variacoes')) {
                throw new \Exception('Tabelas de variações não encontradas');
            }

            $stmtVarIds = $pdo->prepare('SELECT id FROM produto_variacoes WHERE produto_id = :pid');
            $stmtVarIds->execute([':pid' => $produtoId]);
            $ids = array_map('intval', $stmtVarIds->fetchAll(\PDO::FETCH_COLUMN) ?: []);
            if (!empty($ids)) {
                $in = implode(',', array_fill(0, count($ids), '?'));
                if ($this->tableExists($pdo, 'produto_variacao_fotos')) {
                    $pdo->prepare('DELETE FROM produto_variacao_fotos WHERE produto_variacao_id IN (' . $in . ')')->execute($ids);
                }
                if ($this->tableExists($pdo, 'produto_variacao_itens')) {
                    $pdo->prepare('DELETE FROM produto_variacao_itens WHERE produto_variacao_id IN (' . $in . ')')->execute($ids);
                }
            }

            $stmtDel = $pdo->prepare('DELETE FROM produto_variacoes WHERE produto_id = :pid');
            $stmtDel->execute([':pid' => $produtoId]);

            $pdo->commit();
            $_SESSION['message'] = __('admin.products.flash_variations_removed', 'Variações removidas.');
            $_SESSION['message_type'] = 'success';
        } catch (\Exception $e) {
            if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
            $_SESSION['message'] = 'Erro ao apagar variações.';
            $_SESSION['message_type'] = 'danger';
        }

        header('Location: /admin/produtos/editar/' . $produtoId);
        exit;
    }

    public function gerarVariacoes(Request $request, $id = null) {
        $auth = new AuthService();
        $auth->requerPerfis(['admin', 'vendedor', 'suporte', 'representante']);
        $produtoId = (int) ($id ?? $request->getParam('id'));
        $replace = (int) $request->getParam('replace', 0) === 1;

        try {
            $pdo = \Config\Database::getConnection();
            $this->requireProdutoOwnerIfRepresentante($pdo, (int) $produtoId);
            if (!$this->tableExists($pdo, 'produto_variacoes') || !$this->tableExists($pdo, 'produto_variacao_itens')) {
                throw new \Exception('Tabelas de variações não encontradas');
            }

            $opcoesPorTipo = $this->getProdutoOpcoesUsadasPorTipo($pdo, $produtoId);
            $tipoIds = array_keys($opcoesPorTipo);

            $tiposValidos = [];
            foreach ($tipoIds as $tid) {
                $list = array_values(array_unique(array_map('intval', $opcoesPorTipo[$tid] ?? [])));
                if (!empty($list)) {
                    $tiposValidos[(int) $tid] = $list;
                }
            }

            if (empty($tiposValidos)) {
                $_SESSION['message'] = 'Selecione opções nos atributos antes de gerar variações.';
                $_SESSION['message_type'] = 'warning';
                header('Location: /admin/produtos/editar/' . $produtoId);
                exit;
            }

            $pdo->beginTransaction();

            if ($replace) {
                $stmtVarIds = $pdo->prepare('SELECT id FROM produto_variacoes WHERE produto_id = :pid');
                $stmtVarIds->execute([':pid' => $produtoId]);
                $ids = array_map('intval', $stmtVarIds->fetchAll(\PDO::FETCH_COLUMN) ?: []);
                if (!empty($ids)) {
                    $in = implode(',', array_fill(0, count($ids), '?'));
                    if ($this->tableExists($pdo, 'produto_variacao_fotos')) {
                        $pdo->prepare('DELETE FROM produto_variacao_fotos WHERE produto_variacao_id IN (' . $in . ')')->execute($ids);
                    }
                    $pdo->prepare('DELETE FROM produto_variacao_itens WHERE produto_variacao_id IN (' . $in . ')')->execute($ids);
                }
                $pdo->prepare('DELETE FROM produto_variacoes WHERE produto_id = :pid')->execute([':pid' => $produtoId]);
            }

            $existingSignatures = $this->getProdutoVariacoesSignatures($pdo, $produtoId);

            $combinacoes = [[]];
            foreach ($tiposValidos as $tid => $opcoesIds) {
                $new = [];
                foreach ($combinacoes as $c) {
                    foreach ($opcoesIds as $oid) {
                        $tmp = $c;
                        $tmp[(int) $tid] = (int) $oid;
                        $new[] = $tmp;
                    }
                }
                $combinacoes = $new;
            }

            $stmtInsVar = $pdo->prepare('INSERT INTO produto_variacoes (produto_id, sku, price_override, stock, ativo, created_at, updated_at) VALUES (:pid, NULL, NULL, :stock, 1, NOW(), NOW())');
            $stmtInsItem = $pdo->prepare('INSERT INTO produto_variacao_itens (produto_variacao_id, tipo_id, opcao_id, created_at, updated_at) VALUES (:pvi, :tid, :oid, NOW(), NOW())');

            $created = 0;
            foreach ($combinacoes as $comb) {
                ksort($comb);
                $parts = [];
                foreach ($comb as $tid => $oid) {
                    $parts[] = $tid . ':' . $oid;
                }
                $sig = implode('|', $parts);
                if (isset($existingSignatures[$sig])) {
                    continue;
                }

                $stmtInsVar->execute([':pid' => $produtoId, ':stock' => 0]);
                $varId = (int) $pdo->lastInsertId();
                foreach ($comb as $tid => $oid) {
                    $stmtInsItem->execute([':pvi' => $varId, ':tid' => (int) $tid, ':oid' => (int) $oid]);
                }
                $created++;
            }

            $pdo->commit();
            $_SESSION['message'] = 'Variações geradas: ' . (int) $created;
            $_SESSION['message_type'] = 'success';
        } catch (\Exception $e) {
            if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
            $_SESSION['message'] = 'Erro ao gerar variações.';
            $_SESSION['message_type'] = 'danger';
        }

        header('Location: /admin/produtos/editar/' . $produtoId);
        exit;
    }

    public function criarVariacaoIndividual(Request $request, $id = null) {
        $auth = new AuthService();
        $auth->requerPerfis(['admin', 'vendedor', 'suporte', 'representante']);
        $produtoId = (int) ($id ?? $request->getParam('id'));
        try {
            $pdo = \Config\Database::getConnection();
            $this->requireProdutoOwnerIfRepresentante($pdo, (int) $produtoId);
            if (!$this->tableExists($pdo, 'produto_variacoes')) {
                throw new \Exception('Tabelas de variações não encontradas');
            }

            $stock = (int) $request->getParam('stock', 0);
            $priceOverrideRaw = trim((string) $request->getParam('price_override', ''));
            $priceOverride = $priceOverrideRaw !== '' ? $this->parseMoneyToDb($priceOverrideRaw) : null;

            $stmt = $pdo->prepare('INSERT INTO produto_variacoes (produto_id, sku, price_override, stock, ativo, created_at, updated_at) VALUES (:pid, NULL, :po, :st, 1, NOW(), NOW())');
            $stmt->bindValue(':pid', $produtoId, \PDO::PARAM_INT);
            if ($priceOverride === null || $priceOverride === '') {
                $stmt->bindValue(':po', null, \PDO::PARAM_NULL);
            } else {
                $stmt->bindValue(':po', $priceOverride);
            }
            $stmt->bindValue(':st', $stock, \PDO::PARAM_INT);
            $stmt->execute();

            $_SESSION['message'] = 'Variação criada.';
            $_SESSION['message_type'] = 'success';
        } catch (\Exception $e) {
            $_SESSION['message'] = 'Erro ao criar variação.';
            $_SESSION['message_type'] = 'danger';
        }

        header('Location: /admin/produtos/editar/' . $produtoId);
        exit;
    }

    private function tableExists(\PDO $pdo, string $table): bool {
        try {
            $st = $pdo->prepare('SHOW TABLES LIKE ?');
            $st->execute([$table]);
            return (bool) $st->fetchColumn();
        } catch (\Exception $e) {
            return false;
        }
    }

    private function getVariacaoTipos(\PDO $pdo): array {
        try {
            $stmt = $pdo->query('SELECT * FROM variacao_tipos WHERE ativo = 1 ORDER BY nome ASC');
            return $stmt ? ($stmt->fetchAll(\PDO::FETCH_ASSOC) ?: []) : [];
        } catch (\Exception $e) {
            return [];
        }
    }

    private function getVariacaoOpcoesPorTipo(\PDO $pdo): array {
        $map = [];
        try {
            $stmt = $pdo->query('SELECT * FROM variacao_opcoes WHERE ativo = 1 ORDER BY tipo_id ASC, ordem ASC, valor ASC');
            $rows = $stmt ? ($stmt->fetchAll(\PDO::FETCH_ASSOC) ?: []) : [];
            foreach ($rows as $r) {
                $tid = (int) ($r['tipo_id'] ?? 0);
                if ($tid <= 0) continue;
                if (!isset($map[$tid])) $map[$tid] = [];
                $map[$tid][] = $r;
            }
        } catch (\Exception $e) {
            $map = [];
        }
        return $map;
    }

    private function getProdutoAtributos(\PDO $pdo, int $produtoId): array {
        try {
            $stmt = $pdo->prepare('SELECT tipo_id FROM produto_atributos WHERE produto_id = :pid');
            $stmt->execute([':pid' => $produtoId]);
            $ids = $stmt->fetchAll(\PDO::FETCH_COLUMN) ?: [];
            return array_values(array_unique(array_map('intval', $ids)));
        } catch (\Exception $e) {
            return [];
        }
    }

    private function getProdutoOpcoesUsadasPorTipo(\PDO $pdo, int $produtoId): array {
        $map = [];
        try {
            if ($this->tableExists($pdo, 'produto_atributo_opcoes')) {
                $stmt = $pdo->prepare('SELECT tipo_id, opcao_id FROM produto_atributo_opcoes WHERE produto_id = :pid');
                $stmt->execute([':pid' => $produtoId]);
                $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];
                foreach ($rows as $r) {
                    $tid = (int) ($r['tipo_id'] ?? 0);
                    $oid = (int) ($r['opcao_id'] ?? 0);
                    if ($tid <= 0 || $oid <= 0) continue;
                    if (!isset($map[$tid])) $map[$tid] = [];
                    $map[$tid][$oid] = true;
                }
                foreach ($map as $tid => $set) {
                    $map[$tid] = array_map('intval', array_keys($set));
                }
                if (!empty($map)) {
                    return $map;
                }
            }

            // Fallback: deduzir opções a partir das variações existentes
            $stmt = $pdo->prepare('
                SELECT pvi.tipo_id, pvi.opcao_id
                FROM produto_variacao_itens pvi
                INNER JOIN produto_variacoes pv ON pv.id = pvi.produto_variacao_id
                WHERE pv.produto_id = :pid
            ');
            $stmt->execute([':pid' => $produtoId]);
            $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];
            foreach ($rows as $r) {
                $tid = (int) ($r['tipo_id'] ?? 0);
                $oid = (int) ($r['opcao_id'] ?? 0);
                if ($tid <= 0 || $oid <= 0) continue;
                if (!isset($map[$tid])) $map[$tid] = [];
                $map[$tid][$oid] = true;
            }
            foreach ($map as $tid => $set) {
                $map[$tid] = array_map('intval', array_keys($set));
            }
        } catch (\Exception $e) {
            $map = [];
        }
        return $map;
    }

    private function getProdutoVariacoesSignatures(\PDO $pdo, int $produtoId): array {
        $sigs = [];
        try {
            $stmt = $pdo->prepare('
                SELECT pv.id AS variacao_id, pvi.tipo_id, pvi.opcao_id
                FROM produto_variacoes pv
                LEFT JOIN produto_variacao_itens pvi ON pvi.produto_variacao_id = pv.id
                WHERE pv.produto_id = :pid
                ORDER BY pv.id ASC
            ');
            $stmt->execute([':pid' => $produtoId]);
            $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];
            $tmp = [];
            foreach ($rows as $r) {
                $vid = (int) ($r['variacao_id'] ?? 0);
                $tid = (int) ($r['tipo_id'] ?? 0);
                $oid = (int) ($r['opcao_id'] ?? 0);
                if ($vid <= 0) continue;
                if (!isset($tmp[$vid])) $tmp[$vid] = [];
                if ($tid > 0 && $oid > 0) {
                    $tmp[$vid][$tid] = $oid;
                }
            }
            foreach ($tmp as $vid => $comb) {
                ksort($comb);
                $parts = [];
                foreach ($comb as $tid => $oid) {
                    $parts[] = $tid . ':' . $oid;
                }
                $sig = implode('|', $parts);
                if ($sig !== '') {
                    $sigs[$sig] = true;
                }
            }
        } catch (\Exception $e) {
            $sigs = [];
        }
        return $sigs;
    }

    private function getProdutoVariacoesComDescricao(\PDO $pdo, int $produtoId): array {
        try {
            $stmt = $pdo->prepare('SELECT * FROM produto_variacoes WHERE produto_id = :pid ORDER BY id ASC');
            $stmt->execute([':pid' => $produtoId]);
            $vars = $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];
            if (empty($vars)) return [];

            $ids = array_map(fn($v) => (int) ($v['id'] ?? 0), $vars);
            $ids = array_values(array_filter($ids, fn($v) => $v > 0));
            if (empty($ids)) return $vars;

            $in = implode(',', array_fill(0, count($ids), '?'));
            $sql = '
                SELECT pvi.produto_variacao_id, vt.nome AS tipo_nome, vo.valor AS opcao_valor
                FROM produto_variacao_itens pvi
                INNER JOIN variacao_tipos vt ON vt.id = pvi.tipo_id
                INNER JOIN variacao_opcoes vo ON vo.id = pvi.opcao_id
                WHERE pvi.produto_variacao_id IN (' . $in . ')
                ORDER BY pvi.produto_variacao_id ASC, vt.nome ASC, vo.valor ASC
            ';
            $st = $pdo->prepare($sql);
            $st->execute($ids);
            $rows = $st->fetchAll(\PDO::FETCH_ASSOC) ?: [];

            $map = [];
            foreach ($rows as $r) {
                $vid = (int) ($r['produto_variacao_id'] ?? 0);
                $tn = (string) ($r['tipo_nome'] ?? '');
                $ov = (string) ($r['opcao_valor'] ?? '');
                if ($vid <= 0) continue;
                if (!isset($map[$vid])) $map[$vid] = [];
                $map[$vid][] = $tn . '=' . $ov;
            }

            foreach ($vars as &$v) {
                $vid = (int) ($v['id'] ?? 0);
                $desc = '';
                if ($vid > 0 && !empty($map[$vid])) {
                    $desc = implode(' / ', $map[$vid]);
                }
                $v['descricao'] = $desc;
            }
            unset($v);

            return $vars;
        } catch (\Exception $e) {
            return [];
        }
    }

    public function uploadCapa(Request $request, $id = null) {
        $auth = new AuthService();
        $auth->requerPerfis(['admin', 'vendedor', 'suporte', 'representante']);
        $id = (int) ($id ?? $request->getParam('id'));
        try {
            $pdo = \Config\Database::getConnection();
            $this->requireProdutoOwnerIfRepresentante($pdo, (int) $id);
            $pdo->beginTransaction();

            if (isset($_FILES['capa']) && !empty($_FILES['capa']['name']) && ($_FILES['capa']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
                $uploadDir = $this->getProdutoUploadsDir();
                $webDir = '/uploads/produtos/';
                $this->ensureDir($uploadDir);

                $name = $_FILES['capa']['name'];
                $fileName = preg_replace('/[^A-Za-z0-9\-_\.]/', '', $name);
                $fileName = time() . '_' . $fileName;
                $filePath = $uploadDir . $fileName;
                $webPath = $webDir . $fileName;

                if (!move_uploaded_file($_FILES['capa']['tmp_name'], $filePath)) {
                    throw new \Exception('Erro ao fazer upload da capa');
                }

                $stmtCover = $pdo->prepare('UPDATE produtos SET foto_principal = ? WHERE id = ?');
                $stmtCover->execute([$webPath, $id]);
            }

            $pdo->commit();
            $isAjax = (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest') || (strpos((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') !== false);
            if ($isAjax) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => true, 'url' => isset($webPath) ? Url::absolute($webPath) : null]);
                exit;
            }

            header('Location: /admin/produtos/editar/' . $id);
            exit;
        } catch (\Exception $e) {
            if (isset($pdo) && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $isAjax = (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest') || (strpos((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') !== false);
            if ($isAjax) {
                http_response_code(400);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => false, 'message' => $e->getMessage()]);
                exit;
            }

            echo '<div class="alert alert-danger">' . __('admin.products.error_label', 'Erro:') . ' ' . $e->getMessage() . '</div>';
            exit;
        }
    }

    public function uploadGaleria(Request $request, $id = null) {
        $auth = new AuthService();
        $auth->requerPerfis(['admin', 'vendedor', 'suporte', 'representante']);
        $id = (int) ($id ?? $request->getParam('id'));
        try {
            $pdo = \Config\Database::getConnection();
            $this->requireProdutoOwnerIfRepresentante($pdo, (int) $id);
            $pdo->beginTransaction();

            $inserted = [];

            if (isset($_FILES['imagens']) && !empty($_FILES['imagens']['name'][0])) {
                $uploadDir = $this->getProdutoUploadsDir();
                $webDir = '/uploads/produtos/';
                $this->ensureDir($uploadDir);

                foreach ($_FILES['imagens']['name'] as $key => $name) {
                    if (($_FILES['imagens']['error'][$key] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                        continue;
                    }

                    $fileName = preg_replace('/[^A-Za-z0-9\-_\.]/', '', (string) $name);
                    $fileName = time() . '_' . $fileName;
                    $filePath = $uploadDir . $fileName;
                    $webPath = $webDir . $fileName;

                    if (!move_uploaded_file($_FILES['imagens']['tmp_name'][$key], $filePath)) {
                        continue;
                    }

                    $stmt = $pdo->prepare('
                        INSERT INTO produto_fotos (produto_id, nome_arquivo, arquivo_original, principal, ordem)
                        VALUES (?, ?, ?, ?, ?)
                    ');
                    $stmt->execute([
                        $id,
                        $webPath,
                        $name,
                        0,
                        (int) $key
                    ]);

                    $insertId = (int) $pdo->lastInsertId();
                    $inserted[] = ['id' => $insertId, 'url' => Url::absolute($webPath)];
                }
            }

            $pdo->commit();
            $isAjax = (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest') || (strpos((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') !== false);
            if ($isAjax) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => true, 'fotos' => $inserted]);
                exit;
            }

            header('Location: /admin/produtos/editar/' . $id);
            exit;
        } catch (\Exception $e) {
            if (isset($pdo) && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $isAjax = (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest') || (strpos((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') !== false);
            if ($isAjax) {
                http_response_code(400);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => false, 'message' => $e->getMessage()]);
                exit;
            }

            echo '<div class="alert alert-danger">' . __('admin.products.error_label', 'Erro:') . ' ' . $e->getMessage() . '</div>';
            exit;
        }
    }
    
    public function removerFoto(Request $request, $fotoId = null) {
        $auth = new AuthService();
        $auth->requerPerfis(['admin', 'vendedor', 'suporte', 'representante']);
        $fotoId = $fotoId ?? $request->getParam('id');
        try {
            $pdo = \Config\Database::getConnection();
            
            $stmt = $pdo->prepare("SELECT id, produto_id, nome_arquivo FROM produto_fotos WHERE id = ? LIMIT 1");
            $stmt->execute([$fotoId]);
            $foto = $stmt->fetch(\PDO::FETCH_ASSOC);
            
            if ($foto) {
                $this->requireProdutoOwnerIfRepresentante($pdo, (int) ($foto['produto_id'] ?? 0));
                // Remover arquivo físico
                $filePath = $_SERVER['DOCUMENT_ROOT'] . '/' . ltrim($foto['nome_arquivo'], '/');
                if (file_exists($filePath)) {
                    unlink($filePath);
                }
                
                // Remover do banco
                $stmt = $pdo->prepare("DELETE FROM produto_fotos WHERE id = ?");
                $stmt->execute([$fotoId]);
                
                if ($this->isAjaxRequest()) {
                    header('Content-Type: application/json');
                    echo json_encode(['success' => true]);
                } else {
                    header('Location: ' . ($_SERVER['HTTP_REFERER'] ?? '/admin/produtos'));
                }
            } else {
                if ($this->isAjaxRequest()) {
                    header('Content-Type: application/json');
                    echo json_encode(['success' => false, 'message' => 'Foto não encontrada']);
                } else {
                    header('Location: ' . ($_SERVER['HTTP_REFERER'] ?? '/admin/produtos'));
                }
            }
        } catch (\Exception $e) {
            if ($this->isAjaxRequest()) {
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'message' => $e->getMessage()]);
            } else {
                header('Location: ' . ($_SERVER['HTTP_REFERER'] ?? '/admin/produtos'));
            }
        }
        exit;
    }

    public function removerCapa(Request $request, $id = null) {
        $auth = new AuthService();
        $auth->requerPerfis(['admin', 'vendedor', 'suporte', 'representante']);
        $id = (int) ($id ?? $request->getParam('id'));
        try {
            $pdo = \Config\Database::getConnection();
            $this->requireProdutoOwnerIfRepresentante($pdo, (int) $id);
            $stmt = $pdo->prepare('SELECT foto_principal FROM produtos WHERE id = ?');
            $stmt->execute([$id]);
            $produto = $stmt->fetch(\PDO::FETCH_ASSOC);

            if ($produto && !empty($produto['foto_principal'])) {
                $filePath = $_SERVER['DOCUMENT_ROOT'] . '/' . ltrim((string) $produto['foto_principal'], '/');
                if (file_exists($filePath)) {
                    unlink($filePath);
                }
            }

            $stmt = $pdo->prepare('UPDATE produtos SET foto_principal = NULL WHERE id = ?');
            $stmt->execute([$id]);

            if ($this->isAjaxRequest()) {
                header('Content-Type: application/json');
                echo json_encode(['ok' => true]);
                exit;
            }

            header('Location: ' . ($_SERVER['HTTP_REFERER'] ?? ('/admin/produtos/editar/' . $id)));
            exit;
        } catch (\Exception $e) {
            if ($this->isAjaxRequest()) {
                header('Content-Type: application/json');
                echo json_encode(['ok' => false, 'message' => $e->getMessage()]);
                exit;
            }

            echo '<div class="alert alert-danger">' . __('admin.products.error_label', 'Erro:') . ' ' . $e->getMessage() . '</div>';
            exit;
        }
    }

    public function salvarOrdemGaleria(Request $request, $id = null) {
        $auth = new AuthService();
        $auth->requerPerfis(['admin', 'vendedor', 'suporte', 'representante']);
        $id = (int) ($id ?? $request->getParam('id'));
        $ordens = $request->getParam('ordens', []);
        try {
            $pdo = \Config\Database::getConnection();
            $this->requireProdutoOwnerIfRepresentante($pdo, (int) $id);
            $pdo->beginTransaction();

            if (is_array($ordens)) {
                foreach ($ordens as $fotoId => $ordem) {
                    $fotoId = (int) $fotoId;
                    $ordem = (int) $ordem;
                    if ($fotoId <= 0) {
                        continue;
                    }
                    $stmt = $pdo->prepare('UPDATE produto_fotos SET ordem = ? WHERE id = ? AND produto_id = ?');
                    $stmt->execute([$ordem, $fotoId, $id]);
                }
            }

            $pdo->commit();
            header('Location: ' . ($_SERVER['HTTP_REFERER'] ?? ('/admin/produtos/editar/' . $id)));
            exit;
        } catch (\Exception $e) {
            if (isset($pdo) && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            echo '<div class="alert alert-danger">' . __('admin.products.error_label', 'Erro:') . ' ' . $e->getMessage() . '</div>';
            exit;
        }
    }
    
    /**
     * Copia o arquivo de uma imagem de produto para um arquivo novo (mesma pasta) e devolve o
     * caminho web da cópia. Cada produto precisa do próprio arquivo: remover a foto de um
     * produto apaga o arquivo do disco, e isso não pode afetar o outro.
     * Imagens externas (URL de outro site) ou que não existem no disco mantêm a referência.
     */
    private function copiarArquivoImagemProduto(string $caminho, array &$arquivosCriados): string {
        $caminho = trim($caminho);
        if ($caminho === '') return $caminho;
        $web = $this->normalizeUploadsWebPath($caminho);
        if ($web === null) return $caminho;
        $origem = $this->resolveUploadsPublicPath($web);
        if ($origem === null || !is_file($origem)) return $caminho;

        $base = basename($origem);
        // Tira o prefixo de timestamp do upload original ("1731600000_0_foto.jpg" -> "foto.jpg")
        $base = (string) preg_replace('/^\d{9,}_(\d+_)?/', '', $base);
        $base = (string) preg_replace('/[^A-Za-z0-9\-_\.]/', '', $base);
        if ($base === '' || $base === '.') $base = 'foto.jpg';
        if (strlen($base) > 150) $base = substr($base, -150);
        $novoNome = time() . '_' . bin2hex(random_bytes(3)) . '_' . $base;
        $destino = dirname($origem) . '/' . $novoNome;
        if (!@copy($origem, $destino)) {
            throw new \Exception('Falha ao copiar a imagem ' . basename($origem));
        }
        $arquivosCriados[] = $destino;
        return rtrim(str_replace('\\', '/', dirname($web)), '/') . '/' . $novoNome;
    }

    /**
     * Copia as linhas de $tabela onde $fkCol = $deId para $paraId. $ajuste pode alterar a linha
     * (ou devolver null para pular). Retorna o mapa id antigo => id novo.
     */
    private function duplicarLinhasProduto(\PDO $pdo, string $tabela, string $fkCol, int $deId, int $paraId, ?callable $ajuste = null): array {
        if (!$this->tableExists($pdo, $tabela)) return [];
        $cols = $this->getTableColumns($pdo, $tabela);
        if (!in_array($fkCol, $cols, true)) return [];
        $temId = in_array('id', $cols, true);
        $st = $pdo->prepare('SELECT * FROM `' . $tabela . '` WHERE `' . $fkCol . '` = ?' . ($temId ? ' ORDER BY id ASC' : ''));
        $st->execute([$deId]);
        $agora = date('Y-m-d H:i:s');
        $mapa = [];
        foreach ($st->fetchAll(\PDO::FETCH_ASSOC) ?: [] as $linha) {
            $idAntigo = (int) ($linha['id'] ?? 0);
            unset($linha['id']);
            $linha[$fkCol] = $paraId;
            if (array_key_exists('created_at', $linha)) $linha['created_at'] = $agora;
            if (array_key_exists('updated_at', $linha)) $linha['updated_at'] = $agora;
            if ($ajuste !== null) {
                $linha = $ajuste($linha);
                if ($linha === null) continue;
            }
            $colsIns = array_keys($linha);
            $sql = 'INSERT INTO `' . $tabela . '` (`' . implode('`, `', $colsIns) . '`) VALUES (' . implode(', ', array_fill(0, count($colsIns), '?')) . ')';
            $pdo->prepare($sql)->execute(array_values($linha));
            if ($temId) $mapa[$idAntigo] = (int) $pdo->lastInsertId();
        }
        return $mapa;
    }

    /**
     * Duplicar produto: cria uma cópia completa (dados, capa e galeria com arquivos próprios,
     * atributos, variações com fotos, brindes, meta e descrição IA) como Rascunho + Inativo,
     * para não aparecer no site antes de ser revisada, e abre a edição da cópia.
     * POST /admin/produtos/duplicar/{id}
     */
    public function duplicar(Request $request, $id = null) {
        $auth = new AuthService();
        $auth->requerPerfis(['admin', 'vendedor', 'suporte']);
        $id = (int) ($id ?? $request->getParam('id'));

        if (!$auth->validarCSRF((string) $request->getParam('csrf_token', ''))) {
            http_response_code(403);
            echo '<div class="alert alert-danger">' . __('admin.products.invalid_csrf', 'Token de segurança inválido. Recarregue a página e tente de novo.') . '</div>';
            exit;
        }

        $arquivosCriados = [];
        $pdo = null;
        try {
            $pdo = \Config\Database::getConnection();
            $st = $pdo->prepare('SELECT * FROM produtos WHERE id = ? LIMIT 1');
            $st->execute([$id]);
            $original = $st->fetch(\PDO::FETCH_ASSOC);
            if (!$original) {
                throw new \Exception('Produto não encontrado');
            }

            $agora = date('Y-m-d H:i:s');
            $sufixo = ' ' . __('admin.products.copy_suffix', '(cópia)');
            $novo = $original;
            unset($novo['id']);
            foreach (['name', 'nome'] as $c) {
                if (array_key_exists($c, $novo) && trim((string) $novo[$c]) !== '') {
                    $novo[$c] = mb_substr(trim((string) $novo[$c]) . $sufixo, 0, 255, 'UTF-8');
                }
            }
            // SKU é usado como chave na importação de produtos: a cópia precisa de um SKU próprio
            if (array_key_exists('sku', $novo) && trim((string) $novo['sku']) !== '') {
                $baseSku = substr(trim((string) $novo['sku']), 0, 88) . '-COPIA';
                $skuNovo = $baseSku;
                $stSku = $pdo->prepare('SELECT 1 FROM produtos WHERE sku = ? LIMIT 1');
                for ($n = 2; $n < 100; $n++) {
                    $stSku->execute([$skuNovo]);
                    if (!$stSku->fetchColumn()) break;
                    $skuNovo = $baseSku . '-' . $n;
                }
                $novo['sku'] = $skuNovo;
            }
            if (array_key_exists('slug', $novo)) $novo['slug'] = null;
            // Fica fora do site até ser revisada e publicada
            if (array_key_exists('status', $novo)) $novo['status'] = 'draft';
            if (array_key_exists('active', $novo)) $novo['active'] = 0;
            if (array_key_exists('views', $novo)) $novo['views'] = 0;
            if (array_key_exists('published_at', $novo)) $novo['published_at'] = null;
            if (array_key_exists('created_at', $novo)) $novo['created_at'] = $agora;
            if (array_key_exists('updated_at', $novo)) $novo['updated_at'] = $agora;
            if (!empty($novo['foto_principal'])) {
                $novo['foto_principal'] = $this->copiarArquivoImagemProduto((string) $novo['foto_principal'], $arquivosCriados);
            }

            $pdo->beginTransaction();

            $colsIns = array_keys($novo);
            $sqlIns = 'INSERT INTO produtos (`' . implode('`, `', $colsIns) . '`) VALUES (' . implode(', ', array_fill(0, count($colsIns), '?')) . ')';
            $pdo->prepare($sqlIns)->execute(array_values($novo));
            $novoId = (int) $pdo->lastInsertId();
            if ($novoId <= 0) {
                throw new \Exception('Não foi possível criar a cópia do produto.');
            }

            $copiarFoto = function (array $linha) use (&$arquivosCriados) {
                if (!empty($linha['nome_arquivo'])) {
                    $linha['nome_arquivo'] = $this->copiarArquivoImagemProduto((string) $linha['nome_arquivo'], $arquivosCriados);
                }
                return $linha;
            };

            // Galeria
            $this->duplicarLinhasProduto($pdo, 'produto_fotos', 'produto_id', $id, $novoId, $copiarFoto);
            // Atributos e opções escolhidas
            $this->duplicarLinhasProduto($pdo, 'produto_atributos', 'produto_id', $id, $novoId);
            $this->duplicarLinhasProduto($pdo, 'produto_atributo_opcoes', 'produto_id', $id, $novoId);
            // Variações (combinações + fotos de cada variação)
            $mapaVariacoes = $this->duplicarLinhasProduto($pdo, 'produto_variacoes', 'produto_id', $id, $novoId);
            foreach ($mapaVariacoes as $varAntiga => $varNova) {
                if ($varAntiga <= 0 || $varNova <= 0) continue;
                $this->duplicarLinhasProduto($pdo, 'produto_variacao_itens', 'produto_variacao_id', $varAntiga, $varNova);
                $this->duplicarLinhasProduto($pdo, 'produto_variacao_fotos', 'produto_variacao_id', $varAntiga, $varNova, $copiarFoto);
            }
            // Brindes que este produto oferece
            $this->duplicarLinhasProduto($pdo, 'produto_brindes', 'produto_id', $id, $novoId);
            // Meta (sem os identificadores externos usados pela importação para achar o produto)
            $chavesExternas = ['ID', 'Id', 'id', 'product_id', 'produto_id', 'woo_id', 'external_id'];
            $this->duplicarLinhasProduto($pdo, 'produto_meta', 'produto_id', $id, $novoId, function (array $linha) use ($chavesExternas) {
                return in_array((string) ($linha['meta_key'] ?? ''), $chavesExternas, true) ? null : $linha;
            });
            // Descrição gerada por IA (a versão em inglês aparece na página do produto)
            $this->duplicarLinhasProduto($pdo, 'produto_descricoes_ia', 'produto_id', $id, $novoId);

            $pdo->commit();

            header('Location: /admin/produtos/editar/' . $novoId . '?duplicado=' . $id);
            exit;
        } catch (\Throwable $e) {
            if ($pdo instanceof \PDO && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            foreach ($arquivosCriados as $arq) {
                if (is_file($arq)) @unlink($arq);
            }
            error_log('[ADMIN-PRODUTO][duplicar] produto #' . $id . ': ' . $e->getMessage());
            echo '<div class="alert alert-danger">' . __('admin.products.duplicate_error', 'Não foi possível duplicar o produto:') . ' ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . '</div>';
            exit;
        }
    }

    public function excluir(Request $request, $id = null) {
        $auth = new AuthService();
        $auth->requerPerfis(['admin', 'vendedor', 'suporte', 'representante']);
        $id = $id ?? $request->getParam('id');

        $isAjax = (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
            || (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false)
            || (isset($_SERVER['CONTENT_TYPE']) && strpos($_SERVER['CONTENT_TYPE'], 'json') !== false);

        try {
            $pdo = \Config\Database::getConnection();
            $this->requireProdutoOwnerIfRepresentante($pdo, (int) $id);

            if ($this->produtoTemVendas($pdo, (int) $id)) {
                throw new \Exception('Não é possível excluir este produto porque ele já possui vendas. Você pode despublicar o produto.');
            }

            $pdo->beginTransaction();
            
            $stmt = $pdo->prepare("SELECT * FROM produtos WHERE id = ?");
            $stmt->execute([$id]);
            $produto = $stmt->fetch(\PDO::FETCH_ASSOC);
            
            if (!$produto) {
                throw new \Exception("Produto não encontrado");
            }
            
            $stmtFotos = $pdo->prepare("SELECT nome_arquivo FROM produto_fotos WHERE produto_id = ?");
            $stmtFotos->execute([$id]);
            $fotos = $stmtFotos->fetchAll(\PDO::FETCH_ASSOC);
            
            foreach ($fotos as $foto) {
                $filePath = $_SERVER['DOCUMENT_ROOT'] . '/' . ltrim($foto['nome_arquivo'], '/');
                if (file_exists($filePath)) {
                    unlink($filePath);
                }
            }
            
            $stmt = $pdo->prepare("DELETE FROM produto_fotos WHERE produto_id = ?");
            $stmt->execute([$id]);
            
            $stmt = $pdo->prepare("DELETE FROM produtos WHERE id = ?");
            $stmt->execute([$id]);
            
            $pdo->commit();

            if ($isAjax) {
                header('Content-Type: application/json');
                echo json_encode(['success' => true]);
                exit;
            }

            $perfil = $this->getSessionPerfil();
            header('Location: ' . ($perfil === 'representante' ? '/admin/representante/produtos?success=3' : '/admin/produtos?success=3'));
            exit;
            
        } catch (\Exception $e) {
            if (isset($pdo) && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($isAjax) {
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'error' => $e->getMessage()]);
                exit;
            }
            echo '<div class="alert alert-danger">' . __('admin.products.error_label', 'Erro:') . ' ' . $e->getMessage() . '</div>';
            exit;
        }
    }

    private function parseMoneyToDb($value): string {
        $s = is_string($value) ? trim($value) : '';
        if ($s === '') {
            return '0';
        }

        $s = str_replace(['$', 'R$', ' '], '', $s);
        $hasComma = strpos($s, ',') !== false;
        $hasDot = strpos($s, '.') !== false;

        if ($hasComma && $hasDot) {
            // format like 15.000,00
            $s = str_replace('.', '', $s);
            $s = str_replace(',', '.', $s);
        } elseif ($hasComma && !$hasDot) {
            // format like 15000,00
            $s = str_replace(',', '.', $s);
        } else {
            // format like 15000.00 or 15000
        }

        $s = preg_replace('/[^0-9.\-]/', '', $s);
        if ($s === '' || $s === '-' || $s === '.' || $s === '-.') {
            return '0';
        }

        return $s;
    }

    /**
     * Registra histórico de promoção (auditoria)
     */
    private function registrarHistoricoPromocao(int $produtoId, string $produtoNome, string $acao, ?float $salePrice, ?float $price, ?string $salePriceExpires, ?float $salePriceAnterior = null): void {
        try {
            $pdo = \Config\Database::getConnection();
            // Verificar se tabela existe
            $st = $pdo->query("SHOW TABLES LIKE 'promocoes_historico'");
            if (!$st || !$st->fetchColumn()) return;

            if (session_status() === PHP_SESSION_NONE) @session_start();
            $uid = (int) ($_SESSION['usuario_id'] ?? 0);
            $uNome = (string) ($_SESSION['usuario_nome'] ?? '');
            if ($uNome === '' && $uid > 0) {
                try { $stU = $pdo->prepare('SELECT nome FROM usuarios WHERE id = ? LIMIT 1'); $stU->execute([$uid]); $uNome = (string) ($stU->fetchColumn() ?: ''); } catch (\Exception $e) {}
            }

            $pdo->prepare("INSERT INTO promocoes_historico (produto_id, produto_nome, acao, sale_price, price, sale_price_expires, sale_price_anterior, usuario_id, usuario_nome) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)")
                ->execute([$produtoId, $produtoNome, $acao, $salePrice, $price, $salePriceExpires, $salePriceAnterior, $uid > 0 ? $uid : null, $uNome ?: null]);
        } catch (\Exception $e) {
            // Silenciar — auditoria não deve quebrar o fluxo
        }
    }

    private function detectPedidoItensTable(\PDO $pdo): ?string {
        foreach (['pedido_itens', 'pedido_items', 'itens_pedido'] as $t) {
            if ($this->tableExists($pdo, $t)) {
                return $t;
            }
        }
        return null;
    }

    private function getFirstExistingColumn(array $cols, array $candidates): ?string {
        foreach ($candidates as $c) {
            if (in_array($c, $cols, true)) {
                return $c;
            }
        }
        return null;
    }

    private function produtoTemVendas(\PDO $pdo, int $produtoId): bool {
        if ($produtoId <= 0) {
            return false;
        }

        $itensTable = $this->detectPedidoItensTable($pdo);
        if (!$itensTable) {
            return false;
        }

        $colsItens = $this->getTableColumns($pdo, $itensTable);
        $colProdutoId = $this->getFirstExistingColumn($colsItens, ['produto_id', 'product_id']);
        if (!$colProdutoId) {
            return false;
        }

        try {
            $st = $pdo->prepare('SELECT 1 FROM ' . $itensTable . ' WHERE ' . $colProdutoId . ' = ? LIMIT 1');
            $st->execute([$produtoId]);
            return (bool) $st->fetchColumn();
        } catch (\Exception $e) {
            return false;
        }
    }

    public function ncmSearch(Request $request) {
        $auth = new AuthService();
        $auth->requerPerfis(['admin', 'vendedor', 'suporte', 'representante']);

        $q = strtolower(trim((string) $request->getParam('q')));
        $opts = $this->getNcmOptions();

        $out = [];
        foreach ($opts as $code => $label) {
            $codeStr = (string) $code;
            $labelStr = (string) $label;
            $hay = strtolower($codeStr . ' ' . $labelStr);
            if ($q === '' || strpos($hay, $q) !== false) {
                $out[] = [
                    'code' => $codeStr,
                    'label' => $labelStr,
                    'text' => $codeStr . ' - ' . $labelStr,
                ];
            }
            if (count($out) >= 50) break;
        }

        $this->json([
            'success' => true,
            'items' => $out,
        ]);
    }

    public function custoAtualizar(Request $request, $id = null) {
        $auth = new AuthService();
        $auth->requerPerfis(['admin', 'vendedor', 'suporte', 'representante']);

        $id = $id ?? $request->getParam('id');
        $produtoId = (int) $id;
        if ($produtoId <= 0) {
            $this->json(['success' => false, 'error' => 'Produto inválido'], 400);
        }

        $custo = trim((string) $request->getParam('custo'));
        $custoVal = (float) $custo;
        if ($custoVal < 0) {
            $this->json(['success' => false, 'error' => 'Custo inválido'], 400);
        }

        try {
            $pdo = \Config\Database::getConnection();
            $this->requireProdutoOwnerIfRepresentante($pdo, (int) $produtoId);

            $cols = $this->getTableColumns($pdo, 'produtos');
            $colCusto = null;
            foreach (['preco_custo', 'custo', 'cost_price', 'valor_custo'] as $c) {
                if (in_array($c, $cols, true)) {
                    $colCusto = $c;
                    break;
                }
            }
            if (!$colCusto) {
                $this->json(['success' => false, 'error' => 'Coluna de custo não encontrada em produtos'], 500);
            }

            // Itens de redirecionamento têm ID virtual (999990 + pacote) sem produto real:
            // antes o UPDATE não afetava nada e a tela dizia "salvo".
            $stEx = $pdo->prepare('SELECT COUNT(*) FROM produtos WHERE id = ?');
            $stEx->execute([(int) $produtoId]);
            if ((int) $stEx->fetchColumn() === 0) {
                $this->json(['success' => false, 'error' => ((int) $produtoId >= 999990)
                    ? 'Item de redirecionamento não tem cadastro de produto, então não tem custo para editar aqui. Nada foi salvo.'
                    : 'Produto não encontrado. Nada foi salvo.'], 404);
            }

            $st = $pdo->prepare('UPDATE produtos SET ' . $colCusto . ' = ? WHERE id = ?');
            $st->execute([$custoVal, (int) $produtoId]);

            $this->json([
                'success' => true,
                'produto_id' => $produtoId,
                'custo' => $custoVal,
                'custo_fmt' => number_format($custoVal, 2, ',', '.'),
            ]);
        } catch (\Exception $e) {
            $this->json(['success' => false, 'error' => $e->getMessage()], 500);
        }
    }

    public function ncmAtualizar(Request $request, $id = null) {
        $auth = new AuthService();
        $auth->requerPerfis(['admin', 'vendedor', 'suporte', 'representante']);

        $id = $id ?? $request->getParam('id');
        $produtoId = (int) $id;
        if ($produtoId <= 0) {
            $this->json(['success' => false, 'error' => 'Produto inválido'], 400);
        }

        $ncm = trim((string) $request->getParam('ncm'));
        $ncmDigits = preg_replace('/\D+/', '', $ncm);
        if ($ncmDigits === '' || strlen($ncmDigits) < 6) {
            $this->json(['success' => false, 'error' => 'NCM inválido'], 400);
        }
        if (strlen($ncmDigits) > 8) {
            $ncmDigits = substr($ncmDigits, 0, 8);
        }

        $opts = $this->getNcmOptions();
        if (!array_key_exists($ncmDigits, $opts)) {
            $this->json(['success' => false, 'error' => 'NCM não encontrado na lista'], 400);
        }

        // Itens de redirecionamento usam um ID virtual (999990 + pacote) que não existe em
        // produtos. O NCM deles fica no próprio item do pedido (pedido_itens.ncm), no pacote
        // recebido e no item do invoice. Antes o UPDATE em produtos não afetava nada e a
        // tela dizia "salvo" sem salvar.
        if ($produtoId >= 999990) {
            $auth->requerPerfis(['admin', 'vendedor', 'suporte']);
            $pedidoItemId = (int) $request->getParam('pedido_item_id');
            if ($pedidoItemId <= 0) {
                $this->json(['success' => false, 'error' => 'Item de redirecionamento sem referência do pedido. Recarregue a página e tente de novo.'], 400);
            }
            try {
                $pdo = \Config\Database::getConnection();
                $st = $pdo->prepare('SELECT id, pedido_id, pacote_id FROM pedido_itens WHERE id = ? AND produto_id = ? LIMIT 1');
                $st->execute([$pedidoItemId, $produtoId]);
                $itemRow = $st->fetch(\PDO::FETCH_ASSOC);
                if (!$itemRow) {
                    $this->json(['success' => false, 'error' => 'Item do pedido não encontrado'], 404);
                }

                $pdo->prepare('UPDATE pedido_itens SET ncm = ? WHERE id = ?')->execute([(string) $ncmDigits, $pedidoItemId]);

                // Pacote recebido (origem dos dados do redirecionamento)
                $pacoteId = (int) ($itemRow['pacote_id'] ?? 0);
                if ($pacoteId <= 0) {
                    $pacoteId = $produtoId - 999990;
                }
                if ($pacoteId > 0) {
                    try {
                        $pdo->prepare('UPDATE pacotes_recebidos SET ncm = ? WHERE id = ?')->execute([(string) $ncmDigits, $pacoteId]);
                    } catch (\Exception $e) {}
                }

                // Invoice: a etiqueta usa os itens do invoice confirmado quando existe
                try {
                    $pdo->prepare(
                        'UPDATE pedido_invoice_items pii
                         INNER JOIN pedido_invoices pv ON pv.id = pii.invoice_id
                         SET pii.ncm = ?
                         WHERE pv.pedido_id = ?
                           AND (pii.pedido_item_id = ? OR (pii.pedido_item_id IS NULL AND pii.pacote_id = ?))'
                    )->execute([(string) $ncmDigits, (int) ($itemRow['pedido_id'] ?? 0), $pedidoItemId, $pacoteId]);
                } catch (\Exception $e) {}

                $this->json([
                    'success' => true,
                    'produto_id' => $produtoId,
                    'pedido_item_id' => $pedidoItemId,
                    'ncm' => (string) $ncmDigits,
                    'label' => (string) ($opts[$ncmDigits] ?? ''),
                ]);
            } catch (\Exception $e) {
                $this->json(['success' => false, 'error' => $e->getMessage()], 500);
            }
        }

        try {
            $pdo = \Config\Database::getConnection();
            $this->requireProdutoOwnerIfRepresentante($pdo, (int) $produtoId);

            $cols = $this->getTableColumns($pdo, 'produtos');
            $colNcm = null;
            foreach (['ncm', 'codigo_ncm', 'ncm_code', 'tariff_code', 'ncm_produto'] as $c) {
                if (in_array($c, $cols, true)) {
                    $colNcm = $c;
                    break;
                }
            }
            if (!$colNcm) {
                $this->json(['success' => false, 'error' => 'Coluna NCM não encontrada em produtos'], 500);
            }

            $stEx = $pdo->prepare('SELECT COUNT(*) FROM produtos WHERE id = ?');
            $stEx->execute([(int) $produtoId]);
            if ((int) $stEx->fetchColumn() === 0) {
                $this->json(['success' => false, 'error' => 'Produto não encontrado. Nada foi salvo.'], 404);
            }

            $st = $pdo->prepare('UPDATE produtos SET ' . $colNcm . ' = ? WHERE id = ?');
            $st->execute([(string) $ncmDigits, (int) $produtoId]);

            $this->json([
                'success' => true,
                'produto_id' => $produtoId,
                'ncm' => (string) $ncmDigits,
                'label' => (string) ($opts[$ncmDigits] ?? ''),
            ]);
        } catch (\Exception $e) {
            $this->json(['success' => false, 'error' => $e->getMessage()], 500);
        }
    }

    // ─── Brindes Vinculados ───

    public function brindesListar(Request $request) {
        $auth = new AuthService();
        $auth->requerPerfis(['admin', 'vendedor']);
        $produtoId = (int) $request->getParam('produto_id', 0);
        if ($produtoId <= 0) { $this->json(['success' => false, 'error' => 'Produto inválido']); return; }

        try {
            $pdo = \Config\Database::getConnection();
            $pdo->exec("CREATE TABLE IF NOT EXISTS produto_brindes (
                id INT AUTO_INCREMENT PRIMARY KEY, produto_id INT NOT NULL, brinde_produto_id INT NOT NULL,
                quantidade_brinde INT NOT NULL DEFAULT 1, data_inicio DATETIME NOT NULL, data_fim DATETIME NOT NULL,
                ativo TINYINT(1) NOT NULL DEFAULT 1, criado_por INT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_pb_produto (produto_id), INDEX idx_pb_brinde (brinde_produto_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

            $cols = [];
            try { $st = $pdo->query('DESCRIBE produtos'); $cols = $st ? $st->fetchAll(\PDO::FETCH_COLUMN) : []; } catch (\Exception $e) {}
            $nomeCol = in_array('name', $cols, true) ? 'name' : (in_array('nome', $cols, true) ? 'nome' : null);

            $sql = "SELECT pb.*, " . ($nomeCol ? "p.{$nomeCol} as brinde_nome" : "'' as brinde_nome") . " FROM produto_brindes pb LEFT JOIN produtos p ON p.id = pb.brinde_produto_id WHERE pb.produto_id = ? ORDER BY pb.id DESC";
            $st = $pdo->prepare($sql);
            $st->execute([$produtoId]);
            $rows = $st->fetchAll(\PDO::FETCH_ASSOC) ?: [];

            $now = date('Y-m-d H:i:s');
            foreach ($rows as &$r) {
                $r['ativo_agora'] = ($r['ativo'] && $r['data_inicio'] <= $now && $r['data_fim'] >= $now);
                $r['data_inicio'] = date('d/m/Y H:i', strtotime($r['data_inicio']));
                $r['data_fim'] = date('d/m/Y H:i', strtotime($r['data_fim']));
            }
            unset($r);

            $this->json(['success' => true, 'brindes' => $rows]);
        } catch (\Exception $e) {
            $this->json(['success' => false, 'error' => $e->getMessage()]);
        }
    }

    public function brindeSalvar(Request $request) {
        $auth = new AuthService();
        $auth->requerPerfis(['admin', 'vendedor']);

        $body = json_decode(file_get_contents('php://input'), true) ?: [];
        $produtoId = (int) ($body['produto_id'] ?? 0);
        $brindeId = (int) ($body['brinde_produto_id'] ?? 0);
        $inicio = trim((string) ($body['data_inicio'] ?? ''));
        $fim = trim((string) ($body['data_fim'] ?? ''));

        if ($produtoId <= 0 || $brindeId <= 0) { $this->json(['success' => false, 'error' => 'Dados inválidos']); return; }
        if ($inicio === '' || $fim === '') { $this->json(['success' => false, 'error' => 'Datas obrigatórias']); return; }
        if ($produtoId === $brindeId) { $this->json(['success' => false, 'error' => 'Produto não pode ser brinde de si mesmo']); return; }

        try {
            $pdo = \Config\Database::getConnection();
            $uid = 0;
            if (session_status() === PHP_SESSION_NONE) @session_start();
            $uid = (int) ($_SESSION['usuario_id'] ?? 0);

            $st = $pdo->prepare("INSERT INTO produto_brindes (produto_id, brinde_produto_id, data_inicio, data_fim, ativo, criado_por) VALUES (?, ?, ?, ?, 1, ?)");
            $st->execute([$produtoId, $brindeId, $inicio, $fim, $uid > 0 ? $uid : null]);

            $this->json(['success' => true, 'id' => (int) $pdo->lastInsertId()]);
        } catch (\Exception $e) {
            $this->json(['success' => false, 'error' => $e->getMessage()]);
        }
    }

    public function brindeRemover(Request $request) {
        $auth = new AuthService();
        $auth->requerPerfis(['admin', 'vendedor']);

        $body = json_decode(file_get_contents('php://input'), true) ?: [];
        $id = (int) ($body['id'] ?? 0);
        if ($id <= 0) { $this->json(['success' => false, 'error' => 'ID inválido']); return; }

        try {
            $pdo = \Config\Database::getConnection();
            $st = $pdo->prepare("DELETE FROM produto_brindes WHERE id = ?");
            $st->execute([$id]);
            $this->json(['success' => true]);
        } catch (\Exception $e) {
            $this->json(['success' => false, 'error' => $e->getMessage()]);
        }
    }

    public function buscaAjax(Request $request) {
        $auth = new AuthService();
        $auth->requerPerfis(['admin', 'vendedor', 'suporte']);

        $q = trim((string) $request->getParam('q', ''));
        $limit = (int) $request->getParam('limit', 10);
        if ($limit <= 0) $limit = 10;
        if ($limit > 50) $limit = 50;

        try {
            $pdo = \Config\Database::getConnection();
            $cols = [];
            try { $st = $pdo->query('DESCRIBE produtos'); $cols = $st ? $st->fetchAll(\PDO::FETCH_COLUMN) : []; } catch (\Exception $e) {}
            $nomeCol = in_array('name', $cols, true) ? 'name' : (in_array('nome', $cols, true) ? 'nome' : null);
            $priceCol = in_array('price', $cols, true) ? 'price' : (in_array('preco', $cols, true) ? 'preco' : null);
            $saleCol = in_array('sale_price', $cols, true) ? 'sale_price' : (in_array('preco_promocao', $cols, true) ? 'preco_promocao' : null);
            $fotoCol = null;
            foreach (['foto_principal', 'image', 'imagem', 'thumbnail', 'thumb'] as $fc) {
                if (in_array($fc, $cols, true)) { $fotoCol = $fc; break; }
            }

            $select = ['id', 'sku'];
            if ($nomeCol) $select[] = $nomeCol . ' as nome';
            if ($priceCol) $select[] = $priceCol . ' as price';
            if ($saleCol) $select[] = $saleCol . ' as sale_price';
            if ($fotoCol) $select[] = $fotoCol . ' as foto';
            $imagesCol = in_array('images', $cols, true) ? 'images' : null;
            if ($imagesCol) $select[] = $imagesCol . ' as images_json';

            $where = '1=1';
            $params = [];
            if ($q !== '') {
                $parts = [];
                if ($nomeCol) $parts[] = $nomeCol . ' LIKE ?';
                $parts[] = 'sku LIKE ?';
                $parts[] = 'CAST(id AS CHAR) LIKE ?';
                $where = '(' . implode(' OR ', $parts) . ')';
                $like = '%' . $q . '%';
                $params = array_fill(0, count($parts), $like);
            }

            $st = $pdo->prepare('SELECT ' . implode(', ', $select) . ' FROM produtos WHERE ' . $where . ' ORDER BY id DESC LIMIT ' . $limit);
            $st->execute($params);
            $rows = $st->fetchAll(\PDO::FETCH_ASSOC) ?: [];

            // Resolver URLs de fotos (fallback para produto_fotos)
            $prodIds = array_column($rows, 'id');
            $fotosMap = [];
            if (!empty($prodIds)) {
                try {
                    $in = implode(',', array_map('intval', $prodIds));
                    // Buscar qualquer foto do produto (ORDER BY id ASC pega a primeira cadastrada)
                    $stFotos = $pdo->query("SELECT produto_id, nome_arquivo FROM produto_fotos WHERE produto_id IN ({$in}) ORDER BY id ASC");
                    if ($stFotos) {
                        foreach ($stFotos->fetchAll(\PDO::FETCH_ASSOC) as $f) {
                            $pid = (int) $f['produto_id'];
                            if (!isset($fotosMap[$pid])) {
                                $fotosMap[$pid] = trim((string) $f['nome_arquivo']);
                            }
                        }
                    }
                } catch (\Exception $e) {}
            }

            foreach ($rows as &$r) {
                $foto = trim((string) ($r['foto'] ?? ''));
                // Fallback para produto_fotos
                if ($foto === '' && isset($fotosMap[(int) $r['id']])) {
                    $foto = $fotosMap[(int) $r['id']];
                }
                // Fallback para coluna images (JSON array de URLs)
                if ($foto === '' && !empty($r['images_json'])) {
                    $imgs = json_decode((string) $r['images_json'], true);
                    if (is_array($imgs) && !empty($imgs)) {
                        $first = is_string($imgs[0]) ? $imgs[0] : (is_array($imgs[0]) ? ($imgs[0]['url'] ?? ($imgs[0]['src'] ?? '')) : '');
                        if (is_string($first) && trim($first) !== '') $foto = trim($first);
                    }
                }
                // Resolver URL: se já é URL completa ou path absoluto, usar direto
                if ($foto !== '') {
                    if (preg_match('#^https?://#i', $foto) || strpos($foto, '//') === 0) {
                        // URL externa — usar direto
                    } elseif (strpos($foto, '/uploads/') === 0 || strpos($foto, '/storage/') === 0) {
                        // Já é path absoluto do site
                    } else {
                        // Nome de arquivo simples — adicionar prefixo
                        $foto = '/uploads/produtos/' . ltrim($foto, '/');
                    }
                }
                $r['foto'] = $foto;
                unset($r['images_json']);
                $r['em_promocao'] = ((float) ($r['sale_price'] ?? 0) > 0 && (float) ($r['sale_price'] ?? 0) < (float) ($r['price'] ?? 0));
            }
            unset($r);

            $this->json(['success' => true, 'produtos' => $rows]);
        } catch (\Exception $e) {
            $this->json(['success' => false, 'error' => $e->getMessage(), 'produtos' => []]);
        }
    }
}

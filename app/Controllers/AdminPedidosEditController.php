<?php
namespace App\Controllers;

use App\Services\AuthService;

class AdminPedidosEditController extends Controller {
    private $connection;

    public function __construct() {
        $auth = new AuthService();
        $auth->requerPerfis(['admin', 'vendedor']);
        $this->connection = \Config\Database::getConnection();
    }

    private function ensurePedidoMedidasColumns(): void {
        try {
            if (!$this->tableExists('pedidos')) {
                return;
            }

            $cols = $this->getColsFromTable('pedidos');
            $need = [
                'peso_total' => "ALTER TABLE pedidos ADD COLUMN peso_total DECIMAL(10,3) NULL",
                'altura' => "ALTER TABLE pedidos ADD COLUMN altura DECIMAL(8,2) NULL",
                'largura' => "ALTER TABLE pedidos ADD COLUMN largura DECIMAL(8,2) NULL",
                'comprimento' => "ALTER TABLE pedidos ADD COLUMN comprimento DECIMAL(8,2) NULL",
            ];

            foreach ($need as $col => $sql) {
                if (!is_array($cols) || !in_array($col, $cols, true)) {
                    try {
                        $this->connection->exec($sql);
                    } catch (\Exception $e) {
                    }
                }
            }

            // Migrar colunas INT para DECIMAL se necessário
            try {
                $stDesc = $this->connection->query("DESCRIBE pedidos");
                $rows = $stDesc ? $stDesc->fetchAll(\PDO::FETCH_ASSOC) : [];
                foreach ($rows as $row) {
                    $field = strtolower((string) ($row['Field'] ?? ''));
                    $type  = strtolower((string) ($row['Type'] ?? ''));
                    if (in_array($field, ['altura', 'largura', 'comprimento'], true) && strpos($type, 'int') !== false) {
                        try {
                            $this->connection->exec("ALTER TABLE pedidos MODIFY COLUMN {$field} DECIMAL(8,2) NULL");
                        } catch (\Exception $e) {}
                    }
                    // Migrar status de ENUM para VARCHAR para suportar todos os valores
                    if ($field === 'status' && strpos($type, 'enum') !== false) {
                        try {
                            $this->connection->exec("ALTER TABLE pedidos MODIFY COLUMN status VARCHAR(60) NOT NULL DEFAULT 'pendente'");
                        } catch (\Exception $e) {}
                    }
                }
            } catch (\Exception $e) {}
        } catch (\Exception $e) {
        }
    }

    private function tableExists(string $table): bool {
        try {
            $stmt = $this->connection->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?");
            $stmt->execute([$table]);
            return (int) $stmt->fetchColumn() > 0;
        } catch (\Exception $e) {
            return false;
        }
    }

    private function getItensTable(): string {
        if ($this->tableExists('pedido_itens')) return 'pedido_itens';
        if ($this->tableExists('pedido_items')) return 'pedido_items';
        return 'pedido_itens';
    }

    private function getItensTableForPedido(int $pedidoId): string {
        $prefer = 'pedido_itens';
        $t1 = $this->tableExists('pedido_itens') ? 'pedido_itens' : null;
        $t2 = $this->tableExists('pedido_items') ? 'pedido_items' : null;

        if (!$t1 && !$t2) {
            return $prefer;
        }
        if ($t1 && !$t2) return $t1;
        if ($t2 && !$t1) return $t2;

        $c1 = 0;
        $c2 = 0;
        try {
            $stmt = $this->connection->prepare('SELECT COUNT(*) FROM pedido_itens WHERE pedido_id = :id');
            $stmt->execute([':id' => $pedidoId]);
            $c1 = (int) ($stmt->fetchColumn() ?: 0);
        } catch (\Exception $e) {
            $c1 = 0;
        }
        try {
            $stmt = $this->connection->prepare('SELECT COUNT(*) FROM pedido_items WHERE pedido_id = :id');
            $stmt->execute([':id' => $pedidoId]);
            $c2 = (int) ($stmt->fetchColumn() ?: 0);
        } catch (\Exception $e) {
            $c2 = 0;
        }

        if ($c2 > $c1) return 'pedido_items';
        return 'pedido_itens';
    }

    private function getColsFromTable(string $table): array {
        try {
            $stmt = $this->connection->query('DESCRIBE ' . $table);
            $cols = $stmt ? $stmt->fetchAll(\PDO::FETCH_COLUMN) : [];
            return is_array($cols) ? $cols : [];
        } catch (\Exception $e) {
            return [];
        }
    }

    private function pickFirstExistingColumn(array $cols, array $candidates): string {
        foreach ($candidates as $c) {
            if (in_array($c, $cols, true)) {
                return $c;
            }
        }
        return '';
    }

    private function columnExists(string $table, string $column): bool {
        try {
            $stmt = $this->connection->prepare("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?");
            $stmt->execute([$table, $column]);
            return (int) $stmt->fetchColumn() > 0;
        } catch (\Exception $e) {
            return false;
        }
    }

    private function getTotalEstoqueProduto(int $produtoId): int {
        if ($produtoId <= 0 || !$this->tableExists('estoque_interno')) {
            return 0;
        }
        try {
            $stmt = $this->connection->prepare('SELECT COALESCE(SUM(quantidade),0) as total FROM estoque_interno WHERE produto_id = :produto_id');
            $stmt->execute([':produto_id' => $produtoId]);
            return (int) (($stmt->fetch(\PDO::FETCH_ASSOC)['total'] ?? 0));
        } catch (\Exception $e) {
            return 0;
        }
    }

    private function getTotalReservadoAtivoProdutoSemPedido(int $produtoId, int $pedidoId): int {
        if ($produtoId <= 0 || !$this->tableExists('estoque_reservas')) {
            return 0;
        }
        if (!$this->columnExists('estoque_reservas', 'produto_id') || !$this->columnExists('estoque_reservas', 'quantidade_reservada') || !$this->columnExists('estoque_reservas', 'status')) {
            return 0;
        }
        $temPedido = $this->columnExists('estoque_reservas', 'pedido_id');
        try {
            $sql = "SELECT COALESCE(SUM(quantidade_reservada),0) as total FROM estoque_reservas WHERE produto_id = :produto_id AND status = 'ativa'";
            $params = [':produto_id' => $produtoId];
            if ($temPedido) {
                $sql .= ' AND (pedido_id IS NULL OR pedido_id <> :pedido_id)';
                $params[':pedido_id'] = $pedidoId;
            }
            $stmt = $this->connection->prepare($sql);
            $stmt->execute($params);
            return (int) (($stmt->fetch(\PDO::FETCH_ASSOC)['total'] ?? 0));
        } catch (\Exception $e) {
            return 0;
        }
    }

    private function upsertReserva(int $pedidoId, int $produtoId, int $qtd, string $status = 'ativa'): void {
        if ($pedidoId <= 0 || $produtoId <= 0 || $qtd <= 0) {
            return;
        }
        if (!$this->tableExists('estoque_reservas')) {
            return;
        }
        if (!$this->columnExists('estoque_reservas', 'produto_id') || !$this->columnExists('estoque_reservas', 'quantidade_reservada') || !$this->columnExists('estoque_reservas', 'status')) {
            return;
        }
        $temPedido = $this->columnExists('estoque_reservas', 'pedido_id');

        $status = trim($status) !== '' ? trim($status) : 'ativa';

        try {
            if ($temPedido) {
                $stmtChk = $this->connection->prepare("SELECT id FROM estoque_reservas WHERE produto_id = :produto_id AND pedido_id = :pedido_id AND status = :status LIMIT 1");
                $stmtChk->execute([':produto_id' => $produtoId, ':pedido_id' => $pedidoId, ':status' => $status]);
                $id = (int) ($stmtChk->fetchColumn() ?: 0);
                if ($id > 0) {
                    $stmtUpd = $this->connection->prepare('UPDATE estoque_reservas SET quantidade_reservada = :q, status = :status WHERE id = :id LIMIT 1');
                    $stmtUpd->execute([':q' => $qtd, ':status' => $status, ':id' => $id]);
                    return;
                }
            }

            $cols = ['produto_id', 'quantidade_reservada', 'status'];
            $vals = [':produto_id', ':q', ':status'];
            $params = [':produto_id' => $produtoId, ':q' => $qtd, ':status' => $status];
            if ($temPedido) {
                $cols[] = 'pedido_id';
                $vals[] = ':pedido_id';
                $params[':pedido_id'] = $pedidoId;
            }
            $stmtIns = $this->connection->prepare('INSERT INTO estoque_reservas (' . implode(',', $cols) . ') VALUES (' . implode(',', $vals) . ')');
            $stmtIns->execute($params);
        } catch (\Exception $e) {
        }
    }

    private function upsertPendenciaCompra(int $pedidoId, int $produtoId, int $qtdFaltante, string $nomeProdutoCustom = ''): void {
        if ($pedidoId <= 0 || $produtoId <= 0 || $qtdFaltante <= 0) {
            return;
        }
        if (!$this->tableExists('lista_compras')) {
            return;
        }

        $temPedido = $this->columnExists('lista_compras', 'pedido_id');
        $temNomeProduto = $this->columnExists('lista_compras', 'nome_produto');

        // Verificar se já existe item comprado para este produto/pedido — se sim, descontar a quantidade já comprada
        // Busca por produto_id + pedido_id SEM filtrar por nome, pois o nome pode ter sido editado
        // Usa COUNT(*) pois itens comprados têm quantidade_faltante = 0 após marcação
        if ($temPedido) {
            try {
                $sqlComprado = "SELECT COUNT(*) FROM lista_compras WHERE produto_id = :produto_id AND pedido_id = :pedido_id AND status = 'comprado'";
                $paramsComprado = [':produto_id' => $produtoId, ':pedido_id' => $pedidoId];
                $stmtComprado = $this->connection->prepare($sqlComprado);
                $stmtComprado->execute($paramsComprado);
                $jaComprado = (int) ($stmtComprado->fetchColumn() ?: 0);
                if ($jaComprado > 0) {
                    $qtdFaltante = $qtdFaltante - $jaComprado;
                    if ($qtdFaltante <= 0) {
                        return; // Toda a quantidade já foi comprada, não precisa criar pendência
                    }
                }
            } catch (\Exception $e) {}
        }

        // Se não tem coluna nome_produto, tentar criar
        if (!$temNomeProduto && $nomeProdutoCustom !== '') {
            try {
                $this->connection->exec("ALTER TABLE lista_compras ADD COLUMN nome_produto VARCHAR(255) DEFAULT NULL");
                $temNomeProduto = true;
            } catch (\Exception $e) {}
        }

        try {
            $sqlSel = "SELECT id, quantidade_faltante FROM lista_compras WHERE produto_id = :produto_id AND status = 'pendente'";
            $params = [':produto_id' => $produtoId];
            if ($temPedido) {
                $sqlSel .= ' AND pedido_id = :pedido_id';
                $params[':pedido_id'] = $pedidoId;
            }
            // Se tem nome customizado, buscar pelo nome para não misturar com itens de nome diferente
            if ($temNomeProduto && $nomeProdutoCustom !== '') {
                $sqlSel .= ' AND nome_produto = :nome_produto';
                $params[':nome_produto'] = $nomeProdutoCustom;
            }
            $sqlSel .= ' ORDER BY COALESCE(data_solicitacao, created_at) ASC, id ASC LIMIT 1';
            $stmtSel = $this->connection->prepare($sqlSel);
            $stmtSel->execute($params);
            $row = $stmtSel->fetch(\PDO::FETCH_ASSOC);
            if ($row && (int) ($row['id'] ?? 0) > 0) {
                $stmtUpd = $this->connection->prepare('UPDATE lista_compras SET quantidade_faltante = :q, quantidade_necessaria = GREATEST(COALESCE(quantidade_necessaria,0), :q) WHERE id = :id LIMIT 1');
                $stmtUpd->execute([':q' => $qtdFaltante, ':id' => (int) $row['id']]);
                return;
            }

            $cols = ['produto_id', 'quantidade_necessaria', 'quantidade_faltante', 'prioridade', 'status', 'data_solicitacao'];
            $vals = [':produto_id', ':q', ':q', "'media'", "'pendente'", 'CURDATE()'];
            $params = [':produto_id' => $produtoId, ':q' => $qtdFaltante];
            if ($temPedido) {
                $cols[] = 'pedido_id';
                $vals[] = ':pedido_id';
                $params[':pedido_id'] = $pedidoId;
            }
            if ($temNomeProduto && $nomeProdutoCustom !== '') {
                $cols[] = 'nome_produto';
                $vals[] = ':nome_produto';
                $params[':nome_produto'] = $nomeProdutoCustom;
            }
            $stmtIns = $this->connection->prepare('INSERT INTO lista_compras (' . implode(',', $cols) . ') VALUES (' . implode(',', $vals) . ')');
            $stmtIns->execute($params);
        } catch (\Exception $e) {
        }
    }

    private function limparReservasEPendenciasDoPedido(int $pedidoId): void {
        if ($pedidoId <= 0) {
            return;
        }

        // Reservas
        if ($this->tableExists('estoque_reservas') && $this->columnExists('estoque_reservas', 'pedido_id')) {
            try {
                $stmt = $this->connection->prepare("DELETE FROM estoque_reservas WHERE pedido_id = :pedido_id");
                $stmt->execute([':pedido_id' => $pedidoId]);
            } catch (\Exception $e) {
            }
        }

        // Pendências geradas por pedido (se existir coluna)
        // Só remove itens pendentes — preserva itens já comprados/finalizados
        if ($this->tableExists('lista_compras') && $this->columnExists('lista_compras', 'pedido_id')) {
            try {
                $stmt = $this->connection->prepare("DELETE FROM lista_compras WHERE pedido_id = :pedido_id AND status = 'pendente'");
                $stmt->execute([':pedido_id' => $pedidoId]);
            } catch (\Exception $e) {
            }
        }
    }

    private function finalizarCicloPedido(int $pedidoId): void {
        if ($pedidoId <= 0) {
            return;
        }

        // Ao finalizar o ciclo (ex.: entregue), dar baixa física no estoque pelo que estava reservado.
        // Sem isso, o "reservado" some e o "disponível" sobe, sem reduzir o estoque total.
        $this->baixarEstoqueInternoPeloReservadoDoPedido($pedidoId);

        if ($this->tableExists('estoque_reservas') && $this->columnExists('estoque_reservas', 'pedido_id') && $this->columnExists('estoque_reservas', 'status')) {
            try {
                $stmt = $this->connection->prepare("UPDATE estoque_reservas SET status = 'finalizada' WHERE pedido_id = :pedido_id");
                $stmt->execute([':pedido_id' => $pedidoId]);
            } catch (\Exception $e) {
            }
        }

        if ($this->tableExists('lista_compras') && $this->columnExists('lista_compras', 'pedido_id') && $this->columnExists('lista_compras', 'status')) {
            try {
                // Ao fechar a caixa, marcar itens pendentes como comprados (já foram comprados na prática)
                $stmt = $this->connection->prepare("UPDATE lista_compras SET status = 'comprado', quantidade_faltante = 0 WHERE pedido_id = :pedido_id AND status = 'pendente'");
                $stmt->execute([':pedido_id' => $pedidoId]);
            } catch (\Exception $e) {
            }
        }
    }

    private function baixarEstoqueInternoPeloReservadoDoPedido(int $pedidoId): void {
        if ($pedidoId <= 0) {
            return;
        }

        if (!$this->tableExists('estoque_interno') || !$this->tableExists('estoque_reservas')) {
            return;
        }

        if (!$this->columnExists('estoque_reservas', 'pedido_id')
            || !$this->columnExists('estoque_reservas', 'produto_id')
            || !$this->columnExists('estoque_reservas', 'quantidade_reservada')) {
            return;
        }

        if (!$this->columnExists('estoque_interno', 'produto_id') || !$this->columnExists('estoque_interno', 'quantidade')) {
            return;
        }

        // Consumir reservas ainda não finalizadas (para evitar dupla baixa)
        $temStatus = $this->columnExists('estoque_reservas', 'status');
        try {
            $sql = 'SELECT produto_id, COALESCE(SUM(COALESCE(quantidade_reservada,0)),0) as qtd '
                . 'FROM estoque_reservas WHERE pedido_id = :pedido_id';
            if ($temStatus) {
                $sql .= " AND (status IS NULL OR status = '' OR status <> 'finalizada')";
            }
            $sql .= ' GROUP BY produto_id';

            $stmt = $this->connection->prepare($sql);
            $stmt->execute([':pedido_id' => $pedidoId]);
            $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];
        } catch (\Exception $e) {
            $rows = [];
        }

        if (empty($rows)) {
            return;
        }

        foreach ($rows as $r) {
            $produtoId = (int) ($r['produto_id'] ?? 0);
            $qtd = (int) ($r['qtd'] ?? 0);
            if ($produtoId <= 0 || $qtd <= 0) {
                continue;
            }

            $restante = $qtd;
            try {
                $stmtLocs = $this->connection->prepare(
                    'SELECT id, quantidade FROM estoque_interno WHERE produto_id = :produto_id AND quantidade > 0 '
                    . 'ORDER BY CASE WHEN data_compra IS NULL THEN 1 ELSE 0 END ASC, data_compra ASC, id ASC'
                );
                $stmtLocs->execute([':produto_id' => $produtoId]);
                $locs = $stmtLocs->fetchAll(\PDO::FETCH_ASSOC) ?: [];
            } catch (\Exception $e) {
                $locs = [];
            }

            foreach ($locs as $loc) {
                if ($restante <= 0) {
                    break;
                }
                $locId = (int) ($loc['id'] ?? 0);
                $qAtual = (int) ($loc['quantidade'] ?? 0);
                if ($locId <= 0 || $qAtual <= 0) {
                    continue;
                }
                $consumir = ($qAtual <= $restante) ? $qAtual : $restante;
                $novoQ = $qAtual - $consumir;
                try {
                    $stmtUpd = $this->connection->prepare('UPDATE estoque_interno SET quantidade = :q WHERE id = :id LIMIT 1');
                    $stmtUpd->execute([':q' => $novoQ, ':id' => $locId]);
                } catch (\Exception $e) {
                }
                $restante -= $consumir;
            }
        }

        // Marcar como finalizada para não consumir novamente
        if ($temStatus) {
            try {
                $stmtFin = $this->connection->prepare("UPDATE estoque_reservas SET status = 'finalizada' WHERE pedido_id = :pedido_id AND (status IS NULL OR status = '' OR status <> 'finalizada')");
                $stmtFin->execute([':pedido_id' => $pedidoId]);
            } catch (\Exception $e) {
            }
        }
    }

    public function editar($request) {
        try {
            // Pedidos grandes podem exceder o limite padrão de memória
            @ini_set('memory_limit', '512M');
            @set_time_limit(120);

            $id = (int) $request->getParam('id');
            if ($id <= 0) {
                echo '<div class="alert alert-danger">' . __('admin.orders_edit.invalid_order', 'Pedido inválido') . '</div>';
                echo '<a href="/admin/pedidos" class="btn btn-secondary">' . __('common.back', 'Voltar') . '</a>';
                exit;
            }

            $pedidoModel = new \App\Models\PedidoEcommerce();

            // Carregar pedido de forma leve (sem sub-queries pesadas de getComDetalhes)
            $pedido = null;
            try {
                $stPed = $this->connection->prepare('SELECT * FROM pedidos WHERE id = ? LIMIT 1');
                $stPed->execute([$id]);
                $pedido = $stPed->fetch(\PDO::FETCH_ASSOC) ?: null;
            } catch (\Exception $e) {
                $pedido = null;
            }
            if (!$pedido) {
                echo '<div class="alert alert-danger">' . __('admin.orders_edit.order_not_found', 'Pedido não encontrado') . '</div>';
                echo '<a href="/admin/pedidos" class="btn btn-secondary">' . __('common.back', 'Voltar') . '</a>';
                exit;
            }

            // Normalizar campos do pedido
            if (empty($pedido['codigo_pedido']) && !empty($pedido['numero_pedido'])) {
                $pedido['codigo_pedido'] = $pedido['numero_pedido'];
            }

            // Carregar itens de forma leve (query simples, sem subqueries correlacionadas)
            $itensTable = $this->getItensTableForPedido($id);
            $colsItens = $this->getColsFromTable($itensTable);

            $selectCols = ['id', 'pedido_id', 'produto_id', 'quantidade'];
            // Detectar colunas de preço
            foreach (['preco_unitario', 'valor_unitario', 'price'] as $c) {
                if (in_array($c, $colsItens, true)) { $selectCols[] = $c; break; }
            }
            if (in_array('subtotal', $colsItens, true)) $selectCols[] = 'subtotal';
            // Detectar colunas de nome
            foreach (['nome_produto', 'produto_nome', 'nome', 'nome_item'] as $c) {
                if (in_array($c, $colsItens, true)) $selectCols[] = $c;
            }
            if (in_array('nome_produto_sku', $colsItens, true)) $selectCols[] = 'nome_produto_sku';
            if (in_array('sku', $colsItens, true) && !in_array('nome_produto_sku', $colsItens, true)) $selectCols[] = 'sku';
            if (in_array('loja', $colsItens, true)) $selectCols[] = 'loja';
            if (in_array('tipo_item', $colsItens, true)) $selectCols[] = 'tipo_item';
            if (in_array('pacote_id', $colsItens, true)) $selectCols[] = 'pacote_id';

            $stItens = $this->connection->prepare('SELECT ' . implode(',', $selectCols) . ' FROM ' . $itensTable . ' WHERE pedido_id = ? ORDER BY id');
            $stItens->execute([$id]);
            $itensRaw = $stItens->fetchAll(\PDO::FETCH_ASSOC) ?: [];

            // Normalizar campos dos itens para o formato esperado pela view
            $itens = [];
            foreach ($itensRaw as $it) {
                $nome = '';
                foreach (['nome_produto', 'produto_nome', 'nome', 'nome_item'] as $nc) {
                    if (!empty($it[$nc])) { $nome = (string) $it[$nc]; break; }
                }
                // Fallback: buscar nome do produto na tabela produtos
                if ($nome === '' && (int) ($it['produto_id'] ?? 0) > 0 && (int) ($it['produto_id'] ?? 0) < 999990) {
                    try {
                        $stN = $this->connection->prepare('SELECT COALESCE(name, nome, "") FROM produtos WHERE id = ? LIMIT 1');
                        $stN->execute([(int) $it['produto_id']]);
                        $nome = (string) ($stN->fetchColumn() ?: '');
                    } catch (\Throwable $e) {}
                }
                if ($nome === '') $nome = 'Produto #' . ($it['produto_id'] ?? 0);

                $preco = (float) ($it['preco_unitario'] ?? ($it['valor_unitario'] ?? ($it['price'] ?? 0)));
                $qtd = (int) ($it['quantidade'] ?? 1);

                $itens[] = [
                    'id' => (int) ($it['id'] ?? 0),
                    'produto_id' => (int) ($it['produto_id'] ?? 0),
                    'nome_produto' => $nome,
                    'nome_produto_sku' => (string) ($it['nome_produto_sku'] ?? ($it['sku'] ?? '')),
                    'quantidade' => $qtd,
                    'preco_unitario' => $preco,
                    'subtotal' => (float) ($it['subtotal'] ?? ($preco * $qtd)),
                    'loja' => (string) ($it['loja'] ?? 'outro'),
                    'tipo_item' => (string) ($it['tipo_item'] ?? 'produto'),
                    'pacote_id' => (int) ($it['pacote_id'] ?? 0),
                ];
            }
            unset($itensRaw); // liberar memória

            $pedido['items'] = $itens;

            $stmt = $this->connection->prepare("SELECT id, name, price, sku, loja FROM produtos WHERE active = 1 ORDER BY name");
            $stmt->execute();
            $produtos = $stmt->fetchAll(\PDO::FETCH_ASSOC);

            $codigoPedido = (string) ($pedido['codigo_pedido'] ?? $pedido['numero_pedido'] ?? $pedido['codigo'] ?? $pedido['numero'] ?? $id);
            if ($codigoPedido === '') {
                $codigoPedido = (string) $id;
            }

            // Buscar dados do cliente (nome, suite) a partir do usuario_id do pedido
            $clienteId = (int) ($pedido['usuario_id'] ?? ($pedido['cliente_id'] ?? 0));
            if ($clienteId > 0) {
                try {
                    $stUser = $this->connection->prepare('SELECT * FROM usuarios WHERE id = ? LIMIT 1');
                    $stUser->execute([$clienteId]);
                    $userData = $stUser->fetch(\PDO::FETCH_ASSOC) ?: [];
                    
                    if (!empty($userData)) {
                        // Nome: tentar várias colunas
                        $nomeCliente = '';
                        foreach (['name', 'nome', 'nome_completo', 'full_name'] as $nc) {
                            if (!empty($userData[$nc])) { $nomeCliente = (string) $userData[$nc]; break; }
                        }
                        if ($nomeCliente !== '') {
                            $pedido['cliente_nome'] = $nomeCliente;
                        }
                        
                        // Suíte
                        $suiteCliente = '';
                        foreach (['numero_suite', 'suite', 'suite_number'] as $sc) {
                            if (!empty($userData[$sc])) { $suiteCliente = (string) $userData[$sc]; break; }
                        }
                        if ($suiteCliente !== '') {
                            $pedido['cliente_suite'] = $suiteCliente;
                        }
                    }
                } catch (\Throwable $e) {}
            }

            // Suíte: fallback do próprio pedido se existir coluna
            if (empty($pedido['cliente_suite'])) {
                foreach (['suite_cliente', 'numero_suite', 'suite'] as $sc) {
                    if (!empty($pedido[$sc])) {
                        $pedido['cliente_suite'] = $pedido[$sc];
                        break;
                    }
                }
            }

            $statusLower = strtolower((string) ($pedido['status'] ?? ''));
            $statusAtual = strtolower(trim((string) ($pedido['status'] ?? '')));
            $canEditItens = ($statusLower !== 'pago');

            // Moeda e taxa de conversão para converter preços de produtos (USD) para moeda do pedido
            $moedaPedido = strtoupper(trim((string) ($pedido['moeda'] ?? 'BRL')));
            if ($moedaPedido === '') $moedaPedido = 'BRL';
            $taxaConvPedido = (float) ($pedido['taxa_conversao'] ?? 0);
            if ($taxaConvPedido <= 1.01 && $moedaPedido === 'BRL') {
                try {
                    $stTx = $this->connection->prepare("SELECT valor FROM configuracoes_sistema WHERE chave = 'usd_brl_rate' LIMIT 1");
                    $stTx->execute();
                    $v = (float) str_replace(',', '.', (string) ($stTx->fetchColumn() ?: '0'));
                    if ($v > 1.01) $taxaConvPedido = $v;
                } catch (\Exception $e) {}
                if ($taxaConvPedido <= 1.01) $taxaConvPedido = \App\Core\ExchangeRate::getUsdToBrl();
            }

            // Exibição de moeda: pedidos em USD mostram US$ e não em R$.
            // Os valores do pedido já estão gravados na moeda do pedido (não converter aqui).
            $exibirEmBrl = ($moedaPedido === 'BRL');
            $simboloMoeda = $exibirEmBrl ? 'R$' : 'US$';
            // Helper de formatação (PHP)
            $fmtEdit = function ($valor) use ($exibirEmBrl) {
                $valor = (float) $valor;
                return $exibirEmBrl
                    ? 'R$ ' . number_format($valor, 2, ',', '.')
                    : 'US$ ' . number_format($valor, 2, '.', ',');
            };

            $gatewayPedido = strtolower((string) ($pedido['payment_gateway'] ?? $pedido['pagamento_gateway'] ?? ''));
            $transacao = (string) ($pedido['payment_id'] ?? $pedido['pagamento_transacao'] ?? '');
            $temPagamentoAsaas = ($gatewayPedido === 'asaas' && $transacao !== '');

            include_once __DIR__ . '/../Views/partials/admin_sidebar.php';

            echo '<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Editar Pedido #' . (int) $id . '</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="/assets/css/pedidos-redesign.css" rel="stylesheet">';

            renderAdminSidebarStyles();

            echo '
</head>
<body>
    <div class="container-fluid">
        <div class="row">';

            renderAdminSidebar('pedidos');

            echo '<main class="col-md-9 ms-sm-auto col-lg-10 px-md-4 py-4">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h1 class="page-title">' . __('admin.orders_edit.title', 'Editar Pedido') . ' #' . (int) $id . '</h1>
                    <div class="d-flex gap-2">
                        <a href="/admin/pedidos/detalhes/' . (int) $id . '" class="btn btn-secondary">
                            <i class="fas fa-arrow-left me-1"></i>' . __('common.back', 'Voltar') . '
                        </a>
                        <button type="button" class="btn btn-success" onclick="salvarPedido()">
                            <i class="fas fa-save me-1"></i>' . __('common.save', 'Salvar') . '
                        </button>
                    </div>
                </div>

                ' . (!$canEditItens ? '<div class="alert alert-warning">' . __('admin.orders_edit.paid_warning', 'Este pedido está com status <strong>Pago</strong>. Você pode <strong>alterar o status</strong> abaixo, mas não pode editar/adicionar itens até voltar para <strong>Pendente</strong>.') . '</div>' : '') . '

                <div class="card mb-4 border-info">
                    <div class="card-body py-2 px-3">
                        <div class="d-flex flex-wrap gap-4 align-items-center">
                            <span class="text-muted small"><i class="fas fa-hashtag me-1"></i><strong>' . __('admin.orders_edit.order_label', 'Pedido:') . '</strong> #' . (int)$id . ' <span class="text-secondary">(' . htmlspecialchars($codigoPedido) . ')</span></span>
                            <span class="text-muted small"><i class="fas fa-user me-1"></i><strong>' . __('admin.orders_edit.customer_label', 'Cliente:') . '</strong> ' . htmlspecialchars((string)($pedido['cliente_nome'] ?? '—')) . '</span>
                            ' . (!empty($pedido['cliente_cpf_cnpj']) ? '<span class="text-muted small"><i class="fas fa-id-card me-1"></i><strong>' . __('admin.orders_edit.doc_label', 'CPF/CNPJ:') . '</strong> ' . htmlspecialchars((string)$pedido['cliente_cpf_cnpj']) . '</span>' : '') . '
                            ' . (!empty($pedido['cliente_suite']) ? '<span class="text-muted small"><i class="fas fa-box me-1"></i><strong>' . __('admin.orders_edit.suite_label', 'Suíte:') . '</strong> ' . htmlspecialchars((string)$pedido['cliente_suite']) . '</span>' : '') . '
                        </div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-12">
                        <div class="card mb-4">
                            <div class="card-body">
                                <div class="fw-bold mb-1"><i class="fas fa-link me-2"></i>' . __('admin.orders_edit.charge_difference', 'Cobrar diferença (Payment Link)') . '</div>
                                <div class="text-muted small mb-3">' . __('admin.orders_edit.charge_difference_hint', 'Salve o pedido primeiro com os novos itens. O valor da diferença é calculado automaticamente.') . '</div>
                                <div class="d-flex gap-2 align-items-center flex-wrap">
                                    <div>
                                        <label class="form-label small mb-0">' . __('admin.orders_edit.calculated_difference', 'Diferença calculada') . '</label>
                                        <input type="text" class="form-control" id="diferenca_calculada" readonly style="max-width:180px;" value="' . $simboloMoeda . ' 0' . ($exibirEmBrl ? ',00' : '.00') . '">
                                    </div>
                                    <div>
                                        <label class="form-label small mb-0">' . __('admin.orders_edit.manual_value_optional', 'Valor manual (opcional)') . '</label>
                                        <input type="number" step="0.01" min="0" class="form-control" id="diferenca_valor" placeholder="' . htmlspecialchars(__('admin.orders_edit.leave_empty_auto', 'Deixe vazio p/ automático'), ENT_QUOTES, 'UTF-8') . '" style="max-width:180px;">
                                    </div>
                                    <div class="d-flex align-items-end" style="padding-bottom:1px;">
                                        <button type="button" class="btn btn-primary" onclick="gerarLinkDiferenca()">
                                            <i class="fas fa-link me-1"></i>' . __('admin.orders_edit.generate_payment_link', 'Gerar link de pagamento') . '
                                        </button>
                                    </div>
                                </div>
                                <div id="box_link_diferenca" class="w-100 mt-2" style="display:none;"></div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-4">
                        <div class="card shadow-sm mb-4">
                            <div class="card-header bg-primary text-white">
                                <h5><i class="fas fa-info-circle me-2"></i>' . __('admin.orders_edit.information', 'Informações') . '</h5>
                            </div>
                            <div class="card-body">
                                <div class="mb-3">
                                    <label class="form-label">' . __('admin.orders_edit.code', 'Código') . '</label>
                                    <input type="text" class="form-control" value="' . htmlspecialchars($codigoPedido) . '" readonly>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">' . __('common.status', 'Status') . '</label>
                                    <select class="form-select" id="pedido_status">
                                        ' . (function() use ($statusAtual) {
                                            $html = '';
                                            $currentLower = strtolower(trim((string) $statusAtual));
                                            foreach (\App\Controllers\AdminPedidosController::getStatusList() as $val => $label) {
                                                $sel = ($currentLower === strtolower($val)) ? ' selected' : '';
                                                $html .= '<option value="' . htmlspecialchars($val) . '"' . $sel . '>' . htmlspecialchars($label) . '</option>';
                                            }
                                            if ($currentLower !== '' && !array_key_exists($currentLower, array_change_key_case(\App\Controllers\AdminPedidosController::getStatusList(), CASE_LOWER))) {
                                                $html .= '<option value="' . htmlspecialchars((string) $statusAtual) . '" selected>' . htmlspecialchars(ucfirst(str_replace('_', ' ', (string) $statusAtual))) . '</option>';
                                            }
                                            return $html;
                                        })() . '
                                    </select>
                                    <button type="button" class="btn btn-outline-primary w-100 mt-2" onclick="atualizarSomenteStatus()">
                                        <i class="fas fa-rotate me-1"></i>' . __('admin.orders_edit.update_status', 'Atualizar Status') . '
                                    </button>
                                </div>

                                <!-- Botão Liberar Invoice -->
                                <div class="mb-3">
                                    <div class="fw-bold mb-1"><i class="fas fa-file-invoice me-1"></i>' . __('admin.orders_edit.invoice_check', 'Invoice (Conferência)') . '</div>
                                    <form method="POST" action="/admin/pedidos/' . (int) $id . '/liberar-invoice" onsubmit="return confirm(\'' . htmlspecialchars(__('admin.orders_edit.release_invoice_confirm', 'Liberar invoice para conferência do cliente?'), ENT_QUOTES, 'UTF-8') . '\')">
                                        <button type="submit" class="btn btn-outline-info w-100">
                                            <i class="fas fa-paper-plane me-1"></i>' . __('admin.orders_edit.release_invoice', 'Liberar Invoice') . '
                                        </button>
                                    </form>
                                    <div class="form-text">' . __('admin.orders_edit.release_invoice_hint', 'Libera os dados para o cliente conferir antes do envio.') . '</div>
                                </div>

                                <div class="mb-3">
                                    <div class="fw-bold">' . __('admin.orders_edit.measures_weight', 'Medidas e peso (obrigatório para gerar etiqueta)') . '</div>
                                    <div class="row g-2 mt-1">
                                        <div class="col-6">
                                            <label class="form-label">' . __('admin.orders_edit.real_weight_grams', 'Peso real (gramas)') . '</label>
                                            <input type="number" class="form-control" id="pedido_peso_total" step="1" min="0" value="' . htmlspecialchars((string) (($pedido['peso_total'] ?? 0) > 0 ? round(((float)$pedido['peso_total']) * 1000) : ''), ENT_QUOTES, 'UTF-8') . '">
                                            <div class="form-text" id="peso_kg_display" style="color:#0d6efd;font-weight:500;"></div>
                                        </div>
                                        <div class="col-6">
                                            <label class="form-label">' . __('admin.orders_edit.length_cm', 'Comprimento (cm)') . '</label>
                                            <input type="number" class="form-control" id="pedido_comprimento" step="0.01" min="0" value="' . htmlspecialchars((string) ($pedido['comprimento'] ?? ''), ENT_QUOTES, 'UTF-8') . '">
                                        </div>
                                        <div class="col-6">
                                            <label class="form-label">' . __('admin.orders_edit.width_cm', 'Largura (cm)') . '</label>
                                            <input type="number" class="form-control" id="pedido_largura" step="0.01" min="0" value="' . htmlspecialchars((string) ($pedido['largura'] ?? ''), ENT_QUOTES, 'UTF-8') . '">
                                        </div>
                                        <div class="col-6">
                                            <label class="form-label">' . __('admin.orders_edit.height_cm', 'Altura (cm)') . '</label>
                                            <input type="number" class="form-control" id="pedido_altura" step="0.01" min="0" value="' . htmlspecialchars((string) ($pedido['altura'] ?? ''), ENT_QUOTES, 'UTF-8') . '">
                                        </div>
                                    </div>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label">' . __('admin.orders_edit.tracking_code', 'Código de Rastreio') . '</label>
                                    <input type="text" class="form-control" id="tracking_code" value="' . htmlspecialchars((string) ($pedido['tracking_code'] ?? ''), ENT_QUOTES, 'UTF-8') . '" placeholder="' . htmlspecialchars(__('admin.orders_edit.tracking_placeholder', 'Ex: AB123456789BR'), ENT_QUOTES, 'UTF-8') . '">
                                    <div class="form-text">' . __('admin.orders_edit.tracking_hint', 'Código de rastreio exibido para o cliente. Deixe vazio se não houver.') . '</div>
                                </div>

                                <div class="mb-0">
                                    <label class="form-label">' . __('admin.orders_edit.seller_note', 'Observação do vendedor') . '</label>
                                    <textarea class="form-control" id="observacao_vendedor" rows="4" placeholder="' . htmlspecialchars(__('admin.orders_edit.seller_note_placeholder', 'Observação interna para compras/PDF...'), ENT_QUOTES, 'UTF-8') . '">' . htmlspecialchars((string) ($pedido['observacao_vendedor'] ?? ''), ENT_QUOTES, 'UTF-8') . '</textarea>
                                    <div class="form-text">' . __('admin.orders_edit.seller_note_hint', 'Essa observação é interna e aparece no PDF do relatório de compras.') . '</div>
                                </div>
                            </div>
                        </div>

                        <div class="card shadow-sm mb-4">
                            <div class="card-header bg-success text-white">
                                <h5><i class="fas fa-calculator me-2"></i>' . __('admin.orders_edit.financial', 'Financeiro') . '</h5>
                            </div>
                            <div class="card-body">
                                <div class="mb-3">
                                    <label class="form-label">' . __('admin.orders_edit.subtotal', 'Subtotal') . '</label>
                                    <input type="text" class="form-control" id="subtotal_produtos" readonly>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">' . __('admin.orders_edit.shipping', 'Frete') . '</label>
                                    <input type="number" class="form-control" id="valor_frete" value="' . (float) ($pedido['frete'] ?? 0) . '" step="0.01" onchange="calcularTotal()">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">' . __('admin.orders_edit.discount_pct', 'Desconto (%)') . '</label>
                                    <input type="number" class="form-control" id="percentual_desconto" value="0" min="0" max="100" step="0.01" onchange="calcularTotal()">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">' . __('admin.orders_edit.discount_value', 'Valor Desconto') . '</label>
                                    <input type="text" class="form-control" id="valor_desconto" readonly>
                                </div>
                                <hr>
                                <div class="mb-3">
                                    <label class="form-label fw-bold">' . __('common.total', 'Total') . '</label>
                                    <input type="text" class="form-control fw-bold fs-5" id="valor_total" readonly>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-md-8">
                        <div class="card shadow-sm mb-4">
                            <div class="card-header bg-success text-white">
                                <h5><i class="fas fa-shopping-cart me-2"></i>' . __('admin.orders_edit.items', 'Itens') . '</h5>
                            </div>
                            <div class="card-body">
                                <div class="table-responsive">
                                    <table class="table table-hover">
                                        <thead>
                                            <tr>
                                                <th>' . __('admin.orders_edit.th_product', 'Produto') . '</th>
                                                <th>' . __('admin.orders_edit.th_store', 'Loja') . '</th>
                                                <th>' . __('admin.orders_edit.th_qty', 'Qtd') . '</th>
                                                <th>' . __('admin.orders_edit.th_price', 'Preço') . '</th>
                                                <th>' . __('admin.orders_edit.th_subtotal', 'Subtotal') . '</th>
                                                <th>' . __('common.actions', 'Ações') . '</th>
                                            </tr>
                                        </thead>
                                        <tbody id="itens_pedido">';

            foreach ($itens as $item) {
                echo '<tr class="item-row" data-item-id="' . (int) ($item['id'] ?? 0) . '" data-produto-id="' . (int) ($item['produto_id'] ?? 0) . '" data-nome-produto="' . htmlspecialchars((string) ($item['nome_produto'] ?? '')) . '" data-nome-produto-sku="' . htmlspecialchars((string) ($item['nome_produto_sku'] ?? '')) . '" data-loja="' . htmlspecialchars((string) ($item['loja'] ?? 'outro')) . '">
                        <td>
                            <div class="d-flex align-items-start gap-1">
                                <div class="flex-grow-1">
                                    <strong class="item-nome-display">' . htmlspecialchars((string) ($item['nome_produto'] ?? '')) . '</strong>
                                    <input type="text" class="form-control form-control-sm item-nome-input" value="' . htmlspecialchars((string) ($item['nome_produto'] ?? '')) . '" style="display:none;">
                                    <br><small class="text-muted">SKU: ' . htmlspecialchars((string) ($item['nome_produto_sku'] ?? 'N/A')) . '</small>
                                </div>
                                <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-1" onclick="editarNomeItem(this)" title="' . htmlspecialchars(__('admin.orders_edit.edit_product_name', 'Editar nome do produto'), ENT_QUOTES, 'UTF-8') . '">
                                    <i class="fas fa-pencil-alt" style="font-size:11px;"></i>
                                </button>
                            </div>
                        </td>
                        <td>
                            <span class="badge bg-secondary">' . ucfirst((string) ($item['loja'] ?? 'outro')) . '</span>
                        </td>
                        <td>
                            <input type="number" class="form-control form-control-sm quantidade" value="' . (int) ($item['quantidade'] ?? 0) . '" min="1" onchange="atualizarSubtotal(this)" ' . (!$canEditItens ? 'readonly' : '') . '>
                        </td>
                        <td>
                            <input type="number" class="form-control form-control-sm preco_unitario" value="' . (float) ($item['preco_unitario'] ?? 0) . '" min="0" step="0.01" onchange="atualizarSubtotal(this)" ' . (!$canEditItens ? 'readonly' : '') . '>
                        </td>
                        <td class="subtotal">' . $fmtEdit((float) ($item['subtotal'] ?? 0)) . '</td>
                        <td>
                            <button type="button" class="btn btn-sm btn-danger" onclick="removerItem(this)" ' . (!$canEditItens ? 'disabled' : '') . '>
                                <i class="fas fa-trash"></i>
                            </button>
                        </td>
                    </tr>';
            }

            echo '</tbody>
                                    </table>
                                </div>

                                <button type="button" class="btn btn-primary" onclick="abrirModalAdicionarProduto()" ' . (!$canEditItens ? 'disabled' : '') . '>
                                    <i class="fas fa-plus me-2"></i>' . __('admin.orders_edit.add_product', 'Adicionar Produto') . '
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <div class="modal fade" id="modalAdicionarProduto" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">' . __('admin.orders_edit.add_product', 'Adicionar Produto') . '</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="' . htmlspecialchars(__('common.close', 'Fechar'), ENT_QUOTES, 'UTF-8') . '"></button>
                </div>
                <div class="modal-body">
                    <div class="input-group mb-3">
                        <span class="input-group-text"><i class="fas fa-search"></i></span>
                        <input type="text" class="form-control" id="busca_produto" placeholder="' . htmlspecialchars(__('admin.orders_edit.search_product', 'Buscar produto...'), ENT_QUOTES, 'UTF-8') . '" oninput="buscarProdutos()">
                    </div>
                    <div class="row" id="lista_produtos">';

            foreach (($produtos ?? []) as $p) {
                $pid = (int) ($p['id'] ?? 0);
                $nome = (string) ($p['name'] ?? '');
                $preco = (float) ($p['price'] ?? 0);
                // Converter preço USD para moeda do pedido (apenas em pedidos BRL).
                // Em pedidos USD, o preço do catálogo já está em USD.
                if ($moedaPedido === 'BRL' && $preco > 0) {
                    $preco = round($preco * $taxaConvPedido, 2);
                }
                $sku = (string) ($p['sku'] ?? '');
                $loja = (string) ($p['loja'] ?? '');

                $jsNome = htmlspecialchars(json_encode($nome, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8');
                $jsSku = htmlspecialchars(json_encode($sku, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8');
                $jsLoja = htmlspecialchars(json_encode($loja, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8');

                echo '<div class="col-md-6 mb-2">'
                    . '<div class="card">'
                    . '<div class="card-body">'
                    . '<div class="d-flex justify-content-between align-items-start gap-2">'
                    . '<div>'
                    . '<div style="font-weight:700;">' . htmlspecialchars($nome) . '</div>'
                    . '<div class="small text-muted">SKU: ' . htmlspecialchars($sku !== '' ? $sku : 'N/A') . '</div>'
                    . (!empty($loja) ? ('<div class="small text-muted">' . __('admin.orders_edit.store_label', 'Loja:') . ' ' . htmlspecialchars($loja) . '</div>') : '')
                    . '</div>'
                    . '<div class="text-end">'
                    . '<div class="small text-muted">' . $simboloMoeda . '</div>'
                    . '<div style="font-weight:800;">' . ($exibirEmBrl ? number_format($preco, 2, ',', '.') : number_format($preco, 2, '.', ',')) . '</div>'
                    . '</div>'
                    . '</div>'
                    . '<div class="mt-2">'
                    . '<button type="button" class="btn btn-sm btn-primary" onclick="selecionarProduto(' . (int) $pid . ', ' . $jsNome . ', ' . (float) $preco . ', ' . $jsSku . ', ' . $jsLoja . ')">' . __('admin.orders_edit.add', 'Adicionar') . '</button>'
                    . '</div>'
                    . '</div>'
                    . '</div>'
                    . '</div>';
            }

            echo '        </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">' . __('common.close', 'Fechar') . '</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        (function(){
            const pedidoId = ' . (int) $id . ';
            const canEditItens = ' . ($canEditItens ? 'true' : 'false') . ';
            const temPagamentoAsaas = ' . ($temPagamentoAsaas ? 'true' : 'false') . ';
            const totalOriginalPedido = ' . json_encode((float) ($pedido['total'] ?? ($pedido['valor_total'] ?? 0))) . ';
            const EDIT_MOEDA_BRL = ' . ($exibirEmBrl ? 'true' : 'false') . ';
            const EDIT_MOEDA_SIMBOLO = ' . json_encode($simboloMoeda) . ';
            // Formata um número na moeda do pedido (BRL: 1.234,56 | USD: 1,234.56)
            function fmtMoedaEdit(v){
                v = Number(v) || 0;
                const parts = v.toFixed(2).split(".");
                const intPart = parts[0].replace(/\\B(?=(\\d{3})+(?!\\d))/g, EDIT_MOEDA_BRL ? "." : ",");
                const decSep = EDIT_MOEDA_BRL ? "," : ".";
                return (EDIT_MOEDA_BRL ? "R$ " : "US$ ") + intPart + decSep + parts[1];
            }

            // Guardar URL de origem (listagem de pedidos com paginação/filtros)
            try {
                // Prioridade 1: returnUrl passado via query string
                var urlParams = new URLSearchParams(window.location.search);
                var returnUrlParam = urlParams.get("returnUrl");
                if (returnUrlParam) {
                    sessionStorage.setItem("brz_pedidos_returnUrl", returnUrlParam);
                } else {
                    // Prioridade 2: document.referrer se vier da listagem diretamente
                    var ref = document.referrer || "";
                    if (ref && ref.indexOf("/admin/pedidos") !== -1 && ref.indexOf("/editar/") === -1) {
                        sessionStorage.setItem("brz_pedidos_returnUrl", ref);
                    }
                }
            } catch(e){}

            window.abrirModalAdicionarProduto = function(){
                if (!canEditItens) return;
                const el = document.getElementById("modalAdicionarProduto");
                if (!el) {
                    alert("' . htmlspecialchars(__('admin.orders_edit.js_modal_not_found', 'Modal de produto não encontrado na página. Atualize a página com Ctrl+F5 e tente novamente.'), ENT_QUOTES, 'UTF-8') . '");
                    return;
                }
                try {
                    const inst = bootstrap.Modal.getOrCreateInstance(el);
                    inst.show();
                } catch (e) {
                    console.error(e);
                }
            };

            window.calcularTotal = function(){
                let subtotal = 0;
                document.querySelectorAll(".item-row").forEach(function(row){
                    const qtdEl = row.querySelector(".quantidade");
                    const precoEl = row.querySelector(".preco_unitario");
                    const qtd = parseFloat(qtdEl ? qtdEl.value : 0) || 0;
                    const preco = parseFloat(precoEl ? precoEl.value : 0) || 0;
                    subtotal += qtd * preco;
                });

                const frete = parseFloat(document.getElementById("valor_frete")?.value || 0) || 0;
                const desconto = parseFloat(document.getElementById("percentual_desconto")?.value || 0) || 0;
                const valorDesconto = subtotal * (desconto / 100);
                const total = subtotal + frete - valorDesconto;

                const setVal = function(id, v){
                    const el = document.getElementById(id);
                    if (el) el.value = v;
                };

                setVal("subtotal_produtos", fmtMoedaEdit(subtotal));
                setVal("valor_desconto", fmtMoedaEdit(valorDesconto));
                setVal("valor_total", fmtMoedaEdit(total));

                // Atualizar diferença calculada
                const difCalc = document.getElementById("diferenca_calculada");
                if (difCalc) {
                    const dif = Math.max(0, total - totalOriginalPedido);
                    difCalc.value = fmtMoedaEdit(dif);
                    difCalc.style.color = dif > 0 ? "#198754" : "";
                }
            };

            window.atualizarSubtotal = function(input){
                const row = input.closest(".item-row");
                if (!row) return;
                const qtd = parseFloat(row.querySelector(".quantidade")?.value || 0) || 0;
                const preco = parseFloat(row.querySelector(".preco_unitario")?.value || 0) || 0;
                const subtotal = qtd * preco;
                const cell = row.querySelector(".subtotal");
                if (cell) cell.textContent = fmtMoedaEdit(subtotal);
                window.calcularTotal();
            };

            window.removerItem = function(btn){
                if (!canEditItens) return;
                if (confirm("' . htmlspecialchars(__('admin.orders_edit.js_confirm_remove_item', 'Tem certeza que deseja remover este item?'), ENT_QUOTES, 'UTF-8') . '")) {
                    const row = btn.closest(".item-row");
                    if (row) row.remove();
                    window.calcularTotal();
                }
            };

            window.buscarProdutos = function(){
                const termo = (document.getElementById("busca_produto")?.value || "").toLowerCase();
                document.querySelectorAll("#lista_produtos .col-md-6").forEach(function(card){
                    const texto = (card.textContent || "").toLowerCase();
                    card.style.display = texto.includes(termo) ? "block" : "none";
                });
            };

            window.selecionarProduto = function(id, nome, preco, sku, loja){
                if (!canEditItens) return;
                const tbody = document.getElementById("itens_pedido");
                if (!tbody) return;
                const newRow = tbody.insertRow();
                newRow.className = "item-row";
                newRow.setAttribute("data-produto-id", id);
                newRow.setAttribute("data-nome-produto", nome);
                newRow.setAttribute("data-nome-produto-sku", sku);
                newRow.setAttribute("data-loja", loja || "outro");

                newRow.innerHTML =
                    "<td><strong>" + nome + "</strong><br><small class=\"text-muted\">SKU: " + sku + "</small></td>" +
                    "<td><span class=\"badge bg-secondary\">" + (loja || "outro") + "</span></td>" +
                    "<td><input type=\"number\" class=\"form-control form-control-sm quantidade\" value=\"1\" min=\"1\" onchange=\"atualizarSubtotal(this)\"></td>" +
                    "<td><input type=\"number\" class=\"form-control form-control-sm preco_unitario\" value=\"" + Number(preco) + "\" min=\"0\" step=\"0.01\" onchange=\"atualizarSubtotal(this)\"></td>" +
                    "<td class=\"subtotal\">" + fmtMoedaEdit(Number(preco)) + "</td>" +
                    "<td><button type=\"button\" class=\"btn btn-sm btn-danger\" onclick=\"removerItem(this)\"><i class=\"fas fa-trash\"></i></button></td>";

                try {
                    const modalEl = document.getElementById("modalAdicionarProduto");
                    const inst = modalEl ? bootstrap.Modal.getInstance(modalEl) : null;
                    if (inst) inst.hide();
                } catch (e) {}
                window.calcularTotal();
            };

            window.salvarPedido = function(){
                const itens = [];
                document.querySelectorAll(".item-row").forEach(function(row){
                    const item = {
                        quantidade: row.querySelector(".quantidade")?.value,
                        preco_unitario: row.querySelector(".preco_unitario")?.value,
                        produto_id: row.dataset.produtoId || "",
                        nome_produto: row.dataset.nomeProduto || "",
                        nome_produto_sku: row.dataset.nomeProdutoSku || "",
                        loja: row.dataset.loja || "outro"
                    };
                    if (row.dataset.itemId) item.id = row.dataset.itemId;
                    itens.push(item);
                });

                var pesoGramas = parseFloat(document.getElementById("pedido_peso_total")?.value || "0");
                var pesoKg = pesoGramas > 0 ? (pesoGramas / 1000).toFixed(3) : "0";

                const dados = {
                    pedido_id: pedidoId,
                    status: document.getElementById("pedido_status")?.value,
                    peso_total: pesoKg,
                    altura: document.getElementById("pedido_altura")?.value,
                    largura: document.getElementById("pedido_largura")?.value,
                    comprimento: document.getElementById("pedido_comprimento")?.value,
                    frete: document.getElementById("valor_frete")?.value,
                    desconto: document.getElementById("percentual_desconto")?.value,
                    observacao_vendedor: document.getElementById("observacao_vendedor")?.value,
                    tracking_code: document.getElementById("tracking_code")?.value,
                    itens: itens
                };

                fetch("/admin/pedidos/salvar", {
                    method: "POST",
                    headers: {"Content-Type": "application/json"},
                    body: JSON.stringify(dados)
                })
                .then(function(r){ return r.json(); })
                .then(function(data){
                    if (data.success) {
                        var st = document.getElementById("pedido_status")?.value || "";
                        var label = st.replace(/_/g, " ");
                        sessionStorage.setItem("brz_pedidos_flash", "Pedido #" + pedidoId + " salvo com sucesso" + (label ? " — Status: " + label : ""));
                        var returnUrl = sessionStorage.getItem("brz_pedidos_returnUrl") || "/admin/pedidos";
                        // Adicionar âncora para rolar até o pedido na listagem
                        if (returnUrl.indexOf("#") === -1) {
                            returnUrl += "#pedido-" + pedidoId;
                        }
                        window.location.href = returnUrl;
                        return;
                    }
                    alert("' . htmlspecialchars(__('common.error', 'Erro'), ENT_QUOTES, 'UTF-8') . ': " + (data.message || "' . htmlspecialchars(__('admin.orders_edit.js_save_failed', 'Falha ao salvar'), ENT_QUOTES, 'UTF-8') . '"));
                })
                .catch(function(){
                    alert("' . htmlspecialchars(__('admin.orders_edit.js_save_error', 'Erro ao salvar pedido'), ENT_QUOTES, 'UTF-8') . '");
                });
            };

            window.atualizarSomenteStatus = function(){
                const st = document.getElementById("pedido_status")?.value;
                if (!st) return;

                // Coletar medidas junto com o status
                const itens = [];
                document.querySelectorAll(".item-row").forEach(function(row){
                    const item = {
                        quantidade: row.querySelector(".quantidade")?.value,
                        preco_unitario: row.querySelector(".preco_unitario")?.value,
                        produto_id: row.dataset.produtoId || "",
                        nome_produto: row.dataset.nomeProduto || "",
                        nome_produto_sku: row.dataset.nomeProdutoSku || "",
                        loja: row.dataset.loja || "outro"
                    };
                    if (row.dataset.itemId) item.id = row.dataset.itemId;
                    itens.push(item);
                });

                var pesoGramas2 = parseFloat(document.getElementById("pedido_peso_total")?.value || "0");
                var pesoKg2 = pesoGramas2 > 0 ? (pesoGramas2 / 1000).toFixed(3) : "0";

                const dados = {
                    pedido_id: pedidoId,
                    status: st,
                    peso_total: pesoKg2,
                    altura: document.getElementById("pedido_altura")?.value,
                    largura: document.getElementById("pedido_largura")?.value,
                    comprimento: document.getElementById("pedido_comprimento")?.value,
                    frete: document.getElementById("valor_frete")?.value,
                    desconto: document.getElementById("percentual_desconto")?.value,
                    observacao_vendedor: document.getElementById("observacao_vendedor")?.value,
                    tracking_code: document.getElementById("tracking_code")?.value,
                    itens: itens
                };

                fetch("/admin/pedidos/salvar", {
                    method: "POST",
                    headers: {"Content-Type": "application/json"},
                    body: JSON.stringify(dados)
                })
                .then(function(r){ return r.json(); })
                .then(function(data){
                    if (data.success) {
                        sessionStorage.setItem("brz_pedidos_flash", "Status do pedido #" + pedidoId + " atualizado para: " + st.replace(/_/g, " "));
                        var returnUrl = sessionStorage.getItem("brz_pedidos_returnUrl") || "/admin/pedidos";
                        window.location.href = returnUrl;
                        return;
                    }
                    alert("' . htmlspecialchars(__('common.error', 'Erro'), ENT_QUOTES, 'UTF-8') . ': " + (data.message || "' . htmlspecialchars(__('admin.orders_edit.js_status_failed', 'Falha ao atualizar status'), ENT_QUOTES, 'UTF-8') . '"));
                })
                .catch(function(){
                    alert("' . htmlspecialchars(__('admin.orders_edit.js_status_error', 'Erro ao atualizar status'), ENT_QUOTES, 'UTF-8') . '");
                });
            };

            window.gerarLinkDiferenca = function(){
                const box = document.getElementById("box_link_diferenca");
                if (!box) return;
                box.style.display = "block";
                box.className = "alert alert-info";
                box.textContent = "Gerando link de pagamento...";

                var inp = document.getElementById("diferenca_valor");
                var valManual = inp ? inp.value.trim() : "";

                fetch("/admin/pedidos/gerar-link-diferenca", {
                    method: "POST",
                    headers: { "Content-Type": "application/json" },
                    body: JSON.stringify({ pedido_id: pedidoId, valor_manual: valManual })
                })
                    .then(function(r){ return r.json(); })
                    .then(function(data){
                        if (!data || !data.success) {
                            box.className = "alert alert-danger";
                            box.textContent = (data && data.error) ? data.error : "Erro ao gerar link";
                            return;
                        }
                        const link = data.public_url || "";
                        const fullLink = window.location.origin + link;
                        box.className = "alert alert-success";
                        var html = "<div class=\\"fw-bold\\">Link de pagamento gerado</div>";
                        html += "<div class=\\"small mt-1\\">Diferença: <strong>R$ " + Number(data.diferenca).toFixed(2).replace(".", ",") + "</strong></div>";
                        if (link) {
                            html += "<div class=\\"mt-2 d-flex gap-2 align-items-center\\">";
                            html += "<input type=\\"text\\" class=\\"form-control form-control-sm\\" id=\\"link_diferenca_url\\" value=\\"" + fullLink + "\\" readonly onclick=\\"this.select()\\" style=\\"max-width:400px;\\">";
                            html += "<button class=\\"btn btn-sm btn-outline-dark\\" id=\\"btn_copiar_link\\">Copiar</button>";
                            html += "<a class=\\"btn btn-sm btn-outline-primary\\" href=\\"" + link + "\\" target=\\"_blank\\" rel=\\"noopener\\">Abrir</a>";
                            html += "</div>";
                        }
                        box.innerHTML = html;
                        if (link) {
                            var btnCopiar = document.getElementById("btn_copiar_link");
                            if (btnCopiar) {
                                btnCopiar.addEventListener("click", function(){
                                    navigator.clipboard.writeText(fullLink).then(function(){
                                        btnCopiar.textContent = "Copiado!";
                                        setTimeout(function(){ btnCopiar.textContent = "Copiar"; }, 1500);
                                    });
                                });
                            }
                        }
                    })
                    .catch(function(){
                        box.className = "alert alert-danger";
                        box.textContent = "Erro ao gerar o link de pagamento.";
                    });
            };

            window.gerarCobrancaDiferenca = function(){
                return window.gerarLinkDiferenca();
            };

            window.calcularTotal();

            window.editarNomeItem = function(btn){
                var td = btn.closest("td");
                if (!td) return;
                var display = td.querySelector(".item-nome-display");
                var input = td.querySelector(".item-nome-input");
                if (!display || !input) return;

                if (input.style.display === "none") {
                    input.value = display.textContent.trim();
                    display.style.display = "none";
                    input.style.display = "";
                    input.focus();
                    input.select();
                    btn.innerHTML = "<i class=\"fas fa-check\" style=\"font-size:11px;\"></i>";
                    btn.classList.remove("btn-outline-secondary");
                    btn.classList.add("btn-success");
                } else {
                    var novoNome = input.value.trim();
                    if (novoNome === "") {
                        alert("' . htmlspecialchars(__('admin.orders_edit.js_name_empty', 'O nome não pode ficar vazio.'), ENT_QUOTES, 'UTF-8') . '");
                        input.focus();
                        return;
                    }
                    display.textContent = novoNome;
                    display.style.display = "";
                    input.style.display = "none";
                    btn.innerHTML = "<i class=\"fas fa-pencil-alt\" style=\"font-size:11px;\"></i>";
                    btn.classList.remove("btn-success");
                    btn.classList.add("btn-outline-secondary");

                    var row = btn.closest(".item-row");
                    if (row) row.dataset.nomeProduto = novoNome;
                }
            };

            // --- Peso em gramas: exibir equivalente em kg em tempo real ---
            (function(){
                var pesoInput = document.getElementById("pedido_peso_total");
                var pesoDisplay = document.getElementById("peso_kg_display");
                function atualizarPesoKg(){
                    if (!pesoInput || !pesoDisplay) return;
                    var g = parseFloat(pesoInput.value) || 0;
                    if (g > 0) {
                        var kg = (g / 1000).toFixed(3).replace(".", ",");
                        pesoDisplay.textContent = "= " + kg + " kg";
                    } else {
                        pesoDisplay.textContent = "";
                    }
                }
                if (pesoInput) {
                    pesoInput.addEventListener("input", atualizarPesoKg);
                    atualizarPesoKg(); // exibir ao carregar
                }
            })();
        })();
    </script>
</body>
</html>';

    } catch (\Exception $e) {
        echo '<div class="alert alert-danger">' . __('common.error', 'Erro') . ': ' . $e->getMessage() . '</div>';
        echo '<a href="/admin/pedidos" class="btn btn-secondary">' . __('common.back', 'Voltar') . '</a>';
        exit;

    }

    }

    public function gerarLinkDiferenca($request) {
        header('Content-Type: application/json; charset=UTF-8');

        try {
            $dados = json_decode(file_get_contents('php://input'), true);
            $pedidoId = (int) ($dados['pedido_id'] ?? 0);
            $valorManual = trim((string) ($dados['valor_manual'] ?? ''));

            if ($pedidoId <= 0) {
                echo json_encode(['success' => false, 'error' => __('admin.orders_edit.invalid_order', 'Pedido inválido')]);
                return;
            }

            $auth = new AuthService();
            $admin = $auth->getUsuarioLogado();
            $adminId = (int) ($admin['id'] ?? 0);

            // Buscar pedido
            $st = $this->connection->prepare('SELECT * FROM pedidos WHERE id = ? LIMIT 1');
            $st->execute([$pedidoId]);
            $pedido = $st->fetch(\PDO::FETCH_ASSOC);
            if (!$pedido) {
                echo json_encode(['success' => false, 'error' => __('admin.orders_edit.order_not_found', 'Pedido não encontrado')]);
                return;
            }

            $totalAtual = (float) ($pedido['total'] ?? ($pedido['valor_total'] ?? 0));
            $moeda = strtoupper(trim((string) ($pedido['moeda'] ?? 'BRL')));
            if ($moeda === '') $moeda = 'BRL';

            // Calcular subtotal atual dos itens
            $itensTable = $this->getItensTableForPedido($pedidoId);
            $colsItens = $this->getColsFromTable($itensTable);
            $colSub = in_array('subtotal', $colsItens, true) ? 'subtotal' : null;
            $subtotalItens = 0.0;
            if ($colSub) {
                $stSub = $this->connection->prepare("SELECT COALESCE(SUM({$colSub}), 0) FROM {$itensTable} WHERE pedido_id = ?");
                $stSub->execute([$pedidoId]);
                $subtotalItens = (float) ($stSub->fetchColumn() ?: 0);
            }

            // Calcular diferença
            $diferenca = 0.0;
            if ($valorManual !== '' && is_numeric(str_replace(',', '.', $valorManual))) {
                $diferenca = (float) str_replace(',', '.', $valorManual);
            } else {
                // Diferença = total atual dos itens recalculado - total original do pedido
                $diferenca = round(max(0, $subtotalItens - $totalAtual), 2);
                if ($diferenca <= 0) {
                    // Tentar: novo total (subtotal + taxas) - total original
                    $taxaServico = (float) ($pedido['servicos'] ?? ($pedido['taxa_servico'] ?? 0));
                    $impostos = (float) ($pedido['impostos'] ?? ($pedido['valor_impostos'] ?? 0));
                    $frete = (float) ($pedido['frete'] ?? ($pedido['valor_frete'] ?? 0));
                    $novoTotal = $subtotalItens + $taxaServico + $impostos + $frete;
                    $diferenca = round(max(0, $novoTotal - $totalAtual), 2);
                }
            }

            if ($diferenca <= 0) {
                echo json_encode(['success' => false, 'error' => __('admin.orders_edit.no_difference', 'Sem diferença a cobrar. Adicione itens e salve o pedido primeiro.')]);
                return;
            }

            // Buscar itens novos (os que foram adicionados após o pedido original)
            // Para simplificar, usamos a descrição genérica
            $codigoPedido = (string) ($pedido['codigo_pedido'] ?? ($pedido['numero_pedido'] ?? $pedidoId));
            $descricao = 'Diferença pedido #' . $codigoPedido;

            // Criar Payment Link via PaymentLinkService
            $svc = new \App\Services\PaymentLinkService();
            $result = $svc->createLink([
                'currency' => $moeda,
                'products' => [
                    ['name' => $descricao, 'value' => $diferenca]
                ],
                'taxa_servico_valor' => 0,
                'impostos_valor' => 0,
                'descricao' => $descricao,
            ], $adminId);

            if (empty($result['success'])) {
                echo json_encode(['success' => false, 'error' => $result['error'] ?? __('admin.orders_edit.link_creation_failed', 'Falha ao criar link')]);
                return;
            }

            // Registrar no pedido quem gerou o link (para comissão)
            try {
                $colsPed = $this->getColsFromTable('pedidos');
                $sets = [];
                $params = [':id' => $pedidoId];

                // Garantir colunas de diferença existam
                $needCols = [
                    'diferenca_link_id' => "ALTER TABLE pedidos ADD COLUMN diferenca_link_id INT NULL",
                    'diferenca_valor' => "ALTER TABLE pedidos ADD COLUMN diferenca_valor DECIMAL(10,2) NULL",
                    'diferenca_vendedor_id' => "ALTER TABLE pedidos ADD COLUMN diferenca_vendedor_id INT NULL",
                    'diferenca_created_at' => "ALTER TABLE pedidos ADD COLUMN diferenca_created_at DATETIME NULL",
                ];
                foreach ($needCols as $col => $ddl) {
                    if (!in_array($col, $colsPed, true)) {
                        try { $this->connection->exec($ddl); } catch (\Exception $e) {}
                    }
                }

                $sets[] = 'diferenca_link_id = :lid';
                $params[':lid'] = (int) $result['id'];
                $sets[] = 'diferenca_valor = :dval';
                $params[':dval'] = $diferenca;
                $sets[] = 'diferenca_vendedor_id = :vid';
                $params[':vid'] = $adminId;
                $sets[] = 'diferenca_created_at = NOW()';

                if (!empty($sets)) {
                    $stUpd = $this->connection->prepare('UPDATE pedidos SET ' . implode(', ', $sets) . ' WHERE id = :id');
                    $stUpd->execute($params);
                }
            } catch (\Exception $e) {
                error_log('[DIFERENCA_LINK] Erro ao registrar no pedido: ' . $e->getMessage());
            }

            echo json_encode([
                'success' => true,
                'diferenca' => $diferenca,
                'link_id' => $result['id'],
                'public_url' => $result['public_url'],
                'token' => $result['token'],
                'moeda' => $moeda,
            ]);
        } catch (\Exception $e) {
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Re-sincroniza os itens da(s) invoice(s) do pedido (pedido_invoice_items) com os
     * itens atuais de pedido_itens. Necessário porque a etiqueta lê o valor declarado
     * da invoice (snapshot), que não é atualizado automaticamente ao editar o pedido.
     *
     * Recria os invoice_items a partir de pedido_itens (mesma lógica da liberação de invoice),
     * preservando nome/ncm/peso via fallback em pacotes_recebidos quando aplicável.
     */
    private function sincronizarInvoiceItens(int $pedidoId): void {
        if ($pedidoId <= 0) {
            return;
        }
        if (!$this->tableExists('pedido_invoices') || !$this->tableExists('pedido_invoice_items')) {
            return;
        }

        $db = $this->connection;

        // Buscar invoices do pedido (todas as não canceladas) para manter a etiqueta coerente.
        $stInv = $db->prepare("SELECT id FROM pedido_invoices WHERE pedido_id = ? AND (status IS NULL OR status <> 'cancelado')");
        $stInv->execute([$pedidoId]);
        $invoiceIds = $stInv->fetchAll(\PDO::FETCH_COLUMN) ?: [];
        if (empty($invoiceIds)) {
            return; // Pedido sem invoice: nada a sincronizar (etiqueta usará pedido_itens direto).
        }

        // Itens atuais do pedido
        $itensTable = $this->getItensTableForPedido($pedidoId);
        $stItens = $db->prepare("SELECT * FROM {$itensTable} WHERE pedido_id = ? ORDER BY id ASC");
        $stItens->execute([$pedidoId]);
        $itens = $stItens->fetchAll(\PDO::FETCH_ASSOC) ?: [];
        if (empty($itens)) {
            return;
        }

        // Montar os itens normalizados (declaration_value = preço atual; fallback pacotes_recebidos)
        $novos = [];
        foreach ($itens as $it) {
            $nome = trim((string) ($it['nome_produto'] ?? ($it['produto_nome'] ?? ($it['nome'] ?? ($it['nome_item'] ?? '')))));
            $ncm = (string) ($it['ncm'] ?? ($it['produto_ncm'] ?? ''));
            // O valor declarado deve seguir o preço atual do item (corrigido pelo admin).
            $decl = (float) ($it['preco_unitario'] ?? ($it['valor_unitario'] ?? ($it['declaration_value'] ?? 0)));
            if ($decl <= 0) {
                $decl = (float) ($it['declaration_value'] ?? 0);
            }
            $peso = (float) ($it['peso_kg'] ?? ($it['peso'] ?? 0));
            $qtd = (int) ($it['quantidade'] ?? 1);
            $pacoteId = isset($it['pacote_id']) ? (int) $it['pacote_id'] : 0;
            $foto = $it['foto_url'] ?? null;

            if ($pacoteId > 0) {
                try {
                    $stPac = $db->prepare('SELECT nome, ncm, foto_url, peso_kg FROM pacotes_recebidos WHERE id = ? LIMIT 1');
                    $stPac->execute([$pacoteId]);
                    $pac = $stPac->fetch(\PDO::FETCH_ASSOC);
                    if ($pac) {
                        if ($nome === '' || strpos($nome, 'Produto #') === 0) $nome = (string) ($pac['nome'] ?? $nome);
                        if ($ncm === '') $ncm = (string) ($pac['ncm'] ?? '');
                        if (empty($foto)) $foto = $pac['foto_url'] ?? null;
                        if ($peso <= 0) $peso = (float) ($pac['peso_kg'] ?? 0);
                    }
                } catch (\Throwable $e) {}
            }

            if ($nome === '') $nome = 'Produto';

            $novos[] = [
                'pedido_item_id' => (int) ($it['id'] ?? 0),
                'pacote_id' => $pacoteId > 0 ? $pacoteId : null,
                'nome_produto' => $nome,
                'ncm' => $ncm !== '' ? $ncm : null,
                'declaration_value' => round($decl, 2),
                'peso_kg' => $peso,
                'quantidade' => $qtd,
                'foto_url' => $foto,
            ];
        }

        // Descobrir colunas realmente existentes em pedido_invoice_items
        $colsInv = $this->getColsFromTable('pedido_invoice_items');

        foreach ($invoiceIds as $invId) {
            $invId = (int) $invId;
            try {
                $db->prepare('DELETE FROM pedido_invoice_items WHERE invoice_id = ?')->execute([$invId]);
                foreach ($novos as $n) {
                    $map = array_merge(['invoice_id' => $invId], $n);
                    $insCols = [];
                    $insPh = [];
                    $insParams = [];
                    foreach ($map as $c => $v) {
                        if (in_array($c, $colsInv, true)) {
                            $insCols[] = $c;
                            $insPh[] = ':' . $c;
                            $insParams[':' . $c] = $v;
                        }
                    }
                    if (empty($insCols)) continue;
                    $sql = 'INSERT INTO pedido_invoice_items (' . implode(', ', $insCols) . ') VALUES (' . implode(', ', $insPh) . ')';
                    $db->prepare($sql)->execute($insParams);
                }
            } catch (\Throwable $e) {
                error_log('[PedidosEdit] Falha ao recriar invoice_items invoice ' . $invId . ': ' . $e->getMessage());
            }
        }
    }

    public function salvar($request) {
        try {
            // Pedidos grandes podem exceder o limite padrão de memória/tempo
            @ini_set('memory_limit', '512M');
            @set_time_limit(120);

            error_log('[EDIT_SAVE_V2] AdminPedidosEditController::salvar() chamado - versao sem lista_compras');
            $dados = json_decode(file_get_contents('php://input'), true);

            $pedidoId = (int) ($dados['pedido_id'] ?? 0);
            if ($pedidoId <= 0) {
                echo json_encode(['success' => false, 'message' => __('admin.orders_edit.invalid_order', 'Pedido inválido')]);
                return;
            }

            $auth = new AuthService();
            $usuarioLogado = $auth->getUsuarioLogado();
            $audUsuarioId = (int) ($usuarioLogado['id'] ?? 0);

            $oldPedido = [];
            try {
                $stOld = $this->connection->prepare('SELECT * FROM pedidos WHERE id = :id LIMIT 1');
                $stOld->execute([':id' => $pedidoId]);
                $oldPedido = $stOld->fetch(\PDO::FETCH_ASSOC) ?: [];
            } catch (\Throwable $e) {
                $oldPedido = [];
            }

            $oldItensResumo = [];
            try {
                $tOld = $this->getItensTableForPedido($pedidoId);
                $stOldItens = $this->connection->prepare('SELECT produto_id, quantidade, preco_unitario, subtotal FROM ' . $tOld . ' WHERE pedido_id = :id');
                $stOldItens->execute([':id' => $pedidoId]);
                $oldItensResumo = $stOldItens->fetchAll(\PDO::FETCH_ASSOC) ?: [];
            } catch (\Throwable $e) {
                $oldItensResumo = [];
            }

            $oldStatus = '';
            try {
                $stmtOld = $this->connection->prepare('SELECT status FROM pedidos WHERE id = :id LIMIT 1');
                $stmtOld->execute([':id' => $pedidoId]);
                $oldStatus = (string) ($stmtOld->fetchColumn() ?: '');
            } catch (\Exception $e) {
                $oldStatus = '';
            }

            $statusOldNorm = strtolower(trim((string) $oldStatus));
            $cicloFechadoOld = in_array($statusOldNorm, [
                'produto_consolidado',
                'em_transporte',
                'aguardando_liberacao_aduaneira',
                'enviado_ao_destinatario',
                'enviado',
                'entregue',
            ], true);

            $oldQtyByProduto = [];
            if ($cicloFechadoOld) {
                $tOld = $this->getItensTableForPedido($pedidoId);
                try {
                    $stmtOldItens = $this->connection->prepare('SELECT produto_id, quantidade FROM ' . $tOld . ' WHERE pedido_id = :id');
                    $stmtOldItens->execute([':id' => $pedidoId]);
                    $rows = $stmtOldItens->fetchAll(\PDO::FETCH_ASSOC) ?: [];
                    foreach ($rows as $r) {
                        $pid = (int) ($r['produto_id'] ?? 0);
                        $q = (int) ($r['quantidade'] ?? 0);
                        if ($pid <= 0 || $q <= 0) continue;
                        $oldQtyByProduto[$pid] = ($oldQtyByProduto[$pid] ?? 0) + $q;
                    }
                } catch (\Exception $e) {
                    $oldQtyByProduto = [];
                }
            }

            // Se estiver pago, permite salvar status e medidas, mas não altera itens
            $isPago = strtolower(trim($oldStatus)) === 'pago';

            $newStatus = (string) ($dados['status'] ?? '');
            $cicloFechado = in_array($newStatus, [
                'produto_consolidado',
                'em_transporte',
                'aguardando_liberacao_aduaneira',
                'enviado_ao_destinatario',
                'enviado',
                'entregue',
            ], true);

            $this->ensurePedidoMedidasColumns();

            $pesoTotal = (float) str_replace(',', '.', (string) ($dados['peso_total'] ?? '0'));
            $altura = (float) str_replace(',', '.', (string) ($dados['altura'] ?? '0'));
            $largura = (float) str_replace(',', '.', (string) ($dados['largura'] ?? '0'));
            $comprimento = (float) str_replace(',', '.', (string) ($dados['comprimento'] ?? '0'));

            if ($cicloFechado) {
                if ($pesoTotal <= 0 || $altura <= 0 || $largura <= 0 || $comprimento <= 0) {
                    echo json_encode([
                        'success' => false,
                        'message' => __('admin.orders_edit.measures_required', 'Para marcar como Caixa Fechada (ou status seguintes), preencha Peso real (gramas), Altura, Largura e Comprimento.')
                    ]);
                    return;
                }
            }
            $statusReserva = $cicloFechado ? 'finalizada' : 'ativa';

            // Garantir coluna nome_produto nas tabelas de itens (DDL antes da transação)
            $itensTablesPreCheck = [];
            if ($this->tableExists('pedido_itens')) $itensTablesPreCheck[] = 'pedido_itens';
            if ($this->tableExists('pedido_items')) $itensTablesPreCheck[] = 'pedido_items';
            if (empty($itensTablesPreCheck)) $itensTablesPreCheck[] = $this->getItensTable();
            foreach ($itensTablesPreCheck as $t) {
                if (!$this->columnExists($t, 'nome_produto')) {
                    try { $this->connection->exec("ALTER TABLE {$t} ADD COLUMN nome_produto VARCHAR(255) DEFAULT NULL"); } catch (\Exception $e) {}
                }
            }

            $this->connection->beginTransaction();

            if ($cicloFechadoOld && !empty($oldQtyByProduto) && $this->tableExists('estoque_interno')) {
                $newQtyByProduto = [];
                foreach (($dados['itens'] ?? []) as $it) {
                    $pid = (int) ($it['produto_id'] ?? 0);
                    $q = (int) ($it['quantidade'] ?? 0);
                    if ($pid <= 0 || $q <= 0) continue;
                    $newQtyByProduto[$pid] = ($newQtyByProduto[$pid] ?? 0) + $q;
                }

                $colsEstoque = $this->getColsFromTable('estoque_interno');
                $hasProdutoId = in_array('produto_id', $colsEstoque, true);
                $hasQuantidade = in_array('quantidade', $colsEstoque, true);
                if ($hasProdutoId && $hasQuantidade) {
                    foreach ($oldQtyByProduto as $produtoId => $qOld) {
                        $qNew = (int) ($newQtyByProduto[$produtoId] ?? 0);
                        $delta = (int) $qOld - (int) $qNew;
                        if ($delta <= 0) {
                            continue;
                        }

                        try {
                            $stmtPick = $this->connection->prepare('SELECT id, quantidade FROM estoque_interno WHERE produto_id = :produto_id ORDER BY id ASC LIMIT 1');
                            $stmtPick->execute([':produto_id' => (int) $produtoId]);
                            $loc = $stmtPick->fetch(\PDO::FETCH_ASSOC);
                            if (is_array($loc) && (int) ($loc['id'] ?? 0) > 0) {
                                $locId = (int) $loc['id'];
                                $qAtual = (int) ($loc['quantidade'] ?? 0);
                                $stmtUp = $this->connection->prepare('UPDATE estoque_interno SET quantidade = :q WHERE id = :id LIMIT 1');
                                $stmtUp->execute([':q' => ($qAtual + $delta), ':id' => $locId]);
                            } else {
                                $insertCols = ['produto_id', 'quantidade'];
                                $insertVals = [':produto_id', ':quantidade'];
                                $params = [':produto_id' => (int) $produtoId, ':quantidade' => (int) $delta];

                                if (in_array('created_at', $colsEstoque, true)) {
                                    $insertCols[] = 'created_at';
                                    $insertVals[] = 'NOW()';
                                }

                                $sqlIns = 'INSERT INTO estoque_interno (' . implode(',', $insertCols) . ') VALUES (' . implode(',', $insertVals) . ')';
                                $stmtIns = $this->connection->prepare($sqlIns);
                                $stmtIns->execute($params);
                            }
                        } catch (\Exception $e) {
                        }
                    }
                }
            }

            // Recalcular reservas baseado no novo estado do pedido (NÃO toca na lista_compras)
            // A lista_compras é gerenciada pelo fluxo de compras (concluirCompras/atualizarStatus)
            if ($this->tableExists('estoque_reservas') && $this->columnExists('estoque_reservas', 'pedido_id')) {
                try {
                    $stmt = $this->connection->prepare("DELETE FROM estoque_reservas WHERE pedido_id = :pedido_id");
                    $stmt->execute([':pedido_id' => $pedidoId]);
                } catch (\Exception $e) {
                }
            }

            // Primeiro, remover todos os itens existentes do pedido (sincronizar tabelas quando ambas existirem)
            $itensTables = [];
            if ($this->tableExists('pedido_itens')) $itensTables[] = 'pedido_itens';
            if ($this->tableExists('pedido_items')) $itensTables[] = 'pedido_items';
            if (empty($itensTables)) $itensTables[] = $this->getItensTable();

            // Tabela principal para INSERT (a mesma usada na leitura do pedido)
            $itensTablePrincipal = $this->getItensTableForPedido($pedidoId);

            $subtotal = 0;

            if (!$isPago) {
            // Preservar dados extras dos itens existentes (foto_url, tipo_item, declaration_value, etc.)
            // que o frontend não envia mas que devem ser mantidos após o re-insert
            $dadosExtrasItens = []; // produto_id => [foto_url, tipo_item, ...]
            try {
                $colsPreserve = $this->getColsFromTable($itensTablePrincipal);
                $extraCols = [];
                foreach (['foto_url', 'tipo_item', 'pacote_id', 'declaration_value', 'comprovante_url', 'ncm', 'nome_item'] as $ec) {
                    if (in_array($ec, $colsPreserve, true)) $extraCols[] = $ec;
                }
                if (!empty($extraCols)) {
                    $stExtra = $this->connection->prepare('SELECT produto_id, ' . implode(',', $extraCols) . ' FROM ' . $itensTablePrincipal . ' WHERE pedido_id = ?');
                    $stExtra->execute([$pedidoId]);
                    $extraRows = $stExtra->fetchAll(\PDO::FETCH_ASSOC) ?: [];
                    foreach ($extraRows as $er) {
                        $epid = (int) ($er['produto_id'] ?? 0);
                        if ($epid > 0) {
                            $dadosExtrasItens[$epid] = $er;
                        }
                    }
                    unset($extraRows);
                }
            } catch (\Throwable $e) {}

            // DELETE de TODAS as tabelas (limpar fantasmas de ambas)
            foreach ($itensTables as $t) {
                // Deletar TODOS os itens do pedido (o frontend reenvia a lista completa)
                $stmt = $this->connection->prepare("DELETE FROM {$t} WHERE pedido_id = :pedido_id");
                $stmt->execute([':pedido_id' => $pedidoId]);
            }

            // Cache de colunas por tabela (evitar DESCRIBE repetido a cada item)
            $colsCache = [];
            $colsCache[$itensTablePrincipal] = $this->getColsFromTable($itensTablePrincipal);

            // Calcular subtotal e inserir novos itens (APENAS na tabela principal)
            // De-duplicar itens (evitar que itens repetidos do frontend sejam inseridos múltiplas vezes)
            $itensParaSalvar = $dados['itens'] ?? [];
            $itensDedup = [];
            foreach ($itensParaSalvar as $item) {
                $dedupKey = (string) ($item['produto_id'] ?? '0') . '|' . (string) ($item['nome_produto'] ?? '') . '|' . (string) ($item['preco_unitario'] ?? '0');
                if (isset($itensDedup[$dedupKey])) {
                    // Somar quantidade em vez de duplicar
                    $itensDedup[$dedupKey]['quantidade'] = (int) ($itensDedup[$dedupKey]['quantidade'] ?? 0) + (int) ($item['quantidade'] ?? 0);
                } else {
                    $itensDedup[$dedupKey] = $item;
                }
            }
            $itensParaSalvar = array_values($itensDedup);
            unset($itensDedup);

            foreach ($itensParaSalvar as $itemIdx => $item) {
                // Itens de redirecionamento NÃO têm valor de produto: o subtotal
                // deve permanecer SEMPRE zero (o valor cobrado vem do frete/declaração,
                // não do item). Sem esta guarda, ao salvar a edição o item recebia
                // preco_unitario = declaration_value e subtotal = valor * qtd, inflando
                // pedidos.subtotal/total e os relatórios.
                $pidItem = (int) ($item['produto_id'] ?? 0);
                $tipoItemAtual = (string) ($item['tipo_item'] ?? ($dadosExtrasItens[$pidItem]['tipo_item'] ?? ''));
                $ehRedirecionamento = ($tipoItemAtual === 'pacote_redirecionamento') || ($pidItem >= 999990);

                if ($ehRedirecionamento) {
                    $subtotalItem = 0.0;
                } else {
                    $subtotalItem = ((float) ($item['quantidade'] ?? 0)) * ((float) ($item['preco_unitario'] ?? 0));
                }
                $subtotal += $subtotalItem;

                // Inserir novo item apenas na tabela principal
                $t = $itensTablePrincipal;
                $cols = $colsCache[$t] ?? [];
                if (!empty($cols)) {

                    $insertCols = [];
                    $insertVals = [];
                    $params = [];

                    $map = [
                        'pedido_id' => $pedidoId,
                        'produto_id' => (int) ($item['produto_id'] ?? 0),
                        'quantidade' => (int) ($item['quantidade'] ?? 0),
                        'preco_unitario' => $ehRedirecionamento ? 0.0 : (float) ($item['preco_unitario'] ?? 0),
                        'subtotal' => (float) $subtotalItem,
                        'nome_produto' => (string) ($item['nome_produto'] ?? ''),
                        'produto_nome' => (string) ($item['nome_produto'] ?? ''),
                        'nome' => (string) ($item['nome_produto'] ?? ''),
                        'nome_item' => (string) ($item['nome_produto'] ?? ''),
                        'nome_produto_sku' => (string) ($item['nome_produto_sku'] ?? ''),
                        'loja' => (string) ($item['loja'] ?? ''),
                    ];

                    // Complementar com dados extras preservados (foto_url, tipo_item, etc.)
                    $pid = (int) ($item['produto_id'] ?? 0);
                    if ($pid > 0 && isset($dadosExtrasItens[$pid])) {
                        $extras = $dadosExtrasItens[$pid];
                        foreach (['foto_url', 'tipo_item', 'pacote_id', 'declaration_value', 'comprovante_url', 'ncm'] as $extraField) {
                            if (isset($extras[$extraField]) && $extras[$extraField] !== '' && $extras[$extraField] !== null) {
                                $map[$extraField] = $extras[$extraField];
                            }
                        }
                        // nome_item: só preencher se estiver vazio no map
                        if (empty($map['nome_item']) && !empty($extras['nome_item'])) {
                            $map['nome_item'] = $extras['nome_item'];
                        }
                    }

                    // Fallback: buscar declaration_value do pacotes_recebidos se não veio dos extras
                    if (empty($map['declaration_value']) && $pid >= 999990) {
                        $pacIdFallback = $pid - 999990;
                        if ($pacIdFallback > 0) {
                            try {
                                $stDeclFb = $this->connection->prepare('SELECT declaration_value FROM pacotes_recebidos WHERE id = ? LIMIT 1');
                                $stDeclFb->execute([$pacIdFallback]);
                                $declFb = (float) ($stDeclFb->fetchColumn() ?: 0);
                                if ($declFb > 0) {
                                    $map['declaration_value'] = $declFb;
                                }
                            } catch (\Throwable $e) {}
                        }
                    }

                    // Itens de redirecionamento: manter subtotal/preço zerados mesmo que
                    // exista declaration_value (o valor declarado serve para etiqueta/invoice,
                    // NÃO para compor o subtotal do pedido). Preservamos o declaration_value
                    // já definido acima, mas forçamos preco_unitario e subtotal em zero.
                    if ($ehRedirecionamento) {
                        $map['preco_unitario'] = 0.0;
                        $map['subtotal'] = 0.0;
                        $subtotalItem = 0.0;
                    } elseif ((float) ($map['preco_unitario'] ?? 0) <= 0 && !empty($map['declaration_value']) && (float) $map['declaration_value'] > 0) {
                        // Se preco_unitario é 0 mas declaration_value existe, usar como preço
                        $map['preco_unitario'] = (float) $map['declaration_value'];
                        $map['subtotal'] = (float) $map['declaration_value'] * (int) ($item['quantidade'] ?? 1);
                        $subtotalItem = $map['subtotal'];
                    } elseif ((float) ($map['preco_unitario'] ?? 0) > 0) {
                        // O admin definiu um preço válido: o valor declarado (usado na etiqueta/invoice)
                        // DEVE acompanhar o novo preço. Caso contrário, a etiqueta continuaria com
                        // o declaration_value antigo (ex.: 1.349,00 após correção para 13,49).
                        $map['declaration_value'] = (float) $map['preco_unitario'];
                    }

                    foreach ($map as $c => $v) {
                        if (in_array($c, $cols, true)) {
                            $insertCols[] = $c;
                            $ph = ':' . $c;
                            $insertVals[] = $ph;
                            $params[$ph] = $v;
                        }
                    }

                    if (in_array('created_at', $cols, true)) {
                        $insertCols[] = 'created_at';
                        $insertVals[] = 'NOW()';
                    }

                    if (empty($insertCols)) {
                        continue;
                    }

                    $sql = 'INSERT INTO ' . $t . ' (' . implode(', ', $insertCols) . ') VALUES (' . implode(', ', $insertVals) . ')';
                    $stmt = $this->connection->prepare($sql);
                    $stmt->execute($params);
                }

                // Estoque: reservar o que houver disponível
                $produtoId = (int) ($item['produto_id'] ?? 0);
                $qtdPedido = (int) ($item['quantidade'] ?? 0);
                if ($produtoId > 0 && $qtdPedido > 0) {
                    $estoqueTotal = $this->getTotalEstoqueProduto($produtoId);
                    $reservadoOutros = $this->getTotalReservadoAtivoProdutoSemPedido($produtoId, $pedidoId);
                    $disponivel = $estoqueTotal - $reservadoOutros;
                    if ($disponivel < 0) {
                        $disponivel = 0;
                    }

                    $reservar = $qtdPedido;
                    if ($reservar > $disponivel) {
                        $reservar = $disponivel;
                    }
                    if ($reservar > 0) {
                        $this->upsertReserva($pedidoId, $produtoId, $reservar, $statusReserva);
                    }
                }
            }

            } // end if (!$isPago) — processamento de itens

            // Se pago, recalcular subtotal a partir dos itens existentes
            if ($isPago) {
                try {
                    $itensTable = $this->tableExists('pedido_itens') ? 'pedido_itens' : $this->getItensTable();
                    $stSub = $this->connection->prepare("SELECT COALESCE(SUM(subtotal), 0) FROM {$itensTable} WHERE pedido_id = :pid");
                    $stSub->execute([':pid' => $pedidoId]);
                    $subtotal = (float) ($stSub->fetchColumn() ?: 0);
                } catch (\Exception $e) { $subtotal = 0; }
            }

            // Calcular valores
            $frete = (float) ($dados['frete'] ?? 0);
            $percentualDesconto = (float) ($dados['desconto'] ?? 0);
            $valorDesconto = $subtotal * ($percentualDesconto / 100);
            $total = $subtotal + $frete - $valorDesconto;

            // Atualizar pedido
            $colsPedidos = $this->getColsFromTable('pedidos');
            $setParts = [];
            $paramsUpd = [':pedido_id' => $pedidoId];

            $setParts[] = 'status = :status';
            $paramsUpd[':status'] = $newStatus;

            $setParts[] = 'frete = :frete';
            $paramsUpd[':frete'] = $frete;

            $setParts[] = 'subtotal = :subtotal';
            $paramsUpd[':subtotal'] = $subtotal;

            $setParts[] = 'total = :total';
            $paramsUpd[':total'] = $total;

            if (is_array($colsPedidos) && in_array('observacao_vendedor', $colsPedidos, true)) {
                $setParts[] = 'observacao_vendedor = :observacao_vendedor';
                $paramsUpd[':observacao_vendedor'] = (string) ($dados['observacao_vendedor'] ?? '');
            }

            // Tracking code (código de rastreio)
            if (array_key_exists('tracking_code', $dados)) {
                $trackingCandidates = ['tracking_code', 'codigo_rastreio', 'rastreamento', 'tracking'];
                $trackingCol = null;
                foreach ($trackingCandidates as $candidate) {
                    if (is_array($colsPedidos) && in_array($candidate, $colsPedidos, true)) {
                        $trackingCol = $candidate;
                        break;
                    }
                }
                if ($trackingCol) {
                    $trackingValue = trim((string) ($dados['tracking_code'] ?? ''));
                    $setParts[] = $trackingCol . ' = :tracking_code';
                    $paramsUpd[':tracking_code'] = $trackingValue !== '' ? $trackingValue : null;
                }
            }

            if (is_array($colsPedidos) && in_array('peso_total', $colsPedidos, true)) {
                $setParts[] = 'peso_total = :peso_total';
                $paramsUpd[':peso_total'] = $pesoTotal > 0 ? $pesoTotal : null;
            }
            if (is_array($colsPedidos) && in_array('altura', $colsPedidos, true)) {
                $setParts[] = 'altura = :altura';
                $paramsUpd[':altura'] = $altura > 0 ? $altura : null;
            }
            if (is_array($colsPedidos) && in_array('largura', $colsPedidos, true)) {
                $setParts[] = 'largura = :largura';
                $paramsUpd[':largura'] = $largura > 0 ? $largura : null;
            }
            if (is_array($colsPedidos) && in_array('comprimento', $colsPedidos, true)) {
                $setParts[] = 'comprimento = :comprimento';
                $paramsUpd[':comprimento'] = $comprimento > 0 ? $comprimento : null;
            }

            // Se marcar como pago/aprovado, manter payment_status/pago_em consistentes (impacta comissões)
            $paidValues = ['pago','paid','approved','aprovado','concluido','concluído','confirmed','received','succeeded','success'];
            $isPaid = in_array(strtolower(trim((string) $newStatus)), $paidValues, true);
            if ($isPaid && is_array($colsPedidos)) {
                if (in_array('payment_status', $colsPedidos, true)) {
                    $setParts[] = 'payment_status = :payment_status';
                    $paramsUpd[':payment_status'] = 'approved';
                }
                if (in_array('pago_em', $colsPedidos, true)) {
                    $setParts[] = 'pago_em = COALESCE(pago_em, NOW())';
                }
            }

            $stmt = $this->connection->prepare('UPDATE pedidos SET ' . implode(', ', $setParts) . ' WHERE id = :pedido_id');
            $stmt->execute($paramsUpd);

            // Criar/atualizar pendências na lista_compras quando o pedido está pago
            $statusNewNormLC = strtolower(trim((string) $newStatus));
            $statusPagos = ['pago', 'paid', 'approved', 'aprovado'];
            $newEhPago = in_array($statusNewNormLC, $statusPagos, true);
            if ($newEhPago && $this->tableExists('lista_compras') && $this->columnExists('lista_compras', 'pedido_id')) {
                // Limpar pendências antigas e regravar baseado nos itens atuais (evita duplicação)
                try {
                    $this->connection->prepare("DELETE FROM lista_compras WHERE pedido_id = ? AND status = 'pendente'")->execute([$pedidoId]);
                } catch (\Exception $e) {}

                $itensTableLC = $this->tableExists('pedido_itens') ? 'pedido_itens' : ($this->tableExists('pedido_items') ? 'pedido_items' : '');
                if ($itensTableLC !== '') {
                    try {
                        // Verificar colunas disponíveis na lista_compras
                        $colsListaLC = [];
                        try { $stD = $this->connection->query('DESCRIBE lista_compras'); $colsListaLC = $stD ? $stD->fetchAll(\PDO::FETCH_COLUMN) : []; } catch (\Exception $e) {}

                        // Verificar se tem coluna ja_comprado na tabela de itens
                        $colsItensLC = [];
                        try { $stD2 = $this->connection->query('DESCRIBE ' . $itensTableLC); $colsItensLC = $stD2 ? $stD2->fetchAll(\PDO::FETCH_COLUMN) : []; } catch (\Exception $e) {}
                        $temJaComprado = in_array('ja_comprado', $colsItensLC, true);

                        $stItens = $this->connection->prepare("SELECT produto_id, quantidade" . ($temJaComprado ? ", ja_comprado" : "") . " FROM {$itensTableLC} WHERE pedido_id = ?");
                        $stItens->execute([$pedidoId]);
                        $itensLC = $stItens->fetchAll(\PDO::FETCH_ASSOC) ?: [];

                        foreach ($itensLC as $itemLC) {
                            $pidLC = (int) ($itemLC['produto_id'] ?? 0);
                            $qtdLC = (int) ($itemLC['quantidade'] ?? 0);
                            if ($pidLC <= 0 || $qtdLC <= 0) continue;

                            // Pular produtos de desapego (não entram na lista de compras)
                            try {
                                $stDesapEdit = $this->connection->prepare('SELECT desapego FROM produtos WHERE id = ? LIMIT 1');
                                $stDesapEdit->execute([$pidLC]);
                                if ((int) ($stDesapEdit->fetchColumn() ?: 0) === 1) continue;
                            } catch (\Throwable $e) {}

                            // Pular itens marcados como já comprados
                            if ($temJaComprado && ((int) ($itemLC['ja_comprado'] ?? 0)) === 1) continue;

                            // Verificar se já existe registro de compra na lista_compras para este produto/pedido
                            $itemJaCompradoNaLista = false;
                            try {
                                $stQC = $this->connection->prepare("SELECT COUNT(*) FROM lista_compras WHERE pedido_id = ? AND produto_id = ? AND status = 'comprado'");
                                $stQC->execute([$pedidoId, $pidLC]);
                                $countComprado = (int) ($stQC->fetchColumn() ?: 0);
                                if ($countComprado > 0) $itemJaCompradoNaLista = true;
                            } catch (\Exception $e) {}

                            if ($itemJaCompradoNaLista) continue;

                            // Verificar reservas
                            $qtdReservada = 0;
                            if ($this->tableExists('estoque_reservas') && $this->columnExists('estoque_reservas', 'pedido_id')) {
                                try {
                                    $sqlR = "SELECT COALESCE(SUM(quantidade_reservada),0) FROM estoque_reservas WHERE pedido_id = ? AND produto_id = ?";
                                    if ($this->columnExists('estoque_reservas', 'status')) $sqlR .= " AND status = 'ativa'";
                                    $stR = $this->connection->prepare($sqlR);
                                    $stR->execute([$pedidoId, $pidLC]);
                                    $qtdReservada = (int) ($stR->fetchColumn() ?: 0);
                                } catch (\Exception $e) {}
                            }

                            $faltante = $qtdLC - $qtdReservada;
                            if ($faltante <= 0) continue;

                            $colsIns = ['produto_id', 'pedido_id'];
                            $valsIns = ['?', '?'];
                            $paramsIns = [$pidLC, $pedidoId];

                            if (in_array('quantidade_necessaria', $colsListaLC, true)) { $colsIns[] = 'quantidade_necessaria'; $valsIns[] = '?'; $paramsIns[] = $faltante; }
                            if (in_array('quantidade_faltante', $colsListaLC, true)) { $colsIns[] = 'quantidade_faltante'; $valsIns[] = '?'; $paramsIns[] = $faltante; }
                            if (in_array('prioridade', $colsListaLC, true)) { $colsIns[] = 'prioridade'; $valsIns[] = "'media'"; }
                            if (in_array('status', $colsListaLC, true)) { $colsIns[] = 'status'; $valsIns[] = "'pendente'"; }
                            if (in_array('data_solicitacao', $colsListaLC, true)) { $colsIns[] = 'data_solicitacao'; $valsIns[] = 'CURDATE()'; }

                            $this->connection->prepare('INSERT INTO lista_compras (' . implode(',', $colsIns) . ') VALUES (' . implode(',', $valsIns) . ')')->execute($paramsIns);
                        }
                    } catch (\Exception $e) {
                        error_log('[PEDIDO_EDIT] Erro ao inserir na lista_compras pedido #' . $pedidoId . ': ' . $e->getMessage());
                    }
                }

                // Gerar comissões de desapego quando pedido marcado como pago via edição
                try {
                    $colsProdDespEdit = [];
                    try { $stCPDE = $this->connection->query('DESCRIBE produtos'); $colsProdDespEdit = $stCPDE ? $stCPDE->fetchAll(\PDO::FETCH_COLUMN) : []; } catch (\Throwable $e) {}
                    if (in_array('desapego', $colsProdDespEdit, true) && in_array('desapeguista_id', $colsProdDespEdit, true)) {
                        $tableExistsDespEdit = false;
                        try { $this->connection->query('SELECT 1 FROM desapego_comissoes LIMIT 1'); $tableExistsDespEdit = true; } catch (\Throwable $e) {}
                        if ($tableExistsDespEdit && $itensTableLC !== '') {
                            $stItensDespEdit = $this->connection->prepare("SELECT pi.produto_id, pi.id AS pedido_item_id, pi.quantidade, pi.preco_unitario, pr.desapeguista_id
                                FROM {$itensTableLC} pi
                                INNER JOIN produtos pr ON pi.produto_id = pr.id
                                WHERE pi.pedido_id = ? AND pr.desapego = 1 AND pr.desapeguista_id IS NOT NULL AND pr.desapeguista_id > 0");
                            $stItensDespEdit->execute([$pedidoId]);
                            $itensDespEdit = $stItensDespEdit->fetchAll(\PDO::FETCH_ASSOC) ?: [];
                            foreach ($itensDespEdit as $itemDespE) {
                                $desapeguistaIdE = (int) $itemDespE['desapeguista_id'];
                                $produtoIdE = (int) $itemDespE['produto_id'];
                                $pedidoItemIdE = (int) ($itemDespE['pedido_item_id'] ?? 0);
                                $qtdE = (int) ($itemDespE['quantidade'] ?? 1);
                                $precoUnitE = (float) ($itemDespE['preco_unitario'] ?? 0);
                                $valorVendaE = $precoUnitE * $qtdE;
                                $comissaoPctE = 30.00;
                                try {
                                    $stComE = $this->connection->prepare('SELECT desapeguista_comissao FROM usuarios WHERE id = ? LIMIT 1');
                                    $stComE->execute([$desapeguistaIdE]);
                                    $pctDbE = $stComE->fetchColumn();
                                    if ($pctDbE !== false && (float) $pctDbE > 0) $comissaoPctE = (float) $pctDbE;
                                } catch (\Throwable $e) {}
                                $valorComissaoE = round($valorVendaE * ($comissaoPctE / 100), 2);
                                $stCheckE = $this->connection->prepare('SELECT COUNT(*) FROM desapego_comissoes WHERE desapeguista_id = ? AND produto_id = ? AND pedido_id = ?');
                                $stCheckE->execute([$desapeguistaIdE, $produtoIdE, $pedidoId]);
                                if ((int) $stCheckE->fetchColumn() === 0) {
                                    $this->connection->prepare("INSERT INTO desapego_comissoes (desapeguista_id, produto_id, pedido_id, pedido_item_id, valor_venda, percentual_comissao, valor_comissao, status, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, 'pendente', NOW())")
                                        ->execute([$desapeguistaIdE, $produtoIdE, $pedidoId, $pedidoItemIdE, $valorVendaE, $comissaoPctE, $valorComissaoE]);
                                }
                            }
                        }
                    }
                } catch (\Throwable $e) {
                    error_log('[DESAPEGO_COMISSAO_EDIT] Erro: ' . $e->getMessage());
                }
            }

            if ($cicloFechado) {
                $this->finalizarCicloPedido($pedidoId);
            }

            if ($this->connection->inTransaction()) {
                $this->connection->commit();
            }

            // Re-sincronizar o snapshot da invoice (pedido_invoice_items) com os itens
            // atuais do pedido. A etiqueta usa a invoice como fonte do valor declarado,
            // então sem isso uma correção de preço em pedido_itens não reflete na etiqueta.
            try {
                $this->sincronizarInvoiceItens((int) $pedidoId);
            } catch (\Throwable $e) {
                error_log('[PedidosEdit] sincronizarInvoiceItens falhou p/ pedido ' . $pedidoId . ': ' . $e->getMessage());
            }

            try {
                $newPedido = [];
                try {
                    $stNew = $this->connection->prepare('SELECT * FROM pedidos WHERE id = :id LIMIT 1');
                    $stNew->execute([':id' => $pedidoId]);
                    $newPedido = $stNew->fetch(\PDO::FETCH_ASSOC) ?: [];
                } catch (\Throwable $e) {
                    $newPedido = [];
                }

                $newItensResumo = [];
                try {
                    $tNew = $this->getItensTableForPedido($pedidoId);
                    $stNewItens = $this->connection->prepare('SELECT produto_id, quantidade, preco_unitario, subtotal FROM ' . $tNew . ' WHERE pedido_id = :id');
                    $stNewItens->execute([':id' => $pedidoId]);
                    $newItensResumo = $stNewItens->fetchAll(\PDO::FETCH_ASSOC) ?: [];
                } catch (\Throwable $e) {
                    $newItensResumo = [];
                }

                $oldPick = [];
                $newPick = [];
                foreach (['status', 'peso_total', 'altura', 'largura', 'comprimento', 'total', 'subtotal', 'frete', 'updated_at'] as $k) {
                    if (is_array($oldPedido) && array_key_exists($k, $oldPedido)) $oldPick[$k] = $oldPedido[$k];
                    if (is_array($newPedido) && array_key_exists($k, $newPedido)) $newPick[$k] = $newPedido[$k];
                }
                $oldPick['itens'] = $oldItensResumo;
                $newPick['itens'] = $newItensResumo;

                $auth->registrarLogAuditoria($audUsuarioId > 0 ? $audUsuarioId : null, 'pedido_editado', 'pedidos', (int) $pedidoId, $oldPick, $newPick);
            } catch (\Throwable $e) {
            }

            $msgSucesso = __('admin.orders_edit.updated_success', 'Pedido atualizado com sucesso');
            $avisoPago = AdminPedidosController::notificarPagamentoManual((int) $pedidoId, (string) $oldStatus, (string) $newStatus);
            if ($avisoPago !== null && empty($avisoPago['email_enviado'])) {
                $msgSucesso .= '. Atenção: o e-mail ao cliente não foi enviado (' . (string) ($avisoPago['email_erro'] ?? '') . ')';
            }

            echo json_encode(['success' => true, 'message' => $msgSucesso]);
        } catch (\Exception $e) {
            if ($this->connection->inTransaction()) {
                $this->connection->rollBack();
            }
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
    }
}

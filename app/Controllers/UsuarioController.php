<?php
namespace App\Controllers;

use App\Core\Request;
use App\Services\AuthService;
use App\Services\PaymentService;
use App\Services\CpfValidator;
use App\Services\PdfPedidoService;
use App\Services\WordPressDbService;
use App\Models\Usuario;
use App\Models\PedidoEcommerce;
use App\Models\Endereco;
use App\Models\Carrinho;
use App\Models\AssessoriaOrcamento;

class UsuarioController extends Controller {
    private $authService;
    private $usuarioModel;
    private $pedidoModel;
    private $carrinhoModel;
    private $paymentService;

    public function __construct() {
        $this->authService = new AuthService();
        $this->usuarioModel = new Usuario();
        $this->pedidoModel = new PedidoEcommerce();
        $this->carrinhoModel = new Carrinho();
        $this->paymentService = new PaymentService();
    }

    public function dashboard(Request $request) {
        $this->authService->requerAutenticacao();
        
        $usuario = $this->authService->getUsuarioLogado();
        
        // Obter pedidos reais do usuário
        try {
            $pedidos = $this->pedidoModel->getPedidos($usuario['id']);
        } catch (\Exception $e) {
            // Se houver erro, usar array vazio e registrar log
            error_log('Erro ao obter pedidos do usuário: ' . $e->getMessage());
            $pedidos = [];
        }
        
        $this->view('usuario/dashboard', [
            'usuario' => $usuario,
            'pedidos' => $pedidos,
            'total_pedidos' => count($pedidos),
            'pedidos_recentes' => array_slice($pedidos, 0, 5)
        ]);
    }

    public function minhaConta(Request $request) {
        $this->authService->requerAutenticacao();
        
        $usuario = $this->usuarioModel->find($this->authService->getUsuarioLogado()['id']);
        
        // Obter enderecos do usuário
        $enderecos = $this->usuarioModel->getEnderecos($usuario['id']);
        
        // Obter pedidos reais do usuário (usuario_id ou cliente_id)
        $pedidos = [];
        $pedidosWhere = 'p.usuario_id = ?';
        $pedidosParams = [(int) $usuario['id']];
        try {
            $db = \Config\Database::getConnection();

            $colsPedidos = [];
            try {
                $stmtCols = $db->query('DESCRIBE pedidos');
                $colsPedidos = $stmtCols ? $stmtCols->fetchAll(\PDO::FETCH_COLUMN) : [];
            } catch (\Exception $e) {
                $colsPedidos = [];
            }

            $clienteId = null;
            if (is_array($colsPedidos) && in_array('cliente_id', $colsPedidos, true)) {
                $colsClientes = [];
                try {
                    $stmtColsCli = $db->query('DESCRIBE clientes');
                    $colsClientes = $stmtColsCli ? $stmtColsCli->fetchAll(\PDO::FETCH_COLUMN) : [];
                } catch (\Exception $e) {
                    $colsClientes = [];
                }

                // 1) Match por clientes.usuario_id (quando existir)
                if (!$clienteId && is_array($colsClientes) && in_array('usuario_id', $colsClientes, true)) {
                    try {
                        $stmtCli = $db->prepare('SELECT id FROM clientes WHERE usuario_id = ? ORDER BY id DESC LIMIT 1');
                        $stmtCli->execute([(int) $usuario['id']]);
                        $cid = $stmtCli->fetchColumn();
                        if ($cid) {
                            $clienteId = (int) $cid;
                        }
                    } catch (\Exception $e) {
                    }
                }

                // 2) Match por email
                $email = (string) ($usuario['email'] ?? '');
                if (!$clienteId && $email !== '' && is_array($colsClientes) && in_array('email', $colsClientes, true)) {
                    try {
                        $stmtCli = $db->prepare('SELECT id FROM clientes WHERE email = ? ORDER BY id DESC LIMIT 1');
                        $stmtCli->execute([$email]);
                        $cid = $stmtCli->fetchColumn();
                        if ($cid) {
                            $clienteId = (int) $cid;
                        }
                    } catch (\Exception $e) {
                    }
                }

                // 3) Match por documento/cpf
                $documento = (string) ($usuario['cpf_cnpj'] ?? ($usuario['documento'] ?? ($usuario['cpf'] ?? '')));
                $documento = preg_replace('/\D+/', '', $documento);
                if (!$clienteId && $documento !== '') {
                    $docCol = null;
                    foreach (['cpf_cnpj', 'documento', 'cpf', 'cnpj'] as $c) {
                        if (is_array($colsClientes) && in_array($c, $colsClientes, true)) {
                            $docCol = $c;
                            break;
                        }
                    }
                    if ($docCol !== null) {
                        try {
                            $stmtCli = $db->prepare('SELECT id FROM clientes WHERE REPLACE(REPLACE(REPLACE(' . $docCol . ", '.', ''), '-', ''), '/', '') = ? ORDER BY id DESC LIMIT 1");
                            $stmtCli->execute([$documento]);
                            $cid = $stmtCli->fetchColumn();
                            if ($cid) {
                                $clienteId = (int) $cid;
                            }
                        } catch (\Exception $e) {
                            // fallback simples sem replace
                            try {
                                $stmtCli = $db->prepare('SELECT id FROM clientes WHERE ' . $docCol . ' = ? ORDER BY id DESC LIMIT 1');
                                $stmtCli->execute([$documento]);
                                $cid = $stmtCli->fetchColumn();
                                if ($cid) {
                                    $clienteId = (int) $cid;
                                }
                            } catch (\Exception $e2) {
                            }
                        }
                    }
                }

                // 4) Match por telefone
                $telefone = (string) ($usuario['celular'] ?? ($usuario['telefone'] ?? ''));
                $telefone = preg_replace('/\D+/', '', $telefone);
                $telCol = null;
                foreach (['celular', 'telefone'] as $c) {
                    if (is_array($colsClientes) && in_array($c, $colsClientes, true)) {
                        $telCol = $c;
                        break;
                    }
                }

                if (!$clienteId && $telefone !== '' && $telCol !== null) {
                    try {
                        $stmtCli = $db->prepare('SELECT id FROM clientes WHERE REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(' . $telCol . ', "(", ""), ")", ""), "-", ""), " ", ""), "+", "") = ? ORDER BY id DESC LIMIT 1');
                        $stmtCli->execute([$telefone]);
                        $cid = $stmtCli->fetchColumn();
                        if ($cid) {
                            $clienteId = (int) $cid;
                        }
                    } catch (\Exception $e) {
                        try {
                            $stmtCli = $db->prepare('SELECT id FROM clientes WHERE ' . $telCol . ' = ? ORDER BY id DESC LIMIT 1');
                            $stmtCli->execute([$telefone]);
                            $cid = $stmtCli->fetchColumn();
                            if ($cid) {
                                $clienteId = (int) $cid;
                            }
                        } catch (\Exception $e2) {
                        }
                    }
                }
            }

            if ($clienteId) {
                $pedidosWhere = '(p.usuario_id = ? OR p.cliente_id = ?)';
                $pedidosParams = [(int) $usuario['id'], (int) $clienteId];
            }

            $deletedAtFilter = '';
            if (is_array($colsPedidos) && in_array('deleted_at', $colsPedidos, true)) {
                $deletedAtFilter = ' AND p.deleted_at IS NULL';
            }

            $stmtPedidos = $db->prepare('SELECT p.* FROM pedidos p WHERE ' . $pedidosWhere . $deletedAtFilter . ' ORDER BY p.created_at DESC LIMIT 10 OFFSET 0');
            $stmtPedidos->execute($pedidosParams);
            $pedidos = $stmtPedidos->fetchAll(\PDO::FETCH_ASSOC) ?: [];
        } catch (\Exception $e) {
            error_log('Erro ao obter pedidos do usuário: ' . $e->getMessage());
            $pedidos = [];
        }
        
        $pedidos_recentes = array_slice($pedidos, 0, 5);

        // Estatísticas reais (sem depender da lista limitada)
        $stats = [
            'total_pedidos' => 0,
            'pedidos_ativos' => 0,
            'total_gasto_brl' => 0.0,
            'total_gasto_usd' => 0.0,
        ];
        try {
            $db = \Config\Database::getConnection();
            $cols = [];
            try {
                $stmtCols = $db->query('DESCRIBE pedidos');
                $cols = $stmtCols ? $stmtCols->fetchAll(\PDO::FETCH_COLUMN) : [];
            } catch (\Exception $e) {
                $cols = [];
            }

            $totalCol = null;
            foreach (['valor_total', 'total', 'amount'] as $c) {
                if (is_array($cols) && in_array($c, $cols, true)) {
                    $totalCol = $c;
                    break;
                }
            }
            if ($totalCol === null) {
                $totalCol = 'valor_total';
            }

            $moedaCol = null;
            foreach (['moeda', 'currency'] as $c) {
                if (is_array($cols) && in_array($c, $cols, true)) {
                    $moedaCol = $c;
                    break;
                }
            }

            $stmtTotal = $db->prepare('SELECT COUNT(*) FROM pedidos p WHERE ' . $pedidosWhere . $deletedAtFilter);
            $stmtTotal->execute($pedidosParams);
            $stats['total_pedidos'] = (int) $stmtTotal->fetchColumn();

            $stmtAtivos = $db->prepare("SELECT COUNT(*) FROM pedidos p WHERE {$pedidosWhere}{$deletedAtFilter} AND p.status IN ('pendente','processando','enviado')");
            $stmtAtivos->execute($pedidosParams);
            $stats['pedidos_ativos'] = (int) $stmtAtivos->fetchColumn();

            if ($moedaCol !== null) {
                $stmtSum = $db->prepare("SELECT UPPER(COALESCE(p.{$moedaCol}, 'BRL')) AS moeda, SUM(COALESCE(p.{$totalCol},0)) AS total FROM pedidos p WHERE {$pedidosWhere}{$deletedAtFilter} GROUP BY UPPER(COALESCE(p.{$moedaCol}, 'BRL'))");
                $stmtSum->execute($pedidosParams);
                $rows = $stmtSum->fetchAll(\PDO::FETCH_ASSOC) ?: [];
                foreach ($rows as $r) {
                    $m = strtoupper((string) ($r['moeda'] ?? 'BRL'));
                    $t = floatval($r['total'] ?? 0);
                    if ($m === 'USD') {
                        $stats['total_gasto_usd'] += $t;
                    } else {
                        $stats['total_gasto_brl'] += $t;
                    }
                }
            } else {
                $stmtSum = $db->prepare("SELECT SUM(COALESCE(p.{$totalCol},0)) AS total FROM pedidos p WHERE {$pedidosWhere}{$deletedAtFilter}");
                $stmtSum->execute($pedidosParams);
                $stats['total_gasto_brl'] = floatval($stmtSum->fetchColumn() ?: 0);
            }
        } catch (\Exception $e) {
        }

        $carteiraSaldoBrl = 0.0;
        $carteiraSaldoUsd = 0.0;
        $usdBrlRate = 5.5;
        try {
            $db = \Config\Database::getConnection();
            $stmt = $db->prepare('SELECT saldo_usd, saldo_brl FROM carteiras WHERE usuario_id = ? LIMIT 1');
            $stmt->execute([(int) $usuario['id']]);
            $row = $stmt->fetch(\PDO::FETCH_ASSOC) ?: [];
            $carteiraSaldoUsd = (float) ($row['saldo_usd'] ?? 0);
            $carteiraSaldoBrl = (float) ($row['saldo_brl'] ?? 0);

            try {
                $stmtRate = $db->prepare('SELECT valor FROM configuracoes_sistema WHERE chave = ? LIMIT 1');
                foreach (['sistema_usd_brl_rate', 'usd_brl_rate'] as $k) {
                    try {
                        $stmtRate->execute([$k]);
                        $val = $stmtRate->fetchColumn();
                        $v = (float) str_replace(',', '.', trim((string) ($val ?? '')));
                        if ($v > 0) {
                            $usdBrlRate = $v;
                            break;
                        }
                    } catch (\Exception $e) {
                    }
                }
            } catch (\Exception $e) {
            }

            if ($usdBrlRate <= 0) {
                $usdBrlRate = 5.5;
            }

            if ($usdBrlRate <= 0 || $usdBrlRate === 5.5) {
                try {
                    $stmtTx = $db->query("SELECT taxa_conversao FROM configuracoes_moeda WHERE moeda_origem = 'USD' AND moeda_destino = 'BRL' ORDER BY id DESC LIMIT 1");
                    $r = $stmtTx ? $stmtTx->fetch(\PDO::FETCH_ASSOC) : null;
                    if (is_array($r) && isset($r['taxa_conversao'])) {
                        $v = (float) $r['taxa_conversao'];
                        if ($v > 0) {
                            $usdBrlRate = $v;
                        }
                    }
                } catch (\Exception $e) {
                }
            }
        } catch (\Exception $e) {
            $carteiraSaldoBrl = 0.0;
            $carteiraSaldoUsd = 0.0;
            $usdBrlRate = 5.5;
        }

        $carteiraSaldoBrlEquiv = (float) $carteiraSaldoBrl;
        if ($carteiraSaldoUsd > 0 && $usdBrlRate > 0) {
            $carteiraSaldoBrlEquiv = (float) ($carteiraSaldoBrl + ($carteiraSaldoUsd * $usdBrlRate));
        }

        // Load turbo balance data
        $carteiraTurboLockedUsd = 0.0;
        $carteiraTurboUnlockedUsd = 0.0;
        $carteiraTurboRecargas = [];
        $carteiraBloqueadoUsd = 0.0;
        try {
            $db = \Config\Database::getConnection();
            $uid = (int) $usuario['id'];

            // Get blocked balance from carteiras table
            try {
                $stBloq = $db->prepare('SELECT COALESCE(saldo_usd_bloqueado, 0) AS bloq_usd, COALESCE(saldo_brl_bloqueado, 0) AS bloq_brl FROM carteiras WHERE usuario_id = ? LIMIT 1');
                $stBloq->execute([$uid]);
                $bloqRow = $stBloq->fetch(\PDO::FETCH_ASSOC) ?: [];
                $carteiraBloqueadoUsd = (float) ($bloqRow['bloq_usd'] ?? 0);
            } catch (\Exception $e) {}

            // Get turbo recargas with lock info
            try {
                $stTurbo = $db->prepare("SELECT id, valor, moeda, created_at, locked_until, unlocked_at, status
                    FROM carteira_recargas
                    WHERE usuario_id = :uid AND tipo_recarga = 'turbo'
                      AND LOWER(COALESCE(status,'')) IN ('paid','approved','credited')
                    ORDER BY created_at DESC LIMIT 20");
                $stTurbo->execute([':uid' => $uid]);
                $carteiraTurboRecargas = $stTurbo->fetchAll(\PDO::FETCH_ASSOC) ?: [];
            } catch (\Exception $e) {}

            foreach ($carteiraTurboRecargas as $tr) {
                $v = (float) ($tr['valor'] ?? 0);
                $lockedUntil = $tr['locked_until'] ?? null;
                $unlockedAt = $tr['unlocked_at'] ?? null;
                $isLocked = ($lockedUntil && strtotime($lockedUntil) > time() && !$unlockedAt);
                if ($isLocked) {
                    $carteiraTurboLockedUsd += $v;
                } else {
                    $carteiraTurboUnlockedUsd += $v;
                }
            }
        } catch (\Exception $e) {}

        $carteiraNormalDisponivel = max(0, $carteiraSaldoUsd - $carteiraBloqueadoUsd);
        $carteiraTotalDisponivel = $carteiraNormalDisponivel;

        $orcamentosAssessoria = [];
        try {
            $orcModel = new AssessoriaOrcamento();
            $orcamentosAssessoria = $orcModel->getByUsuarioId((int) $usuario['id'], 10);
        } catch (\Exception $e) {
            $orcamentosAssessoria = [];
        }

        $carteiraTransacoes = [];
        $carteiraRendimentoResumo = [
            'credito_usd' => 0.0,
            'credito_brl' => 0.0,
            'debito_usd' => 0.0,
            'debito_brl' => 0.0,
        ];
        try {
            $db = \Config\Database::getConnection();

            if (!$db instanceof \PDO) {
                throw new \Exception('Conexão com o banco indisponível');
            }

            $temTabela = false;
            try {
                $stmtT = $db->prepare('SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ? LIMIT 1');
                $stmtT->execute(['transacoes_carteira']);
                $temTabela = (bool) $stmtT->fetchColumn();
            } catch (\Exception $e) {
                $temTabela = false;
            }

            if ($temTabela) {
                // Ensure modalidade column exists
                try {
                    $stCols = $db->query('DESCRIBE transacoes_carteira');
                    $colsList = $stCols ? ($stCols->fetchAll(\PDO::FETCH_COLUMN) ?: []) : [];
                    if (!in_array('modalidade', $colsList, true)) {
                        $db->exec("ALTER TABLE transacoes_carteira ADD COLUMN modalidade varchar(10) DEFAULT 'normal'");
                    }
                    if (!in_array('recarga_id', $colsList, true)) {
                        $db->exec("ALTER TABLE transacoes_carteira ADD COLUMN recarga_id int(11) DEFAULT NULL");
                    }
                } catch (\Exception $e) {}

                $stmtTx = $db->prepare('SELECT id, tipo, valor_usd, valor_brl, descricao, COALESCE(modalidade, \'\') AS modalidade, created_at FROM transacoes_carteira WHERE usuario_id = ? ORDER BY created_at DESC, id DESC LIMIT 50');
                $stmtTx->execute([(int) $usuario['id']]);
                $carteiraTransacoes = $stmtTx->fetchAll(\PDO::FETCH_ASSOC) ?: [];

                foreach ($carteiraTransacoes as $t) {
                    $desc = (string) ($t['descricao'] ?? '');
                    if (stripos($desc, 'Rendimento Clube') === false) {
                        continue;
                    }
                    $tipo = strtolower(trim((string) ($t['tipo'] ?? '')));
                    $vUsd = (float) ($t['valor_usd'] ?? 0);
                    $vBrl = (float) ($t['valor_brl'] ?? 0);
                    if ($tipo === 'credito') {
                        $carteiraRendimentoResumo['credito_usd'] += $vUsd;
                        $carteiraRendimentoResumo['credito_brl'] += $vBrl;
                    } elseif ($tipo === 'debito') {
                        $carteiraRendimentoResumo['debito_usd'] += $vUsd;
                        $carteiraRendimentoResumo['debito_brl'] += $vBrl;
                    }
                }
            }
        } catch (\Exception $e) {
            $carteiraTransacoes = [];
        }

        // Dados do Desapego (se o usuário for desapeguista)
        $isDesapeguista = false;
        $desapegoComissaoPendente = 0.0;
        $desapegoComissaoPaga = 0.0;
        $desapegoTotalProdutos = 0;
        try {
            $dbDesp = \Config\Database::getConnection();
            $colsUsr = [];
            try { $stCU = $dbDesp->query('DESCRIBE usuarios'); $colsUsr = $stCU ? $stCU->fetchAll(\PDO::FETCH_COLUMN) : []; } catch (\Throwable $e) { $colsUsr = []; }
            if (in_array('is_desapeguista', $colsUsr, true)) {
                $stD = $dbDesp->prepare('SELECT is_desapeguista, desapeguista_comissao FROM usuarios WHERE id = ? LIMIT 1');
                $stD->execute([(int) $usuario['id']]);
                $rowD = $stD->fetch(\PDO::FETCH_ASSOC) ?: [];
                $isDesapeguista = !empty($rowD['is_desapeguista']);

                if ($isDesapeguista) {
                    // Contar produtos vinculados
                    $colsProd = [];
                    try { $stCP = $dbDesp->query('DESCRIBE produtos'); $colsProd = $stCP ? $stCP->fetchAll(\PDO::FETCH_COLUMN) : []; } catch (\Throwable $e) {}
                    if (in_array('desapeguista_id', $colsProd, true)) {
                        $stProd = $dbDesp->prepare('SELECT COUNT(*) FROM produtos WHERE desapeguista_id = ? AND desapego = 1');
                        $stProd->execute([(int) $usuario['id']]);
                        $desapegoTotalProdutos = (int) $stProd->fetchColumn();
                    }

                    // Buscar comissões (se tabela existir)
                    try {
                        $dbDesp->query('SELECT 1 FROM desapego_comissoes LIMIT 1');
                        // Buscar totais reais: valor_pago é o que já foi pago, o restante é pendente
                        $colsDesCom = [];
                        try { $stDC = $dbDesp->query('DESCRIBE desapego_comissoes'); $colsDesCom = $stDC ? $stDC->fetchAll(\PDO::FETCH_COLUMN) : []; } catch (\Throwable $e) {}
                        $hasValorPago = in_array('valor_pago', $colsDesCom, true);

                        if ($hasValorPago) {
                            $stCom = $dbDesp->prepare("SELECT 
                                SUM(valor_comissao) AS total_comissao,
                                SUM(COALESCE(valor_pago, 0)) AS total_pago
                                FROM desapego_comissoes WHERE desapeguista_id = ? AND status != 'cancelado'");
                            $stCom->execute([(int) $usuario['id']]);
                            $rowCom = $stCom->fetch(\PDO::FETCH_ASSOC) ?: [];
                            $totalComissao = (float) ($rowCom['total_comissao'] ?? 0);
                            $totalPago = (float) ($rowCom['total_pago'] ?? 0);
                            $desapegoComissaoPaga = $totalPago;
                            $desapegoComissaoPendente = $totalComissao - $totalPago;
                            if ($desapegoComissaoPendente < 0) $desapegoComissaoPendente = 0;
                        } else {
                            $stCom = $dbDesp->prepare("SELECT status, SUM(valor_comissao) AS total FROM desapego_comissoes WHERE desapeguista_id = ? GROUP BY status");
                            $stCom->execute([(int) $usuario['id']]);
                            $rowsCom = $stCom->fetchAll(\PDO::FETCH_ASSOC) ?: [];
                            foreach ($rowsCom as $rc) {
                                if (in_array($rc['status'], ['pendente', 'aprovado', 'parcialmente_pago'])) {
                                    $desapegoComissaoPendente += (float) $rc['total'];
                                } elseif ($rc['status'] === 'pago') {
                                    $desapegoComissaoPaga += (float) $rc['total'];
                                }
                            }
                        }
                    } catch (\Throwable $e) {}
                }
            }
        } catch (\Throwable $e) {}
        
        $this->view('usuario/minha-conta', [
            'usuario' => $usuario,
            'enderecos' => $enderecos,
            'pedidos' => $pedidos,
            'pedidos_recentes' => $pedidos_recentes,
            'total_pedidos' => (int) ($stats['total_pedidos'] ?? 0),
            'total_gasto_brl' => (float) ($stats['total_gasto_brl'] ?? 0),
            'total_gasto_usd' => (float) ($stats['total_gasto_usd'] ?? 0),
            'pedidos_ativos' => (int) ($stats['pedidos_ativos'] ?? 0),
            'orcamentos_assessoria' => $orcamentosAssessoria,
            'carteira_saldo_brl' => (float) $carteiraSaldoBrl,
            'carteira_saldo_usd' => (float) $carteiraSaldoUsd,
            'carteira_usd_brl_rate' => (float) $usdBrlRate,
            'carteira_saldo_brl_equiv' => (float) $carteiraSaldoBrlEquiv,
            'carteira_transacoes' => $carteiraTransacoes,
            'carteira_rendimento_resumo' => $carteiraRendimentoResumo,
            'carteira_normal_disponivel' => (float) $carteiraNormalDisponivel,
            'carteira_turbo_locked_usd' => (float) $carteiraTurboLockedUsd,
            'carteira_turbo_unlocked_usd' => (float) $carteiraTurboUnlockedUsd,
            'carteira_bloqueado_usd' => (float) $carteiraBloqueadoUsd,
            'carteira_total_disponivel' => (float) $carteiraTotalDisponivel,
            'carteira_turbo_recargas' => $carteiraTurboRecargas,
            'stripe_enabled' => (bool) $this->paymentService->isStripeEnabled(),
            'stripe_publishable_key' => (string) $this->paymentService->getStripePublishableKey(),
            'is_desapeguista' => $isDesapeguista,
            'desapego_comissao_pendente' => $desapegoComissaoPendente,
            'desapego_comissao_paga' => $desapegoComissaoPaga,
            'desapego_total_produtos' => $desapegoTotalProdutos,
            'clube_enabled' => \App\Controllers\ClubeController::isClubeEnabled(),
        ]);
    }

    private function garantirTabelaCarteiraRecargas(\PDO $db): void {
        try {
            $db->exec("CREATE TABLE IF NOT EXISTS `carteira_recargas` (
                `id` int(11) NOT NULL AUTO_INCREMENT,
                `usuario_id` int(11) NOT NULL,
                `moeda` varchar(3) NOT NULL DEFAULT 'USD',
                `valor` decimal(10,2) NOT NULL DEFAULT 0.00,
                `gateway` varchar(20) DEFAULT NULL,
                `payment_id` varchar(191) DEFAULT NULL,
                `invoice_url` text,
                `status` varchar(30) NOT NULL DEFAULT 'pending',
                `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                `paid_at` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `idx_usuario_id` (`usuario_id`),
                KEY `idx_gateway_payment` (`gateway`, `payment_id`),
                KEY `idx_status` (`status`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        } catch (\Exception $e) {
        }
    }

    public function carteiraRecargaCriar(Request $request) {
        $this->authService->requerAutenticacao();

        // Clube desativado: bloquear novas recargas de carteira
        if (!\App\Controllers\ClubeController::isClubeEnabled()) {
            $this->json(['success' => false, 'error' => 'As recargas do Clube estão temporariamente pausadas. Entre em contato pelo WhatsApp ' . \App\Controllers\ClubeController::CLUBE_WHATSAPP_LABEL . ' para mais detalhes.'], 403);
            return;
        }

        $usuarioSessao = $this->authService->getUsuarioLogado();
        $usuarioId = (int) ($usuarioSessao['id'] ?? 0);
        if ($usuarioId <= 0) {
            $this->json(['success' => false, 'error' => 'Usuário inválido'], 400);
            return;
        }

        $raw = file_get_contents('php://input');
        $data = json_decode((string) $raw, true);
        if (!is_array($data)) {
            $data = [];
        }

        $moeda = strtoupper(trim((string) ($data['moeda'] ?? 'BRL')));
        $valor = (float) str_replace(',', '.', (string) ($data['valor'] ?? '0'));
        $metodo = strtolower(trim((string) ($data['metodo'] ?? 'pix')));

        $cardHolderName = (string) ($data['card_holder_name'] ?? '');
        $cardNumber = (string) ($data['card_number'] ?? '');
        $cardExpiryMonth = (string) ($data['card_expiry_month'] ?? '');
        $cardExpiryYear = (string) ($data['card_expiry_year'] ?? '');
        $cardCvv = (string) ($data['card_cvv'] ?? '');
        $installments = (int) ($data['installments'] ?? 1);
        if ($installments <= 0) {
            $installments = 1;
        }

        if (!in_array($moeda, ['BRL', 'USD'], true)) {
            $this->json(['success' => false, 'error' => 'Moeda inválida'], 400);
            return;
        }
        if ($valor <= 0) {
            $this->json(['success' => false, 'error' => 'Valor inválido'], 400);
            return;
        }

        if ($moeda === 'BRL' && !in_array($metodo, ['pix', 'boleto', 'cartao_credito'], true)) {
            $metodo = 'pix';
        }

        try {
            $db = \Config\Database::getConnection();
            $this->garantirTabelaCarteiraRecargas($db);

            $stmtIns = $db->prepare("INSERT INTO carteira_recargas (usuario_id, moeda, valor, status, created_at, updated_at) VALUES (:uid, :moeda, :valor, 'pending', NOW(), NOW())");
            $stmtIns->execute([
                ':uid' => $usuarioId,
                ':moeda' => $moeda,
                ':valor' => $valor,
            ]);
            $recargaId = (int) $db->lastInsertId();
            if ($recargaId <= 0) {
                $this->json(['success' => false, 'error' => 'Não foi possível criar recarga'], 500);
                return;
            }

            $usuario = $this->usuarioModel->find($usuarioId);
            $nome = (string) ($usuario['nome'] ?? ($usuarioSessao['nome'] ?? 'Cliente'));
            $email = (string) ($usuario['email'] ?? ($usuarioSessao['email'] ?? ''));
            $documento = (string) ($usuario['cpf_cnpj'] ?? ($usuario['documento'] ?? ($usuario['cpf'] ?? '')));
            $telefone = (string) ($usuario['celular'] ?? ($usuario['telefone'] ?? ''));

            $descricao = 'Recarga Carteira #' . $recargaId;

            if ($moeda === 'USD') {
                $pi = $this->paymentService->createStripePaymentIntentCarteiraRecarga($recargaId, $valor, $descricao, ['email' => $email]);
                if (empty($pi['success'])) {
                    $this->json(['success' => false, 'error' => (string) ($pi['error'] ?? 'Falha ao iniciar pagamento Stripe')], 500);
                    return;
                }

                $paymentIntentId = (string) ($pi['payment_intent_id'] ?? '');
                if ($paymentIntentId !== '') {
                    $stmtUp = $db->prepare("UPDATE carteira_recargas SET gateway = 'stripe', payment_id = :pid, status = 'pending', updated_at = NOW() WHERE id = :id");
                    $stmtUp->execute([':pid' => $paymentIntentId, ':id' => $recargaId]);
                }

                $this->json([
                    'success' => true,
                    'recarga_id' => $recargaId,
                    'moeda' => 'USD',
                    'valor' => $valor,
                    'stripe_required' => true,
                    'payment_intent_id' => $paymentIntentId,
                    'client_secret' => (string) ($pi['client_secret'] ?? ''),
                ]);
                return;
            }

            $billingType = 'PIX';
            if ($metodo === 'boleto') {
                $billingType = 'BOLETO';
            } elseif ($metodo === 'cartao_credito') {
                $billingType = 'CREDIT_CARD';
            }

            $payload = [
                'billingType' => $billingType,
                'customer_name' => $nome,
                'customer_email' => $email,
                'customer_phone' => $telefone,
                'customer_document' => $documento,
                'externalReference' => 'wallet_topup_' . $recargaId,
                'products' => [
                    [
                        'sku' => 'RECARGA_' . $recargaId,
                        'name' => $descricao,
                        'quantity' => 1,
                        'unit_value' => (int) round($valor * 100),
                        'type' => 'service',
                    ]
                ],
                'products_value_cents' => (int) round($valor * 100),
                'shipping_value_cents' => 0,
                'discount_value_cents' => 0,
            ];

            if ($billingType === 'CREDIT_CARD') {
                $payload['card_holder_name'] = $cardHolderName;
                $payload['card_number'] = $cardNumber;
                $payload['card_expiry_month'] = $cardExpiryMonth;
                $payload['card_expiry_year'] = $cardExpiryYear;
                $payload['card_cvv'] = $cardCvv;
                $payload['installments'] = $installments;
            }

            $res = $this->paymentService->processarPagamento($payload, $valor, 'BRL', $descricao);
            if (empty($res['success'])) {
                $this->json(['success' => false, 'error' => (string) ($res['error'] ?? 'Falha ao iniciar pagamento')], 500);
                return;
            }

            $paymentId = (string) ($res['payment_id'] ?? '');
            $invUrl = (string) ($res['invoiceUrl'] ?? '');
            $stmtUp = $db->prepare("UPDATE carteira_recargas SET gateway = 'appmax', payment_id = :pid, invoice_url = :inv, status = 'pending', updated_at = NOW() WHERE id = :id");
            $stmtUp->execute([
                ':pid' => $paymentId,
                ':inv' => $invUrl,
                ':id' => $recargaId,
            ]);

            $this->json([
                'success' => true,
                'recarga_id' => $recargaId,
                'moeda' => 'BRL',
                'valor' => $valor,
                'gateway' => 'appmax',
                'payment_id' => $paymentId,
                'status' => (string) ($res['status'] ?? 'pending'),
                'invoiceUrl' => $invUrl,
                'bankSlipUrl' => (string) ($res['bankSlipUrl'] ?? ''),
                'digitableLine' => (string) ($res['digitableLine'] ?? ''),
                'pix' => (isset($res['pix']) && is_array($res['pix'])) ? $res['pix'] : null,
            ]);
        } catch (\Exception $e) {
            $this->json(['success' => false, 'error' => $e->getMessage()], 500);
        }
    }

    public function carteiraRecargaStripeFinalizar(Request $request) {
        $this->authService->requerAutenticacao();

        $usuarioSessao = $this->authService->getUsuarioLogado();
        $usuarioId = (int) ($usuarioSessao['id'] ?? 0);

        $recargaId = (int) ($request->getParam('recarga_id') ?? 0);
        $paymentIntentId = trim((string) ($request->getParam('payment_intent_id') ?? ''));
        if ($usuarioId <= 0 || $recargaId <= 0 || $paymentIntentId === '') {
            $this->json(['success' => false, 'error' => 'Parâmetros inválidos'], 400);
            return;
        }

        try {
            $db = \Config\Database::getConnection();
            $this->garantirTabelaCarteiraRecargas($db);

            $stmt = $db->prepare('SELECT id, usuario_id FROM carteira_recargas WHERE id = ? LIMIT 1');
            $stmt->execute([$recargaId]);
            $row = $stmt->fetch(\PDO::FETCH_ASSOC);
            if (!is_array($row) || (int) ($row['usuario_id'] ?? 0) !== $usuarioId) {
                $this->json(['success' => false, 'error' => 'Recarga não encontrada'], 404);
                return;
            }

            $pi = $this->paymentService->retrieveStripePaymentIntent($paymentIntentId);
            $status = strtoupper((string) ($pi['status'] ?? ''));
            if ($status !== 'SUCCEEDED') {
                $this->json(['success' => false, 'error' => 'Pagamento não confirmado', 'status' => $status], 400);
                return;
            }

            $stmtUp = $db->prepare("UPDATE carteira_recargas SET gateway = 'stripe', payment_id = :pid, status = 'confirmed', paid_at = COALESCE(paid_at, NOW()), updated_at = NOW() WHERE id = :id");
            $stmtUp->execute([':pid' => $paymentIntentId, ':id' => $recargaId]);

            $this->json([
                'success' => true,
                'recarga_id' => $recargaId,
                'payment_intent_id' => $paymentIntentId,
                'status' => $status,
                'message' => 'Pagamento confirmado. A recarga será creditada na carteira em instantes.'
            ]);
        } catch (\Exception $e) {
            $this->json(['success' => false, 'error' => $e->getMessage()], 500);
        }
    }

    public function meusDados(Request $request) {
        $this->authService->requerAutenticacao();
        
        if ($request->getMethod() === 'POST') {
            $dados = $request->getParams();

            $usuarioId = (int) ($this->authService->getUsuarioLogado()['id'] ?? 0);
            $usuarioAtual = $usuarioId > 0 ? $this->usuarioModel->find($usuarioId) : null;

            $cpfWarning = false;
            $erros = $this->validarDadosPessoais($dados, $usuarioAtual, $cpfWarning);
            
            if (empty($erros)) {
                try {
                    // Obter usuário logado
                    $usuarioId = $usuarioId ?: (int) ($this->authService->getUsuarioLogado()['id'] ?? 0);
                    
                    // Verificar estrutura da tabela antes de atualizar
                    $this->verificarEstruturaTabela();
                    
                    // Preparar dados para atualização (apenas campos que existem)
                    $dadosAtualizacao = $this->prepararDadosAtualizacao($dados);

                    // Registrar aceite de termos quando solicitado
                    if (!empty($dados['aceitar_termos'])) {
                        try {
                            $stmtCols = $this->usuarioModel->getConnection()->query('DESCRIBE usuarios');
                            $cols = $stmtCols ? $stmtCols->fetchAll(\PDO::FETCH_COLUMN) : [];
                            if (is_array($cols)) {
                                if (in_array('termos_aceitos_em', $cols, true)) {
                                    $dadosAtualizacao['termos_aceitos_em'] = date('Y-m-d H:i:s');
                                }
                                if (in_array('termos_aceitos_ip', $cols, true)) {
                                    $dadosAtualizacao['termos_aceitos_ip'] = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
                                }
                                if (in_array('termos_versao', $cols, true)) {
                                    $dadosAtualizacao['termos_versao'] = '1.0';
                                }
                            }
                        } catch (\Exception $e) {
                        }
                    }
                    
                    // Atualizar senha se fornecida
                    $senhaNova = (string) ($dados['senha_nova'] ?? '');
                    if ($senhaNova !== '') {
                        $senhaAtual = (string) ($dados['senha_atual'] ?? '');
                        $erroSenha = '';
                        if ($senhaAtual === '') {
                            $erroSenha = 'Para trocar a senha, informe também a senha atual.';
                        } elseif (strlen($senhaNova) < 6) {
                            $erroSenha = 'A nova senha deve ter pelo menos 6 caracteres.';
                        } elseif ($senhaNova !== (string) ($dados['senha_confirmacao'] ?? '')) {
                            $erroSenha = 'As senhas não conferem!';
                        } elseif (!$this->usuarioModel->authenticate((string) ($usuarioAtual['email'] ?? ''), $senhaAtual)) {
                            $erroSenha = 'Senha atual incorreta. Se não lembra, saia da conta e use "Esqueci minha senha".';
                        }
                        if ($erroSenha !== '') {
                            $_SESSION['message'] = $erroSenha . ' Nenhuma alteração foi salva.';
                            $_SESSION['message_type'] = 'danger';
                            $this->redirect('/meus-dados');
                            return;
                        }
                        $this->usuarioModel->updatePassword($usuarioId, $senhaNova);
                    }
                    
                    // Atualizar dados do usuário
                    $this->usuarioModel->update($usuarioId, $dadosAtualizacao);

                    // Se veio do fluxo de recadastro, marcar como concluído
                    try {
                        $stmtCols = $this->usuarioModel->getConnection()->query('DESCRIBE usuarios');
                        $cols = $stmtCols ? $stmtCols->fetchAll(\PDO::FETCH_COLUMN) : [];
                        if (is_array($cols) && in_array('precisa_recadastro', $cols, true)) {
                            $this->usuarioModel->update($usuarioId, ['precisa_recadastro' => 0]);
                        }
                    } catch (\Exception $e) {
                    }

                    // Salvar Endereço de Entrega (único/principal) na tabela enderecos
                    $this->salvarEnderecoEntrega((int) $usuarioId, $dados);
                    
                    // Registrar log (com tratamento de erro)
                    try {
                        $this->authService->registrarLogAuditoria(
                            $usuarioId,
                            'atualizar_perfil',
                            'usuarios',
                            $usuarioId,
                            null,
                            $dadosAtualizacao
                        );
                    } catch (\Exception $e) {
                        error_log('Erro ao registrar log de auditoria: ' . $e->getMessage());
                        // Continuar mesmo se o log falhar
                    }

                    if ($cpfWarning) {
                        $_SESSION['message'] = 'Dados atualizados, mas seu CPF está inválido. Atualize para continuar comprando.';
                        $_SESSION['message_type'] = 'warning';
                    } else {
                        $_SESSION['message'] = 'Dados atualizados com sucesso!';
                        $_SESSION['message_type'] = 'success';
                    }
                    
                } catch (\Exception $e) {
                    $msg = (string) $e->getMessage();
                    if (stripos($msg, 'Duplicate entry') !== false && stripos($msg, 'documento') !== false) {
                        $_SESSION['message'] = 'Não foi possível salvar: este CPF/CNPJ já está cadastrado em outra conta.';
                    } elseif (stripos($msg, 'Duplicate entry') !== false && stripos($msg, 'email') !== false) {
                        $_SESSION['message'] = 'Não foi possível salvar: este e-mail já está cadastrado em outra conta.';
                    } else {
                        $_SESSION['message'] = 'Não foi possível atualizar seus dados: ' . htmlspecialchars($msg, ENT_QUOTES, 'UTF-8');
                    }
                    $_SESSION['message_type'] = 'danger';
                    error_log('Erro em meusDados: ' . $msg);
                }
                
                $this->redirect('/meus-dados');
                return;
            }

            $_SESSION['message'] = implode('<br>', array_map(static function($e) {
                return htmlspecialchars((string) $e, ENT_QUOTES, 'UTF-8');
            }, $erros));
            $_SESSION['message_type'] = 'danger';
            $this->redirect('/meus-dados');
            return;
        }
        
        // Obter dados completos do usuário
        $usuarioId = (int) ($this->authService->getUsuarioLogado()['id'] ?? 0);
        $usuario = $this->usuarioModel->find($usuarioId);

        $suitesAntigas = [];
        try {
            $email = strtolower(trim((string) ($usuario['email'] ?? '')));
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $wpDb = new WordPressDbService();
                foreach (['br' => 'Suíte BR', 'us' => 'Suíte US', 'red' => 'Suíte Redirecionamento'] as $src => $label) {
                    try {
                        $u = $wpDb->findUserByEmail($email, $src);
                        if ($u) {
                            $meta = [];
                            try {
                                $meta = $wpDb->getUserMeta((int) ($u['id'] ?? 0), $src, ['suite', 'switch']);
                            } catch (\Exception $e) {
                                $meta = [];
                            }

                            $suiteNumero = null;
                            foreach (['suite', 'switch'] as $mk) {
                                if (isset($meta[$mk])) {
                                    $v = trim((string) $meta[$mk]);
                                    if ($v !== '' && is_numeric($v)) {
                                        $suiteNumero = (int) $v;
                                        break;
                                    }
                                }
                            }

                            $suitesAntigas[] = [
                                'source' => $src,
                                'label' => $label,
                                'id' => (int) ($u['id'] ?? 0),
                                'email' => (string) ($u['email'] ?? ''),
                                'suite' => $suiteNumero,
                            ];
                        }
                    } catch (\Exception $e) {
                    }
                }
            }
        } catch (\Exception $e) {
            $suitesAntigas = [];
        }

        $enderecoEntrega = null;
        try {
            $enderecos = $this->usuarioModel->getEnderecos($usuarioId);
            if (is_array($enderecos) && !empty($enderecos)) {
                $enderecoEntrega = $enderecos[0];
            }
        } catch (\Exception $e) {
            $enderecoEntrega = null;
        }
        
        $this->view('usuario/meus-dados', [
            'usuario' => $usuario,
            'enderecoEntrega' => $enderecoEntrega,
            'suitesAntigas' => $suitesAntigas,
        ]);
    }

    private function salvarEnderecoEntrega(int $usuarioId, array $dados): void {
        if ($usuarioId <= 0) {
            return;
        }

        $db = \Config\Database::getConnection();

        $cols = [];
        try {
            $stmtCols = $db->query('DESCRIBE enderecos');
            $cols = $stmtCols ? $stmtCols->fetchAll(\PDO::FETCH_COLUMN) : [];
        } catch (\Exception $e) {
            $cols = [];
        }

        if (empty($cols)) {
            return;
        }

        $usuarioCol = in_array('usuario_id', $cols, true) ? 'usuario_id' : (in_array('user_id', $cols, true) ? 'user_id' : '');
        if ($usuarioCol === '') {
            return;
        }

        $principalCol = in_array('principal', $cols, true) ? 'principal' : (in_array('is_principal', $cols, true) ? 'is_principal' : '');

        $map = [
            'cep' => ['cep'],
            'endereco' => ['endereco', 'logradouro'],
            'numero' => ['numero'],
            'complemento' => ['complemento'],
            'bairro' => ['bairro'],
            'cidade' => ['cidade'],
            'estado' => ['estado', 'uf'],
            'pais' => ['pais', 'country'],
            'nome' => ['nome', 'name'],
        ];

        $payload = [];
        foreach ($map as $inputKey => $colCandidates) {
            $val = isset($dados[$inputKey]) ? (string) $dados[$inputKey] : '';
            $val = trim($val);
            $colFound = null;
            foreach ($colCandidates as $c) {
                if (in_array($c, $cols, true)) {
                    $colFound = $c;
                    break;
                }
            }
            if ($colFound !== null) {
                // Normalizar estado para UF de 2 letras
                if ($inputKey === 'estado') {
                    $val = \App\Models\Usuario::normalizeEstado($val);
                }
                $payload[$colFound] = $val;
            }
        }

        // Garantir nome no endereço (NOT NULL em alguns schemas)
        $nomeCol = in_array('nome', $cols, true) ? 'nome' : (in_array('name', $cols, true) ? 'name' : '');
        if ($nomeCol !== '' && empty($payload[$nomeCol])) {
            try {
                $colsUsr = $db->query('DESCRIBE usuarios')->fetchAll(\PDO::FETCH_COLUMN) ?: [];
                $usrNomeCol = in_array('nome', $colsUsr, true) ? 'nome' : (in_array('name', $colsUsr, true) ? 'name' : '');
                if ($usrNomeCol !== '') {
                    $stNome = $db->prepare('SELECT ' . $usrNomeCol . ' FROM usuarios WHERE id = ? LIMIT 1');
                    $stNome->execute([$usuarioId]);
                    $payload[$nomeCol] = (string) ($stNome->fetchColumn() ?: '');
                }
            } catch (\Exception $e) {
                $payload[$nomeCol] = '';
            }
        }

        if ($principalCol !== '') {
            $payload[$principalCol] = 1;
        }

        // Garantir tipo válido (coluna pode ser ENUM)
        if (in_array('tipo', $cols, true) && (empty($payload['tipo']) || trim((string)($payload['tipo'] ?? '')) === '')) {
            $payload['tipo'] = 'entrega';
        }

        // Validar cidade: mínimo 3 caracteres
        $cidadeCol = in_array('cidade', $cols, true) ? 'cidade' : '';
        if ($cidadeCol !== '' && isset($payload[$cidadeCol]) && $payload[$cidadeCol] !== '' && mb_strlen($payload[$cidadeCol]) < 3) {
            return; // Não salvar endereço com cidade inválida
        }

        try {
            $stmt = $db->prepare('SELECT id FROM enderecos WHERE ' . $usuarioCol . ' = :uid' . ($principalCol !== '' ? (' AND ' . $principalCol . ' = 1') : '') . ' ORDER BY id DESC LIMIT 1');
            $stmt->bindValue(':uid', $usuarioId, \PDO::PARAM_INT);
            $stmt->execute();
            $existingId = (int) ($stmt->fetchColumn() ?: 0);

            if ($existingId > 0) {
                $set = [];
                $params = [':id' => $existingId];
                foreach ($payload as $col => $val) {
                    $set[] = $col . ' = :' . $col;
                    $params[':' . $col] = $val;
                }
                if (!empty($set)) {
                    $sql = 'UPDATE enderecos SET ' . implode(', ', $set) . ' WHERE id = :id';
                    $stUp = $db->prepare($sql);
                    $stUp->execute($params);
                }
            } else {
                $colsIns = [$usuarioCol];
                $valsIns = [':uid'];
                $params = [':uid' => $usuarioId];
                foreach ($payload as $col => $val) {
                    $colsIns[] = $col;
                    $valsIns[] = ':' . $col;
                    $params[':' . $col] = $val;
                }
                $sql = 'INSERT INTO enderecos (' . implode(', ', $colsIns) . ') VALUES (' . implode(', ', $valsIns) . ')';
                $stIn = $db->prepare($sql);
                $stIn->execute($params);
                $existingId = (int) $db->lastInsertId();
            }

            // Garantir único principal
            if ($principalCol !== '' && $existingId > 0) {
                $st = $db->prepare('UPDATE enderecos SET ' . $principalCol . ' = 0 WHERE ' . $usuarioCol . ' = :uid AND id <> :id');
                $st->execute([':uid' => $usuarioId, ':id' => $existingId]);
            }
        } catch (\Exception $e) {
            // ignore
        }
    }

    public function meusEnderecos(Request $request) {
        $this->authService->requerAutenticacao();

        $usuarioId = (int) ($this->authService->getUsuarioLogado()['id'] ?? 0);
        $usuario = $this->usuarioModel->find($usuarioId);

        $enderecos = [];
        try {
            $enderecos = $this->usuarioModel->getEnderecos($usuarioId);
        } catch (\Exception $e) {
            $enderecos = [];
        }

        $this->view('usuario/meus-enderecos', [
            'usuario' => $usuario,
            'enderecos' => $enderecos,
        ]);
    }

    public function salvarEndereco(Request $request) {
        $this->authService->requerAutenticacao();

        $usuarioId = (int) ($this->authService->getUsuarioLogado()['id'] ?? 0);
        $dados = $request->getParams();
        $enderecoId = (int) ($dados['id'] ?? 0);

        try {
            $db = \Config\Database::getConnection();
            if (!$db instanceof \PDO) {
                throw new \Exception('Conexão com o banco indisponível');
            }

            $cols = [];
            try {
                $stmtCols = $db->query('DESCRIBE enderecos');
                $cols = $stmtCols ? ($stmtCols->fetchAll(\PDO::FETCH_COLUMN) ?: []) : [];
            } catch (\Exception $e) {
                $cols = [];
            }

            $usuarioCol = in_array('usuario_id', $cols, true) ? 'usuario_id' : (in_array('user_id', $cols, true) ? 'user_id' : '');
            if ($usuarioCol === '') {
                throw new \Exception('Tabela de endereços incompatível');
            }

            $principalCol = in_array('principal', $cols, true) ? 'principal' : (in_array('is_principal', $cols, true) ? 'is_principal' : '');

            if ($enderecoId > 0) {
                $stOwn = $db->prepare('SELECT ' . $usuarioCol . ' FROM enderecos WHERE id = ? LIMIT 1');
                $stOwn->execute([(int) $enderecoId]);
                $uidEnd = (int) ($stOwn->fetchColumn() ?: 0);
                if ($uidEnd !== $usuarioId) {
                    throw new \Exception('Endereço inválido');
                }
            }

            $map = [
                'tipo' => ['tipo'],
                'pais' => ['pais', 'country'],
                'cep' => ['cep'],
                'endereco' => ['endereco', 'logradouro'],
                'numero' => ['numero'],
                'complemento' => ['complemento'],
                'bairro' => ['bairro'],
                'cidade' => ['cidade'],
                'estado' => ['estado', 'uf'],
                'nome' => ['nome', 'name'],
            ];

            $payload = [];
            foreach ($map as $inputKey => $colCandidates) {
                $val = isset($dados[$inputKey]) ? trim((string) $dados[$inputKey]) : '';
                $colFound = null;
                foreach ($colCandidates as $c) {
                    if (in_array($c, $cols, true)) {
                        $colFound = $c;
                        break;
                    }
                }
                if ($colFound !== null) {
                    // Normalizar estado para UF de 2 letras
                    if ($inputKey === 'estado') {
                        $val = \App\Models\Usuario::normalizeEstado($val);
                    }
                    $payload[$colFound] = $val;
                }
            }

            if (empty($payload['pais']) && in_array('pais', $cols, true)) {
                $payload['pais'] = 'BR';
            }

            // Validar cidade: mínimo 3 caracteres
            $cidadeCol = in_array('cidade', $cols, true) ? 'cidade' : '';
            if ($cidadeCol !== '' && isset($payload[$cidadeCol]) && $payload[$cidadeCol] !== '' && mb_strlen($payload[$cidadeCol]) < 3) {
                if (session_status() !== PHP_SESSION_ACTIVE) { @session_start(); }
                $_SESSION['message'] = 'Cidade deve ter no mínimo 3 caracteres';
                $_SESSION['message_type'] = 'danger';
                $this->redirect('/meus-enderecos');
                return;
            }

            // Garantir tipo válido (coluna pode ser ENUM)
            if (in_array('tipo', $cols, true) && (empty($payload['tipo']) || trim((string)($payload['tipo'] ?? '')) === '')) {
                $payload['tipo'] = 'entrega';
            }

            // Garantir nome no endereço (NOT NULL em alguns schemas)
            $nomeCol = in_array('nome', $cols, true) ? 'nome' : (in_array('name', $cols, true) ? 'name' : '');
            if ($nomeCol !== '' && empty($payload[$nomeCol])) {
                $usuario = $this->authService->getUsuarioLogado();
                $payload[$nomeCol] = (string) ($usuario['nome'] ?? $usuario['name'] ?? '');
            }

            if ($enderecoId > 0) {
                $set = [];
                $params = [':id' => (int) $enderecoId];
                foreach ($payload as $col => $val) {
                    $set[] = $col . ' = :' . $col;
                    $params[':' . $col] = $val;
                }
                if (!empty($set)) {
                    $sql = 'UPDATE enderecos SET ' . implode(', ', $set) . ' WHERE id = :id';
                    $st = $db->prepare($sql);
                    $st->execute($params);
                }
            } else {
                $colsIns = [$usuarioCol];
                $valsIns = [':uid'];
                $params = [':uid' => $usuarioId];

                foreach ($payload as $col => $val) {
                    $colsIns[] = $col;
                    $valsIns[] = ':' . $col;
                    $params[':' . $col] = $val;
                }

                if ($principalCol !== '' && (string) ($dados['principal'] ?? '') === '1') {
                    $colsIns[] = $principalCol;
                    $valsIns[] = ':principal';
                    $params[':principal'] = 1;
                }

                $sql = 'INSERT INTO enderecos (' . implode(', ', $colsIns) . ') VALUES (' . implode(', ', $valsIns) . ')';
                $st = $db->prepare($sql);
                $st->execute($params);
                $enderecoId = (int) $db->lastInsertId();
            }

            if ($principalCol !== '' && $enderecoId > 0 && (string) ($dados['principal'] ?? '') === '1') {
                $st = $db->prepare('UPDATE enderecos SET ' . $principalCol . ' = 0 WHERE ' . $usuarioCol . ' = :uid AND id <> :id');
                $st->execute([':uid' => $usuarioId, ':id' => $enderecoId]);
            }

            $_SESSION['message'] = 'Endereço salvo com sucesso!';
            $_SESSION['message_type'] = 'success';
        } catch (\Exception $e) {
            $_SESSION['message'] = 'Erro ao salvar endereço: ' . $e->getMessage();
            $_SESSION['message_type'] = 'danger';
        }

        $this->redirect('/meus-enderecos');
    }

    public function excluirEndereco(Request $request) {
        $this->authService->requerAutenticacao();

        $usuarioId = (int) ($this->authService->getUsuarioLogado()['id'] ?? 0);
        $id = (int) $request->getParam('id', 0);
        if ($id <= 0) {
            $this->redirect('/meus-enderecos');
            return;
        }

        try {
            $db = \Config\Database::getConnection();
            if (!$db instanceof \PDO) {
                throw new \Exception('Conexão com o banco indisponível');
            }

            $cols = [];
            $stmtCols = $db->query('DESCRIBE enderecos');
            $cols = $stmtCols ? ($stmtCols->fetchAll(\PDO::FETCH_COLUMN) ?: []) : [];
            $usuarioCol = in_array('usuario_id', $cols, true) ? 'usuario_id' : (in_array('user_id', $cols, true) ? 'user_id' : '');
            if ($usuarioCol === '') {
                throw new \Exception('Tabela de endereços incompatível');
            }

            $stOwn = $db->prepare('SELECT ' . $usuarioCol . ' FROM enderecos WHERE id = ? LIMIT 1');
            $stOwn->execute([$id]);
            $uidEnd = (int) ($stOwn->fetchColumn() ?: 0);
            if ($uidEnd !== $usuarioId) {
                throw new \Exception('Endereço inválido');
            }

            $st = $db->prepare('DELETE FROM enderecos WHERE id = ? LIMIT 1');
            $st->execute([$id]);

            $_SESSION['message'] = 'Endereço excluído.';
            $_SESSION['message_type'] = 'success';
        } catch (\Exception $e) {
            $_SESSION['message'] = 'Erro ao excluir endereço: ' . $e->getMessage();
            $_SESSION['message_type'] = 'danger';
        }

        $this->redirect('/meus-enderecos');
    }

    public function definirEnderecoPrincipal(Request $request) {
        $this->authService->requerAutenticacao();

        $usuarioId = (int) ($this->authService->getUsuarioLogado()['id'] ?? 0);
        $id = (int) $request->getParam('id', 0);
        if ($id <= 0) {
            $this->redirect('/meus-enderecos');
            return;
        }

        try {
            $db = \Config\Database::getConnection();
            if (!$db instanceof \PDO) {
                throw new \Exception('Conexão com o banco indisponível');
            }

            $cols = [];
            $stmtCols = $db->query('DESCRIBE enderecos');
            $cols = $stmtCols ? ($stmtCols->fetchAll(\PDO::FETCH_COLUMN) ?: []) : [];
            $usuarioCol = in_array('usuario_id', $cols, true) ? 'usuario_id' : (in_array('user_id', $cols, true) ? 'user_id' : '');
            $principalCol = in_array('principal', $cols, true) ? 'principal' : (in_array('is_principal', $cols, true) ? 'is_principal' : '');
            if ($usuarioCol === '' || $principalCol === '') {
                throw new \Exception('Tabela de endereços incompatível');
            }

            $stOwn = $db->prepare('SELECT ' . $usuarioCol . ' FROM enderecos WHERE id = ? LIMIT 1');
            $stOwn->execute([$id]);
            $uidEnd = (int) ($stOwn->fetchColumn() ?: 0);
            if ($uidEnd !== $usuarioId) {
                throw new \Exception('Endereço inválido');
            }

            $db->beginTransaction();
            $st1 = $db->prepare('UPDATE enderecos SET ' . $principalCol . ' = 0 WHERE ' . $usuarioCol . ' = ?');
            $st1->execute([$usuarioId]);
            $st2 = $db->prepare('UPDATE enderecos SET ' . $principalCol . ' = 1 WHERE id = ?');
            $st2->execute([$id]);
            $db->commit();

            $_SESSION['message'] = 'Endereço principal atualizado.';
            $_SESSION['message_type'] = 'success';
        } catch (\Exception $e) {
            try {
                if (isset($db) && $db instanceof \PDO && $db->inTransaction()) {
                    $db->rollBack();
                }
            } catch (\Exception $e2) {
            }
            $_SESSION['message'] = 'Erro ao definir principal: ' . $e->getMessage();
            $_SESSION['message_type'] = 'danger';
        }

        $this->redirect('/meus-enderecos');
    }

    public function avatarUpload(Request $request) {
        $this->authService->requerAutenticacao();

        $usuarioId = (int) ($this->authService->getUsuarioLogado()['id'] ?? 0);
        if ($usuarioId <= 0) {
            $_SESSION['message'] = 'Usuário inválido.';
            $_SESSION['message_type'] = 'danger';
            $this->redirect('/meus-dados');
            return;
        }

        if (!isset($_FILES['avatar']) || empty($_FILES['avatar']['tmp_name'])) {
            $_SESSION['message'] = 'Selecione uma foto para enviar.';
            $_SESSION['message_type'] = 'danger';
            $this->redirect('/meus-dados');
            return;
        }

        $file = $_FILES['avatar'];

        if (!empty($file['error']) && $file['error'] !== UPLOAD_ERR_OK) {
            $_SESSION['message'] = 'Erro ao enviar a foto.';
            $_SESSION['message_type'] = 'danger';
            $this->redirect('/meus-dados');
            return;
        }

        if (($file['size'] ?? 0) > (3 * 1024 * 1024)) {
            $_SESSION['message'] = 'A foto deve ter no máximo 3MB.';
            $_SESSION['message_type'] = 'danger';
            $this->redirect('/meus-dados');
            return;
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($file['tmp_name']);

        $allowed = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp'
        ];

        if (!isset($allowed[$mime])) {
            $_SESSION['message'] = 'Formato inválido. Envie JPG, PNG ou WebP.';
            $_SESSION['message_type'] = 'danger';
            $this->redirect('/meus-dados');
            return;
        }

        $imgInfo = @getimagesize($file['tmp_name']);
        if ($imgInfo === false || empty($imgInfo[0]) || empty($imgInfo[1])) {
            $_SESSION['message'] = 'Arquivo inválido. Envie uma imagem válida.';
            $_SESSION['message_type'] = 'danger';
            $this->redirect('/meus-dados');
            return;
        }

        $uploadsDir = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'avatars';
        if (!is_dir($uploadsDir)) {
            @mkdir($uploadsDir, 0775, true);
        }

        if (!is_dir($uploadsDir) || !is_writable($uploadsDir)) {
            $_SESSION['message'] = 'Diretório de upload não está disponível.';
            $_SESSION['message_type'] = 'danger';
            $this->redirect('/meus-dados');
            return;
        }

        $ext = $allowed[$mime];
        $filename = 'u' . (int) $usuarioId . '_' . date('YmdHis') . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
        $destPath = $uploadsDir . DIRECTORY_SEPARATOR . $filename;

        if (!move_uploaded_file($file['tmp_name'], $destPath)) {
            $_SESSION['message'] = 'Não foi possível salvar a foto.';
            $_SESSION['message_type'] = 'danger';
            $this->redirect('/meus-dados');
            return;
        }

        $relativeUrl = '/uploads/avatars/' . $filename;

        try {
            $stmt = $this->usuarioModel->getConnection()->query('DESCRIBE usuarios');
            $colunas = $stmt->fetchAll(\PDO::FETCH_COLUMN);

            $candidates = ['avatar', 'foto_perfil', 'imagem_perfil', 'foto'];
            $colunaAvatar = null;
            foreach ($candidates as $c) {
                if (in_array($c, $colunas)) {
                    $colunaAvatar = $c;
                    break;
                }
            }

            if (!$colunaAvatar) {
                @unlink($destPath);
                $_SESSION['message'] = 'Sua tabela de usuários não possui coluna para foto de perfil.';
                $_SESSION['message_type'] = 'danger';
                $this->redirect('/meus-dados');
                return;
            }

            $usuarioAtual = $this->usuarioModel->find($usuarioId);
            $old = $usuarioAtual[$colunaAvatar] ?? '';

            $this->usuarioModel->update($usuarioId, [$colunaAvatar => $relativeUrl]);

            if (session_status() === PHP_SESSION_NONE) {
                session_start();
            }
            $_SESSION['usuario_avatar'] = $relativeUrl;

            if (!empty($old) && is_string($old) && strpos($old, '/uploads/avatars/') === 0) {
                $oldPath = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'public' . str_replace('/', DIRECTORY_SEPARATOR, $old);
                if (is_file($oldPath)) {
                    @unlink($oldPath);
                }
            }

            $_SESSION['message'] = 'Foto de perfil atualizada com sucesso!';
            $_SESSION['message_type'] = 'success';
        } catch (\Exception $e) {
            @unlink($destPath);
            $_SESSION['message'] = 'Erro ao atualizar foto de perfil.';
            $_SESSION['message_type'] = 'danger';
        }

        $this->redirect('/meus-dados');
    }

    public function avatarRemover(Request $request) {
        $this->authService->requerAutenticacao();

        $usuarioId = $this->authService->getUsuarioLogado()['id'];

        try {
            $stmt = $this->usuarioModel->getConnection()->query('DESCRIBE usuarios');
            $colunas = $stmt->fetchAll(\PDO::FETCH_COLUMN);

            $candidates = ['avatar', 'foto_perfil', 'imagem_perfil', 'foto'];
            $colunaAvatar = null;
            foreach ($candidates as $c) {
                if (in_array($c, $colunas)) {
                    $colunaAvatar = $c;
                    break;
                }
            }

            if (!$colunaAvatar) {
                $_SESSION['message'] = 'Sua tabela de usuários não possui coluna para foto de perfil.';
                $_SESSION['message_type'] = 'danger';
                $this->redirect('/meus-dados');
                return;
            }

            $usuarioAtual = $this->usuarioModel->find($usuarioId);
            $old = $usuarioAtual[$colunaAvatar] ?? '';

            $this->usuarioModel->update($usuarioId, [$colunaAvatar => null]);

            if (session_status() === PHP_SESSION_NONE) {
                session_start();
            }
            $_SESSION['usuario_avatar'] = null;

            if (!empty($old) && is_string($old) && strpos($old, '/uploads/avatars/') === 0) {
                $oldPath = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'public' . str_replace('/', DIRECTORY_SEPARATOR, $old);
                if (is_file($oldPath)) {
                    @unlink($oldPath);
                }
            }

            $_SESSION['message'] = 'Foto de perfil removida.';
            $_SESSION['message_type'] = 'success';
        } catch (\Exception $e) {
            $_SESSION['message'] = 'Erro ao remover foto de perfil.';
            $_SESSION['message_type'] = 'danger';
        }

        $this->redirect('/meus-dados');
    }
    
    private function verificarEstruturaTabela() {
        try {
            $stmt = $this->usuarioModel->getConnection()->query("DESCRIBE usuarios");
            $colunas = $stmt->fetchAll(\PDO::FETCH_COLUMN);
            
            $colunasNecessarias = ['nome', 'email', 'telefone', 'documento', 'cep', 'endereco', 'numero', 'complemento', 'bairro', 'cidade', 'estado', 'notificacoes_email', 'notificacoes_sms', 'idioma'];
            
            foreach ($colunasNecessarias as $coluna) {
                if (!in_array($coluna, $colunas)) {
                    error_log("Coluna ausente na tabela usuarios: {$coluna}");
                }
            }
        } catch (\Exception $e) {
            error_log('Erro ao verificar estrutura da tabela: ' . $e->getMessage());
        }
    }

    public function pedidoPdf(Request $request) {
        $this->authService->requerAutenticacao();

        $pedidoId = $request->getParam('id');
        $usuario = $this->authService->getUsuarioLogado();

        try {
            $pedido = $this->pedidoModel->getComDetalhes($pedidoId);
            if (!$pedido || $pedido['usuario_id'] != $usuario['id']) {
                $this->view('errors/404');
                return;
            }

            $itens = $pedido['items'] ?? [];

            $paymentDetails = null;
            if (!empty($pedido['payment_gateway']) && $pedido['payment_gateway'] === 'appmax') {
                $billingType = strtoupper((string) ($pedido['forma_pagamento'] ?? ''));
                if ($billingType === 'CARTAO_CREDITO') {
                    $billingType = 'CREDIT_CARD';
                }

                $invoiceUrl = (string) ($pedido['payment_invoice_url'] ?? ($pedido['invoice_url'] ?? ($pedido['invoiceUrl'] ?? '')));
                $bankSlipUrl = (string) ($pedido['payment_bank_slip_url'] ?? ($pedido['bank_slip_url'] ?? ($pedido['bankSlipUrl'] ?? '')));
                $digitableLine = (string) ($pedido['payment_digitable_line'] ?? ($pedido['digitable_line'] ?? ($pedido['digitableLine'] ?? ($pedido['linha_digitavel'] ?? ''))));

                $paymentDetails = [
                    'billingType' => $billingType,
                    'invoiceUrl' => $invoiceUrl !== '' ? $invoiceUrl : null,
                    'bankSlipUrl' => $bankSlipUrl !== '' ? $bankSlipUrl : null,
                    'digitableLine' => $digitableLine !== '' ? $digitableLine : null,
                    'status' => (string) ($pedido['payment_status'] ?? ''),
                ];
            } else {
                try {
                    if (!empty($pedido['pagamento_gateway']) && $pedido['pagamento_gateway'] === 'asaas' && !empty($pedido['pagamento_transacao'])) {
                        $paymentDetails = $this->paymentService->obterPagamentoAsaas((string) $pedido['pagamento_transacao']);
                    } elseif (!empty($pedido['payment_gateway']) && $pedido['payment_gateway'] === 'asaas' && !empty($pedido['payment_id'])) {
                        $paymentDetails = $this->paymentService->obterPagamentoAsaas((string) $pedido['payment_id']);
                    }
                } catch (\Exception $e) {
                    $paymentDetails = null;
                }
            }

            $svc = new PdfPedidoService();
            $html = $svc->renderPedidoHtml($pedido, is_array($itens) ? $itens : [], is_array($paymentDetails) ? $paymentDetails : null);
            $svc->outputPdfOrHtml($html, 'pedido_' . (string) ($pedido['codigo_pedido'] ?? $pedido['id'] ?? $pedidoId));
        } catch (\Exception $e) {
            echo 'Erro ao gerar PDF: ' . $e->getMessage();
        }
    }

    public function reemitirPagamento(Request $request) {
        $this->authService->requerAutenticacao();

        $pedidoId = (int) $request->getParam('id');
        $usuario = $this->authService->getUsuarioLogado();

        if (empty($pedidoId)) {
            $this->redirect('/meus-pedidos');
            return;
        }

        try {
            $pedido = $this->pedidoModel->getComDetalhes($pedidoId);
            if (!$pedido || (int) ($pedido['usuario_id'] ?? 0) !== (int) ($usuario['id'] ?? 0)) {
                $this->redirect('/meus-pedidos');
                return;
            }

            $gateway = (string) ($pedido['payment_gateway'] ?? ($pedido['pagamento_gateway'] ?? ''));
            if ($gateway !== 'asaas') {
                $this->redirect('/pedido/detalhes/' . $pedidoId . '?reemitido=0');
                return;
            }

            $this->paymentService->reemitirCobrancaAsaasPorPedido($pedidoId);
            $this->redirect('/pedido/detalhes/' . $pedidoId . '?reemitido=1');
        } catch (\Exception $e) {
            $this->redirect('/pedido/detalhes/' . $pedidoId . '?reemitido=0');
        }
    }
    
    private function prepararDadosAtualizacao($dados) {
        // Obter colunas existentes na tabela
        try {
            $stmt = $this->usuarioModel->getConnection()->query("DESCRIBE usuarios");
            $colunas = $stmt->fetchAll(\PDO::FETCH_COLUMN);
        } catch (\Exception $e) {
            // Se não conseguir verificar, usar array básico
            $colunas = ['id', 'email', 'senha'];
        }
        
        $dadosAtualizacao = [];

        // Mapeamento flexível (compatibilidade com diferentes schemas)
        $mapeamento = [
            'nome' => ['nome', 'name'],
            'email' => ['email'],
            'telefone' => ['telefone', 'phone'],
            'documento' => ['documento', 'cpf'],
            'cep' => ['cep', 'zip_code'],
            'endereco' => ['endereco', 'address'],
            'numero' => ['numero', 'number'],
            'complemento' => ['complemento'],
            'bairro' => ['bairro', 'neighborhood'],
            'cidade' => ['cidade', 'city'],
            'estado' => ['estado', 'state'],
            'data_nascimento' => ['data_nascimento', 'birth_date'],
            'pais_residencia' => ['pais_residencia', 'country_of_residence'],
            'notificacoes_email' => ['notificacoes_email'],
            'notificacoes_sms' => ['notificacoes_sms'],
            'idioma' => ['idioma']
        ];

        foreach ($mapeamento as $campoForm => $colunasBanco) {
            $colunaBanco = null;
            foreach ($colunasBanco as $c) {
                if (in_array($c, $colunas, true)) {
                    $colunaBanco = $c;
                    break;
                }
            }
            if ($colunaBanco === null) {
                continue;
            }

            if ($colunaBanco === 'notificacoes_email' || $colunaBanco === 'notificacoes_sms') {
                $dadosAtualizacao[$colunaBanco] = isset($dados[$campoForm]) ? 1 : 0;
                continue;
            }

            if (!array_key_exists($campoForm, $dados)) {
                continue;
            }

            $val = $dados[$campoForm] ?? null;
            if ($campoForm === 'documento') {
                $doc = preg_replace('/\D+/', '', (string) ($val ?? ''));
                $val = $doc === '' ? null : $doc;
            }
            // Normalizar estado para UF de 2 letras
            if ($campoForm === 'estado') {
                $val = \App\Models\Usuario::normalizeEstado((string) ($val ?? ''));
            }
            $dadosAtualizacao[$colunaBanco] = $val;
        }
        
        // Não sobrescrever perfil, status ou créditos na atualização de dados pessoais
        
        return $dadosAtualizacao;
    }

    public function meusPedidos(Request $request) {
        $this->authService->requerAutenticacao();
        
        $usuarioSessao = $this->authService->getUsuarioLogado();
        $usuario = $this->usuarioModel->find((int) ($usuarioSessao['id'] ?? 0));
        $pagina = (int) $request->getParam('pagina', 1);
        if ($pagina < 1) {
            $pagina = 1;
        }
        $limite = 10;
        $offset = ($pagina - 1) * $limite;
        
        // Obter pedidos reais do usuário
        try {
            $pedidos = $this->pedidoModel->getPedidos((int) ($usuarioSessao['id'] ?? 0), $limite, $offset);
        } catch (\Exception $e) {
            // Se houver erro, usar array vazio e registrar log
            error_log('Erro ao obter pedidos do usuário: ' . $e->getMessage());
            $pedidos = [];
        }

        $total = 0;
        try {
            $total = $this->pedidoModel->getTotalPedidosUsuario((int) ($usuarioSessao['id'] ?? 0));
        } catch (\Exception $e) {
            $total = is_array($pedidos) ? count($pedidos) : 0;
        }
        $totalPaginas = (int) ceil(((int) $total) / $limite);
        if ($totalPaginas < 1) {
            $totalPaginas = 1;
        }
        
        $this->view('usuario/meus-pedidos', [
            'usuario' => $usuario,
            'pedidos' => $pedidos,
            'pagina' => $pagina,
            'total' => (int) $total,
            'total_paginas' => $totalPaginas
        ]);
    }

    public function pedidoDetalhes(Request $request) {
        $this->authService->requerAutenticacao();
        
        $pedidoId = $request->getParam('id');
        $usuarioSessao = $this->authService->getUsuarioLogado();
        $usuario = $this->usuarioModel->find((int) ($usuarioSessao['id'] ?? 0));
        
        // Debug
        error_log("Tentando acessar detalhes do pedido ID: {$pedidoId} para usuário: {$usuarioSessao['id']}");
        
        try {
            $pedido = $this->pedidoModel->getComDetalhes($pedidoId);
            
            error_log("Pedido encontrado: " . ($pedido ? 'SIM' : 'NÃO'));
            if ($pedido) {
                error_log("Dono do pedido: {$pedido['usuario_id']}, Usuário logado: {$usuarioSessao['id']}");
                error_log("Itens do pedido: " . count($pedido['items']));
                error_log("Valor total: " . ($pedido['valor_total'] ?? 0));
            }
            
            if (!$pedido || $pedido['usuario_id'] != ($usuarioSessao['id'] ?? null)) {
                error_log("Acesso negado ao pedido {$pedidoId}");
                $this->view('errors/404');
                return;
            }
            
            $historico = $this->pedidoModel->getRastreamento($pedidoId);

            $paymentDetails = null;
            $pixQrCode = null;

            $gatewayPedido = strtolower(trim((string) ($pedido['payment_gateway'] ?? ($pedido['pagamento_gateway'] ?? ''))));
            if ($gatewayPedido === 'appmax') {
                $billingType = strtoupper((string) ($pedido['forma_pagamento'] ?? ''));
                if ($billingType === 'CARTAO_CREDITO') {
                    $billingType = 'CREDIT_CARD';
                }

                $invoiceUrl = (string) ($pedido['payment_invoice_url'] ?? ($pedido['invoice_url'] ?? ($pedido['invoiceUrl'] ?? '')));
                $bankSlipUrl = (string) ($pedido['payment_bank_slip_url'] ?? ($pedido['bank_slip_url'] ?? ($pedido['bankSlipUrl'] ?? '')));
                $digitableLine = (string) ($pedido['payment_digitable_line'] ?? ($pedido['digitable_line'] ?? ($pedido['digitableLine'] ?? ($pedido['linha_digitavel'] ?? ''))));

                $paymentDetails = [
                    'billingType' => $billingType,
                    'invoiceUrl' => $invoiceUrl !== '' ? $invoiceUrl : null,
                    'bankSlipUrl' => $bankSlipUrl !== '' ? $bankSlipUrl : null,
                    'digitableLine' => $digitableLine !== '' ? $digitableLine : null,
                    'status' => (string) ($pedido['payment_status'] ?? ''),
                ];

                if ($billingType === 'PIX') {
                    $pixImg = (string) ($pedido['payment_pix_encoded_image'] ?? ($pedido['pix_encoded_image'] ?? ($pedido['pix_qr_base64'] ?? ($pedido['pix_qr'] ?? ''))));
                    $pixPayload = (string) ($pedido['payment_pix_payload'] ?? ($pedido['pix_payload'] ?? ($pedido['pix_emv'] ?? ($pedido['pix_copy_paste'] ?? ''))));
                    if ($pixImg !== '' || $pixPayload !== '') {
                        $pixQrCode = [
                            'encodedImage' => $pixImg !== '' ? $pixImg : null,
                            'payload' => $pixPayload !== '' ? $pixPayload : null,
                        ];
                    }
                }
            } elseif ($gatewayPedido === 'stripe') {
                $invoiceUrl = (string) ($pedido['payment_invoice_url'] ?? ($pedido['invoice_url'] ?? ($pedido['invoiceUrl'] ?? '')));
                $paymentDetails = [
                    'billingType' => 'CREDIT_CARD',
                    'invoiceUrl' => $invoiceUrl !== '' ? $invoiceUrl : null,
                    'status' => (string) ($pedido['payment_status'] ?? ''),
                ];
            } else {
                try {
                    if (!empty($pedido['pagamento_gateway']) && $pedido['pagamento_gateway'] === 'asaas' && !empty($pedido['pagamento_transacao'])) {
                        $paymentDetails = $this->paymentService->obterPagamentoAsaas((string) $pedido['pagamento_transacao']);
                        if (strtoupper((string) ($paymentDetails['billingType'] ?? '')) === 'PIX') {
                            try {
                                $pixQrCode = $this->paymentService->obterPixQrCodeAsaas((string) $pedido['pagamento_transacao']);
                            } catch (\Exception $e) {
                            }
                        }
                    } elseif (!empty($pedido['payment_gateway']) && $pedido['payment_gateway'] === 'asaas' && !empty($pedido['payment_id'])) {
                        $paymentDetails = $this->paymentService->obterPagamentoAsaas((string) $pedido['payment_id']);
                        if (strtoupper((string) ($paymentDetails['billingType'] ?? '')) === 'PIX') {
                            try {
                                $pixQrCode = $this->paymentService->obterPixQrCodeAsaas((string) $pedido['payment_id']);
                            } catch (\Exception $e) {
                            }
                        }
                    }
                } catch (\Exception $e) {
                }
            }
            
            $this->view('usuario/pedido-detalhes', [
                'pedido' => $pedido,
                'historico' => $historico,
                'usuario' => $usuario,
                'paymentDetails' => $paymentDetails,
                'pixQrCode' => $pixQrCode
            ]);
            
        } catch (\Exception $e) {
            error_log('Erro ao obter detalhes do pedido: ' . $e->getMessage());
            error_log('Stack trace: ' . $e->getTraceAsString());
            $this->view('errors/500');
        }
    }

    private function validarDadosPessoais($dados, $usuarioAtual = null, &$cpfWarning = false) {
        $erros = [];
        
        if (empty($dados['nome'])) {
            $erros[] = 'Nome é obrigatório';
        } else {
            $nome = trim((string) $dados['nome']);
            $parts = preg_split('/\s+/', $nome) ?: [];
            $parts = array_values(array_filter($parts, static fn($p) => is_string($p) && mb_strlen(trim($p)) >= 2));
            if (count($parts) < 2) {
                $erros[] = 'Informe nome e sobrenome';
            }
        }
        
        if (empty($dados['telefone'])) {
            $erros[] = 'Telefone é obrigatório';
        }

        if (empty($dados['data_nascimento'])) {
            $erros[] = 'Data de nascimento é obrigatória';
        } else {
            $rawBirth = trim((string) ($dados['data_nascimento'] ?? ''));
            $birth = \DateTime::createFromFormat('Y-m-d', $rawBirth);
            if (!$birth) {
                $birth = \DateTime::createFromFormat('d/m/Y', $rawBirth);
            }
            if (!$birth) {
                $erros[] = 'Data de nascimento inválida';
            } else {
                $birth->setTime(0, 0, 0);
                $today = new \DateTime('today');
                if ($birth > $today) {
                    $erros[] = 'Data de nascimento não pode ser no futuro';
                }
            }
        }

        if (empty($dados['pais_residencia'])) {
            $erros[] = 'País de residência é obrigatório';
        }

        $paisResidencia = strtoupper(trim((string) ($dados['pais_residencia'] ?? 'BR')));
        if ($paisResidencia === '') {
            $paisResidencia = 'BR';
        }

        $paisEntrega = strtoupper(trim((string) ($dados['pais'] ?? 'BR')));
        if ($paisEntrega === '') {
            $paisEntrega = 'BR';
        }

        $doc = CpfValidator::onlyDigits((string) ($dados['documento'] ?? ''));
        $docAtual = null;
        if (is_array($usuarioAtual)) {
            $docAtual = CpfValidator::onlyDigits((string) ($usuarioAtual['documento'] ?? ($usuarioAtual['cpf'] ?? '')));
            if ($docAtual === '') {
                $docAtual = null;
            }
        }

        $docMudou = false;
        if ($docAtual === null) {
            $docMudou = ($doc !== '');
        } else {
            $docMudou = ($doc !== $docAtual);
        }

        if ($paisResidencia === 'BR') {
            if ($doc === '' || strlen($doc) < 11) {
                if ($docMudou) {
                    $erros[] = 'CPF é obrigatório para residentes no Brasil';
                } else {
                    $cpfWarning = true;
                }
            } elseif (strlen($doc) === 11 && !CpfValidator::isValid($doc)) {
                if ($docMudou) {
                    $erros[] = 'CPF inválido';
                } else {
                    $cpfWarning = true;
                }
            }
        } else {
            if ($doc !== '' && strlen($doc) === 11 && !CpfValidator::isValid($doc)) {
                $erros[] = 'CPF inválido';
            }
        }

        // CPF duplicado: só validar quando o usuário está tentando alterar e o CPF é válido
        $usuarioAtualId = 0;
        if (is_array($usuarioAtual) && !empty($usuarioAtual['id'])) {
            $usuarioAtualId = (int) $usuarioAtual['id'];
        }
        if (empty($erros) && $docMudou && $doc !== '' && strlen($doc) === 11 && CpfValidator::isValid($doc)) {
            try {
                $stmtCols = $this->usuarioModel->getConnection()->query('DESCRIBE usuarios');
                $colsU = $stmtCols ? $stmtCols->fetchAll(\PDO::FETCH_COLUMN) : [];
                $docCol = null;
                if (is_array($colsU)) {
                    if (in_array('documento', $colsU, true)) {
                        $docCol = 'documento';
                    } elseif (in_array('cpf', $colsU, true)) {
                        $docCol = 'cpf';
                    }
                }

                if ($docCol) {
                    $sql = "SELECT id FROM usuarios WHERE REPLACE(REPLACE(REPLACE(" . $docCol . ", '.', ''), '-', ''), '/', '') = :doc";
                    if ($usuarioAtualId > 0) {
                        $sql .= ' AND id != :id';
                    }
                    $sql .= ' LIMIT 1';
                    $stDup = $this->usuarioModel->getConnection()->prepare($sql);
                    $stDup->bindValue(':doc', $doc);
                    if ($usuarioAtualId > 0) {
                        $stDup->bindValue(':id', $usuarioAtualId, \PDO::PARAM_INT);
                    }
                    $stDup->execute();
                    $dupId = (int) ($stDup->fetchColumn() ?: 0);
                    if ($dupId > 0) {
                        $erros[] = 'CPF já cadastrado';
                    }
                }
            } catch (\Exception $e) {
            }
        }

        if (empty($dados['cep'])) $erros[] = 'CEP é obrigatório';
        if (empty($dados['endereco'])) $erros[] = 'Endereço é obrigatório';
        if ($paisResidencia === 'BR' && empty($dados['numero'])) $erros[] = 'Número é obrigatório';
        if ($paisResidencia === 'BR' && empty($dados['bairro'])) $erros[] = 'Bairro é obrigatório';
        if (empty($dados['cidade'])) {
            $erros[] = 'Cidade é obrigatório';
        } elseif (mb_strlen(trim((string) $dados['cidade'])) < 3) {
            $erros[] = 'Cidade deve ter no mínimo 3 caracteres';
        }

        $estado = '';
        if (isset($dados['estado']) && trim((string) $dados['estado']) !== '') {
            $estado = trim((string) $dados['estado']);
        } elseif (isset($dados['estado_text']) && trim((string) $dados['estado_text']) !== '') {
            $estado = trim((string) $dados['estado_text']);
        } elseif (isset($dados['estado_ui']) && trim((string) $dados['estado_ui']) !== '') {
            $estado = trim((string) $dados['estado_ui']);
        }
        if (($paisResidencia === 'BR' || $paisResidencia === 'US' || $paisResidencia === 'CA') && $estado === '') {
            $erros[] = 'Estado é obrigatório';
        }
        
        if (!filter_var($dados['email'], FILTER_VALIDATE_EMAIL)) {
            $erros[] = 'E-mail inválido';
        }
        
        return $erros;
    }
}

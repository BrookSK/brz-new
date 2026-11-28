<?php
namespace App\Controllers;

use App\Core\Request;
use App\Services\AuthService;
use App\Services\PaymentService;
use App\Services\ShippoService;
use App\Services\CpfValidator;
use App\Models\Carrinho;
use App\Models\Produto;
use App\Models\Usuario;
use App\Models\Endereco;
use App\Models\PedidoEcommerce;
use App\Models\AssessoriaOrcamento;
use App\Models\Cupom;

// Garantir que as classes sejam carregadas
require_once __DIR__ . '/../Models/Model.php';
require_once __DIR__ . '/../Models/Endereco.php';
require_once __DIR__ . '/../Models/Usuario.php';
require_once __DIR__ . '/../Models/Carrinho.php';
require_once __DIR__ . '/../Models/Produto.php';
require_once __DIR__ . '/../Models/PedidoEcommerce.php';
require_once __DIR__ . '/../Models/AssessoriaOrcamento.php';
require_once __DIR__ . '/../Models/Cupom.php';

class CheckoutController extends Controller {
    private $authService;
    private $paymentService;
    private $carrinhoModel;
    private $usuarioModel;
    private $enderecoModel;
    private $pedidoModel;

    /** Chave da sessão onde guardamos o código do cupom aplicado. */
    const CUPOM_SESSION_KEY = 'checkout_cupom_codigo';

    /**
     * Endpoint AJAX: aplica um cupom ao checkout.
     * Guarda o código na sessão (a validação é sempre refeita contra o subtotal atual).
     * POST /checkout/cupom/aplicar  { codigo }
     */
    public function aplicarCupom(Request $request): void {
        if (session_status() === PHP_SESSION_NONE) { session_start(); }
        $codigo = Cupom::normalizarCodigo((string) $request->getParam('codigo', ''));
        if ($codigo === '') {
            $this->json(['ok' => false, 'msg' => 'Informe um código de cupom.']);
            return;
        }

        $usuario = $this->authService->getUsuarioLogado();
        $subtotal = $this->calcularSubtotalProdutosCheckout($usuario);

        $cupomModel = new Cupom();
        $res = $cupomModel->validar($codigo, $subtotal, (int) ($usuario['id'] ?? 0));
        if (empty($res['valido'])) {
            unset($_SESSION[self::CUPOM_SESSION_KEY]);
            $this->json(['ok' => false, 'msg' => $res['motivo'] ?? 'Cupom inválido.']);
            return;
        }

        $_SESSION[self::CUPOM_SESSION_KEY] = $codigo;
        $this->json([
            'ok' => true,
            'codigo' => $codigo,
            'desconto' => round((float) $res['desconto'], 2),
            'msg' => 'Cupom aplicado com sucesso.',
        ]);
    }

    /**
     * Endpoint AJAX: remove o cupom aplicado.
     * POST /checkout/cupom/remover
     */
    public function removerCupom(Request $request): void {
        if (session_status() === PHP_SESSION_NONE) { session_start(); }
        unset($_SESSION[self::CUPOM_SESSION_KEY]);
        $this->json(['ok' => true, 'msg' => 'Cupom removido.']);
    }

    /**
     * Revalida o cupom guardado na sessão contra o subtotal atual.
     * Retorna null se não há cupom válido; caso contrário
     * ['cupom_id','cupom_codigo','desconto'].
     */
    private function resolverCupomAplicado(float $subtotalProdutos, int $usuarioId): ?array {
        if (session_status() === PHP_SESSION_NONE) { session_start(); }
        $codigo = (string) ($_SESSION[self::CUPOM_SESSION_KEY] ?? '');
        if ($codigo === '') {
            return null;
        }
        try {
            $cupomModel = new Cupom();
            $res = $cupomModel->validar($codigo, $subtotalProdutos, $usuarioId);
            $desconto = round((float) ($res['desconto'] ?? 0), 2);
            if (empty($res['valido']) || $desconto <= 0) {
                // Cupom deixou de ser válido (expirou, subtotal mudou, sem desconto): descarta.
                unset($_SESSION[self::CUPOM_SESSION_KEY]);
                return null;
            }
            return [
                'cupom_id' => (int) ($res['cupom']['id'] ?? 0),
                'cupom_codigo' => (string) ($res['cupom']['codigo'] ?? $codigo),
                'desconto' => $desconto,
            ];
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Calcula o subtotal (valor dos produtos, em USD) do carrinho atual,
     * ignorando itens gratuitos. Usado para validar o cupom.
     */
    private function calcularSubtotalProdutosCheckout(?array $usuario): float {
        try {
            $carrinho = $this->getCarrinhoForCheckout($usuario);
            if (empty($carrinho) || !is_array($carrinho)) {
                return 0.0;
            }
            $subtotal = 0.0;
            foreach ($carrinho as $item) {
                if (!empty($item['is_free_offer'])) {
                    continue;
                }
                $sub = $item['subtotal'] ?? null;
                if ($sub !== null) {
                    $subtotal += (float) $sub;
                    continue;
                }
                $preco = (float) ($item['preco_unitario'] ?? ($item['preco'] ?? 0));
                $qtd = (int) ($item['quantidade'] ?? 1);
                $subtotal += $preco * $qtd;
            }
            return round(max(0.0, $subtotal), 2);
        } catch (\Throwable $e) {
            return 0.0;
        }
    }

    private function gerarCobrancaCambioRealTaxasSplit(int $pedidoId, string $billingType, float $valor, array $usuario, string $descricao, string $componente = 'taxa_servico', ?float $valorRegistro = null): array {
        $billingType = strtoupper(trim($billingType));
        if (!in_array($billingType, ['PIX', 'BOLETO', 'CREDIT_CARD'], true)) {
            $billingType = 'BOLETO';
        }
        $valor = (float) $valor;
        if ($valor <= 0) {
            return ['success' => true, 'skipped' => true];
        }

        // Normalizar dados do cliente para o formato esperado pelo PaymentService
        $client = [
            'name'       => (string) ($usuario['nome'] ?? ($usuario['name'] ?? 'Cliente')),
            'email'      => (string) ($usuario['email'] ?? ''),
            'document'   => (string) ($usuario['documento'] ?? ($usuario['document'] ?? '')),
            'birth_date' => (string) ($usuario['birth_date'] ?? ($usuario['data_nascimento'] ?? '')),
            'phone'      => (string) ($usuario['telefone'] ?? ($usuario['phone'] ?? '')),
            'ip'         => (string) ($usuario['ip'] ?? ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1')),
            'address'    => is_array($usuario['address'] ?? null) ? (array) $usuario['address'] : [
                'street'   => (string) ($usuario['endereco'] ?? ''),
                'number'   => (string) ($usuario['numero'] ?? ''),
                'district' => (string) ($usuario['bairro'] ?? ''),
                'city'     => (string) ($usuario['cidade'] ?? ''),
                'state'    => (string) ($usuario['estado'] ?? ''),
                'zip_code' => (string) ($usuario['cep'] ?? ''),
            ],
        ];

        if ($billingType === 'PIX') {
            $result = $this->paymentService->createCambioRealTaxasPixPayment(
                (int) $pedidoId,
                (float) $valor,
                (string) $descricao,
                $client
            );
        } elseif ($billingType === 'CREDIT_CARD') {
            $card = [
                'token'        => (string) ($usuario['card_token'] ?? ($usuario['token'] ?? '')),
                'brand'        => (string) ($usuario['card_brand'] ?? ($usuario['brand'] ?? '')),
                'bin'          => (string) ($usuario['card_bin'] ?? ($usuario['bin'] ?? '')),
                'dfp_id'       => (string) ($usuario['card_dfp_id'] ?? ($usuario['dfp_id'] ?? '')),
                'holder'       => (string) ($usuario['card_holder_name'] ?? ($usuario['holder'] ?? '')),
                'installments' => (int) ($usuario['card_installments'] ?? ($usuario['installments'] ?? 1)),
                'type'         => (string) ($usuario['card_type'] ?? ($usuario['type'] ?? 'credit')),
            ];
            $result = $this->paymentService->createCambioRealTaxasCartaoPayment(
                (int) $pedidoId,
                (float) $valor,
                (string) $descricao,
                $client,
                $card
            );
        } else {
            // BOLETO (padrão)
            $result = $this->paymentService->createCambioRealTaxasBoletoPayment(
                (int) $pedidoId,
                (float) $valor,
                (string) $descricao,
                $client
            );
        }

        // Registrar a recusa do gateway (mensagem e resposta crua, sem dados do cliente)
        // para diagnosticar bloqueios como "Seu acesso está temporariamente restrito".
        if (empty($result['success'])) {
            try {
                $raw = is_array($result['raw'] ?? null) ? $result['raw'] : [];
                $resumoRaw = array_intersect_key($raw, array_flip(['status', 'code', 'message', 'errors']));
                error_log('[CHECKOUT][CR_TAXAS] Recusa pedido #' . (int) $pedidoId . ' metodo=' . $billingType
                    . ' valor=' . round($valor, 2) . ' erro=' . (string) ($result['error'] ?? '')
                    . ' resposta=' . substr((string) json_encode($resumoRaw, JSON_UNESCAPED_UNICODE), 0, 1000));
            } catch (\Throwable $e) {
            }
        }

        return $result;
    }

    private function pedidoJaTemSplitPagamentos(int $pedidoId): bool {
        $pedidoId = (int) $pedidoId;
        if ($pedidoId <= 0) {
            return false;
        }
        try {
            $db = \Config\Database::getConnection();
            $st = $db->prepare('SELECT 1 FROM pedido_pagamentos WHERE pedido_id = ? LIMIT 1');
            $st->execute([$pedidoId]);
            return (bool) $st->fetchColumn();
        } catch (\Throwable $e) {
            return false;
        }
    }

    private function normalizeTelefoneFromCheckout(array $dados): string {
        $tel = (string) ($dados['telefone'] ?? '');
        $tel = trim($tel);
        if ($tel !== '') {
            return $tel;
        }

        $ddi = trim((string) ($dados['telefone_ddi'] ?? ''));
        $numero = trim((string) ($dados['telefone_numero'] ?? ''));
        $ddi = preg_replace('/\D+/', '', $ddi);
        $numero = preg_replace('/\D+/', '', $numero);

        if ($ddi === '' && $numero === '') {
            return '';
        }

        if ($ddi === '0') {
            $ddiOutro = trim((string) ($dados['telefone_ddi_outro'] ?? ''));
            $ddiOutro = preg_replace('/\D+/', '', $ddiOutro);
            if ($ddiOutro !== '') {
                $ddi = $ddiOutro;
            }
        }

        if ($ddi !== '' && $numero !== '') {
            return '+' . $ddi . $numero;
        }

        return $numero;
    }

    private function validarDisponibilidadeCarrinhoNoBanco(array $carrinho): array {
        $db = \Config\Database::getConnection();

        $dbName = null;
        try {
            $dbName = $db->query('SELECT DATABASE()')->fetchColumn();
        } catch (\Throwable $e) {
            $dbName = null;
        }

        $produtoCols = [];
        try {
            $st = $db->query('DESCRIBE produtos');
            $produtoCols = $st ? ($st->fetchAll(\PDO::FETCH_COLUMN) ?: []) : [];
        } catch (\Throwable $e) {
            $produtoCols = [];
        }

        $produtoColAtivo = null;
        foreach (['active', 'ativo'] as $c) {
            if (is_array($produtoCols) && in_array($c, $produtoCols, true)) {
                $produtoColAtivo = $c;
                break;
            }
        }

        $produtoColStatus = null;
        if (is_array($produtoCols) && in_array('status', $produtoCols, true)) {
            $produtoColStatus = 'status';
        }

        $produtoColStock = null;
        foreach (['stock', 'estoque', 'stock_quantity', 'quantidade', 'quantity', 'qtd', 'qty', 'estoque_atual'] as $c) {
            if (is_array($produtoCols) && in_array($c, $produtoCols, true)) {
                $produtoColStock = $c;
                break;
            }
        }

        $produtoColControla = null;
        foreach (['controla_estoque', 'manage_stock'] as $c) {
            if (is_array($produtoCols) && in_array($c, $produtoCols, true)) {
                $produtoColControla = $c;
                break;
            }
        }

        $produtoPkCol = 'id';
        if (is_array($produtoCols) && !in_array('id', $produtoCols, true) && in_array('produto_id', $produtoCols, true)) {
            $produtoPkCol = 'produto_id';
        }

        $produtoLookupCols = [];
        foreach (['id', 'produto_id', 'product_id', 'wp_product_id', 'woocommerce_product_id'] as $c) {
            if (is_array($produtoCols) && in_array($c, $produtoCols, true)) {
                $produtoLookupCols[] = $c;
            }
        }
        if (empty($produtoLookupCols)) {
            $produtoLookupCols = [$produtoPkCol];
        }

        $variacoesTable = null;
        $hasProdutoVariacoes = false;
        foreach (['produto_variacoes', 'produto_variations', 'product_variacoes', 'product_variations', 'variacoes_produto', 'variations'] as $t) {
            try {
                $st = $db->query("SHOW TABLES LIKE " . $db->quote($t));
                $exists = (bool) ($st && $st->fetch());
                if ($exists) {
                    $variacoesTable = $t;
                    $hasProdutoVariacoes = true;
                    break;
                }
            } catch (\Throwable $e) {
            }
        }

        $variacaoCols = [];
        if ($hasProdutoVariacoes && $variacoesTable) {
            try {
                $st = $db->query('DESCRIBE ' . $variacoesTable);
                $variacaoCols = $st ? ($st->fetchAll(\PDO::FETCH_COLUMN) ?: []) : [];
            } catch (\Throwable $e) {
                $variacaoCols = [];
            }
        }

        $variacaoColAtivo = null;
        foreach (['active', 'ativo'] as $c) {
            if (is_array($variacaoCols) && in_array($c, $variacaoCols, true)) {
                $variacaoColAtivo = $c;
                break;
            }
        }

        $variacaoColStatus = null;
        if (is_array($variacaoCols) && in_array('status', $variacaoCols, true)) {
            $variacaoColStatus = 'status';
        }

        $variacaoColStock = null;
        foreach (['stock', 'estoque', 'stock_quantity', 'quantidade', 'quantity', 'qtd', 'qty', 'estoque_atual'] as $c) {
            if (is_array($variacaoCols) && in_array($c, $variacaoCols, true)) {
                $variacaoColStock = $c;
                break;
            }
        }

        $variacaoColControla = null;
        foreach (['controla_estoque', 'manage_stock'] as $c) {
            if (is_array($variacaoCols) && in_array($c, $variacaoCols, true)) {
                $variacaoColControla = $c;
                break;
            }
        }

        $variacaoPkCol = 'id';
        if (is_array($variacaoCols) && !in_array('id', $variacaoCols, true) && in_array('variacao_id', $variacaoCols, true)) {
            $variacaoPkCol = 'variacao_id';
        }

        $variacaoProdutoFkCol = null;
        foreach (['produto_id', 'product_id'] as $c) {
            if (is_array($variacaoCols) && in_array($c, $variacaoCols, true)) {
                $variacaoProdutoFkCol = $c;
                break;
            }
        }

        $erros = [];

        $stProduto = null;
        try {
            $select = ['`' . $produtoPkCol . '` AS id'];
            if (is_array($produtoCols) && in_array('nome', $produtoCols, true)) {
                $select[] = 'nome';
            }
            if (is_array($produtoCols) && in_array('name', $produtoCols, true)) {
                $select[] = 'name';
            }
            if (is_array($produtoCols) && in_array('sku', $produtoCols, true)) {
                $select[] = 'sku';
            }
            if (!empty($produtoColAtivo)) $select[] = $produtoColAtivo;
            if (!empty($produtoColStatus)) $select[] = $produtoColStatus;
            if (!empty($produtoColStock)) $select[] = $produtoColStock;
            if (!empty($produtoColControla)) $select[] = $produtoColControla;
            if (is_array($produtoCols) && in_array('venda_sob_demanda', $produtoCols, true)) {
                $select[] = 'venda_sob_demanda';
            }
            $select = array_values(array_unique($select));

            $whereParts = [];
            foreach ($produtoLookupCols as $c) {
                if (preg_match('/^[a-zA-Z0-9_]+$/', (string) $c)) {
                    $whereParts[] = '`' . $c . '` = ?';
                }
            }
            if (empty($whereParts)) {
                $whereParts[] = '`' . $produtoPkCol . '` = ?';
            }

            $stProduto = $db->prepare('SELECT ' . implode(', ', $select) . ' FROM produtos WHERE (' . implode(' OR ', $whereParts) . ') LIMIT 1');
        } catch (\Throwable $e) {
            $stProduto = null;
        }

        $stVariacao = null;
        if ($hasProdutoVariacoes && $variacoesTable) {
            try {
                $select = ['`' . $variacaoPkCol . '` AS id'];
                if (!empty($variacaoProdutoFkCol)) {
                    $select[] = '`' . $variacaoProdutoFkCol . '` AS produto_id';
                }
                if (!empty($variacaoColAtivo)) $select[] = $variacaoColAtivo;
                if (!empty($variacaoColStatus)) $select[] = $variacaoColStatus;
                if (!empty($variacaoColStock)) $select[] = $variacaoColStock;
                if (!empty($variacaoColControla)) $select[] = $variacaoColControla;
                $select = array_values(array_unique($select));
                $stVariacao = $db->prepare('SELECT ' . implode(', ', $select) . ' FROM ' . $variacoesTable . ' WHERE `' . $variacaoPkCol . '` = ? LIMIT 1');
            } catch (\Throwable $e) {
                $stVariacao = null;
            }
        }

        foreach ($carrinho as $cartKey => $item) {
            $produtoId = (int) ($item['produto_id'] ?? ($item['id'] ?? 0));

            // Pular itens de pacote/fatura (não são produtos reais)
            $tipoItemVal = $item['tipo_item'] ?? 'produto';
            if ($tipoItemVal === 'pacote_redirecionamento' || $tipoItemVal === 'fatura_adicional' || $produtoId >= 999990) {
                continue;
            }

            if ($produtoId <= 0 && (is_int($cartKey) || (is_string($cartKey) && ctype_digit($cartKey)))) {
                $produtoId = (int) $cartKey;
            }
            if ($produtoId <= 0) {
                continue;
            }
            $qtd = (int) ($item['quantidade'] ?? 1);
            if ($qtd < 1) $qtd = 1;

            $produtoVariacaoId = null;
            foreach (['produto_variacao_id', 'variacao_id', 'variation_id', 'produto_variacao', 'id_variacao'] as $varKey) {
                if (isset($item[$varKey]) && $item[$varKey] !== '' && $item[$varKey] !== null) {
                    $pv = (int) $item[$varKey];
                    if ($pv > 0) {
                        $produtoVariacaoId = $pv;
                        break;
                    }
                }
            }

            $produtoRow = null;
            if ($stProduto) {
                try {
                    $params = array_fill(0, count($produtoLookupCols), $produtoId);
                    if (empty($params)) {
                        $params = [$produtoId];
                    }
                    $stProduto->execute($params);
                    $produtoRow = $stProduto->fetch(\PDO::FETCH_ASSOC) ?: null;
                } catch (\Throwable $e) {
                    $produtoRow = null;
                }
            }

            // Fallback: alguns carrinhos armazenam o ID da variação no campo produto_id.
            // Se o produto não existir, tentar tratar o produto_id como variação.
            if ((!$produtoRow || empty($produtoRow['id'])) && $produtoVariacaoId === null && $hasProdutoVariacoes && $stVariacao) {
                try {
                    $stVariacao->execute([$produtoId]);
                    $varAsProduct = $stVariacao->fetch(\PDO::FETCH_ASSOC) ?: null;
                    if (is_array($varAsProduct) && !empty($varAsProduct['id']) && !empty($varAsProduct['produto_id'])) {
                        $produtoVariacaoId = (int) $varAsProduct['id'];
                        $produtoId = (int) $varAsProduct['produto_id'];

                        if ($stProduto) {
                            try {
                                $stProduto->execute([$produtoId]);
                                $produtoRow = $stProduto->fetch(\PDO::FETCH_ASSOC) ?: null;
                            } catch (\Throwable $e) {
                                $produtoRow = null;
                            }
                        }
                    }
                } catch (\Throwable $e) {
                }
            }

            if (!$produtoRow || empty($produtoRow['id'])) {
                try {
                    $this->debugLog('[CHECKOUT] Produto não encontrado no banco. produto_id=' . $produtoId . ' lookup_cols=' . json_encode($produtoLookupCols));
                } catch (\Throwable $e) {
                }
                $erros[] = [
                    'produto_id' => $produtoId,
                    'produto_variacao_id' => $produtoVariacaoId,
                    'lookup_cols' => $produtoLookupCols,
                    'db' => ($dbName !== false ? $dbName : null),
                    'motivo' => 'Produto não encontrado',
                    'quantidade_solicitada' => $qtd,
                ];
                continue;
            }

            $nomeProduto = (string) ($item['nome'] ?? ($item['name'] ?? ($produtoRow['nome'] ?? ($produtoRow['name'] ?? ''))));
            if (trim($nomeProduto) === '') {
                $nomeProduto = 'Produto #' . $produtoId;
            }

            // Venda sob demanda: comprável sem estoque físico. Não bloqueia por estoque
            // aqui (o faltante vira pendência em lista_compras na criação do pedido).
            $vendaSobDemanda = (int) ($produtoRow['venda_sob_demanda'] ?? 0) === 1;

            if (!empty($produtoColAtivo)) {
                $rawAtivo = $produtoRow[$produtoColAtivo] ?? 0;
                $ativoOk = false;
                if (is_numeric($rawAtivo)) {
                    $ativoOk = ((int) $rawAtivo) === 1;
                } else {
                    $s = strtolower(trim((string) $rawAtivo));
                    $ativoOk = in_array($s, ['1', 'true', 'yes', 'sim', 'ativo', 'active'], true);
                }
                if (!$ativoOk) {
                    $erros[] = [
                        'produto_id' => $produtoId,
                        'produto_variacao_id' => $produtoVariacaoId,
                        'nome' => $nomeProduto,
                        'motivo' => 'Produto inativo',
                        'quantidade_solicitada' => $qtd,
                    ];
                    continue;
                }
            }

            if (!empty($produtoColStatus)) {
                $st = strtolower(trim((string) ($produtoRow[$produtoColStatus] ?? '')));
                $statusOk = true;
                if ($st !== '') {
                    if (is_numeric($st)) {
                        $statusOk = ((int) $st) === 1;
                    } else {
                        $statusOk = in_array($st, ['published', 'ativo', 'active', 'enabled', 'instock', 'in_stock', 'available', 'disponivel'], true);
                    }
                }
                if (!$statusOk) {
                    $erros[] = [
                        'produto_id' => $produtoId,
                        'produto_variacao_id' => $produtoVariacaoId,
                        'nome' => $nomeProduto,
                        'motivo' => 'Produto indisponível',
                        'status' => $st,
                        'quantidade_solicitada' => $qtd,
                    ];
                    continue;
                }
            }

            if ($produtoVariacaoId !== null) {
                if (!$hasProdutoVariacoes || !$stVariacao) {
                    $erros[] = [
                        'produto_id' => $produtoId,
                        'produto_variacao_id' => $produtoVariacaoId,
                        'nome' => $nomeProduto,
                        'motivo' => 'Variação não disponível',
                        'quantidade_solicitada' => $qtd,
                    ];
                    continue;
                }

                $varRow = null;
                try {
                    $stVariacao->execute([(int) $produtoVariacaoId]);
                    $varRow = $stVariacao->fetch(\PDO::FETCH_ASSOC) ?: null;
                } catch (\Throwable $e) {
                    $varRow = null;
                }

                if (!$varRow || empty($varRow['id'])) {
                    $erros[] = [
                        'produto_id' => $produtoId,
                        'produto_variacao_id' => $produtoVariacaoId,
                        'nome' => $nomeProduto,
                        'motivo' => 'Variação não encontrada',
                        'quantidade_solicitada' => $qtd,
                    ];
                    continue;
                }

                if (isset($varRow['produto_id']) && (int) $varRow['produto_id'] !== $produtoId) {
                    $erros[] = [
                        'produto_id' => $produtoId,
                        'produto_variacao_id' => $produtoVariacaoId,
                        'nome' => $nomeProduto,
                        'motivo' => 'Variação inválida para este produto',
                        'quantidade_solicitada' => $qtd,
                    ];
                    continue;
                }

                if (!empty($variacaoColAtivo)) {
                    $rawAtivoV = $varRow[$variacaoColAtivo] ?? 0;
                    $ativoVOk = false;
                    if (is_numeric($rawAtivoV)) {
                        $ativoVOk = ((int) $rawAtivoV) === 1;
                    } else {
                        $s = strtolower(trim((string) $rawAtivoV));
                        $ativoVOk = in_array($s, ['1', 'true', 'yes', 'sim', 'ativo', 'active'], true);
                    }
                    if (!$ativoVOk) {
                        $erros[] = [
                            'produto_id' => $produtoId,
                            'produto_variacao_id' => $produtoVariacaoId,
                            'nome' => $nomeProduto,
                            'motivo' => 'Variação inativa',
                            'quantidade_solicitada' => $qtd,
                        ];
                        continue;
                    }
                }

                if (!empty($variacaoColStatus)) {
                    $stV = strtolower(trim((string) ($varRow[$variacaoColStatus] ?? '')));
                    $statusVOk = true;
                    if ($stV !== '') {
                        if (is_numeric($stV)) {
                            $statusVOk = ((int) $stV) === 1;
                        } else {
                            $statusVOk = in_array($stV, ['published', 'ativo', 'active', 'enabled', 'instock', 'in_stock', 'available', 'disponivel'], true);
                        }
                    }
                    if (!$statusVOk) {
                        $erros[] = [
                            'produto_id' => $produtoId,
                            'produto_variacao_id' => $produtoVariacaoId,
                            'nome' => $nomeProduto,
                            'motivo' => 'Variação indisponível',
                            'status' => $stV,
                            'quantidade_solicitada' => $qtd,
                        ];
                        continue;
                    }
                }

                if (!empty($variacaoColStock)) {
                    $controlaV = true;
                    if (!empty($variacaoColControla) && array_key_exists($variacaoColControla, $varRow)) {
                        $raw = $varRow[$variacaoColControla];
                        $controlaV = !empty($raw) && (string) $raw !== '0' && strtolower((string) $raw) !== 'false';
                    }
                    if ($controlaV) {
                        $stockV = (int) ($varRow[$variacaoColStock] ?? 0);
                        if ($stockV < $qtd) {
                            $erros[] = [
                                'produto_id' => $produtoId,
                                'produto_variacao_id' => $produtoVariacaoId,
                                'nome' => $nomeProduto,
                                'motivo' => 'Estoque insuficiente (variação)',
                                'estoque_disponivel' => $stockV,
                                'quantidade_solicitada' => $qtd,
                            ];
                        }
                    }
                }
            } else {
                if (!$vendaSobDemanda && !empty($produtoColStock) && isset($produtoRow[$produtoColStock])) {
                    $controla = true;
                    if (!empty($produtoColControla) && array_key_exists($produtoColControla, $produtoRow)) {
                        $raw = $produtoRow[$produtoColControla];
                        $controla = !empty($raw) && (string) $raw !== '0' && strtolower((string) $raw) !== 'false';
                    }
                    if ($controla) {
                        $stock = (int) $produtoRow[$produtoColStock];
                        if ($stock < $qtd) {
                            $erros[] = [
                                'produto_id' => $produtoId,
                                'produto_variacao_id' => null,
                                'nome' => $nomeProduto,
                                'motivo' => 'Estoque insuficiente',
                                'estoque_disponivel' => $stock,
                                'quantidade_solicitada' => $qtd,
                            ];
                        }
                    }
                }
            }
        }

        return $erros;
    }

    private function estadoParaUf(string $estado): string {
        $mapa = [
            'acre' => 'AC', 'alagoas' => 'AL', 'amapa' => 'AP', 'amazonas' => 'AM',
            'bahia' => 'BA', 'ceara' => 'CE', 'distrito federal' => 'DF', 'espirito santo' => 'ES',
            'goias' => 'GO', 'maranhao' => 'MA', 'mato grosso' => 'MT', 'mato grosso do sul' => 'MS',
            'minas gerais' => 'MG', 'para' => 'PA', 'paraiba' => 'PB', 'parana' => 'PR',
            'pernambuco' => 'PE', 'piaui' => 'PI', 'rio de janeiro' => 'RJ', 'rio grande do norte' => 'RN',
            'rio grande do sul' => 'RS', 'rondonia' => 'RO', 'roraima' => 'RR', 'santa catarina' => 'SC',
            'sao paulo' => 'SP', 'sergipe' => 'SE', 'tocantins' => 'TO',
        ];
        $normalized = strtolower(trim(iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $estado) ?: $estado));
        return $mapa[$normalized] ?? $estado;
    }

    private function debugLog(string $message): void {
        $enabled = false;
        if (isset($_ENV['APP_DEBUG'])) {
            $enabled = ($_ENV['APP_DEBUG'] === '1' || strtolower((string) $_ENV['APP_DEBUG']) === 'true');
        } elseif (isset($_SERVER['APP_DEBUG'])) {
            $enabled = ($_SERVER['APP_DEBUG'] === '1' || strtolower((string) $_SERVER['APP_DEBUG']) === 'true');
        }

        if ($enabled) {
            error_log($message);
        }
    }

    private function formatarErroParaUsuario(string $mensagem): string {
        $m = trim($mensagem);

        if (stripos($m, 'Erro Asaas HTTP') !== false) {
            $jsonPos = strpos($m, '{');
            if ($jsonPos !== false) {
                $jsonStr = substr($m, $jsonPos);
                $decoded = json_decode($jsonStr, true);
                if (is_array($decoded) && !empty($decoded['errors']) && is_array($decoded['errors'])) {
                    $first = $decoded['errors'][0] ?? null;
                    if (is_array($first)) {
                        $desc = (string) ($first['description'] ?? '');
                        if ($desc !== '') {
                            return $desc;
                        }
                    }
                }
            }
        }

        $prefixes = [
            'Erro ao processar pedido:',
            'Erro ao processar pagamento:',
        ];
        foreach ($prefixes as $p) {
            if (stripos($m, $p) === 0) {
                $m = trim(substr($m, strlen($p)));
            }
        }

        return $m !== '' ? $m : 'Não foi possível processar o pagamento. Tente novamente.';
    }

    private function getConfigValue(string $chave, $default = null) {
        try {
            $db = \Config\Database::getConnection();
            $stmt = $db->prepare('SELECT valor FROM configuracoes_sistema WHERE chave = ? LIMIT 1');
            $stmt->execute([$chave]);
            $row = $stmt->fetch(\PDO::FETCH_ASSOC);
            if ($row && array_key_exists('valor', $row)) {
                return $row['valor'];
            }
        } catch (\Exception $e) {
        }
        return $default;
    }

    private function getTaxaServicoPorKg(): float {
        $v = $this->getConfigValue('taxa_servico_usd_por_kg', null);
        if ($v === null || $v === '') {
            $v = $this->getConfigValue('entrega_taxa_servico_kg', null);
        }
        if ($v === null || $v === '') {
            $v = '39';
        }
        return floatval($v);
    }

    /**
     * Configurações > Pagamentos > "Checkout: pagar via WhatsApp".
     * Quando ativo, o checkout do site não cobra pelo Câmbio Real (produtos nem taxas).
     * Pedidos manuais e links de pagamento não passam por aqui e continuam normais.
     */
    private function isCheckoutCambioRealViaWhatsapp(): bool {
        $v = strtolower(trim((string) $this->getConfigValue('pagamentos_cambioreal_checkout_whatsapp', '0')));
        return in_array($v, ['1', 'true', 'on', 'yes'], true);
    }

    /** Número (só dígitos, com DDI) que recebe os pedidos de pagamento via WhatsApp. */
    private function getWhatsappPagamentoCheckout(): string {
        $v = preg_replace('/\D+/', '', (string) $this->getConfigValue('pagamentos_whatsapp_pagamento_numero', ''));
        return $v !== '' ? $v : $this->getWhatsappAtendimento();
    }

    /**
     * Formas de pagamento do checkout que, em reais, são cobradas pelo Câmbio Real.
     * Carteira com restante para pagar usa o Câmbio Real na forma secundária.
     */
    private function formaCheckoutUsaCambioReal(string $forma, string $moeda, string $formaSecundaria = ''): bool {
        if (strtoupper(trim($moeda)) !== 'BRL') {
            return false;
        }
        $viaCr = ['pix', 'boleto', 'cartao_credito', 'cartao_debito', 'carne_braziliana'];
        $forma = strtolower(trim($forma));
        if (in_array($forma, $viaCr, true)) {
            return true;
        }
        return $forma === 'carteira' && in_array(strtolower(trim($formaSecundaria)), $viaCr, true);
    }

    private function getPixDescontoTaxaServicoPercent(): float {
        $v = $this->getConfigValue('pagamentos_pix_desconto_taxa_servico_percent', null);
        if ($v === null || $v === '') {
            return 0.0;
        }
        $p = (float) str_replace(',', '.', (string) $v);
        if ($p < 0) $p = 0.0;
        if ($p > 100) $p = 100.0;
        return $p;
    }

    private function calcularFreeOfferInfo(array $items): ?array {
        foreach ($items as $item) {
            if (!empty($item['is_free_offer'])) {
                $origPrice = (float) ($item['free_offer_original_price'] ?? ($item['preco'] ?? 0));
                $peso = (float) ($item['peso'] ?? 0.5);
                if ($peso <= 0) $peso = 0.5;
                $impostoTeorico = (float) $this->carrinhoModel->calcularImpostos($origPrice, 0);
                $taxaServico = (float) $this->carrinhoModel->calcularTaxaServico($peso, 'USD', 1.0);
                return [
                    'nome' => (string) ($item['nome'] ?? ''),
                    'preco_original' => $origPrice,
                    'imposto_teorico' => $impostoTeorico,
                    'taxa_servico' => $taxaServico,
                    'peso' => $peso,
                ];
            }
        }
        return null;
    }

    /**
     * Classifica o país de destino em uma das três categorias de regra de envio:
     *   - 'US'    → Estados Unidos: checkout normal, frete grátis, método Shippo.
     *   - 'BR'    → Brasil: checkout normal, frete grátis, método Braziliana Global.
     *   - 'OTHER' → Demais países: estimativa via Shippo + 30%, sem pagamento no
     *               checkout, atendimento manual pelo WhatsApp.
     */
    private function classificarPaisEnvio(?string $pais): string {
        $p = strtoupper(trim((string) $pais));
        if ($p === '') {
            $p = 'BR';
        }
        if (in_array($p, ['BR', 'BRA', 'BRAZIL', 'BRASIL'], true)) {
            return 'BR';
        }
        if (in_array($p, ['US', 'USA', 'EUA', 'UNITED STATES'], true)) {
            return 'US';
        }
        return 'OTHER';
    }

    /**
     * Percentual de acréscimo aplicado sobre a tarifa retornada pela Shippo para
     * os "demais países" (regra comercial da Braziliana: +30%).
     */
    private function getShippoMarkupPercent(): float {
        $v = $this->getConfigValue('shippo_markup_percent', null);
        if ($v === null || $v === '') {
            return 30.0;
        }
        $p = (float) str_replace(',', '.', (string) $v);
        if ($p < 0) {
            $p = 0.0;
        }
        return $p;
    }

    /**
     * Número de WhatsApp de atendimento (apenas dígitos, formato internacional).
     * Reutiliza a constante do Clube como fallback padrão.
     */
    private function getWhatsappAtendimento(): string {
        $v = (string) $this->getConfigValue('contato_whatsapp', '');
        $v = preg_replace('/\D+/', '', $v);
        if ($v === '') {
            $v = \App\Controllers\ClubeController::CLUBE_WHATSAPP;
        }
        return (string) $v;
    }

    /**
     * Resolve a regra de envio para o checkout com base no país de destino.
     *
     * Retorna um array com:
     *   - categoria: 'US' | 'BR' | 'OTHER'
     *   - metodo_envio: rótulo do método de envio (Shippo / Braziliana Global)
     *   - frete: valor do frete a cobrar no checkout (0 = grátis)
     *   - frete_gratis: bool
     *   - atendimento_manual: bool (true para 'OTHER' → bloqueia pagamento)
     *   - estimativa: dados da estimativa Shippo+30% (somente 'OTHER'), ou null
     *
     * @param string $pais       País de destino (ISO-2 ou nome)
     * @param array  $enderecoTo Endereço de destino para a cotação Shippo
     * @param array  $itens      Itens do carrinho (para declaração aduaneira)
     * @param float  $pesoTotal  Peso total do carrinho em kg
     */
    private function resolverEnvioPorPais(string $pais, array $enderecoTo, array $itens, float $pesoTotal): array {
        $categoria = $this->classificarPaisEnvio($pais);

        $base = [
            'categoria' => $categoria,
            'metodo_envio' => '',
            'frete' => 0.0,
            'frete_gratis' => true,
            'atendimento_manual' => false,
            'estimativa' => null,
        ];

        if ($categoria === 'US') {
            $base['metodo_envio'] = 'Shippo';
            return $base;
        }

        if ($categoria === 'BR') {
            $base['metodo_envio'] = 'Braziliana Global';
            return $base;
        }

        // Demais países: estimativa via Shippo + markup, sem pagamento no checkout.
        $base['metodo_envio'] = 'Shippo';
        $base['atendimento_manual'] = true;
        $base['frete_gratis'] = false;
        $base['estimativa'] = $this->calcularEstimativaShippo($enderecoTo, $itens, $pesoTotal);

        if (is_array($base['estimativa']) && !empty($base['estimativa']['success'])) {
            $base['frete'] = (float) $base['estimativa']['valor_final'];
        }

        return $base;
    }

    /**
     * Calcula a estimativa de frete para os "demais países" consultando a Shippo
     * em tempo real e aplicando o acréscimo comercial (padrão +30%).
     *
     * Retorna sempre um array com a chave 'success'. Em caso de falha, traz uma
     * mensagem amigável para exibir no checkout (o cliente ainda poderá acionar o
     * atendimento manual mesmo sem estimativa).
     */
    private function calcularEstimativaShippo(array $enderecoTo, array $itens, float $pesoTotal): array {
        try {
            $svc = new ShippoService();
            if (!$svc->isConfigured()) {
                return ['success' => false, 'error' => 'Cotação de frete indisponível no momento.'];
            }

            $paisTo = strtoupper(trim((string) ($enderecoTo['country'] ?? ($enderecoTo['pais'] ?? ''))));
            if ($paisTo === '') {
                return ['success' => false, 'error' => 'Informe o país de destino para calcular o frete.'];
            }

            $peso = max(0.1, (float) $pesoTotal);

            // Dimensões: usar defaults seguros de caixa quando não houver dados de
            // produto. Mantém a estimativa funcional para pesos/destinos variados.
            $altura = max(1.0, (float) $this->getConfigValue('shippo_default_altura_cm', '10'));
            $largura = max(1.0, (float) $this->getConfigValue('shippo_default_largura_cm', '20'));
            $comprimento = max(1.0, (float) $this->getConfigValue('shippo_default_comprimento_cm', '25'));

            $parcel = [
                'length' => (string) $comprimento,
                'width' => (string) $largura,
                'height' => (string) $altura,
                'distance_unit' => 'cm',
                'weight' => (string) $peso,
                'mass_unit' => 'kg',
            ];

            $addressTo = [
                'name' => (string) ($enderecoTo['name'] ?? 'Cliente'),
                'street1' => (string) ($enderecoTo['street1'] ?? ($enderecoTo['endereco'] ?? '')),
                'street2' => (string) ($enderecoTo['street2'] ?? ($enderecoTo['complemento'] ?? '')),
                'city' => (string) ($enderecoTo['city'] ?? ($enderecoTo['cidade'] ?? '')),
                'state' => (string) ($enderecoTo['state'] ?? ($enderecoTo['estado'] ?? '')),
                'zip' => (string) ($enderecoTo['zip'] ?? ($enderecoTo['cep'] ?? '')),
                'country' => $paisTo,
                'phone' => (string) ($enderecoTo['phone'] ?? ($enderecoTo['telefone'] ?? '')),
                'email' => (string) ($enderecoTo['email'] ?? ''),
            ];

            // Declaração aduaneira: build a partir dos itens quando possível.
            $customs = [];
            try {
                $customsItens = [];
                foreach ($itens as $it) {
                    $customsItens[] = [
                        'description' => (string) ($it['nome'] ?? ($it['name'] ?? 'Merchandise')),
                        'quantity' => (int) ($it['quantidade'] ?? 1),
                        'net_weight' => (string) max(0.01, (float) ($it['peso'] ?? 0.1)),
                        'value_amount' => (string) max(1.0, (float) ($it['preco'] ?? ($it['preco_unitario'] ?? 10))),
                        'value_currency' => 'USD',
                    ];
                }
                if (!empty($customsItens)) {
                    $customs = $svc->buildCustomsDeclaration($customsItens);
                }
            } catch (\Throwable $e) {
                $customs = [];
            }

            $rate = $svc->getLiveRate($addressTo, $parcel, $customs);
            if (empty($rate['success'])) {
                return ['success' => false, 'error' => $rate['error'] ?? 'Não foi possível calcular o frete para este destino.'];
            }

            $valorBase = (float) $rate['amount'];
            $markup = $this->getShippoMarkupPercent();
            $valorAcrescimo = $valorBase * ($markup / 100.0);
            $valorFinal = $valorBase + $valorAcrescimo;

            return [
                'success' => true,
                'valor_base' => round($valorBase, 2),
                'markup_percent' => $markup,
                'valor_acrescimo' => round($valorAcrescimo, 2),
                'valor_final' => round($valorFinal, 2),
                'moeda' => (string) $rate['currency'],
                'transportadora' => (string) $rate['provider'],
                'servico' => (string) $rate['servicelevel'],
                'prazo_dias' => $rate['estimated_days'] ?? null,
            ];
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => 'Cotação de frete indisponível no momento.'];
        }
    }

    /**
     * Monta um link de WhatsApp de atendimento com um resumo do carrinho/pedido,
     * para que a equipe consiga identificar o que o cliente pretende comprar.
     *
     * @param array  $itens       Itens processados do checkout
     * @param string $pais        País de destino
     * @param array  $estimativa  Estimativa de frete (opcional)
     */
    private function montarWhatsappAtendimento(array $itens, string $pais, ?array $estimativa = null): string {
        $numero = $this->getWhatsappAtendimento();

        $linhas = [];
        $linhas[] = 'Olá! Gostaria de finalizar uma compra para envio internacional.';
        $linhas[] = '';
        $linhas[] = 'Destino: ' . strtoupper(trim((string) $pais));
        $linhas[] = 'Itens do carrinho:';

        $totalItens = 0.0;
        foreach ($itens as $it) {
            $nome = trim((string) ($it['nome'] ?? ($it['name'] ?? 'Produto')));
            $qtd = (int) ($it['quantidade'] ?? 1);
            $preco = (float) ($it['preco'] ?? ($it['preco_unitario'] ?? 0));
            $sub = (float) ($it['subtotal'] ?? ($preco * $qtd));
            $totalItens += $sub;
            $linhas[] = '- ' . $qtd . 'x ' . $nome . ' (US$ ' . number_format($sub, 2, '.', ',') . ')';
        }

        $linhas[] = '';
        $linhas[] = 'Subtotal produtos: US$ ' . number_format($totalItens, 2, '.', ',');

        if (is_array($estimativa) && !empty($estimativa['success'])) {
            $linhas[] = 'Estimativa de frete (Shippo + ' . rtrim(rtrim(number_format((float) $estimativa['markup_percent'], 2, '.', ''), '0'), '.') . '%): '
                . (string) ($estimativa['moeda'] ?? 'USD') . ' ' . number_format((float) $estimativa['valor_final'], 2, '.', ',');
        }

        $texto = implode("\n", $linhas);
        return 'https://wa.me/' . $numero . '?text=' . rawurlencode($texto);
    }

    private function calcularFrete(float $subtotal, float $pesoTotal, string $moeda = 'USD'): float {
        $calcularAutomatico = $this->getConfigValue('entrega_calcular_automatico', '1');
        $calcularAutomatico = ($calcularAutomatico === '1' || strtolower((string) $calcularAutomatico) === 'true');
        if (!$calcularAutomatico) {
            return 0.0;
        }

        $freteGratisAcima = floatval($this->getConfigValue('entrega_frete_gratis_acima', '0'));
        if ($freteGratisAcima <= 0 || $subtotal >= $freteGratisAcima) {
            return 0.0;
        }

        $fretePorKg = floatval($this->getConfigValue('entrega_frete_padrao', '15'));
        if ($fretePorKg <= 0) {
            return 0.0;
        }

        $pesoArredondado = ceil($pesoTotal);
        return $fretePorKg * $pesoArredondado;
    }

    private function normalizeMissingForSelectedAddress(array $missing, ?array $selectedAddress): array {
        if (empty($missing)) {
            return $missing;
        }
        if (!is_array($selectedAddress) || empty($selectedAddress)) {
            return $missing;
        }

        $pais = strtoupper(trim((string) ($selectedAddress['pais'] ?? 'BR')));
        if ($pais === '') {
            $pais = 'BR';
        }

        $addrFields = ['cep', 'endereco', 'cidade'];
        if ($pais === 'BR') {
            $addrFields[] = 'numero';
            $addrFields[] = 'bairro';
        }
        if (in_array($pais, ['BR', 'US', 'CA'], true)) {
            $addrFields[] = 'estado';
        }

        // Remover do array de pendências apenas os campos de endereço que já foram preenchidos
        // no endereço selecionado/preenchido no checkout.
        $filled = [];
        foreach ($addrFields as $f) {
            $v = trim((string) ($selectedAddress[$f] ?? ''));
            if ($v !== '') {
                $filled[] = $f;
            }
        }
        if (empty($filled)) {
            return $missing;
        }

        return array_values(array_filter($missing, function ($it) use ($filled) {
            return !in_array((string) $it, $filled, true);
        }));
    }

    private function normalizeMissingForCountry(array $missing, string $paisEntrega): array {
        if (empty($missing)) {
            return $missing;
        }

        $paisEntrega = strtoupper(trim((string) $paisEntrega));
        if ($paisEntrega === '') {
            $paisEntrega = 'BR';
        }

        $remove = [];
        if ($paisEntrega !== 'BR') {
            $remove[] = 'numero';
            $remove[] = 'bairro';
            $remove[] = 'documento'; // CPF não é obrigatório para entregas fora do Brasil
        }
        if (!in_array($paisEntrega, ['BR', 'US', 'CA'], true)) {
            $remove[] = 'estado';
        }

        if (empty($remove)) {
            return $missing;
        }

        return array_values(array_filter($missing, static function ($it) use ($remove) {
            return !in_array((string) $it, $remove, true);
        }));
    }

    private function tableExists(string $table): bool {
        try {
            $db = \Config\Database::getConnection();
            $st = $db->prepare('SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ? LIMIT 1');
            $st->execute([$table]);
            return (bool) $st->fetchColumn();
        } catch (\Throwable $e) {
            return false;
        }
    }

    private function pickPedidoItensTable(\PDO $db, int $pedidoId = 0): string {
        $temPedidoItens = false;
        $temPedidoItems = false;
        try {
            $st = $db->prepare('SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ? LIMIT 1');
            $st->execute(['pedido_itens']);
            $temPedidoItens = (bool) $st->fetchColumn();
        } catch (\Throwable $e) {
            $temPedidoItens = false;
        }
        try {
            $st = $db->prepare('SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ? LIMIT 1');
            $st->execute(['pedido_items']);
            $temPedidoItems = (bool) $st->fetchColumn();
        } catch (\Throwable $e) {
            $temPedidoItems = false;
        }

        if ($temPedidoItens && !$temPedidoItems) return 'pedido_itens';
        if ($temPedidoItems && !$temPedidoItens) return 'pedido_items';
        if (!$temPedidoItens && !$temPedidoItems) return 'pedido_itens';

        if ($pedidoId > 0) {
            $c1 = 0;
            $c2 = 0;
            try {
                $st = $db->prepare('SELECT COUNT(*) FROM pedido_itens WHERE pedido_id = ?');
                $st->execute([$pedidoId]);
                $c1 = (int) ($st->fetchColumn() ?: 0);
            } catch (\Throwable $e) {
                $c1 = 0;
            }
            try {
                $st = $db->prepare('SELECT COUNT(*) FROM pedido_items WHERE pedido_id = ?');
                $st->execute([$pedidoId]);
                $c2 = (int) ($st->fetchColumn() ?: 0);
            } catch (\Throwable $e) {
                $c2 = 0;
            }
            return ($c2 > $c1) ? 'pedido_items' : 'pedido_itens';
        }

        return 'pedido_itens';
    }

    private function garantirCarteiraUsuario(\PDO $db, int $usuarioId): void {
        if ($usuarioId <= 0) {
            return;
        }

        try {
            $db->exec("
                CREATE TABLE IF NOT EXISTS `carteiras` (
                    `id` int(11) NOT NULL AUTO_INCREMENT,
                    `usuario_id` int(11) NOT NULL,
                    `saldo_usd` decimal(10,2) DEFAULT 0.00,
                    `saldo_brl` decimal(10,2) DEFAULT 0.00,
                    `saldo_usd_bloqueado` decimal(10,2) DEFAULT 0.00,
                    `saldo_brl_bloqueado` decimal(10,2) DEFAULT 0.00,
                    `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    PRIMARY KEY (`id`),
                    UNIQUE KEY `uk_usuario_id` (`usuario_id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");
        } catch (\Exception $e) {
        }

        try {
            $cols = [];
            try {
                $st = $db->query('DESCRIBE carteiras');
                $cols = $st ? ($st->fetchAll(\PDO::FETCH_COLUMN) ?: []) : [];
            } catch (\Exception $e) {
                $cols = [];
            }
            $toAdd = [
                'saldo_usd_bloqueado' => "ALTER TABLE carteiras ADD COLUMN saldo_usd_bloqueado decimal(10,2) DEFAULT 0.00",
                'saldo_brl_bloqueado' => "ALTER TABLE carteiras ADD COLUMN saldo_brl_bloqueado decimal(10,2) DEFAULT 0.00",
            ];
            foreach ($toAdd as $c => $sql) {
                if (!is_array($cols) || !in_array($c, $cols, true)) {
                    try { $db->exec($sql); } catch (\Exception $e) {}
                }
            }
        } catch (\Exception $e) {
        }

        try {
            $stmt = $db->prepare('INSERT IGNORE INTO carteiras (usuario_id, saldo_usd, saldo_brl) VALUES (?, 0, 0)');
            $stmt->execute([(int) $usuarioId]);
        } catch (\Exception $e) {
        }
    }

    private function garantirTabelaTransacoesCarteira(\PDO $db): void {
        try {
            $db->exec("
                CREATE TABLE IF NOT EXISTS `transacoes_carteira` (
                    `id` int(11) NOT NULL AUTO_INCREMENT,
                    `usuario_id` int(11) NOT NULL,
                    `tipo` enum('credito','debito','conversao') NOT NULL,
                    `valor_usd` decimal(10,2) DEFAULT 0.00,
                    `valor_brl` decimal(10,2) DEFAULT 0.00,
                    `taxa_conversao` decimal(10,6) DEFAULT 1.000000,
                    `descricao` text,
                    `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    PRIMARY KEY (`id`),
                    KEY `idx_usuario_id` (`usuario_id`),
                    KEY `idx_tipo` (`tipo`),
                    KEY `idx_created_at` (`created_at`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");
        } catch (\Exception $e) {
        }
    }

    private function debitarCarteiraParaPedido(int $usuarioId, int $pedidoId, float $valor, string $moeda): array {
        $usuarioId = (int) $usuarioId;
        $pedidoId = (int) $pedidoId;
        $valor = (float) $valor;
        $moeda = strtoupper(trim((string) $moeda));

        if ($usuarioId <= 0) {
            throw new \Exception('Usuário inválido para pagamento via carteira');
        }
        if ($pedidoId <= 0) {
            throw new \Exception('Pedido inválido para pagamento via carteira');
        }
        if ($valor <= 0) {
            throw new \Exception('Valor inválido para pagamento via carteira');
        }
        if (!in_array($moeda, ['BRL', 'USD'], true)) {
            throw new \Exception('Moeda inválida para carteira');
        }

        $db = \Config\Database::getConnection();

        $this->garantirCarteiraUsuario($db, $usuarioId);
        $this->garantirTabelaTransacoesCarteira($db);

        $saldoCol = ($moeda === 'BRL') ? 'saldo_brl' : 'saldo_usd';
        $valorCol = ($moeda === 'BRL') ? 'valor_brl' : 'valor_usd';

        $db->beginTransaction();
        try {
            // Desbloquear recargas do checkout rápido que já passaram da carência
            try {
                $stmtUnlock = $db->prepare("SELECT id, moeda, valor
                    FROM carteira_recargas
                    WHERE usuario_id = :uid
                      AND origem = 'clube_quick_checkout'
                      AND LOWER(COALESCE(status,'')) IN ('paid','approved','credited')
                      AND unlocked_at IS NULL
                      AND locked_until IS NOT NULL
                      AND locked_until <= NOW()");
                $stmtUnlock->execute([':uid' => $usuarioId]);
                $unlockRows = $stmtUnlock->fetchAll(\PDO::FETCH_ASSOC) ?: [];
                foreach ($unlockRows as $ur) {
                    $rid = (int) ($ur['id'] ?? 0);
                    if ($rid <= 0) continue;
                    $m = strtoupper(trim((string) ($ur['moeda'] ?? 'USD')));
                    $v = (float) ($ur['valor'] ?? 0);
                    if ($v <= 0) continue;
                    $saldoBloqColTmp = ($m === 'BRL') ? 'saldo_brl_bloqueado' : 'saldo_usd_bloqueado';
                    $stmtDec = $db->prepare('UPDATE carteiras SET ' . $saldoBloqColTmp . ' = GREATEST(' . $saldoBloqColTmp . ' - :v, 0), updated_at = NOW() WHERE usuario_id = :uid');
                    $stmtDec->execute([':v' => $v, ':uid' => $usuarioId]);
                    $stmtMark = $db->prepare('UPDATE carteira_recargas SET unlocked_at = NOW(), updated_at = NOW() WHERE id = :id AND unlocked_at IS NULL');
                    $stmtMark->execute([':id' => $rid]);
                }
            } catch (\Exception $e) {
            }

            $stmt = $db->prepare('SELECT saldo_usd, saldo_brl, saldo_usd_bloqueado, saldo_brl_bloqueado FROM carteiras WHERE usuario_id = ? FOR UPDATE');
            $stmt->execute([$usuarioId]);
            $carteira = $stmt->fetch(\PDO::FETCH_ASSOC) ?: [];

            $saldoAtual = (float) ($carteira[$saldoCol] ?? 0);
            $saldoBloqueado = (float) ($carteira[($moeda === 'BRL') ? 'saldo_brl_bloqueado' : 'saldo_usd_bloqueado'] ?? 0);
            if ($saldoBloqueado < 0) $saldoBloqueado = 0.0;
            $saldoDisponivel = $saldoAtual - $saldoBloqueado;
            if ($saldoDisponivel < 0) $saldoDisponivel = 0.0;
            if ($saldoDisponivel + 0.00001 < $valor) {
                throw new \Exception('Saldo insuficiente na carteira');
            }

            $stmtUpd = $db->prepare('UPDATE carteiras SET ' . $saldoCol . ' = ' . $saldoCol . ' - :valor, updated_at = NOW() WHERE usuario_id = :uid');
            $stmtUpd->execute([':valor' => $valor, ':uid' => $usuarioId]);

            try {
                $stmtTx = $db->prepare('INSERT INTO transacoes_carteira (usuario_id, tipo, ' . $valorCol . ', descricao, modalidade, created_at) VALUES (:uid, \'debito\', :valor, :desc, \'normal\', NOW())');
                $stmtTx->execute([
                    ':uid' => $usuarioId,
                    ':valor' => $valor,
                    ':desc' => 'Uso de saldo da carteira — Pedido #' . $pedidoId,
                ]);
            } catch (\Exception $e) {
            }

            // Check minimum balance rule for Clube Normal
            try {
                $stmtNewBal = $db->prepare('SELECT saldo_usd, saldo_brl, COALESCE(saldo_usd_bloqueado, 0) AS bloq_usd FROM carteiras WHERE usuario_id = ? LIMIT 1');
                $stmtNewBal->execute([$usuarioId]);
                $newBal = $stmtNewBal->fetch(\PDO::FETCH_ASSOC) ?: [];
                $newSaldoDisp = max(0, (float) ($newBal['saldo_usd'] ?? 0) - (float) ($newBal['bloq_usd'] ?? 0));
                if ($newSaldoDisp + 0.00001 < 39.0) {
                    // Register warning and start 48h grace period
                    try {
                        // Ensure clube_status table exists
                        $db->exec("CREATE TABLE IF NOT EXISTS `clube_status` (
                            `id` int(11) NOT NULL AUTO_INCREMENT,
                            `usuario_id` int(11) NOT NULL,
                            `status` varchar(30) NOT NULL DEFAULT 'ativo',
                            `motivo` text,
                            `grace_until` timestamp NULL DEFAULT NULL,
                            `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
                            `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                            PRIMARY KEY (`id`),
                            UNIQUE KEY `uk_usuario` (`usuario_id`)
                        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

                        $db->exec("INSERT IGNORE INTO clube_status (usuario_id, status) VALUES ({$usuarioId}, 'ativo')");

                        $stmtGrace = $db->prepare("UPDATE clube_status SET status = 'grace_period', grace_until = DATE_ADD(NOW(), INTERVAL 48 HOUR), motivo = 'Saldo abaixo de US\$ 39 após uso da carteira', updated_at = NOW() WHERE usuario_id = :uid AND status = 'ativo'");
                        $stmtGrace->execute([':uid' => $usuarioId]);

                        // Log the warning as a transaction
                        $stmtWarn = $db->prepare("INSERT INTO transacoes_carteira (usuario_id, tipo, valor_usd, descricao, modalidade, created_at) VALUES (:uid, 'credito', 0, :desc, 'normal', NOW())");
                        $stmtWarn->execute([
                            ':uid' => $usuarioId,
                            ':desc' => 'Aviso: saldo do Clube abaixo de US$ 39. Você tem 48 horas para recarregar e manter os benefícios.',
                        ]);
                    } catch (\Exception $e) {}
                }
            } catch (\Exception $e) {}

            $db->commit();

            return [
                'success' => true,
                'status' => 'PAID',
                'paid_at' => date('Y-m-d H:i:s'),
                'billingType' => 'WALLET',
                'payment_id' => 'WALLET_' . $pedidoId,
            ];
        } catch (\Exception $e) {
            $db->rollBack();
            throw $e;
        }
    }

    /**
     * Calcula o valor elegível para pagamento via carteira.
     * Respeita a configuração 'carteira_cobertura_modo':
     *   - 'subtotal_taxa': subtotal_produtos + taxa_servico (impostos excluídos)
     *   - 'subtotal_taxa_impostos': subtotal_produtos + taxa_servico + impostos + imposto_local
     */
    private function calcularWalletEligibleAmount(array $pedido): float
    {
        $subtotalProdutos = (float) ($pedido['subtotal_produtos'] ?? ($pedido['subtotal'] ?? 0));
        $taxaServico = (float) ($pedido['taxa_servico'] ?? ($pedido['servicos'] ?? 0));
        $impostos = (float) ($pedido['impostos'] ?? 0);
        $impostoLocal = (float) ($pedido['imposto_local'] ?? 0);

        // Obter modo de cobertura da configuração
        $modo = (string) ($this->getConfigValue('carteira_cobertura_modo', 'subtotal_taxa'));

        if ($modo === 'subtotal_taxa_impostos') {
            return $subtotalProdutos + $taxaServico + $impostos + $impostoLocal;
        }

        // Padrão: subtotal + taxa_servico (impostos excluídos)
        return $subtotalProdutos + $taxaServico;
    }

    /**
     * Debita parcialmente a carteira do usuário para um pedido.
     * O valor debitado é min(saldo_disponivel, walletEligibleAmount).
     */
    private function debitarCarteiraParaPedidoParcial(
        int $usuarioId,
        int $pedidoId,
        float $walletEligibleAmount,
        string $moeda
    ): array {
        $usuarioId = (int) $usuarioId;
        $pedidoId = (int) $pedidoId;
        $walletEligibleAmount = (float) $walletEligibleAmount;
        $moeda = strtoupper(trim((string) $moeda));

        if ($usuarioId <= 0) {
            return ['success' => false, 'error' => 'Usuário inválido para pagamento via carteira'];
        }
        if ($pedidoId <= 0) {
            return ['success' => false, 'error' => 'Pedido inválido para pagamento via carteira'];
        }
        if ($walletEligibleAmount <= 0) {
            return ['success' => false, 'error' => 'Valor elegível inválido'];
        }
        if (!in_array($moeda, ['BRL', 'USD'], true)) {
            return ['success' => false, 'error' => 'Moeda inválida para carteira'];
        }

        $db = \Config\Database::getConnection();

        $this->garantirCarteiraUsuario($db, $usuarioId);
        $this->garantirTabelaTransacoesCarteira($db);

        $saldoCol = ($moeda === 'BRL') ? 'saldo_brl' : 'saldo_usd';
        $bloqueadoCol = ($moeda === 'BRL') ? 'saldo_brl_bloqueado' : 'saldo_usd_bloqueado';
        $valorCol = ($moeda === 'BRL') ? 'valor_brl' : 'valor_usd';

        $db->beginTransaction();
        try {
            // Desbloquear recargas do checkout rápido que já passaram da carência
            try {
                $stmtUnlock = $db->prepare("SELECT id, moeda, valor
                    FROM carteira_recargas
                    WHERE usuario_id = :uid
                      AND origem = 'clube_quick_checkout'
                      AND LOWER(COALESCE(status,'')) IN ('paid','approved','credited')
                      AND unlocked_at IS NULL
                      AND locked_until IS NOT NULL
                      AND locked_until <= NOW()");
                $stmtUnlock->execute([':uid' => $usuarioId]);
                $unlockRows = $stmtUnlock->fetchAll(\PDO::FETCH_ASSOC) ?: [];
                foreach ($unlockRows as $ur) {
                    $rid = (int) ($ur['id'] ?? 0);
                    if ($rid <= 0) continue;
                    $m = strtoupper(trim((string) ($ur['moeda'] ?? 'USD')));
                    $v = (float) ($ur['valor'] ?? 0);
                    if ($v <= 0) continue;
                    $saldoBloqColTmp = ($m === 'BRL') ? 'saldo_brl_bloqueado' : 'saldo_usd_bloqueado';
                    $stmtDec = $db->prepare('UPDATE carteiras SET ' . $saldoBloqColTmp . ' = GREATEST(' . $saldoBloqColTmp . ' - :v, 0), updated_at = NOW() WHERE usuario_id = :uid');
                    $stmtDec->execute([':v' => $v, ':uid' => $usuarioId]);
                    $stmtMark = $db->prepare('UPDATE carteira_recargas SET unlocked_at = NOW(), updated_at = NOW() WHERE id = :id AND unlocked_at IS NULL');
                    $stmtMark->execute([':id' => $rid]);
                }
            } catch (\Exception $e) {
            }

            $stmt = $db->prepare('SELECT saldo_usd, saldo_brl, saldo_usd_bloqueado, saldo_brl_bloqueado FROM carteiras WHERE usuario_id = ? FOR UPDATE');
            $stmt->execute([$usuarioId]);
            $carteira = $stmt->fetch(\PDO::FETCH_ASSOC) ?: [];

            $saldoAtual = (float) ($carteira[$saldoCol] ?? 0);
            $saldoBloqueado = (float) ($carteira[$bloqueadoCol] ?? 0);
            if ($saldoBloqueado < 0) $saldoBloqueado = 0.0;
            $saldoDisponivel = $saldoAtual - $saldoBloqueado;
            if ($saldoDisponivel < 0) $saldoDisponivel = 0.0;

            // Para BRL: converter saldo USD disponível para BRL usando a taxa do sistema
            if ($moeda === 'BRL') {
                $saldoUsd = (float) ($carteira['saldo_usd'] ?? 0);
                $bloqUsd = (float) ($carteira['saldo_usd_bloqueado'] ?? 0);
                if ($bloqUsd < 0) $bloqUsd = 0.0;
                $dispUsd = $saldoUsd - $bloqUsd;
                if ($dispUsd < 0) $dispUsd = 0.0;

                // Obter taxa de conversão
                $exchangeRate = \App\Core\ExchangeRate::getUsdToBrl();

                // Saldo disponível em BRL = saldo_brl disponível + (saldo_usd disponível * taxa)
                $saldoDisponivelBrl = $saldoDisponivel + ($dispUsd * $exchangeRate);
                $saldoDisponivel = $saldoDisponivelBrl;
            }

            if ($saldoDisponivel <= 0.001) {
                $db->rollBack();
                return ['success' => false, 'error' => 'Saldo insuficiente na carteira'];
            }

            // Calcular valor a debitar: min(saldo_disponivel, walletEligibleAmount)
            $debit = min($saldoDisponivel, $walletEligibleAmount);
            if ($debit <= 0.001) {
                $db->rollBack();
                return ['success' => false, 'error' => 'Saldo insuficiente na carteira'];
            }

            // Para BRL: o saldo real está em USD, precisamos debitar de saldo_usd
            // convertendo o valor BRL de volta para USD
            if ($moeda === 'BRL') {
                // $debit está em BRL. Converter para USD para debitar da coluna correta.
                $debitUsd = round($debit / $exchangeRate, 2);
                
                // Debitar de saldo_usd (onde o saldo realmente está)
                $stmtUpd = $db->prepare('UPDATE carteiras SET saldo_usd = saldo_usd - :valor, updated_at = NOW() WHERE usuario_id = :uid');
                $stmtUpd->execute([':valor' => $debitUsd, ':uid' => $usuarioId]);

                // Registrar transação em BRL (valor que o cliente "pagou")
                try {
                    $stmtTx = $db->prepare('INSERT INTO transacoes_carteira (usuario_id, tipo, valor_brl, valor_usd, taxa_conversao, descricao, modalidade, created_at) VALUES (:uid, \'debito\', :valor_brl, :valor_usd, :taxa, :desc, \'normal\', NOW())');
                    $stmtTx->execute([
                        ':uid' => $usuarioId,
                        ':valor_brl' => $debit,
                        ':valor_usd' => $debitUsd,
                        ':taxa' => $exchangeRate,
                        ':desc' => 'Uso parcial de saldo da carteira — Pedido #' . $pedidoId,
                    ]);
                } catch (\Exception $e) {
                }
            } else {
                // USD: debitar direto de saldo_usd
                $stmtUpd = $db->prepare('UPDATE carteiras SET saldo_usd = saldo_usd - :valor, updated_at = NOW() WHERE usuario_id = :uid');
                $stmtUpd->execute([':valor' => $debit, ':uid' => $usuarioId]);

                // Registrar transação
                try {
                    $stmtTx = $db->prepare('INSERT INTO transacoes_carteira (usuario_id, tipo, valor_usd, descricao, modalidade, created_at) VALUES (:uid, \'debito\', :valor, :desc, \'normal\', NOW())');
                    $stmtTx->execute([
                        ':uid' => $usuarioId,
                        ':valor' => $debit,
                        ':desc' => 'Uso parcial de saldo da carteira — Pedido #' . $pedidoId,
                    ]);
                } catch (\Exception $e) {
                }
            }

            $db->commit();

            return [
                'success' => true,
                'debit_amount' => round($debit, 2),
                'status' => 'PAID',
                'paid_at' => date('Y-m-d H:i:s'),
                'billingType' => 'WALLET',
                'payment_id' => 'WALLET_' . $pedidoId,
            ];
        } catch (\Exception $e) {
            $db->rollBack();
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Reverte um débito parcial da carteira (rollback quando gateway falha).
     */
    private function reverterDebitoCarteira(
        int $usuarioId,
        int $pedidoId,
        float $valorDebitado,
        string $moeda
    ): void {
        $usuarioId = (int) $usuarioId;
        $pedidoId = (int) $pedidoId;
        $valorDebitado = (float) $valorDebitado;
        $moeda = strtoupper(trim((string) $moeda));

        if ($usuarioId <= 0 || $valorDebitado <= 0) {
            return;
        }
        if (!in_array($moeda, ['BRL', 'USD'], true)) {
            return;
        }

        try {
            $db = \Config\Database::getConnection();

            if ($moeda === 'BRL') {
                // O débito BRL foi feito em saldo_usd (convertido). Reverter em USD.
                $exchangeRate = \App\Core\ExchangeRate::getUsdToBrl();
                $valorUsd = round($valorDebitado / $exchangeRate, 2);

                $stmtUpd = $db->prepare('UPDATE carteiras SET saldo_usd = saldo_usd + :valor, updated_at = NOW() WHERE usuario_id = :uid');
                $stmtUpd->execute([':valor' => $valorUsd, ':uid' => $usuarioId]);

                // Registrar transação de estorno
                $stmtTx = $db->prepare('INSERT INTO transacoes_carteira (usuario_id, tipo, valor_brl, valor_usd, taxa_conversao, descricao, modalidade, created_at) VALUES (:uid, \'credito\', :valor_brl, :valor_usd, :taxa, :desc, \'normal\', NOW())');
                $stmtTx->execute([
                    ':uid' => $usuarioId,
                    ':valor_brl' => $valorDebitado,
                    ':valor_usd' => $valorUsd,
                    ':taxa' => $exchangeRate,
                    ':desc' => 'Estorno de débito — Pedido #' . $pedidoId . ' (falha no gateway)',
                ]);
            } else {
                // USD: reverter direto em saldo_usd
                $stmtUpd = $db->prepare('UPDATE carteiras SET saldo_usd = saldo_usd + :valor, updated_at = NOW() WHERE usuario_id = :uid');
                $stmtUpd->execute([':valor' => $valorDebitado, ':uid' => $usuarioId]);

                // Registrar transação de estorno
                $stmtTx = $db->prepare('INSERT INTO transacoes_carteira (usuario_id, tipo, valor_usd, descricao, modalidade, created_at) VALUES (:uid, \'credito\', :valor, :desc, \'normal\', NOW())');
                $stmtTx->execute([
                    ':uid' => $usuarioId,
                    ':valor' => $valorDebitado,
                    ':desc' => 'Estorno de débito — Pedido #' . $pedidoId . ' (falha no gateway)',
                ]);
            }
        } catch (\Exception $e) {
            // Log but don't throw — best effort reversal
            error_log('[WALLET ROLLBACK] Erro ao reverter débito: ' . $e->getMessage());
        }
    }

    /**
     * Gera a(s) cobrança(s) do gateway para o valor restante não coberto pela carteira.
     * 
     * Para BRL: respeita o split de duas contas bancárias:
     *   - Câmbio Real (conta 1): subtotal de produtos não coberto
     *   - Câmbio Real Taxas (conta 2): taxa_servico não coberta + impostos + imposto_local
     * 
     * Para USD: Stripe PaymentIntent separado para o total restante.
     */
    private function gerarCobrancaGatewayRestante(
        int $pedidoId,
        float $valorRestante,
        string $moeda,
        string $metodoSecundario,
        array $usuario,
        array $dadosCheckout = [],
        float $uncoveredSubtotal = 0.0,
        float $uncoveredTaxaServico = 0.0,
        float $impostos = 0.0,
        float $impostoLocal = 0.0
    ): array {
        $pedidoId = (int) $pedidoId;
        $valorRestante = (float) $valorRestante;
        $moeda = strtoupper(trim((string) $moeda));
        $metodoSecundario = strtolower(trim((string) $metodoSecundario));

        if ($valorRestante <= 0.01) {
            return ['success' => true, 'skipped' => true, 'status' => 'PAID', 'payment_id' => ''];
        }

        if ($moeda === 'BRL') {
            // ═══════════════════════════════════════════════════════════════
            // BRL: Split em duas contas bancárias
            // ═══════════════════════════════════════════════════════════════

            $billingType = 'PIX';
            if (in_array($metodoSecundario, ['cartao_credito', 'cartao_debito'], true)) {
                $billingType = 'CREDIT_CARD';
            } elseif ($metodoSecundario === 'boleto') {
                $billingType = 'BOLETO';
            }

            // Valor para Câmbio Real (conta 1): subtotal de produtos não coberto
            $valorCR1 = round(max(0.0, $uncoveredSubtotal), 2);
            // Valor para Câmbio Real Taxas (conta 2): taxa_servico não coberta + impostos + taxa_seguro + taxa_armazenamento
            $valorCR2 = round(max(0.0, $uncoveredTaxaServico + $impostos + $impostoLocal), 2);

            $results = ['success' => true, 'charges' => []];

            // ── Cobrança 1: Câmbio Real (produtos) ──
            if ($valorCR1 > 0.01) {
                $descProduto = 'Pedido #' . $pedidoId . ' (produtos - complemento carteira)';

                // Calcular valor em USD para o Câmbio Real (precisa do amount_usd)
                $exchangeRate = \App\Core\ExchangeRate::getUsdToBrl();
                $amountUsd = round($valorCR1 / $exchangeRate, 2);
                if ($amountUsd <= 0) $amountUsd = 0.01;

                $client = [
                    'name' => (string) ($usuario['nome'] ?? ($usuario['name'] ?? 'Cliente')),
                    'email' => (string) ($usuario['email'] ?? ''),
                    'document' => (string) ($usuario['documento'] ?? ($usuario['document'] ?? '')),
                    'birth_date' => (string) ($usuario['birth_date'] ?? ($usuario['data_nascimento'] ?? '')),
                    'phone' => (string) ($usuario['telefone'] ?? ($usuario['phone'] ?? '')),
                    'ip' => (string) ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'),
                    'address' => is_array($usuario['address'] ?? null) ? $usuario['address'] : [
                        'street'   => (string) ($usuario['endereco'] ?? ''),
                        'number'   => (string) ($usuario['numero'] ?? ''),
                        'district' => (string) ($usuario['bairro'] ?? ''),
                        'city'     => (string) ($usuario['cidade'] ?? ''),
                        'state'    => (string) ($usuario['estado'] ?? ''),
                        'zip_code' => (string) ($usuario['cep'] ?? ''),
                    ],
                ];

                $cr1 = null;
                try {
                    ob_start();
                    if ($billingType === 'PIX') {
                        $cr1 = $this->paymentService->createCambioRealPixPaymentProduto(
                            $pedidoId, $amountUsd, $valorCR1, $descProduto, $client
                        );
                    } elseif ($billingType === 'CREDIT_CARD') {
                        $card = [
                            'token'        => (string) ($dadosCheckout['cambioreal_card_token'] ?? ''),
                            'brand'        => (string) ($dadosCheckout['cambioreal_card_brand'] ?? ''),
                            'bin'          => (string) ($dadosCheckout['cambioreal_card_bin'] ?? ''),
                            'dfp_id'       => (string) ($dadosCheckout['cambioreal_card_dfp_id'] ?? ''),
                            'holder'       => (string) ($dadosCheckout['card_holder_name'] ?? ''),
                            'installments' => (int) ($dadosCheckout['installments'] ?? 1),
                            'type'         => (string) ($dadosCheckout['cambioreal_card_type'] ?? 'credit'),
                        ];
                        $cr1 = $this->paymentService->createCambioRealDirectPaymentProdutoCartao(
                            $pedidoId, $valorCR1, $amountUsd, $descProduto, $client, $card
                        );
                    } else {
                        $cr1 = $this->paymentService->createCambioRealDirectPaymentProdutoBoleto(
                            $pedidoId, $valorCR1, $descProduto, $client
                        );
                    }
                    $phpOutput = ob_get_clean();
                    if ($phpOutput !== '' && $phpOutput !== false) {
                        error_log('[WALLET SPLIT CR1] PHP output capturado: ' . substr($phpOutput, 0, 500));
                    }
                } catch (\Exception $e) {
                    ob_end_clean();
                    return ['success' => false, 'error' => 'Falha Câmbio Real (produtos): ' . $e->getMessage()];
                }

                if (empty($cr1['success'])) {
                    return ['success' => false, 'error' => 'Falha Câmbio Real (produtos): ' . ($cr1['error'] ?? 'erro desconhecido')];
                }
                $results['charges'][] = ['componente' => 'produto', 'gateway' => 'cambioreal', 'result' => $cr1];

                // Nota: o PaymentService já registra o split internamente via registrarPedidoPagamentoSplit
                // Não duplicar o registro aqui.
            }

            // ── Cobrança 2: Câmbio Real Taxas (taxa_servico + impostos) ──
            if ($valorCR2 > 0.01) {
                $descTaxa = 'Pedido #' . $pedidoId . ' (taxas e impostos - complemento carteira)';

                $cr2 = null;
                try {
                    ob_start();
                    $cr2 = $this->gerarCobrancaCambioRealTaxasSplit(
                        $pedidoId,
                        $billingType,
                        $valorCR2,
                        $usuario,
                        $descTaxa,
                        'taxa_gateway',
                        $valorCR2
                    );
                    $phpOutput2 = ob_get_clean();
                    if ($phpOutput2 !== '' && $phpOutput2 !== false) {
                        error_log('[WALLET SPLIT CR2] PHP output capturado: ' . substr($phpOutput2, 0, 500));
                    }
                } catch (\Exception $e) {
                    ob_end_clean();
                    return ['success' => false, 'error' => 'Falha Câmbio Real Taxas: ' . $e->getMessage()];
                }

                if (empty($cr2['success'])) {
                    return ['success' => false, 'error' => 'Falha Câmbio Real Taxas: ' . ($cr2['error'] ?? 'erro desconhecido')];
                }
                $results['charges'][] = ['componente' => 'taxa_gateway', 'gateway' => 'cambioreal_taxas', 'result' => $cr2];
            }

            // Retornar sucesso com dados da primeira cobrança (para compatibilidade)
            $firstCharge = $results['charges'][0]['result'] ?? [];
            return [
                'success' => true,
                'status' => $firstCharge['status'] ?? 'pending',
                'payment_id' => $firstCharge['payment_id'] ?? '',
                'charges' => $results['charges'],
            ];
        } else {
            // ═══════════════════════════════════════════════════════════════
            // USD: Stripe PaymentIntent separado
            // ═══════════════════════════════════════════════════════════════
            $descricao = 'Complemento pedido #' . $pedidoId . ' (impostos + diferença carteira)';
            try {
                $result = $this->paymentService->createStripePaymentIntent(
                    $pedidoId,
                    $valorRestante,
                    $descricao
                );
                return $result;
            } catch (\Exception $e) {
                return ['success' => false, 'error' => $e->getMessage()];
            }
        }
    }

    private function getIdempotencySignature(array $dados, array $carrinho, array $usuario, float $total, string $moeda): string {
        $uid = (int) ($usuario['id'] ?? 0);
        $email = strtolower(trim((string) ($usuario['email'] ?? ($dados['email'] ?? ''))));
        $items = [];
        foreach ($carrinho as $it) {
            $produtoId = (int) ($it['produto_id'] ?? ($it['id'] ?? 0));
            $qtd = (int) ($it['quantidade'] ?? ($it['qty'] ?? 1));
            if ($produtoId <= 0 || $qtd <= 0) continue;
            $vid = (int) ($it['produto_variacao_id'] ?? 0);
            $vu = (float) ($it['preco_unitario'] ?? ($it['price'] ?? ($it['preco'] ?? 0)));
            $items[] = [$produtoId, $vid, $qtd, round($vu, 2)];
        }
        sort($items);
        $payload = json_encode([
            'uid' => $uid,
            'email' => $email,
            'moeda' => strtoupper(trim($moeda)),
            'total' => round($total, 2),
            'items' => $items,
        ]);
        return sha1((string) $payload);
    }

    private function findExistingPedidoByIdempotency(int $usuarioId, string $moeda, float $total, string $idemHash): ?int {
        try {
            $db = \Config\Database::getConnection();

            $cols = [];
            try {
                $stmtCols = $db->query('DESCRIBE pedidos');
                $cols = $stmtCols ? $stmtCols->fetchAll(\PDO::FETCH_COLUMN) : [];
            } catch (\Exception $e) {
                $cols = [];
            }

            $colUser = in_array('usuario_id', $cols, true) ? 'usuario_id' : (in_array('user_id', $cols, true) ? 'user_id' : '');
            $colMoeda = in_array('moeda', $cols, true) ? 'moeda' : (in_array('currency', $cols, true) ? 'currency' : '');
            $colTotal = in_array('total', $cols, true) ? 'total' : (in_array('valor_total', $cols, true) ? 'valor_total' : '');
            $colObs = in_array('observacoes', $cols, true) ? 'observacoes' : (in_array('observacao', $cols, true) ? 'observacao' : '');
            $colCreated = in_array('created_at', $cols, true) ? 'created_at' : (in_array('data_criacao', $cols, true) ? 'data_criacao' : '');

            if ($colUser === '' || $colTotal === '') {
                return null;
            }

            // Sem coluna de observações não dá para garantir que é a mesma tentativa (risco de reaproveitar pedido errado)
            if ($colObs === '') {
                return null;
            }

            $where = [];
            $params = [];

            $where[] = $colUser . ' = :uid';
            $params[':uid'] = $usuarioId;

            if ($colMoeda !== '') {
                $where[] = $colMoeda . ' = :moeda';
                $params[':moeda'] = strtoupper(trim($moeda));
            }

            // total aproximado (evita problemas de float)
            $where[] = 'ABS(' . $colTotal . ' - :total) < 0.01';
            $params[':total'] = round($total, 2);

            if ($colCreated !== '') {
                $where[] = $colCreated . " >= DATE_SUB(NOW(), INTERVAL 10 MINUTE)";
            }

            $where[] = $colObs . ' LIKE :idem';
            $params[':idem'] = '%[IDEMPOTENCY:' . $idemHash . ']%';

            $sql = 'SELECT id FROM pedidos WHERE ' . implode(' AND ', $where) . ' ORDER BY id DESC LIMIT 1';
            $st = $db->prepare($sql);
            $st->execute($params);
            $id = (int) ($st->fetchColumn() ?: 0);
            return $id > 0 ? $id : null;
        } catch (\Exception $e) {
            return null;
        }
    }

    private function pedidoJaTemItens(int $pedidoId): bool {
        try {
            $db = \Config\Database::getConnection();
            foreach (['pedido_itens', 'pedido_items'] as $t) {
                try {
                    $st = $db->prepare('SELECT COUNT(*) FROM ' . $t . ' WHERE pedido_id = ?');
                    $st->execute([(int) $pedidoId]);
                    $cnt = (int) ($st->fetchColumn() ?: 0);
                    if ($cnt > 0) return true;
                } catch (\Exception $e) {
                }
            }
        } catch (\Exception $e) {
        }
        return false;
    }

    private function atualizarPagamentoNoPedido(int $pedidoId, array $paymentResult, string $gateway): void {
        try {
            $db = \Config\Database::getConnection();

            $colsP = [];
            try {
                $stmtColsP = $db->query('DESCRIBE pedidos');
                $colsP = $stmtColsP->fetchAll(\PDO::FETCH_COLUMN);
            } catch (\Exception $e) {
            }

            if (!is_array($colsP) || empty($colsP)) {
                return;
            }

            $set = [];
            $params = ['id' => $pedidoId];

            if (in_array('payment_gateway', $colsP, true)) {
                $set[] = 'payment_gateway = :payment_gateway';
                $params['payment_gateway'] = $gateway;
            }

            if (!empty($paymentResult['payment_id']) && in_array('payment_id', $colsP, true)) {
                $set[] = 'payment_id = :payment_id';
                $params['payment_id'] = $paymentResult['payment_id'];
            }

            if (!empty($paymentResult['status']) && in_array('payment_status', $colsP, true)) {
                $set[] = 'payment_status = :payment_status';
                $params['payment_status'] = $paymentResult['status'];
            }

            if (!empty($paymentResult['paid_at']) && in_array('pago_em', $colsP, true)) {
                $set[] = 'pago_em = :pago_em';
                $params['pago_em'] = $paymentResult['paid_at'];
            }

            // Persistir detalhes auxiliares (quando existirem colunas no schema)
            if (!empty($paymentResult['invoiceUrl'])) {
                foreach (['payment_invoice_url', 'invoice_url', 'invoiceUrl'] as $c) {
                    if (in_array($c, $colsP, true)) {
                        $set[] = $c . ' = :invoice_url';
                        $params['invoice_url'] = (string) $paymentResult['invoiceUrl'];
                        break;
                    }
                }
            }
            if (!empty($paymentResult['bankSlipUrl'])) {
                foreach (['payment_bank_slip_url', 'bank_slip_url', 'bankSlipUrl', 'boleto_url'] as $c) {
                    if (in_array($c, $colsP, true)) {
                        $set[] = $c . ' = :boleto_url';
                        $params['boleto_url'] = (string) $paymentResult['bankSlipUrl'];
                        break;
                    }
                }
            }
            if (!empty($paymentResult['digitableLine'])) {
                foreach (['payment_digitable_line', 'digitable_line', 'digitableLine', 'linha_digitavel'] as $c) {
                    if (in_array($c, $colsP, true)) {
                        $set[] = $c . ' = :digitable_line';
                        $params['digitable_line'] = (string) $paymentResult['digitableLine'];
                        break;
                    }
                }
            }

            if (!empty($paymentResult['pix']) && is_array($paymentResult['pix'])) {
                $pixImg = (string) ($paymentResult['pix']['encodedImage'] ?? '');
                $pixPayload = (string) ($paymentResult['pix']['payload'] ?? '');
                if ($pixImg !== '') {
                    foreach (['payment_pix_encoded_image', 'pix_encoded_image', 'pix_qr_base64', 'pix_qr'] as $c) {
                        if (in_array($c, $colsP, true)) {
                            $set[] = $c . ' = :pix_encoded_image';
                            $params['pix_encoded_image'] = $pixImg;
                            break;
                        }
                    }
                }
                if ($pixPayload !== '') {
                    foreach (['payment_pix_payload', 'pix_payload', 'pix_emv', 'pix_copy_paste'] as $c) {
                        if (in_array($c, $colsP, true)) {
                            $set[] = $c . ' = :pix_payload';
                            $params['pix_payload'] = $pixPayload;
                            break;
                        }
                    }
                }
            }

            // Se o pagamento já veio confirmado/aprovado, atualizar o status do pedido
            $statusPago = false;
            $st = strtoupper((string) ($paymentResult['status'] ?? ''));
            if (in_array($st, ['CONFIRMED', 'RECEIVED', 'APPROVED', 'PAID', 'SUCCEEDED', 'SUCCESS'], true)) {
                $statusPago = true;
            }

            if ($statusPago && in_array('status', $colsP, true)) {
                $set[] = 'status = :status';
                $params['status'] = 'pago';
            }

            if ($statusPago && in_array('pago_em', $colsP, true) && !array_key_exists('pago_em', $params)) {
                $set[] = 'pago_em = :pago_em';
                $params['pago_em'] = date('Y-m-d H:i:s');
            }

            if (empty($set)) {
                return;
            }

            $sql = 'UPDATE pedidos SET ' . implode(', ', $set) . ' WHERE id = :id';
            $stmt = $db->prepare($sql);
            $stmt->execute($params);
        } catch (\Exception $e) {
        }
    }

    private function processarPagamentoPedido(int $pedidoId, array $dados, array $usuario, array $pedidoRow): array {
        $forma = (string) ($dados['forma_pagamento'] ?? '');

        $pickNonEmpty = static function(...$vals): string {
            foreach ($vals as $v) {
                $s = trim((string) ($v ?? ''));
                if ($s !== '') return $s;
            }
            return '';
        };

        $nomeEfetivo = $pickNonEmpty(
            $dados['nome'] ?? '',
            $pedidoRow['cliente_nome'] ?? '',
            $pedidoRow['customer_name'] ?? '',
            $usuario['nome'] ?? '',
            'Cliente'
        );
        $emailEfetivo = $pickNonEmpty(
            $dados['email'] ?? '',
            $pedidoRow['cliente_email'] ?? '',
            $pedidoRow['email'] ?? '',
            $pedidoRow['customer_email'] ?? '',
            $usuario['email'] ?? ''
        );
        $docEfetivo = $pickNonEmpty(
            $dados['documento'] ?? '',
            $pedidoRow['cliente_documento'] ?? '',
            $pedidoRow['documento'] ?? '',
            $usuario['documento'] ?? ''
        );
        $telEfetivo = $pickNonEmpty(
            $dados['telefone'] ?? '',
            $pedidoRow['cliente_telefone'] ?? '',
            $usuario['telefone'] ?? '',
            $usuario['celular'] ?? ''
        );

        $billingType = 'CREDIT_CARD';
        if ($forma === 'pix') {
            $billingType = 'PIX';
        } elseif ($forma === 'boleto') {
            $billingType = 'BOLETO';
        }

        $valor = (float) ($pedidoRow['total'] ?? 0);
        $moeda = (string) ($pedidoRow['moeda'] ?? 'BRL');
        $taxaConversao = (float) ($pedidoRow['taxa_conversao'] ?? 1.0);
        if ($taxaConversao <= 0) {
            $taxaConversao = 1.0;
        }

        // Para BRL, preferir valores normalizados (já em BRL) vindos do model (evita cobrar USD quando moeda=BRL)
        $pedidoNorm = [];
        $usingNorm = false;
        if (strtoupper(trim((string) $moeda)) === 'BRL') {
            try {
                $pedidoNorm = $this->pedidoModel->getComDetalhes((int) $pedidoId);
                if (is_array($pedidoNorm) && !empty($pedidoNorm)) {
                    if (strtoupper(trim((string) ($pedidoNorm['moeda'] ?? 'BRL'))) === 'BRL') {
                        $vNorm = (float) ($pedidoNorm['total'] ?? 0);
                        if ($vNorm > 0) {
                            $valor = $vNorm;
                            $usingNorm = true;
                        }
                        $txNorm = (float) ($pedidoNorm['taxa_conversao'] ?? 0);
                        if ($txNorm > 1.01) {
                            $taxaConversao = $txNorm;
                        }
                    }
                }
            } catch (\Exception $e) {
                $pedidoNorm = [];
                $usingNorm = false;
            }
        }

        // Se já temos valores normalizados, não usar heurísticas nem recarregar colunas do pedido
        $pedidoFull = [];
        if (!$usingNorm) {
            // Recarregar pedido completo (quando possível) para ter base consistente de total/frete/serviços/impostos
            try {
                $dbP = \Config\Database::getConnection();
                $stCols = $dbP->query('DESCRIBE pedidos');
                $colsPed = $stCols ? $stCols->fetchAll(\PDO::FETCH_COLUMN) : [];
                if (is_array($colsPed) && !empty($colsPed)) {
                    $select = ['id'];
                    foreach (['subtotal', 'subtotal_produtos', 'servicos', 'taxa_servico', 'impostos', 'valor_impostos', 'frete', 'valor_frete', 'desconto', 'total', 'valor_total', 'taxa_conversao', 'moeda', 'currency'] as $c) {
                        if (in_array($c, $colsPed, true)) {
                            $select[] = $c;
                        }
                    }
                    $stP = $dbP->prepare('SELECT ' . implode(', ', array_unique($select)) . ' FROM pedidos WHERE id = ? LIMIT 1');
                    $stP->execute([$pedidoId]);
                    $pedidoFull = $stP->fetch(\PDO::FETCH_ASSOC) ?: [];
                }
            } catch (\Exception $e) {
                $pedidoFull = [];
            }

            // Preferir moeda do pedido completo se existir
            if (!empty($pedidoFull)) {
                $moeda = (string) ($pedidoFull['moeda'] ?? ($pedidoFull['currency'] ?? $moeda));
                if (isset($pedidoFull['taxa_conversao']) && (float) $pedidoFull['taxa_conversao'] > 0) {
                    $taxaConversao = (float) $pedidoFull['taxa_conversao'];
                }
            }
        }

        // Se o pedido está como BRL mas o total parece estar em USD, converter antes de cobrar
        $deveConverterParaBRL = false;
        if ($usingNorm) {
            $deveConverterParaBRL = false;
        }
        if (strtoupper(trim((string) $moeda)) === 'BRL') {
            if ($usingNorm) {
                // já normalizado em BRL via model
            } else {
            if ($taxaConversao <= 1.01) {
                try {
                    $dbTx = \Config\Database::getConnection();
                    $stTx = $dbTx->prepare("SELECT taxa_conversao FROM configuracoes_moeda WHERE moeda_origem = 'USD' AND moeda_destino = 'BRL' ORDER BY id DESC LIMIT 1");
                    $stTx->execute();
                    $v = (string) ($stTx->fetchColumn() ?: '0');
                    $tx = (float) str_replace(',', '.', $v);
                    if ($tx > 1.01) {
                        $taxaConversao = $tx;
                    }
                } catch (\Exception $e) {
                }
            }

            // Fonte canônica: soma das colunas (quando existirem)
            $sumCols = null;
            if (!empty($pedidoFull)) {
                $sub = (float) ($pedidoFull['subtotal'] ?? ($pedidoFull['subtotal_produtos'] ?? 0));
                $svc = (float) ($pedidoFull['servicos'] ?? ($pedidoFull['taxa_servico'] ?? 0));
                $imp = (float) ($pedidoFull['impostos'] ?? ($pedidoFull['valor_impostos'] ?? 0));
                $fre = (float) ($pedidoFull['frete'] ?? ($pedidoFull['valor_frete'] ?? 0));
                $des = (float) ($pedidoFull['desconto'] ?? 0);
                $sumCols = ($sub + $svc + $imp + $fre - $des);
                if ($sumCols <= 0) {
                    $sumCols = null;
                }
            }

            // Se os valores do pedido no banco estão em USD mas a moeda é BRL, converter com taxa_conversao
            if ($taxaConversao > 1.01) {
                if ($sumCols !== null && $sumCols > 0 && $sumCols <= 2000) {
                    $sumCols = $sumCols * $taxaConversao;
                    $deveConverterParaBRL = true;
                }
                if ($valor > 0 && $valor <= 2000) {
                    $deveConverterParaBRL = true;
                }
            }

            // Se a soma já está em BRL (ex: 754.65) ela deve ser o valor da cobrança
            if ($sumCols !== null && $sumCols > 0) {
                // Se o total salvo é muito menor (ex: 129), usar a soma
                if ($valor <= 0 || $sumCols > ($valor * 1.2)) {
                    $valor = $sumCols;
                }
            }

            // heurística: total "baixo" com taxa>1 normalmente significa que total está em USD
            if ($taxaConversao > 1.01 && $valor > 0 && $valor <= 2000) {
                // Se já ajustamos para a soma, não converter novamente.
                if ($sumCols === null) {
                    $deveConverterParaBRL = true;
                }
            }
            }
        }

        if ($deveConverterParaBRL) {
            $valor = $valor * $taxaConversao;
        }
        $descricao = 'Pedido #' . (string) ($pedidoRow['numero_pedido'] ?? $pedidoId);

        $payload = [
            'billingType' => $billingType,
            'externalReference' => (string) $pedidoId,
            'customer_name' => (string) $nomeEfetivo,
            'customer_email' => (string) $emailEfetivo,
            'customer_document' => (string) $docEfetivo,
            'customer_phone' => (string) $telEfetivo,
            'customer_zipcode' => (string) ($dados['cep'] ?? ''),
            'customer_address' => (string) ($dados['endereco'] ?? ''),
            'customer_address_number' => (string) ($dados['numero'] ?? ''),
            'customer_address_complement' => (string) ($dados['complemento'] ?? ''),
            'customer_province' => (string) ($dados['bairro'] ?? ''),
            'customer_city' => (string) ($dados['cidade'] ?? ''),
            'customer_state' => (string) ($dados['estado'] ?? ''),
        ];

        // AppMax exige o order_id/customer_id, mas aqui criamos os dois com base em:
        // - products (itens) em centavos
        // - products_value/shipping_value/discount_value em centavos
        if (strtoupper(trim((string) $moeda)) === 'BRL') {
            try {
                $db = \Config\Database::getConnection();

                $products = [];
                $productsValueCents = 0;
                $shippingValueCents = 0;
                $discountValueCents = 0;

                // Preferir itens/frete normalizados do PedidoEcommerce (já em BRL)
                if (is_array($pedidoNorm) && !empty($pedidoNorm)) {
                    $freteNorm = (float) ($pedidoNorm['frete'] ?? 0);
                    $shippingValueCents = (int) round($freteNorm * 100);

                    $itemsNorm = (array) ($pedidoNorm['items'] ?? []);
                    foreach ($itemsNorm as $it) {
                        if (!is_array($it)) continue;
                        $qtd = (int) ($it['quantidade'] ?? 1);
                        if ($qtd <= 0) $qtd = 1;

                        $preco = (float) ($it['preco_unitario'] ?? 0);
                        $unitValueCents = (int) round($preco * 100);
                        if ($unitValueCents <= 0) continue;
                        $productsValueCents += ($unitValueCents * $qtd);

                        $sku = (string) ($it['sku'] ?? ($it['nome_produto_sku'] ?? ($it['referencia'] ?? '')));
                        if ($sku === '') {
                            $pid = (int) ($it['produto_id'] ?? 0);
                            $sku = $pid > 0 ? ('PROD_' . $pid) : ('ITEM_' . uniqid());
                        }
                        $name = (string) ($it['nome'] ?? ($it['nome_produto'] ?? 'Item do Pedido'));
                        $products[] = [
                            'sku' => $sku,
                            'name' => $name,
                            'quantity' => $qtd,
                            'unit_value' => $unitValueCents,
                            'type' => 'physical',
                        ];
                    }
                }

                // Frete do pedido (se existir coluna)
                try {
                    $stmtColsP = $db->query('DESCRIBE pedidos');
                    $colsP = $stmtColsP->fetchAll(\PDO::FETCH_COLUMN);
                    $freteCol = null;
                    foreach (['frete', 'valor_frete', 'shipping'] as $c) {
                        if (is_array($colsP) && in_array($c, $colsP, true)) {
                            $freteCol = $c;
                            break;
                        }
                    }
                    if ($freteCol) {
                        $stmtF = $db->prepare('SELECT ' . $freteCol . ' AS frete FROM pedidos WHERE id = ? LIMIT 1');
                        $stmtF->execute([$pedidoId]);
                        $rowF = $stmtF->fetch(\PDO::FETCH_ASSOC) ?: [];
                        $freteValor = (float) ($rowF['frete'] ?? 0);
                        if ($deveConverterParaBRL) {
                            $freteValor = $freteValor * $taxaConversao;
                        }
                        if ($shippingValueCents <= 0) {
                            $shippingValueCents = (int) round($freteValor * 100);
                        }
                    }
                } catch (\Exception $e) {
                }

                // Itens do pedido (tolerante a schema)
                try {
                    if (!empty($products)) {
                        // já carregado via PedidoEcommerce
                        throw new \Exception('skip');
                    }
                    $itensTable = $this->pickPedidoItensTable($db, $pedidoId);
                    $stmtColsI = $db->query('DESCRIBE ' . $itensTable);
                    $colsI = $stmtColsI->fetchAll(\PDO::FETCH_COLUMN);

                    $colPedidoId = in_array('pedido_id', $colsI, true) ? 'pedido_id' : '';
                    if ($colPedidoId !== '') {
                        $colQtd = in_array('quantidade', $colsI, true) ? 'quantidade' : (in_array('qty', $colsI, true) ? 'qty' : '');
                        $colPreco = in_array('preco_unitario', $colsI, true) ? 'preco_unitario' : (in_array('valor_unitario', $colsI, true) ? 'valor_unitario' : (in_array('price', $colsI, true) ? 'price' : ''));
                        $colNome = in_array('nome_produto', $colsI, true) ? 'nome_produto' : (in_array('produto_nome', $colsI, true) ? 'produto_nome' : (in_array('nome', $colsI, true) ? 'nome' : ''));
                        $colSku = in_array('nome_produto_sku', $colsI, true) ? 'nome_produto_sku' : (in_array('sku', $colsI, true) ? 'sku' : '');
                        $colProdutoId = in_array('produto_id', $colsI, true) ? 'produto_id' : '';

                        $select = ['id'];
                        if ($colProdutoId !== '') $select[] = $colProdutoId . ' AS produto_id';
                        if ($colQtd !== '') $select[] = $colQtd . ' AS quantidade';
                        if ($colPreco !== '') $select[] = $colPreco . ' AS preco_unitario';
                        if ($colNome !== '') $select[] = $colNome . ' AS nome_produto';
                        if ($colSku !== '') $select[] = $colSku . ' AS sku';

                        $stmtItens = $db->prepare('SELECT ' . implode(', ', $select) . ' FROM ' . $itensTable . ' WHERE ' . $colPedidoId . ' = ?');
                        $stmtItens->execute([$pedidoId]);
                        $rowsItens = $stmtItens->fetchAll(\PDO::FETCH_ASSOC) ?: [];

                        foreach ($rowsItens as $it) {
                            $qtd = (int) ($it['quantidade'] ?? 1);
                            if ($qtd <= 0) $qtd = 1;
                            $preco = (float) ($it['preco_unitario'] ?? 0);
                            if ($deveConverterParaBRL) {
                                $preco = $preco * $taxaConversao;
                            }
                            $unitValueCents = (int) round($preco * 100);
                            if ($unitValueCents <= 0) {
                                continue;
                            }
                            $productsValueCents += ($unitValueCents * $qtd);

                            $sku = (string) ($it['sku'] ?? '');
                            if ($sku === '') {
                                $pid = (int) ($it['produto_id'] ?? 0);
                                $sku = $pid > 0 ? ('PROD_' . $pid) : ('ITEM_' . (int) ($it['id'] ?? 0));
                            }

                            $name = (string) ($it['nome_produto'] ?? '');
                            if ($name === '') {
                                $name = 'Item do Pedido';
                            }

                            $products[] = [
                                'sku' => $sku,
                                'name' => $name,
                                'quantity' => $qtd,
                                'unit_value' => $unitValueCents,
                                'type' => 'physical',
                            ];
                        }
                    }
                } catch (\Exception $e) {
                }

                // Forçar cobrança exatamente pelo TOTAL exibido ao usuário (BRL)
                // (elimina divergência USD/BRL e diferenças entre itens/frete/tabelas)
                if ($valor > 0) {
                    $totalCents = (int) round(((float) $valor) * 100);
                    $products = [
                        [
                            'sku' => 'PEDIDO_' . (string) $pedidoId,
                            'name' => $descricao,
                            'quantity' => 1,
                            'unit_value' => $totalCents,
                            'type' => 'service',
                        ]
                    ];
                    $productsValueCents = $totalCents;
                    $shippingValueCents = 0;
                    $discountValueCents = 0;
                }

                if (!empty($products)) {
                    $payload['products'] = $products;
                    $payload['products_value_cents'] = $productsValueCents;
                    $payload['shipping_value_cents'] = $shippingValueCents;
                    $payload['discount_value_cents'] = $discountValueCents;
                }
            } catch (\Exception $e) {
            }
        }

        if ($billingType === 'CREDIT_CARD') {
            $payload['card_holder_name'] = (string) ($dados['card_holder_name'] ?? '');
            $payload['card_number'] = (string) ($dados['card_number'] ?? '');
            $payload['card_expiry_month'] = (string) ($dados['card_expiry_month'] ?? '');
            $payload['card_expiry_year'] = (string) ($dados['card_expiry_year'] ?? '');
            $payload['card_cvv'] = (string) ($dados['card_cvv'] ?? '');
        }

        $errosPagamento = $this->paymentService->validarDadosPagamento($payload);
        if (!empty($errosPagamento)) {
            throw new \Exception(implode(', ', $errosPagamento));
        }

        $result = $this->paymentService->processarPagamento($payload, $valor, $moeda, $descricao);
        if (empty($result['success'])) {
            throw new \Exception('Falha ao processar pagamento');
        }

        return $result;
    }

    private function registrarPagamentoPedido($pedidoId, $dados) {
        try {
            $db = \Config\Database::getConnection();

            $cols = [];
            try {
                $stmtCols = $db->query('DESCRIBE pagamentos');
                $cols = $stmtCols->fetchAll(\PDO::FETCH_COLUMN);
            } catch (\Exception $e) {
                return;
            }

            if (!is_array($cols) || empty($cols)) {
                return;
            }

            $stmtPedido = $db->prepare('SELECT total, moeda, forma_pagamento FROM pedidos WHERE id = ? LIMIT 1');
            $stmtPedido->execute([$pedidoId]);
            $pedidoRow = $stmtPedido->fetch(\PDO::FETCH_ASSOC);

            $metodo = $dados['forma_pagamento'] ?? ($pedidoRow['forma_pagamento'] ?? null);
            $statusInicial = 'pendente';

            $insert = [];
            if (in_array('pedido_id', $cols, true)) {
                $insert['pedido_id'] = $pedidoId;
            }

            foreach (['metodo', 'forma_pagamento', 'payment_method', 'tipo'] as $c) {
                if (!empty($metodo) && in_array($c, $cols, true)) {
                    $insert[$c] = $metodo;
                    break;
                }
            }

            foreach (['status', 'status_pagamento', 'payment_status'] as $c) {
                if (in_array($c, $cols, true)) {
                    $insert[$c] = $statusInicial;
                    break;
                }
            }

            foreach (['gateway', 'provedor', 'provider'] as $c) {
                if (in_array($c, $cols, true)) {
                    $insert[$c] = ($pedidoRow['moeda'] ?? null) === 'BRL' ? 'appmax' : 'stripe';
                    break;
                }
            }

            if (in_array('valor', $cols, true) && isset($pedidoRow['total'])) {
                $insert['valor'] = $pedidoRow['total'];
            }
            if (in_array('valor_total', $cols, true) && isset($pedidoRow['total'])) {
                $insert['valor_total'] = $pedidoRow['total'];
            }

            if (empty($insert) || !isset($insert['pedido_id'])) {
                return;
            }

            // Se já existir, atualizar; senão, inserir
            $existe = false;
            if (in_array('pedido_id', $cols, true)) {
                try {
                    $stmtExiste = $db->prepare('SELECT 1 FROM pagamentos WHERE pedido_id = ? LIMIT 1');
                    $stmtExiste->execute([$pedidoId]);
                    $existe = (bool) $stmtExiste->fetchColumn();
                } catch (\Exception $e) {
                }
            }

            if ($existe) {
                $setParts = [];
                $params = [];
                foreach ($insert as $k => $v) {
                    if ($k === 'pedido_id') {
                        continue;
                    }
                    $setParts[] = "{$k} = :{$k}";
                    $params[$k] = $v;
                }
                if (!empty($setParts)) {
                    $params['pedido_id'] = $pedidoId;
                    $sql = 'UPDATE pagamentos SET ' . implode(', ', $setParts) . ' WHERE pedido_id = :pedido_id';
                    $stmtUpd = $db->prepare($sql);
                    $stmtUpd->execute($params);
                }
            } else {
                $columns = implode(', ', array_keys($insert));
                $placeholders = ':' . implode(', :', array_keys($insert));
                $sql = "INSERT INTO pagamentos ({$columns}) VALUES ({$placeholders})";
                $stmtIns = $db->prepare($sql);
                foreach ($insert as $k => $v) {
                    $stmtIns->bindValue(':' . $k, $v);
                }
                $stmtIns->execute();
            }
        } catch (\Exception $e) {
        }
    }
    
    public function __construct() {
        $this->authService = new AuthService();
        $this->paymentService = new PaymentService();
        $this->carrinhoModel = new Carrinho();
        $this->usuarioModel = new Usuario();
        $this->enderecoModel = new Endereco();
        $this->pedidoModel = new PedidoEcommerce();
    }

    private function requireFromCartOrRedirect(bool $asJson = false): bool {
        try {
            if (session_status() === PHP_SESSION_NONE) {
                session_start();
            }
        } catch (\Throwable $e) {
        }

        $fromCartAt = (int) ($_SESSION['checkout_from_cart_at'] ?? 0);
        if ($fromCartAt <= 0 || (time() - $fromCartAt) > 900) {
            if ($asJson) {
                $this->json(['success' => false, 'error' => 'Acesso ao checkout inválido. Volte ao carrinho para continuar.'], 403);
                return false;
            }
            $this->redirect('/carrinho');
            return false;
        }

        return true;
    }

    private function getUserCartIdPreferNonEmpty(int $usuarioId): int {
        if ($usuarioId <= 0) return 0;
        try {
            $db = $this->carrinhoModel->getConnection();
            $st = $db->prepare('SELECT id FROM carrinhos WHERE usuario_id = ? ORDER BY created_at DESC LIMIT 10');
            $st->execute([$usuarioId]);
            $ids = $st->fetchAll(\PDO::FETCH_COLUMN) ?: [];
            $ids = array_values(array_filter(array_map('intval', $ids)));
            if (empty($ids)) {
                return 0;
            }

            foreach ($ids as $cid) {
                try {
                    $stCnt = $db->prepare('SELECT COALESCE(SUM(quantidade),0) FROM carrinho_items WHERE carrinho_id = ?');
                    $stCnt->execute([$cid]);
                    $cnt = (int) ($stCnt->fetchColumn() ?: 0);
                    if ($cnt > 0) {
                        return $cid;
                    }
                } catch (\Throwable $e) {
                }
            }

            return (int) $ids[0];
        } catch (\Throwable $e) {
            return 0;
        }
    }

    private function validatePesoMaximoCarrinhoAtivoOrFail(bool $asJson = false): bool {
        // Revalidar peso ativo no backend (evita bypass via request manual)
        $usuario = $this->authService->getUsuarioLogado();
        $carrinho = $this->getCarrinhoForCheckout(is_array($usuario) ? $usuario : null);
        if (empty($carrinho)) {
            if ($asJson) {
                $this->json(['success' => false, 'error' => 'Carrinho vazio'], 400);
                return false;
            }
            $this->redirect('/carrinho');
            return false;
        }

        $pesoTotal = 0.0;
        foreach ($carrinho as $item) {
            $qtd = (int) ($item['quantidade'] ?? 0);
            if ($qtd <= 0) continue;
            $pesoUnit = (float) ($item['peso'] ?? ($item['peso_kg'] ?? ($item['weight'] ?? 0)));
            if ($pesoUnit <= 0) {
                $pesoUnit = 0.5;
            }
            $pesoTotal += ($pesoUnit * $qtd);
        }

        if ($pesoTotal > 30.0 + 0.00001) {
            if ($asJson) {
                $this->json(['success' => false, 'error' => 'Peso máximo do carrinho é 30kg. Desative itens no carrinho para continuar.'], 400);
                return false;
            }
            $_SESSION['message'] = 'Peso máximo do carrinho é 30kg. Desative itens no carrinho para continuar.';
            $_SESSION['message_type'] = 'warning';
            $this->redirect('/carrinho');
            return false;
        }

        return true;
    }

    private function getCarrinhoForCheckout(?array $usuario): array {
        $uid = (int) (($usuario['id'] ?? 0));
        if ($uid > 0) {
            try {
                $cartId = (int) $this->getUserCartIdPreferNonEmpty($uid);
                if ($cartId <= 0) {
                    $cart = $this->carrinhoModel->getOrCreateCarrinho($uid, null, 'BRL');
                    $cartId = is_array($cart) ? (int) ($cart['id'] ?? 0) : (int) $cart;
                }

                if ($cartId > 0) {
                    $db = $this->carrinhoModel->getConnection();
                    $cols = [];
                    try {
                        $stCols = $db->query('DESCRIBE carrinho_items');
                        $cols = $stCols ? ($stCols->fetchAll(\PDO::FETCH_COLUMN) ?: []) : [];
                    } catch (\Throwable $e) {
                        $cols = [];
                    }

                    $unitCol = (is_array($cols) && in_array('preco_unitario', $cols, true)) ? 'preco_unitario' : 'valor_unitario';
                    $varCol = (is_array($cols) && in_array('produto_variacao_id', $cols, true))
                        ? 'produto_variacao_id'
                        : ((is_array($cols) && in_array('variacao_id', $cols, true)) ? 'variacao_id' : 'produto_variacao_id');

                    $st = $db->prepare('SELECT *, ' . $unitCol . ' AS unit_price, ' . $varCol . ' AS var_id FROM carrinho_items WHERE carrinho_id = ?');
                    $st->execute([$cartId]);
                    $items = $st->fetchAll(\PDO::FETCH_ASSOC) ?: [];

                    $out = [];
                    foreach (($items ?: []) as $it) {
                        $pid = (int) ($it['produto_id'] ?? 0);
                        if ($pid <= 0) continue;
                        $pvId = (int) ($it['var_id'] ?? ($it['produto_variacao_id'] ?? ($it['variacao_id'] ?? 0)));
                        $key = ((string) $pid) . ':' . ((string) $pvId);
                        $qtd = (int) ($it['quantidade'] ?? 1);
                        if ($qtd < 1) $qtd = 1;
                        $vu = (float) ($it['unit_price'] ?? ($it['valor_unitario'] ?? ($it['preco_unitario'] ?? 0)));
                        $sub = (float) ($it['subtotal'] ?? ($vu * $qtd));
                        $tipoItemC = (string) ($it['tipo_item'] ?? 'produto');
                        $out[$key] = [
                            'produto_id' => $pid,
                            'produto_variacao_id' => ($pvId > 0 ? $pvId : null),
                            'variacao_descricao' => $it['variacao_descricao'] ?? null,
                            'nome' => $it['nome_item'] ?? ($it['nome'] ?? null),
                            'name' => $it['nome_item'] ?? ($it['nome'] ?? null),
                            'price' => $vu,
                            'preco_unitario' => $vu,
                            'quantidade' => $qtd,
                            'subtotal' => $sub,
                            'peso' => (float) ($it['peso_kg'] ?? 0),
                            'peso_kg' => (float) ($it['peso_kg'] ?? 0),
                            'is_free_offer' => (int) ($it['is_free_offer'] ?? 0),
                            'free_offer_original_price' => isset($it['free_offer_original_price']) ? (float) $it['free_offer_original_price'] : null,
                            'tipo_item' => $tipoItemC,
                            'pacote_id' => isset($it['pacote_id']) ? (int) $it['pacote_id'] : null,
                            'fatura_adicional_id' => isset($it['fatura_adicional_id']) ? (int) $it['fatura_adicional_id'] : null,
                            'declaration_value' => isset($it['declaration_value']) ? (float) $it['declaration_value'] : null,
                            'foto_url' => $it['foto_url'] ?? null,
                            'comprovante_url' => $it['comprovante_url'] ?? null,
                        ];
                    }

                    if (!empty($out)) {
                        try {
                            if (session_status() === PHP_SESSION_NONE) {
                                session_start();
                            }
                        } catch (\Throwable $e) {
                        }
                        $ativosMap = (isset($_SESSION['carrinho_itens_ativos']) && is_array($_SESSION['carrinho_itens_ativos'])) ? $_SESSION['carrinho_itens_ativos'] : [];
                        $out = array_filter($out, function ($v, $k) use ($ativosMap) {
                            if (!is_array($ativosMap) || empty($ativosMap)) {
                                return true;
                            }
                            // A chave de ativo pode ter sido salva com formatos diferentes
                            // dependendo do produto_variacao_id (0, id do pacote, etc.).
                            // Verificamos todas as variações possíveis da chave.
                            $pid = (int) ($v['produto_id'] ?? 0);
                            $pvId = (int) ($v['produto_variacao_id'] ?? 0);
                            $candidatos = [
                                (string) $k,
                                $pid . ':' . $pvId,
                                $pid . ':0',
                                (string) $pid,
                            ];
                            foreach ($candidatos as $cand) {
                                if (array_key_exists($cand, $ativosMap)) {
                                    return (bool) $ativosMap[$cand];
                                }
                            }
                            return true;
                        }, ARRAY_FILTER_USE_BOTH);
                        return $out;
                    }
                }
            } catch (\Exception $e) {
            }
        }

        try {
            if (session_status() === PHP_SESSION_NONE) {
                session_start();
            }
        } catch (\Throwable $e) {
        }

        $sessCart = $_SESSION['carrinho'] ?? [];
        $ativosMap = (isset($_SESSION['carrinho_itens_ativos']) && is_array($_SESSION['carrinho_itens_ativos'])) ? $_SESSION['carrinho_itens_ativos'] : [];
        if (!empty($sessCart) && is_array($sessCart)) {
            $sessCart = array_filter($sessCart, function ($v, $k) use ($ativosMap) {
                if (is_array($ativosMap) && array_key_exists((string) $k, $ativosMap)) {
                    return (bool) $ativosMap[(string) $k];
                }
                return true;
            }, ARRAY_FILTER_USE_BOTH);
        }
        return $sessCart;
    }
    
    public function index(Request $request) {
        if (!$this->requireFromCartOrRedirect(false)) {
            return;
        }
        if (!$this->validatePesoMaximoCarrinhoAtivoOrFail(false)) {
            return;
        }

        // Obter usuário logado
        $usuario = $this->authService->getUsuarioLogado();

        // Obter carrinho (DB quando logado, sessão como fallback)
        $carrinho = $this->getCarrinhoForCheckout($usuario);
        
        // Verificar se o carrinho tem itens
        if (empty($carrinho)) {
            $this->redirect('/produtos');
            return;
        }

        // Validar: não pode misturar pacotes de redirecionamento com produtos do site
        $temPacoteAtivo = false;
        $temProdutoAtivo = false;
        try {
            $db = \Config\Database::getConnection();
            $uid = (int) ($usuario['id'] ?? 0);
            if ($uid > 0) {
                $stCart = $db->prepare('SELECT id FROM carrinhos WHERE usuario_id = ? ORDER BY created_at DESC LIMIT 1');
                $stCart->execute([$uid]);
                $cartIdCheck = (int) $stCart->fetchColumn();
                if ($cartIdCheck > 0) {
                    $stItens = $db->prepare("SELECT produto_id, tipo_item FROM carrinho_items WHERE carrinho_id = ?");
                    $stItens->execute([$cartIdCheck]);
                    $itensCheck = $stItens->fetchAll(\PDO::FETCH_ASSOC) ?: [];

                    if (session_status() === PHP_SESSION_NONE) session_start();
                    foreach ($itensCheck as $ic) {
                        $pidC = (int) ($ic['produto_id'] ?? 0);
                        $varC = 0; // simplificado
                        try {
                            $stVar = $db->prepare("SELECT COALESCE(produto_variacao_id, 0) FROM carrinho_items WHERE carrinho_id = ? AND produto_id = ? LIMIT 1");
                            $stVar->execute([$cartIdCheck, $pidC]);
                            $varC = (int) $stVar->fetchColumn();
                        } catch (\Throwable $e) {}
                        $keyC = ((string) $pidC) . ':' . ((string) $varC);
                        // Verificar se está ativo na session
                        $ativoC = true;
                        if (isset($_SESSION['carrinho_itens_ativos']) && is_array($_SESSION['carrinho_itens_ativos']) && array_key_exists($keyC, $_SESSION['carrinho_itens_ativos'])) {
                            $ativoC = (bool) $_SESSION['carrinho_itens_ativos'][$keyC];
                        }
                        if (!$ativoC) continue;

                        $tipoC = $ic['tipo_item'] ?? 'produto';
                        if ($tipoC === 'pacote_redirecionamento' || $pidC >= 999990) {
                            $temPacoteAtivo = true;
                        } else {
                            $temProdutoAtivo = true;
                        }
                    }
                }
            }
        } catch (\Throwable $e) {}

        if ($temPacoteAtivo && $temProdutoAtivo) {
            if (session_status() === PHP_SESSION_NONE) session_start();
            $_SESSION['message'] = 'Não é possível finalizar pedidos com produtos do site e pacotes de redirecionamento juntos. Desative um dos tipos no carrinho antes de prosseguir.';
            $_SESSION['message_type'] = 'danger';
            $this->redirect('/carrinho');
            return;
        }

        // Validar itens de redirecionamento: exigir declaration_value e comprovante (somente itens ativos)
        $pacoteSemDados = false;
        try {
            $db = \Config\Database::getConnection();
            $uid = (int) ($usuario['id'] ?? 0);
            if ($uid > 0) {
                $stCart = $db->prepare('SELECT id FROM carrinhos WHERE usuario_id = ? ORDER BY created_at DESC LIMIT 1');
                $stCart->execute([$uid]);
                $cartId = (int) $stCart->fetchColumn();
                if ($cartId > 0) {
                    $stPacotes = $db->prepare(
                        "SELECT id, produto_id, COALESCE(produto_variacao_id, 0) AS var_id, nome_item, declaration_value, comprovante_url FROM carrinho_items 
                         WHERE carrinho_id = ? AND tipo_item = 'pacote_redirecionamento'"
                    );
                    $stPacotes->execute([$cartId]);
                    $pacotesNoCarrinho = $stPacotes->fetchAll(\PDO::FETCH_ASSOC) ?: [];

                    if (session_status() === PHP_SESSION_NONE) session_start();
                    $ativosMapPac = (isset($_SESSION['carrinho_itens_ativos']) && is_array($_SESSION['carrinho_itens_ativos'])) ? $_SESSION['carrinho_itens_ativos'] : [];

                    foreach ($pacotesNoCarrinho as $pac) {
                        // Verificar se o item está ativo na sessão
                        $pacKey = ((string) (int) $pac['produto_id']) . ':' . ((string) (int) $pac['var_id']);
                        if (array_key_exists($pacKey, $ativosMapPac) && !$ativosMapPac[$pacKey]) {
                            continue; // Item desativado, não exigir declaration_value
                        }
                        if (empty($pac['declaration_value']) || (float) $pac['declaration_value'] <= 0) {
                            $pacoteSemDados = true;
                            break;
                        }
                    }
                }
            }
        } catch (\Throwable $e) {}

        if ($pacoteSemDados) {
            if (session_status() === PHP_SESSION_NONE) session_start();
            $_SESSION['message'] = 'Preencha o valor declarado para todos os itens de redirecionamento antes de prosseguir.';
            $_SESSION['message_type'] = 'danger';
            $this->redirect('/carrinho');
            return;
        }
        
        // Obter usuário logado (já carregado acima)
        $usuarioCompletoDb = null;
        if (!empty($usuario) && !empty($usuario['id'])) {
            try {
                $usuarioCompletoDb = $this->usuarioModel->find((int) $usuario['id']);
            } catch (\Exception $e) {
                $usuarioCompletoDb = null;
            }
        }

        if (is_array($usuarioCompletoDb) && !empty($usuarioCompletoDb)) {
            $usuario = array_merge($usuarioCompletoDb, is_array($usuario) ? $usuario : []);
        }

        $usuarioCompleto = null;
        $perfilOk = true;
        $termosOk = true;
        $faltando = [];
        if (!empty($usuario) && !empty($usuario['id'])) {
            try {
                $usuarioCompleto = $this->usuarioModel->find((int) $usuario['id']);
            } catch (\Exception $e) {
                $usuarioCompleto = null;
            }
            if (is_array($usuarioCompleto) && !empty($usuarioCompleto)) {
                $termosOk = $this->usuarioModel->hasAcceptedTerms($usuarioCompleto);
                $faltando = $this->usuarioModel->getMissingRequiredFields($usuarioCompleto);
                $perfilOk = empty($faltando);
            }
        }
        
        // Obter detalhes dos produtos no carrinho
        $items = [];
        $subtotal = 0;
        $pesoTotal = 0;

        $pesoClubeTotal = 0.0;
        $subtotalClube = 0.0;
        $descontoClube = 0.0;
        $cashbackClubeEstimado = 0.0;

        // Fallback de peso via tabela produtos (quando o item do carrinho não trouxer)
        $pesoCol = null;
        $pesoCache = [];
        $stPeso = null;
        $hasClubeAtivo = false;
        $clubeCache = [];
        $stClube = null;
        try {
            $dbPeso = \Config\Database::getConnection();
            $stmtColsProd = $dbPeso->query('DESCRIBE produtos');
            $colsProd = $stmtColsProd ? ($stmtColsProd->fetchAll(\PDO::FETCH_COLUMN) ?: []) : [];
            foreach (['peso', 'weight', 'product_weight'] as $c) {
                if (is_array($colsProd) && in_array($c, $colsProd, true)) {
                    $pesoCol = $c;
                    break;
                }
            }
            if ($pesoCol) {
                $stPeso = $dbPeso->prepare('SELECT ' . $pesoCol . ' AS peso FROM produtos WHERE id = ? LIMIT 1');
            }

            $hasClubeAtivo = (is_array($colsProd) && in_array('clube_ativo', $colsProd, true));
            if ($hasClubeAtivo) {
                $stClube = $dbPeso->prepare('SELECT COALESCE(clube_ativo,0) AS clube_ativo FROM produtos WHERE id = ? LIMIT 1');
            }
        } catch (\Exception $e) {
            $pesoCol = null;
            $stPeso = null;
            $hasClubeAtivo = false;
            $stClube = null;
        }
        
        $produtoModel = null;
        try {
            $produtoModel = new Produto();
        } catch (\Throwable $e) {
            $produtoModel = null;
        }

        foreach ($carrinho as $produtoId => $item) {
            // Verificar diferentes campos de preço
            $precoUnitario = $item['preco_unitario'] ?? $item['price'] ?? $item['preco'] ?? 0;
            $quantidade = $item['quantidade'] ?? 1;

            // Peso real (kg) quando disponível; fallback para 0.5kg
            $pesoRaw = $item['peso'] ?? ($item['weight'] ?? 0);
            if (is_string($pesoRaw)) {
                $pesoRaw = str_replace(',', '.', trim($pesoRaw));
            }
            $pesoUnit = (float) $pesoRaw;

            if ($pesoUnit <= 0) {
                $pid = (int) ($item['produto_id'] ?? 0);
                if ($pid > 0) {
                    if (array_key_exists($pid, $pesoCache)) {
                        $pesoUnit = (float) $pesoCache[$pid];
                    } elseif ($stPeso) {
                        try {
                            $stPeso->execute([$pid]);
                            $pesoDb = $stPeso->fetchColumn();
                            if (is_string($pesoDb)) {
                                $pesoDb = str_replace(',', '.', trim($pesoDb));
                            }
                            $pesoUnit = (float) ($pesoDb ?: 0);
                            $pesoCache[$pid] = $pesoUnit;
                        } catch (\Exception $e) {
                            $pesoCache[$pid] = 0.0;
                        }
                    }
                }
            }
            if ($pesoUnit <= 0) {
                $pesoUnit = 0.5;
            }
            $pesoItem = $pesoUnit * (int) $quantidade;

            $isClubeAtivo = false;
            if ($hasClubeAtivo) {
                $pid = (int) ($item['produto_id'] ?? 0);
                if ($pid > 0) {
                    if (array_key_exists($pid, $clubeCache)) {
                        $isClubeAtivo = (bool) $clubeCache[$pid];
                    } elseif ($stClube) {
                        try {
                            $stClube->execute([$pid]);
                            $cv = (int) ($stClube->fetchColumn() ?: 0);
                            $isClubeAtivo = ($cv === 1);
                            $clubeCache[$pid] = $isClubeAtivo;
                        } catch (\Exception $e) {
                            $clubeCache[$pid] = false;
                        }
                    }
                }
            }
            
            $pidReal = (int) ($item['produto_id'] ?? 0);
            if ($pidReal <= 0) {
                // Fallback: quando o carrinho vier como array indexado por "produtoId:variacaoId"
                $pidReal = (int) (is_numeric($produtoId) ? $produtoId : 0);
            }

            $nomeProduto = (string) ($item['nome'] ?? ($item['name'] ?? ''));
            if ($nomeProduto === '' && $pidReal > 0 && $produtoModel) {
                try {
                    $pRow = $produtoModel->find($pidReal);
                    if (is_array($pRow) && !empty($pRow['nome'])) {
                        $nomeProduto = (string) $pRow['nome'];
                    }
                } catch (\Throwable $e) {
                }
            }
            if ($nomeProduto === '') {
                $nomeProduto = 'Produto ' . (string) $pidReal;
            }

            // Buscar detalhes do produto
            $produto = [
                'id' => $pidReal,
                'produto_id' => $pidReal,
                'nome' => $nomeProduto,
                'preco' => $precoUnitario,
                'quantidade' => $quantidade,
                'subtotal' => $precoUnitario * $quantidade,
                'peso' => $pesoUnit,
                'foto_principal' => $item['foto_principal'] ?? null,
                'produto_variacao_id' => $item['produto_variacao_id'] ?? null,
                'variacao_descricao' => $item['variacao_descricao'] ?? null,
                'clube_ativo' => $isClubeAtivo ? 1 : 0,
                'is_free_offer' => !empty($item['is_free_offer']) ? 1 : 0,
                'free_offer_original_price' => (float) ($item['free_offer_original_price'] ?? 0),
            ];
            
            $items[] = $produto;
            
            // Item gratuito: não entra no subtotal, mas entra no peso
            $isFreeOffer = !empty($item['is_free_offer']);
            if (!$isFreeOffer) {
                $subtotal += $produto['subtotal'];
            }
            $pesoTotal += $pesoItem;

            $this->debugLog('[CHECKOUT_INDEX] Item: ' . json_encode($item));
            $this->debugLog('[CHECKOUT_INDEX] Produto processado: ' . json_encode($produto));
        }

        // Se o carrinho estiver no DB, usar os totais persistidos (inclui desconto/cashback do Clube)
        $uid = (int) ($usuario['id'] ?? 0);
        if ($uid > 0) {
            try {
                $cart = $this->carrinhoModel->getOrCreateCarrinho($uid, null, 'BRL');
                $cartId = is_array($cart) ? (int) ($cart['id'] ?? 0) : (int) $cart;
                if ($cartId > 0) {
                    $db = $this->carrinhoModel->getConnection();
                    $cols = [];
                    try {
                        $stCols = $db->query('DESCRIBE carrinhos');
                        $cols = $stCols ? ($stCols->fetchAll(\PDO::FETCH_COLUMN) ?: []) : [];
                    } catch (\Throwable $e) {
                        $cols = [];
                    }

                    $st = $db->prepare('SELECT * FROM carrinhos WHERE id = ? LIMIT 1');
                    $st->execute([$cartId]);
                    $row = $st->fetch(\PDO::FETCH_ASSOC) ?: [];

                    if (!empty($row)) {
                        // NÃO usar subtotal_produtos e peso_total do DB pois eles incluem itens desativados.
                        // Os cálculos do loop acima já filtram corretamente pelos itens ativos.
                        // Apenas usar frete_manual (definido pelo admin) e dados do Clube.

                        if (array_key_exists('frete_manual', $row) && $row['frete_manual'] !== null && $row['frete_manual'] !== '') {
                            $freteFromDb = (float) $row['frete_manual'];
                        }

                        if (is_array($cols) && in_array('peso_clube_total', $cols, true)) {
                            $pesoClubeTotal = (float) ($row['peso_clube_total'] ?? 0);
                        }
                        if (is_array($cols) && in_array('subtotal_clube', $cols, true)) {
                            $subtotalClube = (float) ($row['subtotal_clube'] ?? 0);
                        }
                        if (is_array($cols) && in_array('desconto_clube', $cols, true)) {
                            $descontoClube = (float) ($row['desconto_clube'] ?? 0);
                        }
                        if (is_array($cols) && in_array('cashback_clube_estimado', $cols, true)) {
                            $cashbackClubeEstimado = (float) ($row['cashback_clube_estimado'] ?? 0);
                        }
                    }
                }
            } catch (\Throwable $e) {
            }
        }

        // Calcular valores no backend sempre em USD (moeda base), para evitar mistura de moedas.
        // A conversão para BRL é feita no JS da view (assim como no carrinho).
        $frete = $this->calcularFrete($subtotal, $pesoTotal, 'USD');
        $taxaServicoBruta = (float) $this->carrinhoModel->calcularTaxaServico($pesoTotal, 'USD', 1.0);

        // Aplicar desconto promocional na taxa de serviço (compra orgânica)
        $descontoTaxaInfo = $this->carrinhoModel->calcularDescontoTaxaServico($taxaServicoBruta);
        $taxaServico = $descontoTaxaInfo['final'];

        $impostos = (float) $this->carrinhoModel->calcularImpostos($subtotal, $frete);

        // Somar preço real dos brindes para cálculo de impostos
        $subtotalParaImpostosCheckout = $subtotal;
        if (is_array($carrinho ?? null)) {
            $pdo = \Config\Database::getConnection();
            foreach ($carrinho as $prod) {
                $subItem = (float) ($prod['subtotal'] ?? ($prod['preco_unitario'] ?? 1));
                if ($subItem === 0.0 && !empty($prod['produto_id'])) {
                    try {
                        $stBr = $pdo->prepare('SELECT price FROM produtos WHERE id = ? LIMIT 1');
                        $stBr->execute([(int) $prod['produto_id']]);
                        $precoReal = (float) ($stBr->fetchColumn() ?: 0);
                        $subtotalParaImpostosCheckout += $precoReal * (int) ($prod['quantidade'] ?? 1);
                    } catch (\Exception $e) {}
                }
            }
        }
        if ($subtotalParaImpostosCheckout > $subtotal) {
            $impostos = (float) $this->carrinhoModel->calcularImpostos($subtotalParaImpostosCheckout, $frete);
        }

        $total = $subtotal + $frete + $taxaServico + $impostos;

        // Se o DB tiver valores válidos, usar; senão manter cálculo atual
        // Não usar totais persistidos do DB pois eles não consideram itens desativados.
        // Manter apenas frete_manual que é definido pelo admin e deve ser respeitado.
        // Frete 0 é valor válido (frete grátis)
        if (isset($freteFromDb) && (float) $freteFromDb >= 0) {
            $frete = (float) $freteFromDb;
        }
        $total = (float) $subtotal + (float) $frete + (float) $taxaServico + (float) $impostos;
        
        // Nota: imposto local será adicionado ao total mais abaixo, após o cálculo do grupo de compras
        
        $enderecos = $usuario ? $this->usuarioModel->getEnderecos($usuario['id']) : [];
        $enderecoPrincipal = null;
        if (is_array($enderecos) && !empty($enderecos)) {
            foreach ($enderecos as $e) {
                if (!empty($e['principal'])) {
                    $enderecoPrincipal = $e;
                    break;
                }
            }
            if (!$enderecoPrincipal) {
                $enderecoPrincipal = $enderecos[0] ?? null;
            }
        }

        $paisEntrega = strtoupper(trim((string) ($enderecoPrincipal['pais'] ?? ($usuario['pais_residencia'] ?? 'BR'))));
        if ($paisEntrega === '') {
            $paisEntrega = 'BR';
        }

        // Fora do BR, não exigir campos específicos do Brasil.
        $faltando = $this->normalizeMissingForCountry((array) $faltando, (string) $paisEntrega);

        // Ajustar pendências do perfil com base no endereço selecionado (quando existir)
        if (!empty($usuario) && !empty($usuario['id']) && is_array($enderecoPrincipal) && !empty($enderecoPrincipal)) {
            $faltando = $this->normalizeMissingForSelectedAddress((array) $faltando, $enderecoPrincipal);
            $perfilOk = empty($faltando);
        }

        $enderecoPrefill = [
            'pais' => (string) ($enderecoPrincipal['pais'] ?? ($usuario['pais_residencia'] ?? 'BR')),
            'cep' => (string) ($enderecoPrincipal['cep'] ?? ($usuario['cep'] ?? '')),
            'endereco' => (string) ($enderecoPrincipal['endereco'] ?? ($usuario['endereco'] ?? '')),
            'numero' => (string) ($enderecoPrincipal['numero'] ?? ($usuario['numero'] ?? '')),
            'complemento' => (string) ($enderecoPrincipal['complemento'] ?? ($usuario['complemento'] ?? '')),
            'bairro' => (string) ($enderecoPrincipal['bairro'] ?? ($usuario['bairro'] ?? '')),
            'cidade' => (string) ($enderecoPrincipal['cidade'] ?? ($usuario['cidade'] ?? '')),
            'estado' => (string) ($enderecoPrincipal['estado'] ?? ($usuario['estado'] ?? '')),
        ];

        // Impostos (Remessa Conforme/ICMS/II) só devem ser exibidos/cobrados para entrega no Brasil.
        // Para outros países, a tributação local é responsabilidade do cliente.
        $cobraImpostosBR = ($paisEntrega === 'BR');
        // Sempre calcular o valor real dos impostos para o frontend poder mostrar/esconder
        // quando o usuário troca o endereço de entrega.
        $impostosCalculado = $impostos;
        if (!$cobraImpostosBR) {
            $impostos = 0.0;
            $total = (float) $subtotal + (float) $frete + (float) $taxaServico;
        }

        // ─── Regras de envio por país (US / BR / demais países) ──────────────
        // US  → frete grátis, método Shippo, checkout normal.
        // BR  → frete grátis, método Braziliana Global, checkout normal.
        // OUTROS → estimativa Shippo + 30%, SEM pagamento no checkout (atendimento manual).
        $enderecoToParaCotacao = [
            'name' => (string) ($usuario['nome'] ?? ($usuario['name'] ?? 'Cliente')),
            'endereco' => (string) ($enderecoPrefill['endereco'] ?? ''),
            'complemento' => (string) ($enderecoPrefill['complemento'] ?? ''),
            'cidade' => (string) ($enderecoPrefill['cidade'] ?? ''),
            'estado' => (string) ($enderecoPrefill['estado'] ?? ''),
            'cep' => (string) ($enderecoPrefill['cep'] ?? ''),
            'country' => (string) $paisEntrega,
            'telefone' => (string) ($usuario['telefone'] ?? ''),
            'email' => (string) ($usuario['email'] ?? ''),
        ];

        $envioPais = $this->resolverEnvioPorPais((string) $paisEntrega, $enderecoToParaCotacao, $items, (float) $pesoTotal);
        $categoriaEnvio = (string) $envioPais['categoria'];
        $metodoEnvio = (string) $envioPais['metodo_envio'];
        $atendimentoManual = (bool) $envioPais['atendimento_manual'];
        $estimativaFrete = $envioPais['estimativa'] ?? null;
        $whatsappAtendimentoUrl = $atendimentoManual
            ? $this->montarWhatsappAtendimento($items, (string) $paisEntrega, is_array($estimativaFrete) ? $estimativaFrete : null)
            : '';

        // Para os "demais países" o frete apresentado é a ESTIMATIVA (Shippo + 30%).
        // O total é apenas referência (o pagamento é bloqueado no checkout).
        if ($categoriaEnvio === 'OTHER') {
            $freteEstimado = (float) $envioPais['frete'];
            $frete = $freteEstimado;
            $total = (float) $subtotal + (float) $frete + (float) $taxaServico;
        } else {
            // US e BR: frete grátis por padrão. Respeitar frete_manual definido pelo
            // admin quando houver um valor positivo explícito (não sobrescrever).
            if ($categoriaEnvio === 'US' || $categoriaEnvio === 'BR') {
                $temFreteManualPositivo = (isset($freteFromDb) && (float) $freteFromDb > 0);
                if (!$temFreteManualPositivo) {
                    $frete = 0.0;
                }
                $total = (float) $subtotal + (float) $frete + (float) $taxaServico + (float) $impostos;
            }
        }

        // Calcular imposto local POR ITEM: cada produto usa seu próprio percentual
        // (ou o do seu grupo de compras) aplicado apenas sobre o valor daquele item.
        // Produtos sem imposto local configurado não são taxados.
        $impostoLocal = 0.0;
        $impostoLocalPercent = 0.0;
        try {
            $dbImpLocal = \Config\Database::getConnection();
            $produtoIds = [];
            foreach ($carrinho as $ck => $cItem) {
                $cpid = (int) ($cItem['produto_id'] ?? 0);
                if ($cpid > 0) $produtoIds[$cpid] = true;
            }
            $produtoIds = array_keys($produtoIds);
            if (!empty($produtoIds)) {
                $in = implode(',', array_fill(0, count($produtoIds), '?'));

                // Percentual do grupo de compras por produto
                $pctGrupoPorProduto = [];
                $stImpL = $dbImpLocal->prepare("SELECT p.id, g.imposto_local_percent FROM grupos_compras g INNER JOIN produtos p ON p.grupo_compras_id = g.id WHERE p.id IN ($in) AND g.imposto_local_percent > 0");
                $stImpL->execute($produtoIds);
                foreach ($stImpL->fetchAll(\PDO::FETCH_ASSOC) ?: [] as $row) {
                    $pctGrupoPorProduto[(int) $row['id']] = (float) $row['imposto_local_percent'];
                }

                // Percentual direto do produto
                $pctProdutoPorProduto = [];
                try {
                    $prodCols = [];
                    $stCols = $dbImpLocal->query('DESCRIBE produtos');
                    $prodCols = $stCols ? ($stCols->fetchAll(\PDO::FETCH_COLUMN) ?: []) : [];
                    if (in_array('imposto_local_percent', $prodCols, true)) {
                        $stImpP = $dbImpLocal->prepare("SELECT id, imposto_local_percent FROM produtos WHERE id IN ($in) AND imposto_local_percent > 0");
                        $stImpP->execute($produtoIds);
                        foreach ($stImpP->fetchAll(\PDO::FETCH_ASSOC) ?: [] as $row) {
                            $pctProdutoPorProduto[(int) $row['id']] = (float) $row['imposto_local_percent'];
                        }
                    }
                } catch (\Throwable $e) {}

                // Soma o imposto local item a item (valor do item × percentual do item)
                $maxPctAplicado = 0.0;
                foreach ($carrinho as $ck => $cItem) {
                    $cpid = (int) ($cItem['produto_id'] ?? 0);
                    if ($cpid <= 0) continue;

                    $pct = max(
                        (float) ($pctGrupoPorProduto[$cpid] ?? 0),
                        (float) ($pctProdutoPorProduto[$cpid] ?? 0)
                    );
                    if ($pct <= 0) continue;

                    $qtdItem = (int) ($cItem['quantidade'] ?? 1);
                    if ($qtdItem < 1) $qtdItem = 1;
                    $valUnit = (float) ($cItem['preco_unitario'] ?? ($cItem['price'] ?? ($cItem['preco'] ?? 0)));
                    $valorItem = (float) ($cItem['subtotal'] ?? ($valUnit * $qtdItem));
                    if ($valorItem <= 0) continue;

                    $impostoLocal += $valorItem * ($pct / 100.0);
                    if ($pct > $maxPctAplicado) $maxPctAplicado = $pct;
                }

                // Percentual exibido no resumo (referência): maior alíquota aplicada
                $impostoLocalPercent = $maxPctAplicado;
                if ($impostoLocal > 0) {
                    $total = $total + $impostoLocal;
                }
            }
        } catch (\Throwable $e) {}

        // === Redirecionamento: zerar subtotal e impostos no checkout ===
        // Quando o carrinho contém SOMENTE pacotes de redirecionamento (sem produtos normais),
        // o cliente paga apenas a taxa de serviço. Subtotal e impostos ficam zerados.
        $isSomenteRedirecionamentoCheckout = true;
        foreach ($carrinho as $cItemRedirCk) {
            $tipoRedirCk = $cItemRedirCk['tipo_item'] ?? 'produto';
            $pidRedirCk = (int) ($cItemRedirCk['produto_id'] ?? 0);
            if ($tipoRedirCk !== 'pacote_redirecionamento' && $pidRedirCk < 999990 && $tipoRedirCk !== 'fatura_adicional') {
                $isSomenteRedirecionamentoCheckout = false;
                break;
            }
        }
        if ($isSomenteRedirecionamentoCheckout) {
            $subtotal = 0.0;
            $impostos = 0.0;
            $impostosCalculado = 0.0;
            $impostoLocal = 0.0;
            $frete = 0.0;
            $total = $taxaServico;
        }

        $rateBRL = 5.5;
        try {
            $r = (float) $this->carrinhoModel->getTaxaConversao('BRL');
            if ($r > 1.01) {
                $rateBRL = $r;
            }
        } catch (\Exception $e) {
        }

        // Saldo da carteira do usuário
        $carteiraSaldoUsd = 0.0;
        $carteiraSaldoBrl = 0.0;
        $carteiraSaldoDisponivel = 0.0;
        $carteiraTurboBloqueado = 0.0;
        $carteiraTurboLiberacaoData = null;
        try {
            $uid = (int) ($usuario['id'] ?? 0);
            if ($uid > 0) {
                $dbCart = \Config\Database::getConnection();
                $stCart = $dbCart->prepare('SELECT saldo_usd, saldo_brl, COALESCE(saldo_usd_bloqueado, 0) AS bloq_usd, COALESCE(saldo_brl_bloqueado, 0) AS bloq_brl FROM carteiras WHERE usuario_id = ? LIMIT 1');
                $stCart->execute([$uid]);
                $rowCart = $stCart->fetch(\PDO::FETCH_ASSOC) ?: [];
                $carteiraTurboBloqueado = (float) ($rowCart['bloq_usd'] ?? 0);
                $carteiraSaldoUsd = max(0, (float) ($rowCart['saldo_usd'] ?? 0) - (float) ($rowCart['bloq_usd'] ?? 0));
                $carteiraSaldoBrl = max(0, (float) ($rowCart['saldo_brl'] ?? 0) - (float) ($rowCart['bloq_brl'] ?? 0));
                // Saldo disponível em USD (BRL convertido para USD)
                $carteiraSaldoDisponivel = $carteiraSaldoUsd + ($rateBRL > 1 ? ($carteiraSaldoBrl / $rateBRL) : 0);

                // Get next turbo unlock date
                if ($carteiraTurboBloqueado > 0) {
                    try {
                        $stNextUnlock = $dbCart->prepare("SELECT MIN(locked_until) AS next_unlock FROM carteira_recargas
                            WHERE usuario_id = :uid AND tipo_recarga = 'turbo'
                              AND LOWER(COALESCE(status,'')) IN ('paid','approved','credited')
                              AND locked_until IS NOT NULL AND locked_until > NOW() AND unlocked_at IS NULL");
                        $stNextUnlock->execute([':uid' => $uid]);
                        $nextUnlock = $stNextUnlock->fetchColumn();
                        if ($nextUnlock) {
                            $carteiraTurboLiberacaoData = date('d/m/Y', strtotime($nextUnlock));
                        }
                    } catch (\Exception $e) {}
                }
            }
        } catch (\Exception $e) {}

        // Calcular subtotal sem promoção (preço cheio) para o carnê
        $subtotal_sem_promo = $subtotal;
        $tem_promo_no_carrinho = false;
        try {
            if (!empty($items) && is_array($items)) {
                $dbPromo = \Config\Database::getConnection();
                $subtotalCheio = 0.0;
                foreach ($items as $itPromo) {
                    $pidPromo = (int) ($itPromo['produto_id'] ?? 0);
                    $qtdPromo = (int) ($itPromo['quantidade'] ?? 1);
                    $precoAtual = (float) ($itPromo['preco_unitario'] ?? $itPromo['price'] ?? $itPromo['preco'] ?? 0);

                    // Buscar preço cheio (price) do produto
                    $precoCheio = $precoAtual;
                    if ($pidPromo > 0) {
                        try {
                            $stP = $dbPromo->prepare("SELECT price FROM produtos WHERE id = ? LIMIT 1");
                            $stP->execute([$pidPromo]);
                            $pDb = (float) ($stP->fetchColumn() ?: 0);
                            if ($pDb > 0) {
                                $precoCheio = $pDb;
                            }
                        } catch (\Exception $e) {}
                    }

                    if ($precoCheio > $precoAtual + 0.01) {
                        $tem_promo_no_carrinho = true;
                    }

                    $isFree = !empty($itPromo['is_free_offer']);
                    if (!$isFree) {
                        $subtotalCheio += $precoCheio * $qtdPromo;
                    }
                }
                if ($tem_promo_no_carrinho) {
                    $subtotal_sem_promo = $subtotalCheio;
                }
            }
        } catch (\Exception $e) {}

        // ── Cupom de desconto (aplicado apenas sobre o valor do produto) ──
        $cupomAplicado = null;
        $cupomDesconto = 0.0;
        try {
            $resCupom = $this->resolverCupomAplicado((float) $subtotal, (int) ($usuario['id'] ?? 0));
            if ($resCupom !== null) {
                $cupomAplicado = $resCupom['cupom_codigo'];
                $cupomDesconto = (float) $resCupom['desconto'];
                // O desconto reduz apenas o subtotal de produtos, nunca taxa/impostos/frete.
                $total = max(0.0, $total - $cupomDesconto);
            }
        } catch (\Throwable $e) {}

        $this->view('checkout/index', [
            'carrinho' => $carrinho,
            'items' => $items,
            'subtotal' => $subtotal,
            'cupom_aplicado' => $cupomAplicado,
            'cupom_desconto' => round($cupomDesconto, 2),
            'subtotal_sem_promo' => $subtotal_sem_promo,
            'tem_promo_no_carrinho' => $tem_promo_no_carrinho,
            'peso_clube_total' => $pesoClubeTotal,
            'subtotal_clube' => $subtotalClube,
            'desconto_clube' => $descontoClube,
            'cashback_clube_estimado' => $cashbackClubeEstimado,
            'peso_total' => $pesoTotal,
            'usuario' => $usuario,
            'perfil_ok' => $perfilOk,
            'termos_ok' => $termosOk,
            'campos_faltando' => $faltando,
            'enderecos' => $enderecos,
            'endereco_prefill' => $enderecoPrefill,
            'moeda' => $_GET['moeda'] ?? 'BRL',
            'frete' => $frete,
            'taxa_servico' => $taxaServico,
            'taxa_servico_original' => $descontoTaxaInfo['original'] ?? null,
            'taxa_servico_desconto_tipo' => $descontoTaxaInfo['tipo'] ?? null,
            'taxa_servico_desconto_valor' => $descontoTaxaInfo['valor_config'] ?? null,
            'taxa_servico_desconto_aplicado' => $descontoTaxaInfo['desconto_aplicado'] ?? null,
            'impostos' => $impostos,
            'imposto_local' => $impostoLocal,
            'imposto_local_percent' => $impostoLocalPercent,
            'total' => $total,
            'cobra_impostos_br' => $cobraImpostosBR,
            'frete_gratis' => ($frete == 0),
            // ─── Regras de envio por país ───────────────────────────────
            'pais_entrega' => $paisEntrega,
            'categoria_envio' => $categoriaEnvio,
            'metodo_envio' => $metodoEnvio,
            'atendimento_manual' => $atendimentoManual,
            'estimativa_frete' => $estimativaFrete,
            'whatsapp_atendimento_url' => $whatsappAtendimentoUrl,
            'exchange_rates' => [
                'BRL' => $rateBRL,
                'USD' => 1.0,
            ],
            'stripe_publishable_key' => $this->paymentService->getStripePublishableKey(),
            'stripe_enabled' => $this->paymentService->isStripeEnabled(),
            'entrega_fora_br' => !$cobraImpostosBR,
            'mensagem_entrega_fora_br' => 'A entrega para fora do Brasil não inclui impostos brasileiros. A tributação local é responsabilidade do cliente.',
            'carteira_saldo_usd' => $carteiraSaldoUsd,
            'carteira_saldo_brl' => $carteiraSaldoBrl,
            'carteira_saldo_disponivel' => $carteiraSaldoDisponivel,
            'carteira_turbo_bloqueado' => $carteiraTurboBloqueado,
            'carteira_turbo_liberacao_data' => $carteiraTurboLiberacaoData,
            'is_admin' => (strtolower(trim((string) ($_SESSION['usuario_perfil'] ?? ''))) === 'admin'),
            'impostos_calculado' => $impostosCalculado ?? $impostos,
            'cambioreal_app_id' => $this->paymentService->getCambioRealAppId(),
            'cambioreal_app_public' => $this->paymentService->getCambioRealAppPublic(),
            'cambioreal_taxas_app_id' => $this->paymentService->getCambioRealTaxasAppId(),
            'cambioreal_taxas_app_public' => $this->paymentService->getCambioRealTaxasAppPublic(),
            'cambioreal_base_url' => $this->paymentService->getCambioRealBaseUrlPublic(),
            'cambioreal_rate_brl' => $rateBRL,
            'pix_desconto_taxa_servico_percent' => $this->getPixDescontoTaxaServicoPercent(),
            'checkout_cr_via_whatsapp' => $this->isCheckoutCambioRealViaWhatsapp(),
            'whatsapp_pagamento_numero' => $this->getWhatsappPagamentoCheckout(),
            'free_offer_info' => $this->calcularFreeOfferInfo($items),
            'wallet_eligible_amount' => ($this->getConfigValue('carteira_cobertura_modo', 'subtotal_taxa') === 'subtotal_taxa_impostos')
                ? ($subtotal + $taxaServico + $impostos + ($impostoLocal ?? 0))
                : ($subtotal + $taxaServico),
        ]);
    }

    private function atualizarPagamentoNaTabelaPagamentos(int $pedidoId, array $paymentResult, string $gateway): void {
        try {
            $db = \Config\Database::getConnection();

            $cols = [];
            try {
                $stmtCols = $db->query('DESCRIBE pagamentos');
                $cols = $stmtCols->fetchAll(\PDO::FETCH_COLUMN);
            } catch (\Exception $e) {
                return;
            }

            if (!is_array($cols) || empty($cols) || !in_array('pedido_id', $cols, true)) {
                return;
            }

            $updates = [];
            $params = ['pedido_id' => $pedidoId];

            foreach (['gateway', 'provedor', 'provider'] as $c) {
                if (in_array($c, $cols, true)) {
                    $updates[] = "$c = :gateway";
                    $params['gateway'] = $gateway;
                    break;
                }
            }

            $statusVal = (string) ($paymentResult['status'] ?? '');
            foreach (['status', 'status_pagamento', 'payment_status'] as $c) {
                if (!empty($statusVal) && in_array($c, $cols, true)) {
                    $updates[] = "$c = :status_pagamento";
                    $params['status_pagamento'] = $statusVal;
                    break;
                }
            }

            $txVal = (string) ($paymentResult['payment_id'] ?? '');
            foreach (['codigo_transacao', 'transaction_id', 'transacao', 'payment_id'] as $c) {
                if (!empty($txVal) && in_array($c, $cols, true)) {
                    $updates[] = "$c = :transacao";
                    $params['transacao'] = $txVal;
                    break;
                }
            }

            $dataVal = (string) ($paymentResult['paid_at'] ?? '');
            if (empty($dataVal) && (!empty($paymentResult['status']) || !empty($paymentResult['payment_id']))) {
                $dataVal = date('Y-m-d H:i:s');
            }
            foreach (['data_pagamento', 'paid_at', 'data_confirmacao', 'updated_at', 'created_at'] as $c) {
                if (!empty($dataVal) && in_array($c, $cols, true)) {
                    $updates[] = "$c = :data_pagamento";
                    $params['data_pagamento'] = $dataVal;
                    break;
                }
            }

            if (empty($updates)) {
                return;
            }

            $sql = 'UPDATE pagamentos SET ' . implode(', ', $updates) . ' WHERE pedido_id = :pedido_id';
            $stmt = $db->prepare($sql);
            $stmt->execute($params);
        } catch (\Exception $e) {
        }
    }
    
    public function processar(Request $request) {
        if (!$this->requireFromCartOrRedirect(true)) {
            return;
        }
        if (!$this->validatePesoMaximoCarrinhoAtivoOrFail(true)) {
            return;
        }

        // Obter usuário logado
        $usuario = $this->authService->getUsuarioLogado();

        // Obter carrinho (DB quando logado, sessão como fallback)
        $carrinho = $this->getCarrinhoForCheckout($usuario);
        
        if (empty($carrinho)) {
            $this->redirect('/produtos');
            return;
        }

        // Obter dados do formulário (precisamos disso para validar perfil considerando endereço selecionado)
        $dados = $request->getParams();

        // Garantir que o campo telefone (hidden) esteja preenchido mesmo quando o usuário digita no campo visível.
        try {
            $telNorm = $this->normalizeTelefoneFromCheckout(is_array($dados) ? $dados : []);
            if ($telNorm !== '') {
                $dados['telefone'] = $telNorm;
            }
        } catch (\Throwable $e) {
        }
        
        // Se está logado, exigir perfil completo + termos aceitos previamente
        if (!empty($usuario) && !empty($usuario['id'])) {
            try {
                $usuarioCompleto = $this->usuarioModel->find((int) $usuario['id']);
                if (is_array($usuarioCompleto) && !empty($usuarioCompleto)) {
                    // Mesclar dados do formulário do checkout no perfil para não bloquear
                    // quando o usuário preencheu os campos no próprio checkout.
                    $usuarioParaValidar = $usuarioCompleto;
                    $camposCheckout = [
                        'telefone' => ['telefone'],
                        'nome' => ['nome'],
                        'email' => ['email'],
                        'data_nascimento' => ['data_nascimento'],
                        'documento' => ['documento', 'cpf_cnpj', 'cpf'],
                    ];
                    foreach ($camposCheckout as $chave => $colunas) {
                        $valorForm = trim((string) ($dados[$chave] ?? ''));
                        if ($valorForm !== '') {
                            foreach ($colunas as $col) {
                                $valorAtual = trim((string) ($usuarioParaValidar[$col] ?? ''));
                                if ($valorAtual === '') {
                                    $usuarioParaValidar[$col] = $valorForm;
                                }
                            }
                        }
                    }

                    $faltando = $this->usuarioModel->getMissingRequiredFields($usuarioParaValidar);

                    // Considerar termos aceitos se o checkbox do checkout foi marcado
                    $termosOk = $this->usuarioModel->hasAcceptedTerms($usuarioCompleto);
                    if (!$termosOk && !empty($dados['consentimento_legal'])) {
                        $termosOk = true;
                    }

                    // Se existe endereço selecionado/preenchido no checkout e ele está completo,
                    // não bloquear o checkout por pendências de endereço no perfil do usuário.
                    if (!empty($faltando)) {
                        $selectedAddress = null;
                        $paisEntregaSel = '';

                        $enderecoSel = (int) ($dados['endereco_selecionado'] ?? 0);
                        if ($enderecoSel > 0) {
                            try {
                                $addr = $this->enderecoModel->find($enderecoSel);
                                if (is_array($addr) && !empty($addr)) {
                                    $uidAddr = (int) ($addr['usuario_id'] ?? 0);
                                    if ($uidAddr === (int) $usuario['id']) {
                                        $selectedAddress = $addr;
                                        $paisEntregaSel = (string) ($addr['pais'] ?? '');
                                    }
                                }
                            } catch (\Exception $e) {
                            }
                        }

                        if ($selectedAddress === null) {
                            $selectedAddress = [
                                'pais' => (string) ($dados['pais'] ?? ''),
                                'cep' => (string) ($dados['cep'] ?? ''),
                                'endereco' => (string) ($dados['endereco'] ?? ''),
                                'numero' => (string) ($dados['numero'] ?? ''),
                                'bairro' => (string) ($dados['bairro'] ?? ''),
                                'cidade' => (string) ($dados['cidade'] ?? ''),
                                'estado' => (string) ($dados['estado'] ?? ($dados['estado_text'] ?? '')),
                            ];
                            $paisEntregaSel = (string) ($dados['pais'] ?? '');
                        }

                        if ($paisEntregaSel === '' && is_array($selectedAddress)) {
                            $paisEntregaSel = (string) ($selectedAddress['pais'] ?? '');
                        }
                        if ($paisEntregaSel === '') {
                            $paisEntregaSel = 'BR';
                        }

                        // Fora do BR, não bloquear por numero/bairro (campos específicos do Brasil)
                        $faltando = $this->normalizeMissingForCountry((array) $faltando, $paisEntregaSel);

                        $faltando = $this->normalizeMissingForSelectedAddress((array) $faltando, $selectedAddress);
                    }

                    if (!$termosOk || !empty($faltando)) {
                        $parts = [];
                        if (!$termosOk) {
                            $parts[] = 'aceitar os termos';
                        }
                        if (!empty($faltando)) {
                            $parts[] = 'completar seus dados: ' . implode(', ', $faltando);
                        }
                        $this->json([
                            'error' => 'Para finalizar, você precisa ' . implode(' e ', $parts) . '. Atualize em /meus-dados'
                        ], 400);
                        return;
                    }
                }
            } catch (\Exception $e) {
            }
        }
        
        // Resto do processamento do pedido...
        $this->debugLog('[CHECKOUT] processar() chamado - INICIO');
        
        $dados = $request->getParams();
        $this->debugLog('[CHECKOUT] Dados recebidos: ' . json_encode($dados));
        
        // Validar consentimento legal
        if (empty($dados['consentimento_legal'])) {
            $this->debugLog('[CHECKOUT] Consentimento legal nao aceito');
            $this->json(['error' => 'É necessário aceitar os termos para continuar'], 400);
            return;
        }

        if (!empty($usuario) && !empty($usuario['id'])) {
            try {
                $colsU = [];
                $stmtColsU = $this->usuarioModel->getConnection()->query('DESCRIBE usuarios');
                $colsU = $stmtColsU ? $stmtColsU->fetchAll(\PDO::FETCH_COLUMN) : [];
                $upd = [];
                if (is_array($colsU) && in_array('termos_aceitos_em', $colsU, true)) {
                    $upd['termos_aceitos_em'] = date('Y-m-d H:i:s');
                }
                if (is_array($colsU) && in_array('termos_aceitos_ip', $colsU, true)) {
                    $upd['termos_aceitos_ip'] = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
                }
                if (is_array($colsU) && in_array('termos_versao', $colsU, true)) {
                    $upd['termos_versao'] = '1.0';
                }
                if (!empty($upd)) {
                    $this->usuarioModel->update((int) $usuario['id'], $upd);
                }
            } catch (\Exception $e) {
            }
        }
        
        // Validar dados obrigatórios
        $erros = $this->validarDadosCheckout($dados);
        if (!empty($erros)) {
            $this->debugLog('[CHECKOUT] Erros de validacao: ' . implode(', ', $erros));
            $this->json(['error' => implode(', ', $erros)], 400);
            return;
        }
        
        // Obter carrinho novamente (DB quando logado, sessão como fallback)
        $carrinho = $this->getCarrinhoForCheckout($usuario);
        $this->debugLog('[CHECKOUT] Carrinho encontrado: ' . json_encode($carrinho));
        
        if (empty($carrinho)) {
            $this->debugLog('[CHECKOUT] Carrinho vazio');
            $this->json(['error' => 'Carrinho vazio'], 400);
            return;
        }

        // Se algum item (principalmente temporário da assessoria) expirou e foi removido do banco, bloquear checkout
        try {
            $db = \Config\Database::getConnection();

            $produtoPkCandidates = ['id'];
            try {
                $stCols = $db->query('DESCRIBE produtos');
                $cols = $stCols ? ($stCols->fetchAll(\PDO::FETCH_COLUMN) ?: []) : [];
                if (is_array($cols) && in_array('produto_id', $cols, true) && !in_array('produto_id', $produtoPkCandidates, true)) {
                    $produtoPkCandidates[] = 'produto_id';
                }
            } catch (\Throwable $e) {
            }

            $removedExpired = false;
            foreach ($carrinho as $k => $item) {
                $pid = $item['produto_id'] ?? null;
                if (empty($pid)) {
                    continue;
                }
                // Pular itens de pacote/fatura (produto_id virtual >= 999990)
                $tipoItem = $item['tipo_item'] ?? 'produto';
                if ($tipoItem === 'pacote_redirecionamento' || $tipoItem === 'fatura_adicional' || (int) $pid >= 999990) {
                    continue;
                }
                try {
                    $exists = false;
                    foreach ($produtoPkCandidates as $pkCol) {
                        $stmtP = $db->prepare('SELECT 1 FROM produtos WHERE ' . $pkCol . ' = ? LIMIT 1');
                        $stmtP->execute([(int) $pid]);
                        $exists = (bool) $stmtP->fetchColumn();
                        if ($exists) {
                            break;
                        }
                    }
                    if (!$exists) {
                        unset($_SESSION['carrinho'][$k]);
                        $removedExpired = true;
                    }
                } catch (\Exception $e) {
                }
            }

            if ($removedExpired) {
                $this->json([
                    'error' => 'Alguns itens do carrinho expiraram e foram removidos. Se eram itens da Assessoria, reprocessse o orçamento para gerar novos valores e produtos.'
                ], 400);
                return;
            }
        } catch (\Exception $e) {
        }

        // Revalidar disponibilidade do carrinho no momento da finalização (status/ativo/estoque)
        try {
            $itensIndisponiveis = $this->validarDisponibilidadeCarrinhoNoBanco((array) $carrinho);
            if (!empty($itensIndisponiveis)) {
                $this->json([
                    'error' => 'Alguns produtos do seu carrinho não estão mais disponíveis. Atualize o carrinho e tente novamente.',
                    'itens_indisponiveis' => $itensIndisponiveis,
                ], 400);
                return;
            }
        } catch (\Throwable $e) {
            $this->json([
                'error' => 'Não foi possível validar a disponibilidade do carrinho. Tente novamente.',
            ], 500);
            return;
        }

        // Validar: não pode misturar pacotes de redirecionamento com produtos do site (ativos)
        $temPacoteNoCheckout = false;
        $temProdutoNoCheckout = false;
        foreach ($carrinho as $cItemMix) {
            $tipoMix = $cItemMix['tipo_item'] ?? 'produto';
            $pidMix = (int) ($cItemMix['produto_id'] ?? 0);
            if ($tipoMix === 'pacote_redirecionamento' || $tipoMix === 'fatura_adicional' || $pidMix >= 999990) {
                $temPacoteNoCheckout = true;
            } else {
                $temProdutoNoCheckout = true;
            }
        }
        if ($temPacoteNoCheckout && $temProdutoNoCheckout) {
            $this->json([
                'error' => 'Não é possível finalizar pedidos com produtos do site e pacotes de redirecionamento juntos. Desative um dos tipos no carrinho.'
            ], 400);
            return;
        }

        // Validar: produtos de desapego só podem ser entregues nos Estados Unidos
        $paisCheckout = strtoupper(trim((string) ($dados['pais'] ?? 'BR')));
        if ($paisCheckout === '') $paisCheckout = 'BR';
        if ($paisCheckout !== 'US') {
            try {
                $dbDesapego = \Config\Database::getConnection();
                $colsDesapego = [];
                try { $stCD = $dbDesapego->query('DESCRIBE produtos'); $colsDesapego = $stCD ? ($stCD->fetchAll(\PDO::FETCH_COLUMN) ?: []) : []; } catch (\Throwable $e) { $colsDesapego = []; }

                if (in_array('desapego', $colsDesapego, true)) {
                    $temDesapego = false;
                    foreach ($carrinho as $cItemD) {
                        $pidD = (int) ($cItemD['produto_id'] ?? 0);
                        $tipoItemD = $cItemD['tipo_item'] ?? 'produto';
                        if ($tipoItemD !== 'produto' || $pidD <= 0 || $pidD >= 999990) continue;
                        try {
                            $stD = $dbDesapego->prepare('SELECT desapego FROM produtos WHERE id = ? LIMIT 1');
                            $stD->execute([$pidD]);
                            $isDesapego = (int) ($stD->fetchColumn() ?: 0);
                            if ($isDesapego === 1) {
                                $temDesapego = true;
                                break;
                            }
                        } catch (\Throwable $e) {}
                    }
                    if ($temDesapego) {
                        $this->json([
                            'error' => __('checkout.desapego_us_only', 'Seu carrinho contém produto(s) da seção Desapego Braziliana, que estão disponíveis exclusivamente para entrega nos Estados Unidos. Altere o país de entrega para EUA ou remova o(s) produto(s) de desapego do carrinho.')
                        ], 400);
                        return;
                    }
                }
            } catch (\Throwable $e) {
                // Se não conseguir validar, continua (coluna pode não existir ainda)
            }
        }

        // ─── Bloqueio de pagamento para os "demais países" ──────────────────
        // Regra comercial: para destinos fora dos Estados Unidos e do Brasil, o
        // pedido NÃO pode ser pago diretamente pelo checkout. O cliente deve ser
        // direcionado ao atendimento (WhatsApp) para conclusão manual, pois há
        // produtos com restrição de envio internacional (baterias, álcool, etc.).
        // Este bloqueio acontece ANTES de criar o pedido / gerar cobrança.
        $categoriaEnvioCheckout = $this->classificarPaisEnvio($paisCheckout);
        if ($categoriaEnvioCheckout === 'OTHER') {
            $itensAtendimento = [];
            foreach ($carrinho as $cItemW) {
                $itensAtendimento[] = [
                    'nome' => (string) ($cItemW['nome'] ?? ($cItemW['name'] ?? 'Produto')),
                    'quantidade' => (int) ($cItemW['quantidade'] ?? 1),
                    'preco' => (float) ($cItemW['preco_unitario'] ?? ($cItemW['price'] ?? ($cItemW['preco'] ?? 0))),
                    'subtotal' => (float) ($cItemW['subtotal'] ?? 0),
                ];
            }
            $whatsappUrl = $this->montarWhatsappAtendimento($itensAtendimento, $paisCheckout, null);
            $this->json([
                'error' => 'Para envios fora dos Estados Unidos e do Brasil, a compra é concluída manualmente pela nossa equipe após a verificação de que os produtos podem ser enviados para o seu país. Fale com o atendimento pelo WhatsApp para finalizar.',
                'atendimento_manual' => true,
                'whatsapp_url' => $whatsappUrl,
            ], 422);
            return;
        }

        // ─── Câmbio Real desativado no checkout (Configurações > Pagamentos) ─────
        // Em reais, PIX/cartão/Carnê (e o restante da carteira) seriam cobrados pelo
        // Câmbio Real. Com a opção ativa, o pagamento segue pelo WhatsApp e nenhuma
        // cobrança nem pedido é criado aqui. A tela já mostra o botão; isto protege o servidor.
        $moedaCheckoutCr = strtoupper(trim((string) ($dados['moeda'] ?? 'BRL')));
        if ($this->isCheckoutCambioRealViaWhatsapp()
            && $this->formaCheckoutUsaCambioReal((string) ($dados['forma_pagamento'] ?? ''), $moedaCheckoutCr, (string) ($dados['forma_pagamento_secundaria'] ?? ''))) {
            $this->json([
                'error' => 'Para pagar em reais com esta forma de pagamento, finalize pelo WhatsApp. Clique em "Pagar via WhatsApp".',
                'pagar_via_whatsapp' => true,
            ], 422);
            return;
        }

        // Validar valor mínimo de produtos (USD 5.00) — sempre em USD
        $subtotalCheckUsd = 0;
        $temPacoteRedirecionamento = false;
        $temProdutoNormal = false;
        $db = \Config\Database::getConnection();
        foreach ($carrinho as $cItem) {
            $pid = (int) ($cItem['produto_id'] ?? 0);
            $q = (int) ($cItem['quantidade'] ?? 1);
            if ($q < 1) $q = 1;

            // Itens de pacote: não contam para o mínimo de produtos
            $tipoItemCheck = $cItem['tipo_item'] ?? 'produto';
            if ($tipoItemCheck === 'pacote_redirecionamento' || $tipoItemCheck === 'fatura_adicional' || $pid >= 999990) {
                $temPacoteRedirecionamento = true;
                continue;
            }

            $temProdutoNormal = true;

            // Buscar preço original em USD direto do produto
            $precoUsd = 0;
            if ($pid > 0) {
                try {
                    $colsP = [];
                    try { $stC = $db->query('DESCRIBE produtos'); $colsP = $stC ? ($stC->fetchAll(\PDO::FETCH_COLUMN) ?: []) : []; } catch (\Throwable $e) { $colsP = []; }
                    $priceCol = 'price';
                    foreach (['price', 'valor', 'preco'] as $c) { if (in_array($c, $colsP, true)) { $priceCol = $c; break; } }
                    $stP = $db->prepare("SELECT {$priceCol} FROM produtos WHERE id = ? LIMIT 1");
                    $stP->execute([$pid]);
                    $precoUsd = (float) ($stP->fetchColumn() ?: 0);
                } catch (\Throwable $e) {
                    $precoUsd = (float) ($cItem['preco_unitario'] ?? $cItem['price'] ?? $cItem['preco'] ?? 0);
                }
            }
            if ($precoUsd <= 0) {
                $precoUsd = (float) ($cItem['preco_unitario'] ?? $cItem['price'] ?? $cItem['preco'] ?? 0);
            }
            $subtotalCheckUsd += $precoUsd * $q;
        }
        if ($subtotalCheckUsd < 5.00 && $temProdutoNormal) {
            $this->json([
                'error' => 'O valor mínimo de produtos para processamento é de $5.00 (USD). Seu subtotal atual é $' . number_format($subtotalCheckUsd, 2, '.', ',') . '.'
            ], 400);
            return;
        }
        
        try {
            // Obter usuário logado
            $usuario = $this->authService->getUsuarioLogado();
            $this->debugLog('[CHECKOUT] Usuario: ' . ($usuario ? $usuario['email'] : 'Nao logado'));
            
            // BARREIRA FINAL: revalidação obrigatória imediatamente antes de criar o pedido.
            // Garante que NENHUM pedido seja gerado com dados essenciais faltando ou CPF/CNPJ
            // inválido, mesmo que alguma validação anterior tenha sido contornada.
            $this->assertDadosPedidoCompletos($dados);

            // Criar pedido (idempotente)
            $this->debugLog('[CHECKOUT] Chamando criarPedido()...');
            $pedidoCreateResult = $this->criarPedido($dados, $carrinho, $usuario);
            $pedidoId = is_array($pedidoCreateResult) ? (int) ($pedidoCreateResult['pedido_id'] ?? 0) : (int) $pedidoCreateResult;
            $reused = is_array($pedidoCreateResult) ? (bool) ($pedidoCreateResult['reused'] ?? false) : false;
            $idemHash = is_array($pedidoCreateResult) ? (string) ($pedidoCreateResult['idem'] ?? '') : '';
            $this->debugLog('[CHECKOUT] Pedido retornado com ID: ' . $pedidoId . ' (reused=' . ($reused ? '1' : '0') . ')' . ($idemHash !== '' ? (' idem=' . $idemHash) : ''));
            
            if ($pedidoId) {
                // Se reaproveitou pedido e ele já tem itens, não repetir inserts
                $jaTemItens = $reused ? $this->pedidoJaTemItens($pedidoId) : false;
                if (!$reused || !$jaTemItens) {
                    // Salvar itens do pedido
                    $this->debugLog('[CHECKOUT] Salvando itens do pedido...');
                    $this->salvarItensPedido($pedidoId, $carrinho);
                    $this->debugLog('[CHECKOUT] Itens do pedido salvos');

                    // Salvar dados do cliente
                    $this->debugLog('[CHECKOUT] Salvando dados do cliente...');
                    $this->salvarDadosCliente($pedidoId, $dados, $usuario);
                    $this->debugLog('[CHECKOUT] Dados do cliente salvos');
                } else {
                    $this->debugLog('[CHECKOUT] Pedido reutilizado já possui itens; pulando salvarItensPedido/salvarDadosCliente');
                }

                // Persistir forma_pagamento no pedido (alguns schemas exibem isso no admin)
                try {
                    $dbFp = \Config\Database::getConnection();
                    $colsPed = [];
                    try {
                        $stmtColsPed = $dbFp->query('DESCRIBE pedidos');
                        $colsPed = $stmtColsPed->fetchAll(\PDO::FETCH_COLUMN);
                    } catch (\Exception $e) {
                    }

                    if (is_array($colsPed) && in_array('forma_pagamento', $colsPed, true)) {
                        $forma = (string) ($dados['forma_pagamento'] ?? '');
                        if ($forma !== '') {
                            $stmtUpdFp = $dbFp->prepare('UPDATE pedidos SET forma_pagamento = ? WHERE id = ?');
                            $stmtUpdFp->execute([$forma, $pedidoId]);
                        }
                    }
                } catch (\Exception $e) {
                }

                // Registrar pagamento + notificação apenas quando não reutilizado
                if (!$reused) {
                    // Registrar pagamento (status inicial)
                    $this->registrarPagamentoPedido($pedidoId, $dados);

                    // Notificar criação do pedido
                    try {
                        $this->pedidoModel->dispararEvento('novo_pedido', (int) $pedidoId);
                    } catch (\Exception $e) {
                    }
                } else {
                    $this->debugLog('[CHECKOUT] Pedido reutilizado; pulando registrarPagamentoPedido/dispararEvento');
                }

                // Processar pagamento
                // BRL: AppMax no backend
                // USD: Stripe Elements no frontend (não coletar dados de cartão aqui)
                $pedidoRowPay = [];
                try {
                    $dbPay = \Config\Database::getConnection();
                    $stmtPedidoPay = $dbPay->prepare('SELECT id, total, moeda, taxa_conversao, numero_pedido FROM pedidos WHERE id = ? LIMIT 1');
                    $stmtPedidoPay->execute([$pedidoId]);
                    $pedidoRowPay = $stmtPedidoPay->fetch(\PDO::FETCH_ASSOC) ?: [];
                } catch (\Exception $e) {
                    $pedidoRowPay = [];
                }

                $formaSelecionada = strtolower(trim((string) ($dados['forma_pagamento'] ?? '')));

                if (!$reused && $formaSelecionada === 'carteira') {
                    $moedaPedidoWallet = strtoupper(trim((string) ($dados['moeda'] ?? ($pedidoRowPay['moeda'] ?? 'BRL'))));
                    if (!in_array($moedaPedidoWallet, ['BRL', 'USD'], true)) {
                        $moedaPedidoWallet = strtoupper(trim((string) ($pedidoRowPay['moeda'] ?? 'BRL')));
                    }
                    if (!in_array($moedaPedidoWallet, ['BRL', 'USD'], true)) {
                        $moedaPedidoWallet = 'BRL';
                    }

                    // Garantir que o pedido reflita a moeda que será debitada na carteira
                    try {
                        $dbUpdCur = \Config\Database::getConnection();
                        $colsPedCur = [];
                        try {
                            $stColsPedCur = $dbUpdCur->query('DESCRIBE pedidos');
                            $colsPedCur = $stColsPedCur ? ($stColsPedCur->fetchAll(\PDO::FETCH_COLUMN) ?: []) : [];
                        } catch (\Exception $e) {
                            $colsPedCur = [];
                        }

                        $setCur = [];
                        $pCur = [];
                        if (is_array($colsPedCur) && in_array('moeda', $colsPedCur, true)) {
                            $setCur[] = 'moeda = ?';
                            $pCur[] = $moedaPedidoWallet;
                        }
                        if (is_array($colsPedCur) && in_array('taxa_conversao', $colsPedCur, true)) {
                            $setCur[] = 'taxa_conversao = COALESCE(taxa_conversao, 1)';
                        }
                        if (!empty($setCur)) {
                            $pCur[] = (int) $pedidoId;
                            $stUpdCur = $dbUpdCur->prepare('UPDATE pedidos SET ' . implode(', ', $setCur) . ' WHERE id = ?');
                            $stUpdCur->execute($pCur);
                        }
                    } catch (\Exception $e) {
                    }

                    // =====================================================
                    // PAGAMENTO PARCIAL VIA CARTEIRA
                    // =====================================================
                    // Suprimir qualquer output PHP que possa vazar antes do JSON
                    ob_start();

                    // 1. Buscar dados do pedido para calcular eligible amount
                    $pedidoDataWallet = [];
                    try {
                        $dbWallet = \Config\Database::getConnection();
                        $colsPedW = [];
                        try { $stColsW = $dbWallet->query('DESCRIBE pedidos'); $colsPedW = $stColsW ? ($stColsW->fetchAll(\PDO::FETCH_COLUMN) ?: []) : []; } catch (\Exception $e) { $colsPedW = []; }
                        $selW = ['id'];
                        foreach (['subtotal', 'subtotal_produtos', 'servicos', 'taxa_servico', 'impostos', 'valor_impostos', 'imposto_local', 'total', 'moeda'] as $c) {
                            if (in_array($c, $colsPedW, true)) $selW[] = $c;
                        }
                        $stPedW = $dbWallet->prepare('SELECT ' . implode(', ', array_unique($selW)) . ' FROM pedidos WHERE id = ? LIMIT 1');
                        $stPedW->execute([(int) $pedidoId]);
                        $pedidoDataWallet = $stPedW->fetch(\PDO::FETCH_ASSOC) ?: [];
                    } catch (\Exception $e) {
                        $pedidoDataWallet = [];
                    }

                    // Normalizar campos
                    if (!isset($pedidoDataWallet['subtotal_produtos']) && isset($pedidoDataWallet['subtotal'])) {
                        $pedidoDataWallet['subtotal_produtos'] = $pedidoDataWallet['subtotal'];
                    }
                    if (!isset($pedidoDataWallet['taxa_servico']) && isset($pedidoDataWallet['servicos'])) {
                        $pedidoDataWallet['taxa_servico'] = $pedidoDataWallet['servicos'];
                    }
                    if (!isset($pedidoDataWallet['impostos']) && isset($pedidoDataWallet['valor_impostos'])) {
                        $pedidoDataWallet['impostos'] = $pedidoDataWallet['valor_impostos'];
                    }

                    // 2. Calcular wallet eligible amount
                    $walletEligible = $this->calcularWalletEligibleAmount($pedidoDataWallet);

                    // Taxa de conversão USD->BRL (usada apenas se valores do pedido estão em USD)
                    $exchangeRateW = 1.0;
                    if ($moedaPedidoWallet === 'BRL') {
                        $exchangeRateW = \App\Core\ExchangeRate::getUsdToBrl();
                        
                        // Verificar se os valores do pedido já estão em BRL
                        // Se o pedido tem moeda=BRL, os valores no banco JÁ estão em BRL — não converter
                        $moedaPedidoBanco = strtoupper(trim((string) ($pedidoDataWallet['moeda'] ?? '')));
                        if ($moedaPedidoBanco === 'BRL' || $walletEligible > 500) {
                            // Valores já em BRL — não multiplicar pela taxa
                            // Heurística: se eligible > 500, provavelmente já está em BRL
                        } else {
                            // Valores em USD no banco — converter para BRL
                            $walletEligible = $walletEligible * $exchangeRateW;
                        }
                    }

                    // 3. Debitar carteira (parcial ou total do eligible)
                    $walletResult = $this->debitarCarteiraParaPedidoParcial(
                        (int) ($usuario['id'] ?? 0),
                        (int) $pedidoId,
                        $walletEligible,
                        $moedaPedidoWallet
                    );

                    if (empty($walletResult['success'])) {
                        ob_end_clean();
                        $this->json(['error' => $walletResult['error'] ?? 'Falha ao debitar carteira'], 400);
                        return;
                    }

                    $debitAmount = (float) ($walletResult['debit_amount'] ?? 0);

                    // 4. Calcular valor restante para gateway (separado por componente)
                    $subtotalProdutosRaw = (float) ($pedidoDataWallet['subtotal_produtos'] ?? 0);
                    $taxaServicoRaw = (float) ($pedidoDataWallet['taxa_servico'] ?? 0);
                    $impostosRaw = (float) ($pedidoDataWallet['impostos'] ?? 0);
                    $impostoLocalRaw = (float) ($pedidoDataWallet['imposto_local'] ?? 0);

                    // Verificar se valores do pedido já estão em BRL
                    $moedaPedidoBancoCheck = strtoupper(trim((string) ($pedidoDataWallet['moeda'] ?? '')));
                    $valoresJaEmBrl = ($moedaPedidoBancoCheck === 'BRL') || ($subtotalProdutosRaw + $taxaServicoRaw > 500);

                    // Converter para BRL apenas se valores estão em USD
                    if ($moedaPedidoWallet === 'BRL' && !$valoresJaEmBrl) {
                        $subtotalProdutosBrl = $subtotalProdutosRaw * $exchangeRateW;
                        $taxaServicoBrl = $taxaServicoRaw * $exchangeRateW;
                        $impostosBrl = $impostosRaw * $exchangeRateW;
                        $impostoLocalBrl = $impostoLocalRaw * $exchangeRateW;
                    } else {
                        // Valores já estão na moeda correta (BRL ou USD)
                        $subtotalProdutosBrl = $subtotalProdutosRaw;
                        $taxaServicoBrl = $taxaServicoRaw;
                        $impostosBrl = $impostosRaw;
                        $impostoLocalBrl = $impostoLocalRaw;
                    }

                    // Calcular quanto da carteira cobriu de cada componente
                    // A carteira cobre primeiro o subtotal de produtos, depois a taxa de serviço, depois impostos (se modo inclui impostos)
                    $modoCobertura = (string) ($this->getConfigValue('carteira_cobertura_modo', 'subtotal_taxa'));
                    $carteiraCobreImpostos = ($modoCobertura === 'subtotal_taxa_impostos');

                    $restanteDebit = $debitAmount;
                    $cobriuSubtotal = min($restanteDebit, $subtotalProdutosBrl);
                    $restanteDebit -= $cobriuSubtotal;
                    $cobriuTaxaServico = min($restanteDebit, $taxaServicoBrl);
                    $restanteDebit -= $cobriuTaxaServico;

                    // Se modo inclui impostos, a carteira também cobre impostos
                    $cobriuImpostos = 0.0;
                    $cobriuImpostoLocal = 0.0;
                    if ($carteiraCobreImpostos) {
                        $cobriuImpostos = min($restanteDebit, $impostosBrl);
                        $restanteDebit -= $cobriuImpostos;
                        $cobriuImpostoLocal = min($restanteDebit, $impostoLocalBrl);
                    }

                    // Valores não cobertos pela carteira
                    $uncoveredSubtotal = round(max(0.0, $subtotalProdutosBrl - $cobriuSubtotal), 2);
                    $uncoveredTaxaServico = round(max(0.0, $taxaServicoBrl - $cobriuTaxaServico), 2);
                    $uncoveredImpostos = $carteiraCobreImpostos ? round(max(0.0, $impostosBrl - $cobriuImpostos), 2) : round($impostosBrl, 2);
                    $uncoveredImpostoLocal = $carteiraCobreImpostos ? round(max(0.0, $impostoLocalBrl - $cobriuImpostoLocal), 2) : round($impostoLocalBrl, 2);

                    $gatewayCharge = $uncoveredSubtotal + $uncoveredTaxaServico + $uncoveredImpostos + $uncoveredImpostoLocal;
                    if ($gatewayCharge < 0.50) $gatewayCharge = 0.0;

                    // 5. Registrar split da carteira
                    $this->paymentService->registrarPedidoPagamentoSplit([
                        'pedido_id' => $pedidoId,
                        'componente' => 'carteira',
                        'gateway' => 'carteira',
                        'metodo' => 'carteira',
                        'moeda' => $moedaPedidoWallet,
                        'valor' => $debitAmount,
                        'status' => 'paid',
                        'payment_id' => 'WALLET_' . $pedidoId,
                    ]);

                    // 6. Cobrar gateway secundário (se gatewayCharge > 0)
                    if ($gatewayCharge > 0.50) {
                        $metodoSecundario = strtolower(trim((string) ($dados['forma_pagamento_secundaria'] ?? '')));

                        // Validação server-side: método secundário obrigatório
                        if ($metodoSecundario === '') {
                            ob_end_clean();
                            $this->reverterDebitoCarteira((int) ($usuario['id'] ?? 0), (int) $pedidoId, $debitAmount, $moedaPedidoWallet);
                            $this->json(['error' => 'Selecione uma forma de pagamento secundária para os impostos e diferença.'], 400);
                            return;
                        }

                        // Câmbio Real desativado no checkout: o restante não pode ser cobrado aqui.
                        // Devolver o saldo debitado e mandar o cliente para o WhatsApp.
                        if ($this->isCheckoutCambioRealViaWhatsapp() && strtoupper($moedaPedidoWallet) === 'BRL') {
                            ob_end_clean();
                            $this->reverterDebitoCarteira((int) ($usuario['id'] ?? 0), (int) $pedidoId, $debitAmount, $moedaPedidoWallet);
                            $this->json([
                                'error' => 'O saldo da carteira não cobre todo o pedido. Para pagar o restante em reais, finalize pelo WhatsApp. Clique em "Pagar via WhatsApp".',
                                'pagar_via_whatsapp' => true,
                            ], 422);
                            return;
                        }

                        // Mesclar dados do formulário com dados do usuário para o gateway
                        $usuarioParaGateway = array_merge($usuario ?? [], $dados ?? []);

                        // Buscar dados completos do usuário do banco (sessão pode ter dados incompletos)
                        try {
                            $uid = (int) ($usuario['id'] ?? 0);
                            if ($uid > 0) {
                                $dbUsr = \Config\Database::getConnection();
                                $stUsr = $dbUsr->prepare('SELECT * FROM usuarios WHERE id = ? LIMIT 1');
                                $stUsr->execute([$uid]);
                                $usrCompleto = $stUsr->fetch(\PDO::FETCH_ASSOC) ?: [];
                                if (!empty($usrCompleto)) {
                                    // Mesclar: dados do banco < dados da sessão < dados do formulário
                                    $usuarioParaGateway = array_merge($usrCompleto, $usuario ?? [], $dados ?? []);
                                }
                            }
                        } catch (\Exception $e) {}

                        // Garantir que birth_date esteja preenchido (Câmbio Real exige)
                        if (empty($usuarioParaGateway['birth_date'])) {
                            $usuarioParaGateway['birth_date'] = $usuarioParaGateway['data_nascimento'] ?? '';
                        }
                        // Garantir endereço a partir do endereço selecionado no checkout
                        if (empty($usuarioParaGateway['endereco']) || empty($usuarioParaGateway['cep'])) {
                            $endSel = (int) ($dados['endereco_selecionado'] ?? 0);
                            if ($endSel > 0) {
                                try {
                                    $addrRow = $this->enderecoModel->find($endSel);
                                    if (is_array($addrRow) && !empty($addrRow)) {
                                        if (empty($usuarioParaGateway['endereco'])) $usuarioParaGateway['endereco'] = $addrRow['endereco'] ?? ($addrRow['logradouro'] ?? '');
                                        if (empty($usuarioParaGateway['numero'])) $usuarioParaGateway['numero'] = $addrRow['numero'] ?? '';
                                        if (empty($usuarioParaGateway['bairro'])) $usuarioParaGateway['bairro'] = $addrRow['bairro'] ?? '';
                                        if (empty($usuarioParaGateway['cidade'])) $usuarioParaGateway['cidade'] = $addrRow['cidade'] ?? '';
                                        if (empty($usuarioParaGateway['estado'])) $usuarioParaGateway['estado'] = $addrRow['estado'] ?? '';
                                        if (empty($usuarioParaGateway['cep'])) $usuarioParaGateway['cep'] = $addrRow['cep'] ?? '';
                                    }
                                } catch (\Exception $e) {}
                            }
                        }
                        // Fallback: buscar primeiro endereço do usuário se ainda vazio
                        if (empty($usuarioParaGateway['endereco']) || empty($usuarioParaGateway['cep'])) {
                            try {
                                $uid = (int) ($usuario['id'] ?? 0);
                                if ($uid > 0) {
                                    $dbAddr = \Config\Database::getConnection();
                                    $stAddr = $dbAddr->prepare('SELECT * FROM enderecos WHERE usuario_id = ? ORDER BY id DESC LIMIT 1');
                                    $stAddr->execute([$uid]);
                                    $addrFallback = $stAddr->fetch(\PDO::FETCH_ASSOC) ?: [];
                                    if (!empty($addrFallback)) {
                                        if (empty($usuarioParaGateway['endereco'])) $usuarioParaGateway['endereco'] = $addrFallback['endereco'] ?? ($addrFallback['logradouro'] ?? '');
                                        if (empty($usuarioParaGateway['numero'])) $usuarioParaGateway['numero'] = $addrFallback['numero'] ?? '';
                                        if (empty($usuarioParaGateway['bairro'])) $usuarioParaGateway['bairro'] = $addrFallback['bairro'] ?? '';
                                        if (empty($usuarioParaGateway['cidade'])) $usuarioParaGateway['cidade'] = $addrFallback['cidade'] ?? '';
                                        if (empty($usuarioParaGateway['estado'])) $usuarioParaGateway['estado'] = $addrFallback['estado'] ?? '';
                                        if (empty($usuarioParaGateway['cep'])) $usuarioParaGateway['cep'] = $addrFallback['cep'] ?? '';
                                    }
                                }
                            } catch (\Exception $e) {}
                        }

                        $gwResult = $this->gerarCobrancaGatewayRestante(
                            (int) $pedidoId,
                            $gatewayCharge,
                            $moedaPedidoWallet,
                            $metodoSecundario,
                            $usuarioParaGateway,
                            $dados,
                            $uncoveredSubtotal,
                            $uncoveredTaxaServico,
                            $uncoveredImpostos,
                            $uncoveredImpostoLocal
                        );

                        if (empty($gwResult['success'])) {
                            // Rollback: reverter débito da carteira
                            ob_end_clean();
                            $this->reverterDebitoCarteira((int) ($usuario['id'] ?? 0), (int) $pedidoId, $debitAmount, $moedaPedidoWallet);
                            $errorMsg = $gwResult['error'] ?? 'Falha no pagamento do gateway';
                            $this->json(['error' => 'Falha no pagamento: ' . $errorMsg . '. Seu saldo foi restaurado.'], 400);
                            return;
                        }

                        // Para USD (Stripe), registrar split do gateway (BRL já registra internamente)
                        if ($moedaPedidoWallet !== 'BRL') {
                            $this->paymentService->registrarPedidoPagamentoSplit([
                                'pedido_id' => $pedidoId,
                                'componente' => 'taxa_gateway',
                                'gateway' => 'stripe',
                                'metodo' => $metodoSecundario,
                                'moeda' => $moedaPedidoWallet,
                                'valor' => $gatewayCharge,
                                'status' => $gwResult['status'] ?? 'pending',
                                'payment_id' => $gwResult['payment_id'] ?? '',
                            ]);
                        }
                    }

                    // 7. Atualizar status do pedido
                    ob_end_clean(); // Limpar qualquer output PHP capturado
                    $payResult = $walletResult;
                    $gateway = 'carteira';

                    // Se há gateway charge pendente, o pedido NÃO está totalmente pago
                    if ($gatewayCharge > 0.50) {
                        $payResult['status'] = 'PENDING';
                        unset($payResult['paid_at']);
                    }

                    $this->atualizarPagamentoNoPedido((int) $pedidoId, $payResult, $gateway);
                    $this->atualizarPagamentoNaTabelaPagamentos((int) $pedidoId, $payResult, $gateway);

                    // Se carteira cobriu tudo e não há gateway charge, pedido está PAID
                    try {
                        if ($gatewayCharge <= 0.50 && strtoupper((string) ($walletResult['status'] ?? '')) === 'PAID') {
                            // Forçar status PAID diretamente no banco
                            try {
                                $dbStatus = \Config\Database::getConnection();
                                $colsStatus = [];
                                try { $stC = $dbStatus->query('DESCRIBE pedidos'); $colsStatus = $stC ? ($stC->fetchAll(\PDO::FETCH_COLUMN) ?: []) : []; } catch (\Exception $e) {}
                                $setStatus = [];
                                $pStatus = [];
                                if (in_array('payment_status', $colsStatus, true)) { $setStatus[] = 'payment_status = ?'; $pStatus[] = 'PAID'; }
                                if (in_array('status', $colsStatus, true)) { $setStatus[] = 'status = ?'; $pStatus[] = 'pago'; }
                                if (in_array('pago_em', $colsStatus, true)) { $setStatus[] = 'pago_em = ?'; $pStatus[] = date('Y-m-d H:i:s'); }
                                if (!empty($setStatus)) {
                                    $pStatus[] = (int) $pedidoId;
                                    $stUpd = $dbStatus->prepare('UPDATE pedidos SET ' . implode(', ', $setStatus) . ' WHERE id = ?');
                                    $stUpd->execute($pStatus);
                                }
                            } catch (\Exception $e) {}

                            $this->paymentService->creditarCashbackClubePorPedidoPago((int) $pedidoId);
                        }
                    } catch (\Exception $e) {
                    }
                }

                // =====================================================
                // CARNÊ BRAZILIANA — Fluxo de pagamento parcelado
                // =====================================================
                if (!$reused && $formaSelecionada === 'carne_braziliana') {
                    try {
                        $carneService = new \App\Services\CarneService();

                        // Validar aceite dos termos
                        if (empty($dados['carne_termos_aceitos'])) {
                            throw new \Exception('Você precisa aceitar os termos do Carnê Braziliana.');
                        }

                        $qtdParcelas = (int) ($dados['carne_parcelas'] ?? 1);
                        if ($qtdParcelas < 1 || $qtdParcelas > 12) $qtdParcelas = 1;

                        // Separar valores: produtos vs taxas/impostos/serviços
                        // Usar a mesma taxa de conversão que o JS do checkout usa (CAMBIOREAL_RATE_BRL)
                        $subtotalProdutos = 0;
                        $totalTaxas = 0;
                        $totalPedido = 0;

                        try {
                            $dbCarneSep = \Config\Database::getConnection();

                            // Buscar taxa de conversão USD->BRL (mesma que o JS usa)
                            $taxaConv = 1.0;
                            try { $r = (float) $this->carrinhoModel->getTaxaConversao('BRL'); if ($r > 1.01) $taxaConv = $r; } catch (\Exception $e) {}
                            if ($taxaConv <= 1.01) {
                                try {
                                    $stTx = $dbCarneSep->prepare("SELECT valor FROM configuracoes_sistema WHERE chave = 'usd_brl_rate' LIMIT 1");
                                    $stTx->execute();
                                    $txVal = (float) str_replace(',', '.', (string) ($stTx->fetchColumn() ?: '0'));
                                    if ($txVal > 1.01) $taxaConv = $txVal;
                                } catch (\Exception $e) {}
                            }
                            if ($taxaConv <= 1.01) $taxaConv = \App\Core\ExchangeRate::getUsdToBrl();

                            // Fonte primária: valores do PEDIDO já salvo (mais confiável)
                            $subUsd = 0; $svcUsd = 0; $impUsd = 0; $freUsd = 0;
                            $colsPedSep = [];
                            try { $stColsSep = $dbCarneSep->query('DESCRIBE pedidos'); $colsPedSep = $stColsSep ? ($stColsSep->fetchAll(\PDO::FETCH_COLUMN) ?: []) : []; } catch (\Exception $e) {}
                            $selCols = ['id'];
                            foreach (['subtotal' => ['subtotal','subtotal_produtos'], 'servicos' => ['servicos','taxa_servico'], 'impostos' => ['impostos','valor_impostos'], 'frete' => ['frete','valor_frete']] as $alias => $candidates) {
                                foreach ($candidates as $c) { if (in_array($c, $colsPedSep, true)) { $selCols[] = $c . ' AS ' . $alias; break; } }
                            }
                            // Incluir moeda para saber se precisa converter
                            foreach (['moeda', 'currency'] as $mc) { if (in_array($mc, $colsPedSep, true)) { $selCols[] = $mc . ' AS moeda'; break; } }
                            $stPedSep = $dbCarneSep->prepare('SELECT ' . implode(', ', $selCols) . ' FROM pedidos WHERE id = ? LIMIT 1');
                            $stPedSep->execute([(int) $pedidoId]);
                            $pedSep = $stPedSep->fetch(\PDO::FETCH_ASSOC) ?: [];
                            $subUsd = (float) ($pedSep['subtotal'] ?? 0);
                            $svcUsd = (float) ($pedSep['servicos'] ?? 0);
                            $impUsd = (float) ($pedSep['impostos'] ?? 0);
                            $freUsd = (float) ($pedSep['frete'] ?? 0);

                            // CARNÊ: Recalcular subtotal usando preço CHEIO (sem promoção)
                            // Promoções não se aplicam ao carnê pois podem expirar durante o parcelamento
                            $carneUsouPrecoOriginal = false;
                            try {
                                $itensTable = 'pedido_itens';
                                $temPI = false;
                                try { $stChk = $dbCarneSep->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'pedido_itens'"); $stChk->execute(); $temPI = (int) $stChk->fetchColumn() > 0; } catch (\Exception $e) {}
                                if (!$temPI) {
                                    try { $stChk2 = $dbCarneSep->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'pedido_items'"); $stChk2->execute(); if ((int) $stChk2->fetchColumn() > 0) $itensTable = 'pedido_items'; } catch (\Exception $e) {}
                                }

                                $stItens = $dbCarneSep->prepare("SELECT produto_id, quantidade, preco_unitario FROM {$itensTable} WHERE pedido_id = ?");
                                $stItens->execute([(int) $pedidoId]);
                                $itensDoCarneRaw = $stItens->fetchAll(\PDO::FETCH_ASSOC) ?: [];

                                error_log("[CARNE] Recalcular preço: pedidoId={$pedidoId} itensTable={$itensTable} itensCount=" . count($itensDoCarneRaw));

                                if (!empty($itensDoCarneRaw)) {
                                    $subtotalOriginal = 0.0;
                                    $subtotalPromo = 0.0;
                                    foreach ($itensDoCarneRaw as $itCarne) {
                                        $pidCarne = (int) ($itCarne['produto_id'] ?? 0);
                                        $qtdCarne = (int) ($itCarne['quantidade'] ?? 1);
                                        $precoUsado = (float) ($itCarne['preco_unitario'] ?? 0);
                                        $subtotalPromo += $precoUsado * $qtdCarne;

                                        // Buscar preço cheio do produto (campo price)
                                        $precoOriginal = $precoUsado;
                                        if ($pidCarne > 0) {
                                            try {
                                                $stPreco = $dbCarneSep->prepare("SELECT price FROM produtos WHERE id = ? LIMIT 1");
                                                $stPreco->execute([$pidCarne]);
                                                $precoDb = (float) ($stPreco->fetchColumn() ?: 0);
                                                if ($precoDb > 0) {
                                                    $precoOriginal = $precoDb;
                                                }
                                            } catch (\Exception $e) {}
                                        }
                                        $subtotalOriginal += $precoOriginal * $qtdCarne;
                                    }

                                    error_log("[CARNE] Comparação preços: subtotalOriginal={$subtotalOriginal} subtotalPromo={$subtotalPromo} diff=" . ($subtotalOriginal - $subtotalPromo));

                                    // Se o preço original é maior que o promocional, usar o original
                                    if ($subtotalOriginal > $subtotalPromo + 0.01) {
                                        // Verificar moeda do pedido para saber se precisa converter
                                        $moedaPedidoCheck = strtoupper(trim((string) ($pedSep['moeda'] ?? ($pedSep['currency'] ?? 'USD'))));
                                        if ($moedaPedidoCheck === '' || $moedaPedidoCheck === 'BRL') {
                                            // Pedido está em BRL — converter preço USD para BRL
                                            $subUsd = round($subtotalOriginal * $taxaConv, 2);
                                        } else {
                                            // Pedido está em USD — usar direto
                                            $subUsd = $subtotalOriginal;
                                        }
                                        $carneUsouPrecoOriginal = true;
                                        error_log("[CARNE] Preço original usado: subtotalOriginal={$subtotalOriginal} (USD) moedaPedido={$moedaPedidoCheck} subUsd(ajustado)={$subUsd}");

                                        // Salvar flag indicando que este carnê usou preço original (sem promoção)
                                        try {
                                            $dbCarneSep->prepare("INSERT INTO pedido_meta (pedido_id, meta_key, meta_value) VALUES (?, 'carne_usou_preco_original', '1') ON DUPLICATE KEY UPDATE meta_value = '1'")
                                                ->execute([(int) $pedidoId]);
                                        } catch (\Exception $e) {}

                                        // Atualizar subtotal do pedido para o valor cheio em BRL
                                        try {
                                            $colSubtotal = in_array('subtotal', $colsPedSep, true) ? 'subtotal' : (in_array('subtotal_produtos', $colsPedSep, true) ? 'subtotal_produtos' : null);
                                            if ($colSubtotal) {
                                                $dbCarneSep->prepare("UPDATE pedidos SET {$colSubtotal} = ? WHERE id = ?")->execute([$subUsd, (int) $pedidoId]);
                                            }
                                        } catch (\Exception $e) {}

                                        // Atualizar preco_unitario dos itens para o preço cheio (USD)
                                        try {
                                            foreach ($itensDoCarneRaw as $itCarne) {
                                                $pidCarne = (int) ($itCarne['produto_id'] ?? 0);
                                                if ($pidCarne <= 0) continue;
                                                $stPreco2 = $dbCarneSep->prepare("SELECT price FROM produtos WHERE id = ? LIMIT 1");
                                                $stPreco2->execute([$pidCarne]);
                                                $precoDb2 = (float) ($stPreco2->fetchColumn() ?: 0);
                                                if ($precoDb2 > 0 && $precoDb2 > (float) ($itCarne['preco_unitario'] ?? 0) + 0.01) {
                                                    $dbCarneSep->prepare("UPDATE {$itensTable} SET preco_unitario = ?, subtotal = ? * quantidade WHERE pedido_id = ? AND produto_id = ?")
                                                        ->execute([$precoDb2, $precoDb2, (int) $pedidoId, $pidCarne]);
                                                }
                                            }
                                        } catch (\Exception $e) {
                                            error_log('[CARNE] Erro ao atualizar preços dos itens: ' . $e->getMessage());
                                        }

                                        // Atualizar o subtotal do pedido para refletir o preço cheio
                                    }
                                }
                            } catch (\Exception $e) {
                                error_log('[CARNE] Erro ao recalcular preço original: ' . $e->getMessage());
                            }

                            // Fallback: se o pedido não tem valores, tentar do carrinho
                            if ($subUsd <= 0) {
                                $uid = (int) ($usuario['id'] ?? 0);
                                if ($uid > 0) {
                                    try {
                                        $cart = $this->carrinhoModel->getOrCreateCarrinho($uid, null, 'BRL');
                                        $cartId = is_array($cart) ? (int) ($cart['id'] ?? 0) : (int) $cart;
                                        if ($cartId > 0) {
                                            $stCart = $dbCarneSep->prepare('SELECT subtotal_produtos, taxa_servico, valor_impostos, frete_manual FROM carrinhos WHERE id = ? LIMIT 1');
                                            $stCart->execute([$cartId]);
                                            $cartRow = $stCart->fetch(\PDO::FETCH_ASSOC) ?: [];
                                            $subUsd = (float) ($cartRow['subtotal_produtos'] ?? 0);
                                            $svcUsd = (float) ($cartRow['taxa_servico'] ?? 0);
                                            $impUsd = (float) ($cartRow['valor_impostos'] ?? 0);
                                            $freUsd = (float) ($cartRow['frete_manual'] ?? 0);
                                        }
                                    } catch (\Exception $e) {}
                                }
                            }

                            // Verificar moeda do pedido — se já é BRL, não converter
                            $moedaPedido = strtoupper(trim((string) ($pedSep['moeda'] ?? ($pedSep['currency'] ?? 'USD'))));
                            if ($moedaPedido === '' || $moedaPedido === 'BRL') {
                                // Valores já estão em BRL — usar diretamente sem multiplicar pela taxa
                                $subtotalProdutos = round($subUsd, 2); // na verdade já é BRL
                                $totalTaxas = round($svcUsd + $impUsd + $freUsd, 2);
                            } else {
                                // Converter USD -> BRL
                                $subtotalProdutos = round($subUsd * $taxaConv, 2);
                                $totalTaxas = round(($svcUsd + $impUsd + $freUsd) * $taxaConv, 2);
                            }
                            $totalPedido = round($subtotalProdutos + $totalTaxas, 2);

                            error_log("[CARNE] Valores: subUsd={$subUsd} svcUsd={$svcUsd} impUsd={$impUsd} freUsd={$freUsd} taxa={$taxaConv} moeda={$moedaPedido} => prodBrl={$subtotalProdutos} taxasBrl={$totalTaxas} totalBrl={$totalPedido}");

                        } catch (\Exception $e) {
                            error_log('[CARNE] Erro ao calcular valores: ' . $e->getMessage());
                            $totalPedido = (float) ($pedidoRowPay['total'] ?? 0);
                            $subtotalProdutos = $totalPedido;
                            $totalTaxas = 0;
                        }

                        if ($totalTaxas < 0) $totalTaxas = 0;
                        if ($subtotalProdutos <= 0) {
                            $subtotalProdutos = $totalPedido;
                            $totalTaxas = 0;
                        }

                        // SALVAR quantidade de parcelas ANTES de qualquer verificação (pra não perder se der erro)
                        try {
                            $dbMetaPre = \Config\Database::getConnection();
                            $dbMetaPre->exec("CREATE TABLE IF NOT EXISTS pedido_meta (
                                id INT AUTO_INCREMENT PRIMARY KEY,
                                pedido_id INT NOT NULL,
                                meta_key VARCHAR(100) NOT NULL,
                                meta_value TEXT,
                                INDEX idx_pedido_meta_pedido (pedido_id),
                                INDEX idx_pedido_meta_key (meta_key)
                            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
                            $stMetaPre = $dbMetaPre->prepare('INSERT INTO pedido_meta (pedido_id, meta_key, meta_value) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE meta_value = VALUES(meta_value)');
                            $stMetaPre->execute([(int) $pedidoId, 'carne_parcelas', (string) $qtdParcelas]);
                            $stMetaPre->execute([(int) $pedidoId, 'carne_subtotal_produtos', (string) $subtotalProdutos]);
                            $stMetaPre->execute([(int) $pedidoId, 'carne_total_taxas', (string) $totalTaxas]);
                            error_log("[CARNE] Meta salvo com sucesso: pedido={$pedidoId} parcelas={$qtdParcelas}");
                        } catch (\Exception $e) {
                            error_log('[CARNE] Erro ao salvar meta parcelas (pre): ' . $e->getMessage());
                        }

                        // Identificar cliente — tentar da sessão, depois do pedido
                        $clienteId = (int) ($usuario['id'] ?? 0);
                        if ($clienteId <= 0) {
                            // Fallback: buscar usuario_id do próprio pedido
                            try {
                                $stUsr = \Config\Database::getConnection()->prepare('SELECT usuario_id FROM pedidos WHERE id = ? LIMIT 1');
                                $stUsr->execute([(int) $pedidoId]);
                                $clienteId = (int) ($stUsr->fetchColumn() ?: 0);
                                error_log("[CARNE] clienteId obtido do pedido: {$clienteId}");
                            } catch (\Exception $e) {
                                error_log('[CARNE] Erro ao buscar usuario_id do pedido: ' . $e->getMessage());
                            }
                        }
                        if ($clienteId <= 0) {
                            error_log("[CARNE] FALHA ao criar carnê para pedido #{$pedidoId}: Usuário não identificado para criar o carnê. em " . __FILE__ . ':' . __LINE__);
                            throw new \Exception('Usuário não identificado para criar o carnê.');
                        }

                        error_log("[CARNE] Chamando criarCarne: pedido={$pedidoId} cliente={$clienteId} prodBrl={$subtotalProdutos} taxasBrl={$totalTaxas} parcelas={$qtdParcelas}");

                        // Se $usuario está vazio, buscar dados do cliente pelo ID
                        $clienteData = [];
                        if (!empty($usuario) && is_array($usuario)) {
                            $clienteData = $usuario;
                        } elseif ($clienteId > 0) {
                            try {
                                $stCli = \Config\Database::getConnection()->prepare('SELECT * FROM usuarios WHERE id = ? LIMIT 1');
                                $stCli->execute([$clienteId]);
                                $clienteData = $stCli->fetch(\PDO::FETCH_ASSOC) ?: [];
                            } catch (\Exception $e) {}
                        }

                        // Tentativa 1
                        $carneId = null;
                        $carneCriado = false;
                        try {
                            $carneId = $carneService->criarCarne(
                                (int) $pedidoId,
                                $clienteId,
                                $subtotalProdutos,
                                $totalTaxas,
                                $qtdParcelas,
                                [
                                    'nome' => $dados['nome'] ?? ($clienteData['nome'] ?? ($clienteData['name'] ?? '')),
                                    'email' => $dados['email'] ?? ($clienteData['email'] ?? ''),
                                    'documento' => $dados['documento'] ?? ($clienteData['documento'] ?? ($clienteData['cpf'] ?? '')),
                                    'data_nascimento' => $dados['data_nascimento'] ?? ($clienteData['data_nascimento'] ?? ''),
                                    'telefone' => $dados['telefone'] ?? ($clienteData['telefone'] ?? ($clienteData['phone'] ?? '')),
                                    'cep' => $dados['cep'] ?? '',
                                    'endereco' => $dados['endereco'] ?? '',
                                    'numero' => $dados['numero'] ?? '',
                                    'bairro' => $dados['bairro'] ?? '',
                                    'cidade' => $dados['cidade'] ?? '',
                                    'estado' => $dados['estado'] ?? '',
                                ]
                            );
                            $carneCriado = ($carneId > 0);
                        } catch (\Exception $e1) {
                            error_log('[CARNE] Tentativa 1 falhou para pedido #' . $pedidoId . ': ' . $e1->getMessage());
                            // Tentativa 2 (retry)
                            usleep(500000); // 500ms
                            try {
                                $carneId = $carneService->criarCarne(
                                    (int) $pedidoId,
                                    $clienteId,
                                    $subtotalProdutos,
                                    $totalTaxas,
                                    $qtdParcelas,
                                    [
                                        'nome' => $dados['nome'] ?? ($clienteData['nome'] ?? ($clienteData['name'] ?? '')),
                                        'email' => $dados['email'] ?? ($clienteData['email'] ?? ''),
                                        'documento' => $dados['documento'] ?? ($clienteData['documento'] ?? ($clienteData['cpf'] ?? '')),
                                        'data_nascimento' => $dados['data_nascimento'] ?? ($clienteData['data_nascimento'] ?? ''),
                                        'telefone' => $dados['telefone'] ?? ($clienteData['telefone'] ?? ($clienteData['phone'] ?? '')),
                                        'cep' => $dados['cep'] ?? '',
                                        'endereco' => $dados['endereco'] ?? '',
                                        'numero' => $dados['numero'] ?? '',
                                        'bairro' => $dados['bairro'] ?? '',
                                        'cidade' => $dados['cidade'] ?? '',
                                        'estado' => $dados['estado'] ?? '',
                                    ]
                                );
                                $carneCriado = ($carneId > 0);
                                error_log('[CARNE] Tentativa 2 SUCESSO para pedido #' . $pedidoId . ' carneId=' . $carneId);
                            } catch (\Exception $e2) {
                                error_log('[CARNE] Tentativa 2 também falhou para pedido #' . $pedidoId . ': ' . $e2->getMessage());
                                throw new \Exception('Erro ao criar Carnê (2 tentativas): ' . $e2->getMessage());
                            }
                        }

                        if (!$carneCriado || !$carneId) {
                            throw new \Exception('Carnê não foi criado (ID inválido).');
                        }

                        // Atualizar status do pedido para indicar carnê
                        try {
                            $dbCarne = \Config\Database::getConnection();
                            $colsPedCarne = [];
                            try { $stC = $dbCarne->query('DESCRIBE pedidos'); $colsPedCarne = $stC ? ($stC->fetchAll(\PDO::FETCH_COLUMN) ?: []) : []; } catch (\Exception $e) {}

                            $setCarne = ['status = ?'];
                            $pCarne = ['carne_pagando'];

                            if (in_array('forma_pagamento', $colsPedCarne, true)) {
                                $setCarne[] = 'forma_pagamento = ?';
                                $pCarne[] = 'carne_braziliana';
                            }

                            $pCarne[] = (int) $pedidoId;
                            $stUpdCarne = $dbCarne->prepare('UPDATE pedidos SET ' . implode(', ', $setCarne) . ' WHERE id = ?');
                            $stUpdCarne->execute($pCarne);
                        } catch (\Exception $e) {}

                        // Guardar o carneId na sessão para o redirect
                        $_SESSION['carne_id_criado'] = $carneId;

                    } catch (\Exception $e) {
                        error_log('[CARNE] FALHA ao criar carnê para pedido #' . ($pedidoId ?? '?') . ': ' . $e->getMessage() . ' em ' . $e->getFile() . ':' . $e->getLine());
                        throw new \Exception('Erro ao criar Carnê: ' . $e->getMessage());
                    }
                }

                $moedaPedidoPay = strtoupper(trim((string) ($pedidoRowPay['moeda'] ?? 'BRL')));
                if ($moedaPedidoPay === '') {
                    $moedaPedidoPay = 'BRL';
                }
                $paisEntregaCheckout = strtoupper(trim((string) ($dados['pais'] ?? 'BR')));
                if ($paisEntregaCheckout === '') $paisEntregaCheckout = 'BR';

                // Split (Câmbio Real + AppMax) quando moeda é BRL; Stripe quando USD
                $useSplit = ($moedaPedidoPay === 'BRL');
                $shouldTrySplit = ($formaSelecionada !== 'carteira' && $formaSelecionada !== 'carne_braziliana' && $useSplit && in_array($formaSelecionada, ['pix', 'boleto', 'cartao_credito', 'cartao_debito'], true));
                // Se o pedido foi reutilizado, ainda assim tentar gerar split caso ainda não exista split persistido.
                if ($shouldTrySplit && $reused) {
                    $shouldTrySplit = !$this->pedidoJaTemSplitPagamentos((int) $pedidoId);
                }

                $pickNonEmpty = static function(...$vals): string {
                    foreach ($vals as $v) {
                        $s = trim((string) ($v ?? ''));
                        if ($s !== '') return $s;
                    }
                    return '';
                };

                if ($shouldTrySplit) {
                    try {
                        // Split BRL:
                        // - produto via Câmbio Real (link hospedado)
                        // - taxa de serviço + impostos via AppMax
                        if (in_array($formaSelecionada, ['pix', 'boleto', 'cartao_credito', 'cartao_debito'], true)) {
                            $pedidoNorm = [];
                            try {
                                $pedidoNorm = $this->pedidoModel->getComDetalhes((int) $pedidoId);
                            } catch (\Exception $e) {
                                $pedidoNorm = [];
                            }

                            $totalBrl = (float) (($pedidoNorm['total'] ?? null) !== null ? $pedidoNorm['total'] : ($pedidoRowPay['total'] ?? 0));
                            $taxaServico = (float) ($pedidoNorm['taxa_servico'] ?? 0);
                            if ($taxaServico < 0) $taxaServico = 0.0;
                            $valorImposto = 0.0;
                            try {
                                $colsPed = [];
                                $dbCols = \Config\Database::getConnection();
                                $stCols = $dbCols->query('DESCRIBE pedidos');
                                $colsPed = $stCols ? ($stCols->fetchAll(\PDO::FETCH_COLUMN) ?: []) : [];
                                $colImp = '';
                                if (is_array($colsPed)) {
                                    foreach (['valor_impostos', 'impostos'] as $c) {
                                        if (in_array($c, $colsPed, true)) {
                                            $colImp = $c;
                                            break;
                                        }
                                    }
                                }
                                if ($colImp !== '') {
                                    $stImp = $dbCols->prepare('SELECT ' . $colImp . ' AS impostos FROM pedidos WHERE id = ? LIMIT 1');
                                    $stImp->execute([(int) $pedidoId]);
                                    $rowImp = $stImp->fetch(\PDO::FETCH_ASSOC) ?: [];
                                    $valorImposto = (float) ($rowImp['impostos'] ?? 0);
                                }
                            } catch (\Exception $e) {
                                $valorImposto = 0.0;
                            }
                            if ($valorImposto < 0) $valorImposto = 0.0;
                            $valorImposto = round((float) $valorImposto, 2);

                            // Incluir imposto local do grupo de compras no valor enviado ao AppMax
                            $valorImpostoLocal = 0.0;
                            try {
                                if (is_array($colsPed) && in_array('imposto_local', $colsPed, true)) {
                                    $stImpLocal = $dbCols->prepare('SELECT imposto_local FROM pedidos WHERE id = ? LIMIT 1');
                                    $stImpLocal->execute([(int) $pedidoId]);
                                    $valorImpostoLocal = (float) ($stImpLocal->fetchColumn() ?: 0);
                                }
                            } catch (\Exception $e) {
                                $valorImpostoLocal = 0.0;
                            }
                            if ($valorImpostoLocal < 0) $valorImpostoLocal = 0.0;
                            $valorImpostoLocal = round((float) $valorImpostoLocal, 2);

                            // Tenta obter subtotal real dos produtos (sem taxa/impostos), pois em alguns cenários
                            // o campo 'total' do pedido pode já ser o subtotal, e subtrair taxa/impostos gera valor menor.
                            $subtotalProdutos = 0.0;
                            $hasSubtotalProdutos = false;
                            try {
                                foreach (['subtotal', 'subtotal_produtos', 'valor_produtos', 'total_produtos'] as $k) {
                                    if (!$hasSubtotalProdutos && array_key_exists($k, $pedidoNorm) && $pedidoNorm[$k] !== null) {
                                        $v = (float) $pedidoNorm[$k];
                                        if ($v > 0) {
                                            $subtotalProdutos = $v;
                                            $hasSubtotalProdutos = true;
                                        }
                                    }
                                }
                            } catch (\Exception $e) {
                                $hasSubtotalProdutos = false;
                            }

                            if (!$hasSubtotalProdutos) {
                                try {
                                    $dbItens = \Config\Database::getConnection();
                                    $itensTable = '';
                                    $stmtT = $dbItens->query("SHOW TABLES LIKE 'pedido_itens'");
                                    $has1 = $stmtT ? ((int) $stmtT->fetchColumn() > 0) : false;
                                    if ($has1) {
                                        $itensTable = 'pedido_itens';
                                    } else {
                                        $stmtT2 = $dbItens->query("SHOW TABLES LIKE 'pedido_items'");
                                        $has2 = $stmtT2 ? ((int) $stmtT2->fetchColumn() > 0) : false;
                                        if ($has2) {
                                            $itensTable = 'pedido_items';
                                        }
                                    }

                                    if ($itensTable !== '') {
                                        $cols = [];
                                        $stColsItens = $dbItens->query('DESCRIBE ' . $itensTable);
                                        $cols = $stColsItens ? ($stColsItens->fetchAll(\PDO::FETCH_COLUMN) ?: []) : [];

                                        $colPedidoId = in_array('pedido_id', $cols, true) ? 'pedido_id' : '';
                                        $colQtd = '';
                                        foreach (['quantidade', 'qty', 'qtd'] as $c) {
                                            if ($colQtd === '' && in_array($c, $cols, true)) {
                                                $colQtd = $c;
                                            }
                                        }
                                        $colValor = '';
                                        foreach (['valor', 'preco', 'preco_unitario', 'price', 'unit_price'] as $c) {
                                            if ($colValor === '' && in_array($c, $cols, true)) {
                                                $colValor = $c;
                                            }
                                        }

                                        if ($colPedidoId !== '' && $colQtd !== '' && $colValor !== '') {
                                            $stSum = $dbItens->prepare('SELECT SUM(COALESCE(' . $colValor . ',0) * COALESCE(' . $colQtd . ',0)) AS subtotal FROM ' . $itensTable . ' WHERE ' . $colPedidoId . ' = ?');
                                            $stSum->execute([(int) $pedidoId]);
                                            $sv = $stSum->fetchColumn();
                                            $subtotalProdutos = (float) ($sv ?: 0);
                                            if ($subtotalProdutos > 0) {
                                                $hasSubtotalProdutos = true;
                                            }
                                        }
                                    }
                                } catch (\Exception $e) {
                                    $hasSubtotalProdutos = false;
                                }
                            }

                            if ($hasSubtotalProdutos) {
                                $valorProduto = round(max(0.0, $subtotalProdutos), 2);
                            } else {
                                $valorProduto = round(max(0.0, $totalBrl - $taxaServico - $valorImposto), 2);
                            }

                            // Cupom: descontar do valor do produto (nunca da taxa/imposto).
                            // IMPORTANTE: $valorProduto pode estar em USD (vindo da soma dos
                            // pedido_itens) enquanto pedidos.desconto está na moeda do pedido (ex: BRL).
                            // Para evitar erro de moeda, aplicamos o desconto de forma PROPORCIONAL:
                            // calculamos a fração (desconto / subtotal do pedido) — que é adimensional —
                            // e aplicamos essa fração ao $valorProduto, seja qual for a moeda dele.
                            // Fração de desconto do cupom (0 a 1) sobre o valor do produto.
                            // Fica disponível para aplicar também no $amountUsd do PIX mais abaixo.
                            $fracaoDescontoProduto = 0.0;
                            try {
                                $dbDesc = \Config\Database::getConnection();
                                $stDesc = $dbDesc->prepare('SELECT desconto, subtotal FROM pedidos WHERE id = ? LIMIT 1');
                                $stDesc->execute([(int) $pedidoId]);
                                $rowDesc = $stDesc->fetch(\PDO::FETCH_ASSOC) ?: [];
                                $descontoPedido = (float) ($rowDesc['desconto'] ?? 0);
                                $subtotalPedido = (float) ($rowDesc['subtotal'] ?? 0);

                                if ($descontoPedido > 0 && $valorProduto > 0) {
                                    if ($subtotalPedido > 0) {
                                        // Fração de desconto sobre o subtotal (mesma moeda -> adimensional).
                                        $fracaoDescontoProduto = min(1.0, $descontoPedido / $subtotalPedido);
                                        $descontoNaBase = round($valorProduto * $fracaoDescontoProduto, 2);
                                    } else {
                                        // Fallback: subtrai direto (com teto no próprio valorProduto).
                                        $descontoNaBase = min($descontoPedido, $valorProduto);
                                        $fracaoDescontoProduto = $valorProduto > 0 ? min(1.0, $descontoNaBase / $valorProduto) : 0.0;
                                    }
                                    $valorProduto = round(max(0.0, $valorProduto - $descontoNaBase), 2);
                                    $this->debugLog('[SPLIT] Desconto de cupom (proporcional) aplicado ao produto: -' . $descontoNaBase . ' => ' . $valorProduto);
                                }
                            } catch (\Throwable $e) {}

                            $valorTaxa = round(max(0.0, $taxaServico), 2);
                            $valorAppmax = round(max(0.0, $valorTaxa + $valorImposto + $valorImpostoLocal), 2);

                            // Quando moeda é USD, converter valores do AppMax para BRL (AppMax só aceita BRL)
                            $splitTaxaConversao = 1.0;
                            if ($moedaPedidoPay === 'USD') {
                                // Taxa central (Configurações > Sistema > Taxa de conversão USD → BRL)
                                try {
                                    $txSplit = (float) \App\Core\ExchangeRate::getUsdToBrl();
                                    if ($txSplit > 1.01) {
                                        $splitTaxaConversao = $txSplit;
                                    }
                                } catch (\Throwable $e) {}

                                // Converter taxa/impostos para BRL para o AppMax
                                $valorTaxa = round($valorTaxa * $splitTaxaConversao, 2);
                                $valorImposto = round($valorImposto * $splitTaxaConversao, 2);
                                $valorImpostoLocal = round($valorImpostoLocal * $splitTaxaConversao, 2);
                                $valorAppmax = round(max(0.0, $valorTaxa + $valorImposto + $valorImpostoLocal), 2);
                            }

                            if ($valorProduto <= 0 && $valorAppmax <= 0) {
                                throw new \Exception('Valores inválidos para split');
                            }

                            $descricaoProduto = 'Pedido #' . (string) ($pedidoRowPay['numero_pedido'] ?? $pedidoId) . ' (produtos)';
                            $descricaoTaxa = 'Pedido #' . (string) ($pedidoRowPay['numero_pedido'] ?? $pedidoId) . ' (taxas e impostos)';
                            $payer = [];
                            $payerEmail = '';
                            try {
                                $payerEmail = $pickNonEmpty(
                                    $dados['email'] ?? '',
                                    $pedidoRowPay['cliente_email'] ?? '',
                                    $pedidoRowPay['email'] ?? '',
                                    $pedidoRowPay['customer_email'] ?? '',
                                    $usuario['email'] ?? ''
                                );
                            } catch (\Throwable $e) {
                                $payerEmail = '';
                            }
                            if ($payerEmail !== '') {
                                $payer['email'] = $payerEmail;
                            }

                            $cr = null;
                            if ($valorProduto > 0) {
                                if ($formaSelecionada === 'pix') {
                                    // Calcular subtotal original em USD diretamente dos itens do pedido
                                    // Os preços dos produtos são originalmente em USD; o pedido BRL é apenas a conversão.
                                    $subtotalUsdOriginal = 0.0;
                                    try {
                                        $dbUsd = \Config\Database::getConnection();
                                        $itensTableUsd = '';
                                        if ($this->tableExists('pedido_itens')) {
                                            $itensTableUsd = 'pedido_itens';
                                        } elseif ($this->tableExists('pedido_items')) {
                                            $itensTableUsd = 'pedido_items';
                                        }
                                        if ($itensTableUsd !== '') {
                                            $colsIt = [];
                                            $stColsIt = $dbUsd->query('DESCRIBE ' . $itensTableUsd);
                                            $colsIt = $stColsIt ? ($stColsIt->fetchAll(\PDO::FETCH_COLUMN) ?: []) : [];

                                            // Tentar pegar preco_unitario_usd ou price_usd (preço original USD)
                                            $colPrecoUsd = '';
                                            foreach (['preco_unitario_usd', 'price_usd', 'valor_usd', 'unit_price_usd'] as $c) {
                                                if (in_array($c, $colsIt, true)) { $colPrecoUsd = $c; break; }
                                            }

                                            $colPedId = in_array('pedido_id', $colsIt, true) ? 'pedido_id' : '';
                                            $colQtdIt = '';
                                            foreach (['quantidade', 'qty', 'qtd'] as $c) {
                                                if (in_array($c, $colsIt, true)) { $colQtdIt = $c; break; }
                                            }

                                            if ($colPrecoUsd !== '' && $colPedId !== '' && $colQtdIt !== '') {
                                                $stUsd = $dbUsd->prepare('SELECT SUM(COALESCE(' . $colPrecoUsd . ',0) * COALESCE(' . $colQtdIt . ',0)) AS subtotal_usd FROM ' . $itensTableUsd . ' WHERE ' . $colPedId . ' = ?');
                                                $stUsd->execute([(int) $pedidoId]);
                                                $subtotalUsdOriginal = (float) ($stUsd->fetchColumn() ?: 0);
                                            }

                                            // Fallback: buscar preço USD do produto na tabela produtos
                                            if ($subtotalUsdOriginal <= 0 && $colPedId !== '' && $colQtdIt !== '') {
                                                $colProdId = '';
                                                foreach (['produto_id', 'product_id'] as $c) {
                                                    if (in_array($c, $colsIt, true)) { $colProdId = $c; break; }
                                                }
                                                if ($colProdId !== '') {
                                                    $stItens = $dbUsd->prepare('SELECT ' . $colProdId . ' AS pid, ' . $colQtdIt . ' AS qtd FROM ' . $itensTableUsd . ' WHERE ' . $colPedId . ' = ?');
                                                    $stItens->execute([(int) $pedidoId]);
                                                    $itensRows = $stItens->fetchAll(\PDO::FETCH_ASSOC) ?: [];

                                                    $colsProd = [];
                                                    try {
                                                        $stColsProd = $dbUsd->query('DESCRIBE produtos');
                                                        $colsProd = $stColsProd ? ($stColsProd->fetchAll(\PDO::FETCH_COLUMN) ?: []) : [];
                                                    } catch (\Exception $e) { $colsProd = []; }

                                                    $colPrice = '';
                                                    foreach (['price', 'valor', 'preco'] as $c) {
                                                        if (in_array($c, $colsProd, true)) { $colPrice = $c; break; }
                                                    }

                                                    if ($colPrice !== '' && !empty($itensRows)) {
                                                        foreach ($itensRows as $itRow) {
                                                            $pid = (int) ($itRow['pid'] ?? 0);
                                                            $qtd = (int) ($itRow['qtd'] ?? 1);
                                                            if ($pid <= 0) continue;
                                                            try {
                                                                $stP = $dbUsd->prepare('SELECT ' . $colPrice . ' AS preco FROM produtos WHERE id = ? LIMIT 1');
                                                                $stP->execute([$pid]);
                                                                $precoUsd = (float) ($stP->fetchColumn() ?: 0);
                                                                $subtotalUsdOriginal += $precoUsd * $qtd;
                                                            } catch (\Exception $e) {}
                                                        }
                                                    }
                                                }
                                            }
                                        }
                                    } catch (\Exception $e) {
                                        $subtotalUsdOriginal = 0.0;
                                    }

                                    // Se conseguiu o subtotal original em USD, usar ele; senão, converter BRL → USD pela taxa do sistema
                                    if ($subtotalUsdOriginal > 0) {
                                        $amountUsd = round($subtotalUsdOriginal, 2);
                                    } elseif ($moedaPedidoPay === 'USD') {
                                        // Pedido já está em USD, usar valorProduto direto
                                        $amountUsd = round((float) $valorProduto, 2);
                                    } else {
                                        $tx = (float) ($pedidoRowPay['taxa_conversao'] ?? 0);
                                        if ($tx <= 1.01) {
                                            try {
                                                $dbTx = \Config\Database::getConnection();
                                                $stTx = $dbTx->prepare("SELECT taxa_conversao FROM configuracoes_moeda WHERE moeda_origem = 'USD' AND moeda_destino = 'BRL' ORDER BY id DESC LIMIT 1");
                                                $stTx->execute();
                                                $v = (string) ($stTx->fetchColumn() ?: '0');
                                                $tx2 = (float) str_replace(',', '.', $v);
                                                if ($tx2 > 1.01) {
                                                    $tx = $tx2;
                                                }
                                            } catch (\Exception $e) {
                                            }
                                        }
                                        if ($tx <= 0) {
                                            $tx = 1.0;
                                        }
                                        $amountUsd = round(((float) $valorProduto) / (float) $tx, 2);
                                    }

                                    // Aplicar o desconto do cupom também ao valor em USD do PIX.
                                    // O $amountUsd é recalculado a partir dos itens (valor cheio), então
                                    // precisa receber a mesma fração de desconto aplicada ao produto.
                                    if (isset($fracaoDescontoProduto) && $fracaoDescontoProduto > 0 && $amountUsd > 0) {
                                        $amountUsd = round($amountUsd * (1 - $fracaoDescontoProduto), 2);
                                        $this->debugLog('[SPLIT][PIX] amountUsd com desconto de cupom: ' . $amountUsd);
                                    }

                                    if ($amountUsd <= 0) {
                                        throw new \Exception('Valor inválido para Câmbio Real (USD)');
                                    }

                                    $client = [
                                        'name' => (string) $pickNonEmpty($dados['nome'] ?? '', $pedidoRowPay['cliente_nome'] ?? '', $usuario['nome'] ?? '', 'Cliente'),
                                        'email' => (string) $pickNonEmpty($dados['email'] ?? '', $pedidoRowPay['cliente_email'] ?? '', $pedidoRowPay['email'] ?? '', $pedidoRowPay['customer_email'] ?? '', $usuario['email'] ?? ''),
                                        'document' => (string) $pickNonEmpty($dados['documento'] ?? '', $pedidoRowPay['cliente_documento'] ?? '', $pedidoRowPay['documento'] ?? '', $usuario['documento'] ?? ''),
                                        'birth_date' => (string) $pickNonEmpty($dados['data_nascimento'] ?? '', $usuario['data_nascimento'] ?? ''),
                                        'phone' => (string) $pickNonEmpty($dados['telefone'] ?? '', $pedidoRowPay['cliente_telefone'] ?? '', $usuario['telefone'] ?? '', $usuario['celular'] ?? ''),
                                        'ip' => (string) ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'),
                                        'address' => [
                                            'state' => (string) ($dados['estado'] ?? ''),
                                            'city' => (string) ($dados['cidade'] ?? ''),
                                            'zip_code' => (string) ($dados['cep'] ?? ''),
                                            'district' => (string) ($dados['bairro'] ?? ''),
                                            'street' => (string) ($dados['endereco'] ?? ''),
                                            'number' => (string) ($dados['numero'] ?? ''),
                                        ],
                                    ];

                                    $cr = $this->paymentService->createCambioRealPixPaymentProduto((int) $pedidoId, (float) $amountUsd, (float) $valorProduto, (string) $descricaoProduto, $client);
                                    if (empty($cr['success'])) {
                                        throw new \Exception((string) ($cr['error'] ?? 'Falha ao gerar PIX Câmbio Real (produto)'));
                                    }
                                } elseif ($formaSelecionada === 'boleto') {
                                    $client = [
                                        'name' => (string) ($dados['nome'] ?? ($usuario['nome'] ?? 'Cliente')),
                                        'email' => (string) ($dados['email'] ?? ($usuario['email'] ?? '')),
                                        'document' => (string) ($dados['documento'] ?? ($usuario['documento'] ?? '')),
                                        'birth_date' => (string) ($dados['data_nascimento'] ?? ($usuario['data_nascimento'] ?? '')),
                                        'phone' => (string) ($dados['telefone'] ?? ($usuario['telefone'] ?? ($usuario['celular'] ?? ''))),
                                        'ip' => (string) ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'),
                                        'address' => [
                                            'state' => (string) ($dados['estado'] ?? ''),
                                            'city' => (string) ($dados['cidade'] ?? ''),
                                            'zip_code' => (string) ($dados['cep'] ?? ''),
                                            'district' => (string) ($dados['bairro'] ?? ''),
                                            'street' => (string) ($dados['endereco'] ?? ''),
                                            'number' => (string) ($dados['numero'] ?? ''),
                                        ],
                                    ];
                                    $cr = $this->paymentService->createCambioRealDirectPaymentProdutoBoleto((int) $pedidoId, (float) $valorProduto, (string) $descricaoProduto, $client);
                                    if (empty($cr['success'])) {
                                        throw new \Exception((string) ($cr['error'] ?? 'Falha ao gerar boleto Câmbio Real (produto)'));
                                    }
                                } else {
                                    $token = (string) ($dados['cambioreal_card_token'] ?? '');
                                    $brand = (string) ($dados['cambioreal_card_brand'] ?? '');
                                    $bin = (string) ($dados['cambioreal_card_bin'] ?? '');
                                    $dfpId = (string) ($dados['cambioreal_card_dfp_id'] ?? '');
                                    $cardType = (string) ($dados['cambioreal_card_type'] ?? 'credit');

                                    $tx = (float) ($pedidoRowPay['taxa_conversao'] ?? 0);
                                    if ($tx <= 1.01) {
                                        try {
                                            $dbTx = \Config\Database::getConnection();
                                            $stTx = $dbTx->prepare("SELECT taxa_conversao FROM configuracoes_moeda WHERE moeda_origem = 'USD' AND moeda_destino = 'BRL' ORDER BY id DESC LIMIT 1");
                                            $stTx->execute();
                                            $v = (string) ($stTx->fetchColumn() ?: '0');
                                            $tx2 = (float) str_replace(',', '.', $v);
                                            if ($tx2 > 1.01) {
                                                $tx = $tx2;
                                            }
                                        } catch (\Exception $e) {
                                        }
                                    }
                                    if ($tx <= 0) {
                                        $tx = 1.0;
                                    }

                                    $amountUsd = round(((float) $valorProduto) / (float) $tx, 2);
                                    if ($amountUsd <= 0) {
                                        throw new \Exception('Valor inválido para Câmbio Real (USD)');
                                    }

                                    $client = [
                                        'name' => (string) ($dados['nome'] ?? ($usuario['nome'] ?? 'Cliente')),
                                        'email' => (string) ($dados['email'] ?? ($usuario['email'] ?? '')),
                                        'document' => (string) ($dados['documento'] ?? ($usuario['documento'] ?? '')),
                                        'birth_date' => (string) ($dados['data_nascimento'] ?? ($usuario['data_nascimento'] ?? '')),
                                        'phone' => (string) ($dados['telefone'] ?? ($usuario['telefone'] ?? ($usuario['celular'] ?? ''))),
                                        'ip' => (string) ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'),
                                        'address' => [
                                            'state' => (string) ($dados['estado'] ?? ''),
                                            'city' => (string) ($dados['cidade'] ?? ''),
                                            'zip_code' => (string) ($dados['cep'] ?? ''),
                                            'district' => (string) ($dados['bairro'] ?? ''),
                                            'street' => (string) ($dados['endereco'] ?? ''),
                                            'number' => (string) ($dados['numero'] ?? ''),
                                        ],
                                    ];

                                    $card = [
                                        'token' => trim($token),
                                        'brand' => trim($brand),
                                        'bin' => trim($bin),
                                        'dfp_id' => trim($dfpId),
                                        'holder' => (string) ($dados['card_holder_name'] ?? ''),
                                        'installments' => (function ($v) {
                                            $i = (int) $v;
                                            if ($i < 1) $i = 1;
                                            if ($i > 12) $i = 12;
                                            return $i;
                                        })($dados['installments'] ?? 1),
                                        'type' => $cardType,
                                    ];

                                    // ── CARTÃO: COBRAR TAXAS PRIMEIRO (atomicidade) ──────────────────
                                    // Se taxas falhar, produtos não é cobrado.
                                    $taxa = null;
                                    if ($valorAppmax > 0) {
                                        // Passar valorAppmax direto em BRL (igual ao PIX que já funciona)
                                        $valorAppmaxBrl = (float) $valorAppmax;

                                        $clienteSplitCard = [
                                            'nome'       => (string) ($dados['nome'] ?? ($usuario['nome'] ?? 'Cliente')),
                                            'email'      => (string) ($dados['email'] ?? ($usuario['email'] ?? '')),
                                            'documento'  => (string) ($dados['documento'] ?? ($usuario['documento'] ?? '')),
                                            'birth_date' => (string) ($dados['data_nascimento'] ?? ($usuario['data_nascimento'] ?? '')),
                                            'telefone'   => (string) ($dados['telefone'] ?? ($usuario['telefone'] ?? '')),
                                            'ip'         => (string) ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'),
                                            'address'    => [
                                                'street'   => (string) ($dados['endereco'] ?? ''),
                                                'number'   => (string) ($dados['numero'] ?? ''),
                                                'district' => (string) ($dados['bairro'] ?? ''),
                                                'city'     => (string) ($dados['cidade'] ?? ''),
                                                'state'    => (string) ($dados['estado'] ?? ''),
                                                'zip_code' => (string) ($dados['cep'] ?? ''),
                                            ],
                                            'card_token'        => (string) ($dados['cambioreal_taxas_card_token'] ?? ($dados['cambioreal_card_token'] ?? '')),
                                            'card_brand'        => trim($brand),
                                            'card_bin'          => trim($bin),
                                            'card_dfp_id'       => (string) ($dados['cambioreal_taxas_card_dfp_id'] ?? ($dados['cambioreal_card_dfp_id'] ?? '')),
                                            'card_type'         => $cardType,
                                            'card_holder_name'  => (string) ($dados['card_holder_name'] ?? ''),
                                            'card_installments' => (int) ($dados['installments'] ?? 1),
                                        ];

                                        $descricaoTaxaCard = 'Pedido #' . (string) ($pedidoRowPay['numero_pedido'] ?? $pedidoId) . ' (taxas e impostos)';
                                        // DEBUG TEMPORÁRIO
                                        $_SESSION['_split_debug'] = [
                                            'ts' => date('Y-m-d H:i:s'),
                                            'moeda' => $moedaPedidoPay ?? 'N/A',
                                            'valorAppmax' => $valorAppmax,
                                            'valorAppmaxBrl' => $valorAppmaxBrl,
                                            'valorTaxa' => $valorTaxa,
                                            'valorImposto' => $valorImposto,
                                            'taxaServico_raw' => $taxaServico,
                                            'totalBrl' => $totalBrl,
                                            'tx' => $tx,
                                            'billingType' => 'CREDIT_CARD',
                                            'pedidoId' => $pedidoId,
                                        ];
                                        $taxa = $this->gerarCobrancaCambioRealTaxasSplit(
                                            (int) $pedidoId,
                                            'CREDIT_CARD',
                                            (float) $valorAppmaxBrl,
                                            $clienteSplitCard,
                                            $descricaoTaxaCard,
                                            'taxa_servico',
                                            (float) $valorTaxa
                                        );
                                        if (empty($taxa['success'])) {
                                            throw new \Exception((string) ($taxa['error'] ?? 'Falha ao gerar pagamento Câmbio Real Taxas (taxa de serviço)'));
                                        }
                                    }
                                    // ── FIM TAXAS PRIMEIRO ───────────────────────────────────────────

                                    $cr = $this->paymentService->createCambioRealDirectPaymentProdutoCartao((int) $pedidoId, (float) $valorProduto, (float) $amountUsd, (string) $descricaoProduto, $client, $card);
                                    if (empty($cr['success'])) {
                                        throw new \Exception((string) ($cr['error'] ?? 'Falha ao gerar pagamento Câmbio Real (produto)'));
                                    }
                                }
                            }

                            // Para PIX/boleto: cobrar taxas depois (já funciona corretamente)
                            if (!isset($taxa)) $taxa = null;
                            if ($valorAppmax > 0 && $taxa === null) {
                                $billingType = 'BOLETO';
                                if ($formaSelecionada === 'pix') {
                                    $billingType = 'PIX';
                                } elseif (in_array($formaSelecionada, ['cartao_credito', 'cartao_debito'], true)) {
                                    $billingType = 'CREDIT_CARD';
                                }
                                $clienteSplit = [];
                                $clienteSplit['nome'] = (string) $pickNonEmpty($dados['nome'] ?? '', $pedidoRowPay['cliente_nome'] ?? '', $usuario['nome'] ?? '', 'Cliente');
                                $clienteSplit['email'] = (string) $pickNonEmpty($dados['email'] ?? '', $pedidoRowPay['cliente_email'] ?? '', $pedidoRowPay['email'] ?? '', $pedidoRowPay['customer_email'] ?? '', $usuario['email'] ?? '');
                                $clienteSplit['telefone'] = (string) $pickNonEmpty($dados['telefone'] ?? '', $pedidoRowPay['cliente_telefone'] ?? '', $usuario['telefone'] ?? '', $usuario['celular'] ?? '');
                                $clienteSplit['documento'] = (string) $pickNonEmpty($dados['documento'] ?? '', $pedidoRowPay['cliente_documento'] ?? '', $pedidoRowPay['documento'] ?? '', $usuario['documento'] ?? '');
                                $clienteSplit['birth_date'] = (string) $pickNonEmpty($dados['data_nascimento'] ?? '', $usuario['data_nascimento'] ?? '');
                                $clienteSplit['ip'] = (string) ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
                                $clienteSplit['address'] = [
                                    'street'   => (string) $pickNonEmpty($dados['endereco'] ?? '', $usuario['endereco'] ?? ''),
                                    'number'   => (string) $pickNonEmpty($dados['numero'] ?? '', $usuario['numero'] ?? ''),
                                    'district' => (string) $pickNonEmpty($dados['bairro'] ?? '', $usuario['bairro'] ?? ''),
                                    'city'     => (string) $pickNonEmpty($dados['cidade'] ?? '', $usuario['cidade'] ?? ''),
                                    'state'    => (string) $pickNonEmpty($dados['estado'] ?? '', $usuario['estado'] ?? ''),
                                    'zip_code' => (string) $pickNonEmpty($dados['cep'] ?? '', $usuario['cep'] ?? ''),
                                ];

                                if ($billingType === 'CREDIT_CARD') {
                                    $clienteSplit['card_holder_name'] = (string) ($dados['card_holder_name'] ?? '');
                                    $clienteSplit['card_number']       = (string) ($dados['card_number'] ?? '');
                                    $clienteSplit['card_expiry_month'] = (string) ($dados['card_expiry_month'] ?? '');
                                    $clienteSplit['card_expiry_year']  = (string) ($dados['card_expiry_year'] ?? '');
                                    $clienteSplit['card_cvv']          = (string) ($dados['card_cvv'] ?? '');
                                    // Dados tokenizados do Câmbio Real (necessários para createCambioRealTaxasCartaoPayment)
                                    $clienteSplit['card_token']        = (string) ($dados['cambioreal_card_token'] ?? '');
                                    $clienteSplit['card_brand']        = (string) ($dados['cambioreal_card_brand'] ?? '');
                                    $clienteSplit['card_bin']          = (string) ($dados['cambioreal_card_bin'] ?? '');
                                    $clienteSplit['card_dfp_id']       = (string) ($dados['cambioreal_card_dfp_id'] ?? '');
                                    $clienteSplit['card_type']         = (string) ($dados['cambioreal_card_type'] ?? 'credit');
                                    $clienteSplit['card_installments'] = (int) ($dados['card_installments'] ?? ($dados['installments'] ?? 1));
                                }

                                $taxa = $this->gerarCobrancaCambioRealTaxasSplit((int) $pedidoId, $billingType, (float) $valorAppmax, $clienteSplit, (string) $descricaoTaxa, 'taxa_servico', (float) $valorTaxa);
                                // DEBUG TEMPORÁRIO — remover após teste
                                $_SESSION['_split_debug'] = [
                                    'ts' => date('Y-m-d H:i:s'),
                                    'moeda' => $moedaPedidoPay ?? 'N/A',
                                    'valorAppmax' => $valorAppmax,
                                    'valorTaxa' => $valorTaxa,
                                    'valorImposto' => $valorImposto,
                                    'valorImpostoLocal' => $valorImpostoLocal ?? 0,
                                    'taxaServico_raw' => $taxaServico,
                                    'totalBrl' => $totalBrl,
                                    'splitTaxaConversao' => $splitTaxaConversao ?? 'N/A',
                                    'billingType' => $billingType,
                                    'pedidoId' => $pedidoId,
                                ];
                                if (empty($taxa['success'])) {
                                    throw new \Exception((string) ($taxa['error'] ?? 'Falha ao gerar pagamento Câmbio Real Taxas (taxa de serviço)'));
                                }

                                // Corrigir o valor registrado no split: o pagamento é do total (taxa+impostos),
                                // mas o componente taxa_servico deve registrar apenas o valor da taxa.
                                if (!empty($taxa['payment_id']) && $valorTaxa < $valorAppmax) {
                                    try {
                                        $dbFixSplit = \Config\Database::getConnection();
                                        $stFix = $dbFixSplit->prepare('UPDATE pedido_pagamentos SET valor = ? WHERE pedido_id = ? AND componente = ? AND payment_id = ? ORDER BY id DESC LIMIT 1');
                                        $stFix->execute([(float) $valorTaxa, (int) $pedidoId, 'taxa_servico', (string) $taxa['payment_id']]);
                                    } catch (\Exception $e) {}
                                }

                                $appmaxPaymentId = (string) ($taxa['payment_id'] ?? '');
                                if ($appmaxPaymentId !== '' && $valorImposto > 0) {
                                    $this->paymentService->registrarPedidoPagamentoSplit([
                                        'pedido_id' => (int) $pedidoId,
                                        'componente' => 'imposto',
                                        'gateway' => 'cambioreal_taxas',
                                        'metodo' => strtolower((string) $billingType),
                                        'moeda' => 'BRL',
                                        'valor' => (float) $valorImposto,
                                        'payment_id' => $appmaxPaymentId,
                                        'status' => 'pending',
                                        'gateway_status' => 'SPLIT_ITEM',
                                    ]);
                                }
                                if ($appmaxPaymentId !== '' && $valorImpostoLocal > 0) {
                                    $this->paymentService->registrarPedidoPagamentoSplit([
                                        'pedido_id' => (int) $pedidoId,
                                        'componente' => 'imposto_local',
                                        'gateway' => 'cambioreal_taxas',
                                        'metodo' => strtolower((string) $billingType),
                                        'moeda' => 'BRL',
                                        'valor' => (float) $valorImpostoLocal,
                                        'payment_id' => $appmaxPaymentId,
                                        'status' => 'pending',
                                        'gateway_status' => 'SPLIT_ITEM',
                                    ]);
                                }
                            }

                            $dados['__split'] = [
                                'success' => true,
                                'split' => true,
                                'moeda' => 'BRL',
                                'produto' => $cr,
                                'taxa' => $taxa,
                                'imposto' => [
                                    'success' => true,
                                    'gateway' => 'cambioreal_taxas',
                                    'metodo' => $formaSelecionada,
                                    'moeda' => 'BRL',
                                    'valor' => (float) $valorImposto,
                                    'payment_id' => (string) (is_array($taxa) ? ($taxa['payment_id'] ?? '') : ''),
                                    'status' => 'pending',
                                ],
                            ];
                        } else {
                            // Fluxo legado (AppMax total) - cartao_credito permanece aqui por enquanto.
                            $payResult = $this->processarPagamentoPedido((int) $pedidoId, $dados, $usuario ?? [], $pedidoRowPay);
                            $formaSel = strtolower(trim((string) ($dados['forma_pagamento'] ?? '')));
                            // BRL: PaymentService usa AppMax por padrão (PIX/BOLETO/CC/CD)
                            $gateway = 'appmax';
                            $this->atualizarPagamentoNoPedido((int) $pedidoId, $payResult, $gateway);
                            $this->atualizarPagamentoNaTabelaPagamentos((int) $pedidoId, $payResult, $gateway);

                            // Persistir QR/payload do PIX em pedido_pagamentos para garantir exibição na conclusão,
                            // mesmo quando o schema de pedidos não possui colunas payment_pix_*.
                            if ($gateway === 'appmax' && $formaSel === 'pix') {
                                try {
                                    $pix = (isset($payResult['pix']) && is_array($payResult['pix'])) ? $payResult['pix'] : null;
                                    $this->paymentService->registrarPedidoPagamentoSplit([
                                        'pedido_id' => (int) $pedidoId,
                                        'componente' => 'pagamento',
                                        'gateway' => 'appmax',
                                        'metodo' => 'pix',
                                        'moeda' => 'BRL',
                                        'valor' => (float) ($pedidoRowPay['total'] ?? 0),
                                        'payment_id' => (string) ($payResult['payment_id'] ?? ''),
                                        'status' => (string) ($payResult['status'] ?? 'pending'),
                                        'invoice_url' => (string) ($payResult['invoiceUrl'] ?? ''),
                                        'bank_slip_url' => (string) ($payResult['bankSlipUrl'] ?? ''),
                                        'digitable_line' => (string) ($payResult['digitableLine'] ?? ''),
                                        'pix_encoded_image' => is_array($pix) ? (string) ($pix['encodedImage'] ?? '') : '',
                                        'pix_payload' => is_array($pix) ? (string) ($pix['payload'] ?? '') : '',
                                    ]);
                                } catch (\Exception $e) {
                                }
                            }
                        }
                    } catch (\Exception $e) {
                        throw new \Exception('Erro ao processar pagamento: ' . $e->getMessage());
                    }
                }

                // Se veio da Assessoria (/assessoria), vincular orçamento ao pedido (pago)
                // e colocar pedido em pendência de conferência.
                $orcId = 0;
                try {
                    $orcId = (int) ($_SESSION['checkout_assessoria_orcamento_id'] ?? 0);
                } catch (\Exception $e) {
                    $orcId = 0;
                }

                if ($orcId > 0) {
                    try {
                        $orcModel = new AssessoriaOrcamento();
                        $rowOrc = $orcModel->find($orcId);
                        if (is_array($rowOrc) && !empty($rowOrc['id'])) {
                            $orcModel->update($orcId, [
                                'status' => 'pago',
                                'pedido_id' => (int) $pedidoId,
                                'paid_at' => date('Y-m-d H:i:s'),
                                'updated_at' => date('Y-m-d H:i:s'),
                            ]);
                        }
                    } catch (\Exception $e) {
                    }

                    // Pedidos de Assessoria entram como pendentes de conferência (quando colunas existirem)
                    try {
                        $dbConf = \Config\Database::getConnection();
                        $colsPed = [];
                        try {
                            $stmtColsPed = $dbConf->query('DESCRIBE pedidos');
                            $colsPed = $stmtColsPed ? ($stmtColsPed->fetchAll(\PDO::FETCH_COLUMN) ?: []) : [];
                        } catch (\Exception $e) {
                            $colsPed = [];
                        }

                        $set = [];
                        $params = [':id' => (int) $pedidoId];
                        if (is_array($colsPed) && in_array('origem_pedido', $colsPed, true)) {
                            $set[] = 'origem_pedido = :origem_pedido';
                            $params[':origem_pedido'] = 'redirecionamento';
                        }
                        if (is_array($colsPed) && in_array('status_conferencia', $colsPed, true)) {
                            $set[] = 'status_conferencia = :status_conferencia';
                            $params[':status_conferencia'] = 'pendente';
                        }
                        if (!empty($set)) {
                            $st = $dbConf->prepare('UPDATE pedidos SET ' . implode(', ', $set) . ' WHERE id = :id');
                            $st->execute($params);
                        }
                    } catch (\Exception $e) {
                    }

                    try {
                        unset($_SESSION['checkout_assessoria_orcamento_id']);
                    } catch (\Exception $e) {
                    }
                }
                
                // Stripe PIX quando moeda é USD (qualquer país)
                if ($moedaPedidoPay !== 'BRL' && $formaSelecionada === 'pix') {
                    // Verificar se já existe PIX gerado para este pedido
                    $pixJaGerado = false;
                    try {
                        $dbChk = \Config\Database::getConnection();
                        $stChk = $dbChk->prepare("SELECT COUNT(*) FROM pedido_pagamentos WHERE pedido_id = ? AND gateway = 'stripe' AND metodo = 'pix' AND status != 'rejected'");
                        $stChk->execute([(int) $pedidoId]);
                        $pixJaGerado = ((int) ($stChk->fetchColumn() ?: 0)) > 0;
                    } catch (\Throwable $e) {}

                    if (!$pixJaGerado) {
                    try {
                        $dbPixT = \Config\Database::getConnection();
                        $colsPedPix = [];
                        try { $stC = $dbPixT->query('DESCRIBE pedidos'); $colsPedPix = $stC ? ($stC->fetchAll(\PDO::FETCH_COLUMN) ?: []) : []; } catch (\Exception $e) {}

                        $totalCol = '';
                        foreach (['valor_total', 'total', 'amount'] as $c) {
                            if (in_array($c, $colsPedPix, true)) { $totalCol = $c; break; }
                        }
                        $subtotalCol = '';
                        foreach (['subtotal_produtos', 'subtotal'] as $c) {
                            if (in_array($c, $colsPedPix, true)) { $subtotalCol = $c; break; }
                        }

                        $selPix = ['id'];
                        if ($totalCol) $selPix[] = $totalCol . ' AS total_val';
                        if ($subtotalCol) $selPix[] = $subtotalCol . ' AS subtotal_val';
                        $stT = $dbPixT->prepare('SELECT ' . implode(', ', $selPix) . ' FROM pedidos WHERE id = ? LIMIT 1');
                        $stT->execute([(int) $pedidoId]);
                        $rowPix = $stT->fetch(\PDO::FETCH_ASSOC) ?: [];

                        $totalUsdPix = (float) ($rowPix['total_val'] ?? ($pedidoRowPay['total'] ?? 0));
                        $subtotalUsdPix = (float) ($rowPix['subtotal_val'] ?? 0);

                        // Sempre tentar calcular subtotal a partir dos itens (mais confiável)
                        try {
                            $itensTable = null;
                            foreach (['pedido_itens', 'pedido_items'] as $t) {
                                $stT2 = $dbPixT->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?");
                                $stT2->execute([$t]);
                                if ((int) ($stT2->fetchColumn() ?: 0) > 0) { $itensTable = $t; break; }
                            }
                            if ($itensTable) {
                                $colsIt = [];
                                try { $stCI = $dbPixT->query("DESCRIBE {$itensTable}"); $colsIt = $stCI ? ($stCI->fetchAll(\PDO::FETCH_COLUMN) ?: []) : []; } catch (\Throwable $e) {}
                                $subCol = '';
                                foreach (['subtotal', 'valor_total'] as $c) { if (in_array($c, $colsIt, true)) { $subCol = $c; break; } }
                                $pidCol = in_array('pedido_id', $colsIt, true) ? 'pedido_id' : '';
                                if ($subCol && $pidCol) {
                                    $stSub = $dbPixT->prepare("SELECT SUM({$subCol}) FROM {$itensTable} WHERE {$pidCol} = ?");
                                    $stSub->execute([(int) $pedidoId]);
                                    $calcSub = (float) ($stSub->fetchColumn() ?: 0);
                                    if ($calcSub > 0) $subtotalUsdPix = $calcSub;
                                }
                                // Fallback: preco_unitario * quantidade
                                if ($subtotalUsdPix <= 0) {
                                    $puCol = '';
                                    foreach (['preco_unitario', 'valor_unitario', 'price'] as $c) { if (in_array($c, $colsIt, true)) { $puCol = $c; break; } }
                                    $qtCol = '';
                                    foreach (['quantidade', 'qty'] as $c) { if (in_array($c, $colsIt, true)) { $qtCol = $c; break; } }
                                    if ($puCol && $qtCol && $pidCol) {
                                        $stSub2 = $dbPixT->prepare("SELECT SUM({$puCol} * {$qtCol}) FROM {$itensTable} WHERE {$pidCol} = ?");
                                        $stSub2->execute([(int) $pedidoId]);
                                        $calcSub2 = (float) ($stSub2->fetchColumn() ?: 0);
                                        if ($calcSub2 > 0) $subtotalUsdPix = $calcSub2;
                                    }
                                }
                            }
                        } catch (\Throwable $e) {}

                        $restanteUsdPix = round($totalUsdPix - $subtotalUsdPix, 2);
                        if ($restanteUsdPix < 0) $restanteUsdPix = 0;

                        if ($totalUsdPix <= 0) {
                            throw new \Exception('Valor inválido para Stripe PIX');
                        }

                        // Taxa de conversão USD -> BRL
                        $taxaConvPix = 1.0;
                        try { $txFromCarrinho = (float) $this->carrinhoModel->getTaxaConversao('BRL'); if ($txFromCarrinho > 1.01) $taxaConvPix = $txFromCarrinho; } catch (\Exception $e) {}
                        if ($taxaConvPix <= 1.01) {
                            try {
                                $dbTxPix = \Config\Database::getConnection();
                                foreach (['configuracoes_sistema', 'configuracoes', 'settings'] as $tbl) {
                                    try { $stCfg = $dbTxPix->prepare("SELECT valor FROM {$tbl} WHERE chave = 'usd_brl_rate' LIMIT 1"); $stCfg->execute(); $v = (float) str_replace(',', '.', (string) ($stCfg->fetchColumn() ?: '0')); if ($v > 1.01) { $taxaConvPix = $v; break; } } catch (\Exception $e) {}
                                }
                            } catch (\Exception $e) {}
                        }
                        if ($taxaConvPix <= 1.01) $taxaConvPix = \App\Core\ExchangeRate::getUsdToBrl();

                        $codigoPedidoPix = (string) ($pedidoRowPay['numero_pedido'] ?? $pedidoId);
                        $customerPix = [
                            'name' => (string) ($dados['nome'] ?? ($usuario['nome'] ?? 'Cliente')),
                            'email' => (string) ($dados['email'] ?? ($usuario['email'] ?? '')),
                            'tax_id' => (string) ($dados['documento'] ?? ($usuario['documento'] ?? '')),
                        ];

                        // Verificar se deve fazer split (entrega Brasil + subtotal > 0 + restante > 0)
                        $pixShouldSplit = ($subtotalUsdPix > 0 && $restanteUsdPix > 0);
                        error_log('[STRIPE_PIX_SPLIT] totalUsd=' . $totalUsdPix . ' subtotalUsd=' . $subtotalUsdPix . ' restanteUsd=' . $restanteUsdPix . ' shouldSplit=' . ($pixShouldSplit ? 'YES' : 'NO'));

                        if ($pixShouldSplit) {
                            // Split: 2 PIX
                            $brlProdutos = round($subtotalUsdPix * $taxaConvPix, 2);
                            $brlRestante = round($restanteUsdPix * $taxaConvPix, 2);

                            $pix1 = $this->paymentService->createStripePixPaymentIntentForCheckoutBrl(
                                (int) $pedidoId, $brlProdutos, $subtotalUsdPix, $taxaConvPix,
                                'Pedido #' . $codigoPedidoPix . ' - Produtos', $customerPix
                            );
                            $pix2 = $this->paymentService->createStripePixPaymentIntentForCheckoutBrl(
                                (int) $pedidoId, $brlRestante, $restanteUsdPix, $taxaConvPix,
                                'Pedido #' . $codigoPedidoPix . ' - Taxa + Impostos', $customerPix
                            );

                            // Registrar splits
                            foreach ([
                                ['result' => $pix1, 'componente' => 'produto', 'valor_usd' => $subtotalUsdPix, 'valor_brl' => $brlProdutos],
                                ['result' => $pix2, 'componente' => 'taxa_servico', 'valor_usd' => $restanteUsdPix, 'valor_brl' => $brlRestante],
                            ] as $sp) {
                                if (!empty($sp['result']['success'])) {
                                    $spPix = $sp['result']['pix'] ?? null;
                                    $this->paymentService->registrarPedidoPagamentoSplit([
                                        'pedido_id' => (int) $pedidoId,
                                        'componente' => $sp['componente'],
                                        'gateway' => 'stripe',
                                        'metodo' => 'pix',
                                        'moeda' => 'BRL',
                                        'valor' => $sp['valor_brl'],
                                        'payment_id' => (string) ($sp['result']['payment_intent_id'] ?? ''),
                                        'status' => 'pending',
                                        'pix_payload' => is_array($spPix) ? (string) ($spPix['copy_paste'] ?? '') : '',
                                        'pix_encoded_image' => is_array($spPix) ? (string) ($spPix['image_url_png'] ?? '') : '',
                                    ]);
                                }
                            }

                            // Salvar primeiro PI no pedido
                            if (!empty($pix1['success'])) {
                                $this->atualizarPagamentoNoPedido((int) $pedidoId, [
                                    'payment_id' => $pix1['payment_intent_id'], 'status' => 'PENDING', 'billingType' => 'PIX',
                                ], 'stripe');
                            }

                            $pixResult = $pix1; // Para o response
                            // Adicionar dados do segundo PIX ao response
                            if (!empty($pix2['success'])) {
                                $pixResult['split'] = true;
                                $pixResult['pix2'] = $pix2['pix'] ?? null;
                                $pixResult['payment_intent_id_2'] = $pix2['payment_intent_id'] ?? '';
                                $pixResult['client_secret_2'] = $pix2['client_secret'] ?? '';
                            }
                        } else {
                            // Pagamento único
                            $totalBrlPix = round($totalUsdPix * $taxaConvPix, 2);
                            $pixResult = $this->paymentService->createStripePixPaymentIntentForCheckoutBrl(
                                (int) $pedidoId, $totalBrlPix, $totalUsdPix, $taxaConvPix,
                                'Pedido #' . $codigoPedidoPix, $customerPix
                            );

                            if (!empty($pixResult['success'])) {
                                $pixData = $pixResult['pix'] ?? null;
                                $pixHostedUrl = is_array($pixData) ? (string) ($pixData['hosted_instructions_url'] ?? '') : '';

                                $this->atualizarPagamentoNoPedido((int) $pedidoId, [
                                    'payment_id' => $pixResult['payment_intent_id'],
                                    'status' => $pixResult['status'] === 'requires_action' ? 'PENDING' : strtoupper($pixResult['status']),
                                    'billingType' => 'PIX', 'invoiceUrl' => $pixHostedUrl,
                                ], 'stripe');
                                $this->atualizarPagamentoNaTabelaPagamentos((int) $pedidoId, [
                                    'payment_id' => $pixResult['payment_intent_id'],
                                    'status' => $pixResult['status'] === 'requires_action' ? 'PENDING' : strtoupper($pixResult['status']),
                                    'billingType' => 'PIX', 'invoiceUrl' => $pixHostedUrl,
                                ], 'stripe');

                                $this->paymentService->registrarPedidoPagamentoSplit([
                                    'pedido_id' => (int) $pedidoId, 'componente' => 'pagamento', 'gateway' => 'stripe',
                                    'metodo' => 'pix', 'moeda' => 'BRL', 'valor' => round($pixResult['valor_brl'] ?? 0, 2),
                                    'payment_id' => (string) $pixResult['payment_intent_id'], 'status' => 'pending',
                                    'pix_payload' => is_array($pixData) ? (string) ($pixData['copy_paste'] ?? '') : '',
                                    'pix_encoded_image' => is_array($pixData) ? (string) ($pixData['image_url_png'] ?? '') : '',
                                ]);
                            }
                        }
                    } catch (\Exception $e) {
                        error_log('[CHECKOUT] Erro Stripe PIX: ' . $e->getMessage());
                    }
                    } // fim if (!$pixJaGerado)
                }

                // Limpar carrinho apenas quando BRL (Asaas) for processado aqui.
                // Para USD (Stripe Elements), o carrinho é limpo após confirmação do pagamento.
                $moedaPedidoClear = strtoupper(trim((string) ($pedidoRowPay['moeda'] ?? 'BRL')));
                if ($moedaPedidoClear === '') {
                    $moedaPedidoClear = 'BRL';
                }
                $isStripeFlow = ($moedaPedidoClear !== 'BRL' && $formaSelecionada === 'cartao_credito');
                $shouldClearCartNow = (!$isStripeFlow) && (
                    $formaSelecionada === 'carteira'
                    || $moedaPedidoClear === 'BRL'
                    || $formaSelecionada === 'pix'
                );

                if ($shouldClearCartNow) {
                    // Limpar carrinho no DB (usuário logado) e na sessão (fallback)
                    try {
                        $uid = (int) ($usuario['id'] ?? 0);
                        if ($uid > 0) {
                            $cart = $this->carrinhoModel->getOrCreateCarrinho($uid, null, 'BRL');
                            $cartId = is_array($cart) ? (int) ($cart['id'] ?? 0) : (int) $cart;
                            if ($cartId > 0) {
                                $this->carrinhoModel->limparCarrinho($cartId);
                            }
                        }
                    } catch (\Throwable $e) {
                    }

                    try {
                        if (session_status() === PHP_SESSION_NONE) {
                            session_start();
                        }
                    } catch (\Throwable $e) {
                    }

                    unset($_SESSION['carrinho']);
                    unset($_SESSION['carrinho_itens_ativos']);
                    $this->debugLog('[CHECKOUT] Carrinho limpo');
                }
                
                $response = [
                    'success' => true,
                    'message' => 'Pedido criado com sucesso',
                    'pedido_id' => $pedidoId,
                    'redirect' => '/checkout/conclusao/' . $pedidoId,
                    'stripe_required' => ($moedaPedidoPay !== 'BRL' && $formaSelecionada === 'cartao_credito' && $formaSelecionada !== 'carteira'),
                    'stripe_pix' => ($moedaPedidoPay !== 'BRL' && $formaSelecionada === 'pix'),
                ];

                // Carteira parcial com USD: se o gateway retornou client_secret do Stripe, passar para o frontend
                if ($formaSelecionada === 'carteira' && $moedaPedidoPay !== 'BRL' && isset($gwResult) && !empty($gwResult['client_secret'])) {
                    $response['stripe_required'] = true;
                    $response['stripe_client_secret'] = $gwResult['client_secret'];
                    $response['stripe_payment_intent_id'] = $gwResult['payment_intent_id'] ?? '';
                }

                // Carnê Braziliana: redirecionar para a conclusão específica do carnê
                if ($formaSelecionada === 'carne_braziliana') {
                    $carneRedirectId = null;
                    // Tentar da sessão primeiro
                    if (!empty($_SESSION['carne_id_criado'])) {
                        $carneRedirectId = (int) $_SESSION['carne_id_criado'];
                        unset($_SESSION['carne_id_criado']);
                    }
                    // Fallback: buscar pelo pedido_id
                    if (!$carneRedirectId) {
                        try {
                            $dbCr = \Config\Database::getConnection();
                            $stCr = $dbCr->prepare("SELECT id FROM carnes WHERE pedido_id = ? ORDER BY id DESC LIMIT 1");
                            $stCr->execute([(int) $pedidoId]);
                            $carneRedirectId = (int) ($stCr->fetchColumn() ?: 0);
                        } catch (\Exception $e) {}
                    }
                    if ($carneRedirectId > 0) {
                        $response['redirect'] = '/carne/conclusao/' . $carneRedirectId;
                    }
                }

                // Incluir dados do Stripe PIX na resposta (moeda USD)
                if (!empty($pixResult['success']) && $moedaPedidoPay !== 'BRL' && $formaSelecionada === 'pix') {
                    $response['stripe_pix_data'] = [
                        'payment_intent_id' => $pixResult['payment_intent_id'] ?? '',
                        'client_secret' => $pixResult['client_secret'] ?? '',
                        'pix' => $pixResult['pix'] ?? null,
                    ];
                    $response['redirect'] = '/checkout/conclusao/' . $pedidoId;
                }

                // Se geramos split, devolver detalhes para o frontend (para exibição imediata se necessário)
                if (isset($dados['__split']) && is_array($dados['__split'])) {
                    $response['split'] = true;
                    $response['split_pagamentos'] = $dados['__split'];
                }
                
                $this->debugLog('[CHECKOUT] Resposta sucesso: ' . json_encode($response));
                $this->json($response);
                // Consumir a janela de checkout (obriga passar novamente pelo carrinho em nova tentativa)
                try {
                    if (session_status() === PHP_SESSION_NONE) {
                        session_start();
                    }
                    unset($_SESSION['checkout_from_cart_at']);
                } catch (\Throwable $e) {
                }
            } else {
                $this->debugLog('[CHECKOUT] Erro ao criar pedido - ID retornado: ' . $pedidoId);
                $this->json(['error' => 'Erro ao criar pedido'], 500);
            }
        } catch (\Exception $e) {
            $this->debugLog('[CHECKOUT] Excecao: ' . $e->getMessage());
            $this->debugLog('[CHECKOUT] Stack: ' . $e->getTraceAsString());
            $msgUser = $this->formatarErroParaUsuario($e->getMessage());
            $http = (stripos($msgUser, 'Estoque insuficiente') !== false) ? 400 : 500;
            $this->json(['error' => 'Erro ao processar pedido: ' . $msgUser], $http);
        }
        
        $this->debugLog('[CHECKOUT] processar() - FIM');
    }

    public function stripePaymentIntent(Request $request) {
        // Não verificar requireFromCartOrRedirect aqui pois o pedido já foi criado
        if (!$this->validatePesoMaximoCarrinhoAtivoOrFail(true)) {
            return;
        }

        $pedidoId = (int) ($request->getParam('pedido_id') ?? 0);
        if ($pedidoId <= 0) {
            $this->json(['success' => false, 'error' => 'pedido_id inválido'], 400);
            return;
        }

        try {
            $db = \Config\Database::getConnection();
            $colsP = [];
            try { $stC = $db->query('DESCRIBE pedidos'); $colsP = $stC ? ($stC->fetchAll(\PDO::FETCH_COLUMN) ?: []) : []; } catch (\Throwable $e) {}

            $sel = ['id', 'total', 'moeda', 'numero_pedido', 'payment_gateway', 'payment_id'];
            foreach (['subtotal_produtos', 'subtotal', 'taxa_servico', 'valor_impostos', 'impostos', 'frete', 'frete_manual'] as $c) {
                if (in_array($c, $colsP, true)) $sel[] = $c;
            }
            $stmt = $db->prepare('SELECT ' . implode(', ', $sel) . ' FROM pedidos WHERE id = ? LIMIT 1');
            $stmt->execute([$pedidoId]);
            $pedido = $stmt->fetch(\PDO::FETCH_ASSOC);
            if (!is_array($pedido)) {
                $this->json(['success' => false, 'error' => 'Pedido não encontrado'], 404);
                return;
            }

            $moeda = strtoupper(trim((string) ($pedido['moeda'] ?? 'BRL')));
            if ($moeda === 'BRL') {
                $this->json(['success' => false, 'error' => 'Este pedido não é USD/Stripe'], 400);
                return;
            }

            $total = (float) ($pedido['total'] ?? 0);
            $subtotalProdutos = (float) ($pedido['subtotal_produtos'] ?? $pedido['subtotal'] ?? 0);

            // Sempre tentar calcular subtotal a partir dos itens (mais confiável)
            try {
                $itensTable = null;
                foreach (['pedido_itens', 'pedido_items'] as $t) {
                    $stT = $db->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?");
                    $stT->execute([$t]);
                    if ((int) ($stT->fetchColumn() ?: 0) > 0) { $itensTable = $t; break; }
                }
                if ($itensTable) {
                    $colsIt = [];
                    try { $stCI = $db->query("DESCRIBE {$itensTable}"); $colsIt = $stCI ? ($stCI->fetchAll(\PDO::FETCH_COLUMN) ?: []) : []; } catch (\Throwable $e) {}
                    $subCol = '';
                    foreach (['subtotal', 'valor_total'] as $c) { if (in_array($c, $colsIt, true)) { $subCol = $c; break; } }
                    $pidCol = in_array('pedido_id', $colsIt, true) ? 'pedido_id' : '';
                    if ($subCol && $pidCol) {
                        $stSub = $db->prepare("SELECT SUM({$subCol}) FROM {$itensTable} WHERE {$pidCol} = ?");
                        $stSub->execute([$pedidoId]);
                        $calcSub = (float) ($stSub->fetchColumn() ?: 0);
                        if ($calcSub > 0) $subtotalProdutos = $calcSub;
                    }
                    if ($subtotalProdutos <= 0) {
                        $puCol = '';
                        foreach (['preco_unitario', 'valor_unitario', 'price'] as $c) { if (in_array($c, $colsIt, true)) { $puCol = $c; break; } }
                        $qtCol = '';
                        foreach (['quantidade', 'qty'] as $c) { if (in_array($c, $colsIt, true)) { $qtCol = $c; break; } }
                        if ($puCol && $qtCol && $pidCol) {
                            $stSub2 = $db->prepare("SELECT SUM({$puCol} * {$qtCol}) FROM {$itensTable} WHERE {$pidCol} = ?");
                            $stSub2->execute([$pedidoId]);
                            $calcSub2 = (float) ($stSub2->fetchColumn() ?: 0);
                            if ($calcSub2 > 0) $subtotalProdutos = $calcSub2;
                        }
                    }
                }
            } catch (\Throwable $e) {}

            $taxaServico = (float) ($pedido['taxa_servico'] ?? 0);
            $impostos = (float) ($pedido['valor_impostos'] ?? $pedido['impostos'] ?? 0);
            $frete = (float) ($pedido['frete'] ?? $pedido['frete_manual'] ?? 0);
            $restante = round($total - $subtotalProdutos, 2);
            if ($restante < 0) $restante = 0;

            $codigoPedido = (string) ($pedido['numero_pedido'] ?? $pedidoId);
            $customer = ['email' => (string) ($request->getParam('email') ?? '')];

            // Verificar se é entrega no Brasil (split em 2 cobranças)
            $entregaBrasil = false;
            try {
                foreach (['pais_entrega', 'pais', 'country'] as $c) {
                    if (in_array($c, $colsP, true)) {
                        $stPais = $db->prepare("SELECT {$c} FROM pedidos WHERE id = ? LIMIT 1");
                        $stPais->execute([$pedidoId]);
                        $pais = strtoupper(trim((string) ($stPais->fetchColumn() ?: '')));
                        if (in_array($pais, ['BR', 'BRA', 'BRASIL', 'BRAZIL', ''], true)) {
                            $entregaBrasil = true;
                        }
                        break;
                    }
                }
                if (!$entregaBrasil) $entregaBrasil = true; // default: Brasil
            } catch (\Throwable $e) { $entregaBrasil = true; }

            $shouldSplit = $entregaBrasil && $subtotalProdutos > 0 && $restante > 0;

            if ($shouldSplit) {
                // Split: 2 Payment Intents
                $pi1 = $this->paymentService->createStripePaymentIntent($pedidoId, $subtotalProdutos, 'Pedido #' . $codigoPedido . ' - Produtos', $customer);
                $pi2 = $this->paymentService->createStripePaymentIntent($pedidoId, $restante, 'Pedido #' . $codigoPedido . ' - Taxa + Impostos', $customer);

                if (empty($pi1['success']) || empty($pi2['success'])) {
                    $err = (string) ($pi1['error'] ?? $pi2['error'] ?? 'Falha ao criar PaymentIntents');
                    $this->json(['success' => false, 'error' => $err], 500);
                    return;
                }

                $piId1 = (string) ($pi1['payment_intent_id'] ?? '');
                $piId2 = (string) ($pi2['payment_intent_id'] ?? '');

                // Registrar splits na tabela pedido_pagamentos
                $this->paymentService->registrarPedidoPagamentoSplit([
                    'pedido_id' => $pedidoId, 'componente' => 'produto', 'gateway' => 'stripe',
                    'metodo' => 'cartao_credito', 'moeda' => 'USD', 'valor' => $subtotalProdutos,
                    'status' => 'pending', 'payment_id' => $piId1,
                ]);
                $this->paymentService->registrarPedidoPagamentoSplit([
                    'pedido_id' => $pedidoId, 'componente' => 'taxa_servico', 'gateway' => 'stripe',
                    'metodo' => 'cartao_credito', 'moeda' => 'USD', 'valor' => $restante,
                    'status' => 'pending', 'payment_id' => $piId2,
                ]);

                // Salvar o primeiro PI no pedido principal
                $this->atualizarPagamentoNoPedido($pedidoId, ['payment_id' => $piId1, 'status' => 'pending'], 'stripe');

                $this->json([
                    'success' => true,
                    'pedido_id' => $pedidoId,
                    'split' => true,
                    'intents' => [
                        ['payment_intent_id' => $piId1, 'client_secret' => (string) ($pi1['client_secret'] ?? ''), 'label' => 'Produtos', 'amount' => $subtotalProdutos],
                        ['payment_intent_id' => $piId2, 'client_secret' => (string) ($pi2['client_secret'] ?? ''), 'label' => 'Taxa + Impostos', 'amount' => $restante],
                    ],
                ]);
            } else {
                // Pagamento único (fora do Brasil ou sem split)
                $pi = $this->paymentService->createStripePaymentIntent($pedidoId, $total, 'Pedido #' . $codigoPedido, $customer);
                if (empty($pi['success'])) {
                    $this->json(['success' => false, 'error' => (string) ($pi['error'] ?? 'Falha ao criar PaymentIntent')], 500);
                    return;
                }

                $paymentIntentId = (string) ($pi['payment_intent_id'] ?? '');
                if ($paymentIntentId !== '') {
                    $this->atualizarPagamentoNoPedido($pedidoId, ['payment_id' => $paymentIntentId, 'status' => 'pending'], 'stripe');
                    $this->atualizarPagamentoNaTabelaPagamentos($pedidoId, ['payment_id' => $paymentIntentId, 'status' => 'pending'], 'stripe');
                }

                $this->json([
                    'success' => true,
                    'pedido_id' => $pedidoId,
                    'split' => false,
                    'payment_intent_id' => $paymentIntentId,
                    'client_secret' => (string) ($pi['client_secret'] ?? ''),
                ]);
            }
        } catch (\Exception $e) {
            $this->json(['success' => false, 'error' => $e->getMessage()], 500);
        }
    }

    public function stripeFinalizar(Request $request) {
        if (!$this->requireFromCartOrRedirect(true)) {
            return;
        }
        if (!$this->validatePesoMaximoCarrinhoAtivoOrFail(true)) {
            return;
        }

        $pedidoId = (int) ($request->getParam('pedido_id') ?? 0);
        $paymentIntentId = trim((string) ($request->getParam('payment_intent_id') ?? ''));
        if ($pedidoId <= 0 || $paymentIntentId === '') {
            $this->json(['success' => false, 'error' => 'Parâmetros inválidos'], 400);
            return;
        }

        try {
            $pi = $this->paymentService->retrieveStripePaymentIntent($paymentIntentId);
            $status = strtoupper((string) ($pi['status'] ?? ''));

            $internalStatus = 'pending';
            if ($status === 'SUCCEEDED') {
                $internalStatus = 'SUCCEEDED';
            } elseif (in_array($status, ['CANCELED', 'CANCELLED', 'REQUIRES_PAYMENT_METHOD'], true)) {
                $internalStatus = 'FAILED';
            }

            $this->atualizarPagamentoNoPedido($pedidoId, ['payment_id' => $paymentIntentId, 'status' => $internalStatus, 'paid_at' => ($status === 'SUCCEEDED' ? date('Y-m-d H:i:s') : null)], 'stripe');
            $this->atualizarPagamentoNaTabelaPagamentos($pedidoId, ['payment_id' => $paymentIntentId, 'status' => $internalStatus, 'paid_at' => ($status === 'SUCCEEDED' ? date('Y-m-d H:i:s') : null)], 'stripe');

            if ($status === 'SUCCEEDED') {
                try {
                    $this->paymentService->creditarCashbackClubePorPedidoPago((int) $pedidoId);
                } catch (\Exception $e) {
                }

                // Limpar carrinho no DB (usuário logado) e na sessão/cookie
                try {
                    if (session_status() === PHP_SESSION_NONE) {
                        session_start();
                    }
                } catch (\Throwable $e) {
                }

                try {
                    $usuario = $this->authService->getUsuarioLogado();
                    $uid = (int) (($usuario['id'] ?? 0));
                    if ($uid > 0) {
                        $cartId = (int) $this->getUserCartIdPreferNonEmpty($uid);
                        if ($cartId <= 0) {
                            $cart = $this->carrinhoModel->getOrCreateCarrinho($uid, null, 'BRL');
                            $cartId = is_array($cart) ? (int) ($cart['id'] ?? 0) : (int) $cart;
                        }
                        if ($cartId > 0) {
                            $this->carrinhoModel->limparCarrinho($cartId);
                        }
                    }
                } catch (\Throwable $e) {
                }

                unset($_SESSION['carrinho']);
                unset($_SESSION['carrinho_itens_ativos']);

                if (isset($_COOKIE['guest_cart'])) {
                    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
                    if (PHP_VERSION_ID >= 70300) {
                        setcookie('guest_cart', '', [
                            'expires' => time() - 3600,
                            'path' => '/',
                            'secure' => $secure,
                            'httponly' => false,
                            'samesite' => 'Lax',
                        ]);
                    } else {
                        setcookie('guest_cart', '', time() - 3600, '/; samesite=Lax', '', $secure, false);
                    }
                }
            }

            $this->json([
                'success' => ($status === 'SUCCEEDED'),
                'pedido_id' => $pedidoId,
                'payment_intent_id' => $paymentIntentId,
                'status' => $status,
            ]);
        } catch (\Exception $e) {
            $this->json(['success' => false, 'error' => $e->getMessage()], 500);
        }
    }
    
    public function conclusao(Request $request) {
        $pedidoId = $request->getParam('id');
        
        if (!$pedidoId) {
            $this->redirect('/produtos');
            return;
        }
        
        // Obter dados do pedido (normalizado para exibição)
        // Importante: não altera registros; converte apenas na camada de leitura quando necessário.
        $pedidoModel = new \App\Models\PedidoEcommerce();
        $pedido = $pedidoModel->getComDetalhes((int) $pedidoId);
        
        if (!$pedido) {
            $this->redirect('/produtos');
            return;
        }

        $paymentDetails = null;
        $pixQrCode = null;
        $splitPagamentos = [];

        // Se existir split no pedido_pagamentos, carregar para exibição
        try {
            $dbSplit = \Config\Database::getConnection();
            $st = $dbSplit->prepare('SELECT componente, gateway, metodo, moeda, valor, status, invoice_url, bank_slip_url, digitable_line, pix_encoded_image, pix_payload FROM pedido_pagamentos WHERE pedido_id = :p ORDER BY id ASC');
            $st->execute([':p' => (int) $pedidoId]);
            $rows = $st->fetchAll(\PDO::FETCH_ASSOC) ?: [];
            foreach ($rows as $r) {
                $comp = strtolower(trim((string) ($r['componente'] ?? '')));
                if ($comp === '') continue;
                $splitPagamentos[$comp] = $r;
            }
        } catch (\Exception $e) {
            $splitPagamentos = [];
        }

        // Determinar forma/billingType (fallback para permitir renderização mesmo sem paymentDetails)
        $billingType = strtoupper((string) ($pedido['forma_pagamento'] ?? ''));
        if ($billingType === 'CARTAO_CREDITO') {
            $billingType = 'CREDIT_CARD';
        }

        // AppMax: não depende de consulta externa aqui; usar dados persistidos no pedido (quando disponíveis)
        $gatewayPedido = strtolower(trim((string) ($pedido['payment_gateway'] ?? ($pedido['pagamento_gateway'] ?? ''))));
        if ($gatewayPedido === 'appmax') {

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

        } else {
            // Legado Asaas
            try {
                if (!empty($pedido['payment_gateway']) && $pedido['payment_gateway'] === 'asaas' && !empty($pedido['payment_id'])) {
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

        // Fallback universal: buscar PIX de qualquer componente em pedido_pagamentos
        if ($billingType === 'PIX' && empty($pixQrCode) && !empty($splitPagamentos)) {
            foreach ($splitPagamentos as $row) {
                if (!is_array($row)) continue;
                $img = trim((string) ($row['pix_encoded_image'] ?? ''));
                $pay = trim((string) ($row['pix_payload'] ?? ''));
                $invUrl = trim((string) ($row['invoice_url'] ?? ''));

                // Se a imagem é uma URL (Stripe), usar como URL direta
                $isImgUrl = ($img !== '' && (strpos($img, 'http') === 0));

                if ($img !== '' || $pay !== '' || $invUrl !== '') {
                    $pixQrCode = [
                        'encodedImage' => (!$isImgUrl && $img !== '') ? $img : null,
                        'imageUrl' => $isImgUrl ? $img : null,
                        'payload' => $pay !== '' ? $pay : null,
                        'hostedUrl' => $invUrl !== '' ? $invUrl : null,
                    ];
                    break;
                }
            }
        }

        // Se não temos paymentDetails por gateway (ex.: split), ao menos expor billingType para a view
        if (empty($paymentDetails)) {
            $paymentDetails = [
                'billingType' => $billingType,
                'status' => (string) ($pedido['payment_status'] ?? ''),
            ];
        }
        
        // Calcular valor BRL do PIX Stripe para exibição
        $pixBrlValor = null;
        $pixBrlTaxa = null;
        $isStripePix = false;
        foreach ($splitPagamentos as $sp) {
            if (is_array($sp) && strtolower(trim((string) ($sp['gateway'] ?? ''))) === 'stripe' && strtolower(trim((string) ($sp['metodo'] ?? ''))) === 'pix') {
                $isStripePix = true;
                $pixBrlValor = (float) ($sp['valor'] ?? 0);
                break;
            }
        }
        if ($isStripePix && ($pixBrlValor === null || $pixBrlValor <= 0)) {
            // Calcular a partir do total USD
            $totalUsd = (float) ($pedido['total'] ?? ($pedido['valor_total'] ?? 0));
            $txConv = 1.0;
            try {
                $txFromCarrinho = (float) $this->carrinhoModel->getTaxaConversao('BRL');
                if ($txFromCarrinho > 1.01) $txConv = $txFromCarrinho;
            } catch (\Exception $e) {}
            if ($txConv <= 1.01) {
                try {
                    $dbTx = \Config\Database::getConnection();
                    foreach (['configuracoes_sistema', 'configuracoes', 'settings'] as $tbl) {
                        try {
                            $stCfg = $dbTx->prepare("SELECT valor FROM {$tbl} WHERE chave = 'usd_brl_rate' LIMIT 1");
                            $stCfg->execute();
                            $v = (float) str_replace(',', '.', (string) ($stCfg->fetchColumn() ?: '0'));
                            if ($v > 1.01) { $txConv = $v; break; }
                        } catch (\Exception $e) {}
                    }
                } catch (\Exception $e) {}
            }
            if ($txConv <= 1.01) {
                try {
                    $dbTx2 = \Config\Database::getConnection();
                    $stTx = $dbTx2->prepare("SELECT taxa_conversao FROM configuracoes_moeda WHERE moeda_origem = 'USD' AND moeda_destino = 'BRL' ORDER BY id DESC LIMIT 1");
                    $stTx->execute();
                    $tx = (float) ($stTx->fetchColumn() ?: 0);
                    if ($tx > 1.01) $txConv = $tx;
                } catch (\Exception $e) {}
            }
            if ($txConv <= 1.01) $txConv = \App\Core\ExchangeRate::getUsdToBrl();

            $pixBrlValor = round($totalUsd * $txConv, 2);
            $pixBrlTaxa = $txConv;
        }
        if ($isStripePix && $pixBrlValor > 0 && $pixBrlTaxa === null) {
            // Calcular taxa a partir dos valores
            $totalUsd = (float) ($pedido['total'] ?? ($pedido['valor_total'] ?? 0));
            if ($totalUsd > 0) {
                $pixBrlTaxa = round($pixBrlValor / $totalUsd, 2);
            }
        }

        $this->view('checkout/conclusao', [
            'pedido' => $pedido,
            'itens' => (array) ($pedido['items'] ?? []),
            'paymentDetails' => $paymentDetails,
            'pixQrCode' => $pixQrCode,
            'splitPagamentos' => $splitPagamentos,
            'pixBrlValor' => $pixBrlValor,
            'pixBrlTaxa' => $pixBrlTaxa,
        ]);
    }
    
    private function salvarItensPedido($pedidoId, $carrinho) {
        $db = \Config\Database::getConnection();

        $startedTx = false;
        try {
            if (!$db->inTransaction()) {
                $db->beginTransaction();
                $startedTx = true;
            }
        } catch (\Throwable $e) {
            $startedTx = false;
        }

        $itensTable = $this->pickPedidoItensTable($db, (int) $pedidoId);

        // Descobrir colunas disponíveis na tabela de itens (compatibilidade entre schemas)
        $colsItens = [];
        try {
            $stmtCols = $db->query('DESCRIBE ' . $itensTable);
            $colsItens = $stmtCols ? $stmtCols->fetchAll(\PDO::FETCH_COLUMN) : [];
        } catch (\Exception $e) {
            $colsItens = [];
        }
        
        // Detectar colunas de estoque
        $prodCols = [];
        try {
            $st = $db->query('DESCRIBE produtos');
            $prodCols = $st ? ($st->fetchAll(\PDO::FETCH_COLUMN) ?: []) : [];
        } catch (\Throwable $e) {
            $prodCols = [];
        }
        $prodStockCol = null;
        foreach (['stock', 'estoque'] as $c) {
            if (is_array($prodCols) && in_array($c, $prodCols, true)) {
                $prodStockCol = $c;
                break;
            }
        }

        $hasProdutoVariacoes = false;
        try {
            $st = $db->query("SHOW TABLES LIKE 'produto_variacoes'");
            $hasProdutoVariacoes = (bool) ($st && $st->fetch());
        } catch (\Throwable $e) {
            $hasProdutoVariacoes = false;
        }
        $varCols = [];
        if ($hasProdutoVariacoes) {
            try {
                $st = $db->query('DESCRIBE produto_variacoes');
                $varCols = $st ? ($st->fetchAll(\PDO::FETCH_COLUMN) ?: []) : [];
            } catch (\Throwable $e) {
                $varCols = [];
            }
        }
        $varStockCol = null;
        foreach (['stock', 'estoque'] as $c) {
            if (is_array($varCols) && in_array($c, $varCols, true)) {
                $varStockCol = $c;
                break;
            }
        }

        $prodControlaCol = null;
        foreach (['controla_estoque', 'manage_stock'] as $c) {
            if (is_array($prodCols) && in_array($c, $prodCols, true)) {
                $prodControlaCol = $c;
                break;
            }
        }

        $stmtStockProduto = null;
        if (!empty($prodStockCol)) {
            $stmtStockProduto = $db->prepare('UPDATE produtos SET ' . $prodStockCol . ' = ' . $prodStockCol . ' - ? WHERE id = ? AND ' . $prodStockCol . ' >= ?');
        }
        $stmtStockVariacao = null;
        if (!empty($varStockCol)) {
            $stmtStockVariacao = $db->prepare('UPDATE produto_variacoes SET ' . $varStockCol . ' = ' . $varStockCol . ' - ? WHERE id = ? AND ' . $varStockCol . ' >= ?');
        }

        $temListaCompras = false;
        $colsLista = [];
        try {
            $st = $db->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?");
            $st->execute(['lista_compras']);
            $temListaCompras = ((int) ($st->fetchColumn() ?: 0) > 0);
        } catch (\Throwable $e) {
            $temListaCompras = false;
        }
        if ($temListaCompras) {
            try {
                $st = $db->query('DESCRIBE lista_compras');
                $colsLista = $st ? ($st->fetchAll(\PDO::FETCH_COLUMN) ?: []) : [];
            } catch (\Throwable $e) {
                $colsLista = [];
            }
        }
        $listaTemPedidoId = $temListaCompras && is_array($colsLista) && in_array('pedido_id', $colsLista, true);
        $listaTemProdutoId = $temListaCompras && is_array($colsLista) && in_array('produto_id', $colsLista, true);
        $listaTemStatus = $temListaCompras && is_array($colsLista) && in_array('status', $colsLista, true);
        $listaTemTipo = $temListaCompras && is_array($colsLista) && in_array('tipo_compra', $colsLista, true);
        $listaQtdCol = '';
        if ($temListaCompras && is_array($colsLista) && in_array('quantidade_faltante', $colsLista, true)) {
            $listaQtdCol = 'quantidade_faltante';
        } elseif ($temListaCompras && is_array($colsLista) && in_array('quantidade_necessaria', $colsLista, true)) {
            $listaQtdCol = 'quantidade_necessaria';
        }

        $criouPendenciaLista = false;

        try {
            foreach ($carrinho as $item) {
                $this->debugLog('[CHECKOUT_ITENS] Item do carrinho: ' . json_encode($item));
            
            // Validar se o produto existe antes de inserir
            $produtoId = $item['produto_id'] ?? $item['id'] ?? null;
            if (empty($produtoId)) {
                $this->debugLog('[CHECKOUT_ITENS] Produto ID vazio, pulando item');
                continue;
            }

            // Itens de pacote/fatura: inserir diretamente sem validar na tabela produtos
            $tipoItemSalvar = $item['tipo_item'] ?? 'produto';
            if ($tipoItemSalvar === 'pacote_redirecionamento' || $tipoItemSalvar === 'fatura_adicional' || (int) $produtoId >= 999990) {
                $this->debugLog('[CHECKOUT_ITENS] Item de pacote/fatura, inserindo direto');
                $nomePacote = (string) ($item['nome'] ?? ($item['name'] ?? ($item['nome_item'] ?? '')));
                $qtdPacote = (int) ($item['quantidade'] ?? 1);
                $precoPacote = (float) ($item['preco_unitario'] ?? ($item['price'] ?? 0));
                $pesoPacote = (float) ($item['stored_peso_unit'] ?? ($item['peso_kg'] ?? ($item['weight'] ?? 0)));
                $declarationVal = (float) ($item['declaration_value'] ?? 0);
                $pacoteIdItem = (int) ($item['pacote_id'] ?? 0);

                // Se nome vazio, buscar do pacote no banco
                if ($nomePacote === '' && $pacoteIdItem > 0) {
                    try {
                        $stNome = $db->prepare('SELECT nome FROM pacotes_recebidos WHERE id = ? LIMIT 1');
                        $stNome->execute([$pacoteIdItem]);
                        $nomePacote = (string) ($stNome->fetchColumn() ?: 'Pacote Redirecionamento');
                    } catch (\Throwable $e) {
                        $nomePacote = 'Pacote Redirecionamento';
                    }
                }
                if ($nomePacote === '') {
                    $nomePacote = 'Pacote Redirecionamento';
                }

                $colsInsP = ['pedido_id', 'produto_id', 'quantidade'];
                $valsInsP = [(int) $pedidoId, (int) $produtoId, $qtdPacote];
                $phP = ['?', '?', '?'];

                // Buscar NCM do pacote se não veio no item
                $ncmPacote = (string) ($item['ncm'] ?? '');
                if ($ncmPacote === '' && $pacoteIdItem > 0) {
                    try {
                        $stNcm = $db->prepare('SELECT ncm FROM pacotes_recebidos WHERE id = ? LIMIT 1');
                        $stNcm->execute([$pacoteIdItem]);
                        $ncmPacote = (string) ($stNcm->fetchColumn() ?: '');
                    } catch (\Throwable $e) {}
                }

                // declaration_value: priorizar o valor do carrinho (preenchido pelo cliente)
                // O carrinho armazena em carrinho_items.declaration_value
                // O $item vem do getCarrinhoForCheckout que já inclui declaration_value
                if ($declarationVal <= 0 && $pacoteIdItem > 0) {
                    // Tentar buscar do carrinho_items
                    try {
                        $stDecl = $db->prepare(
                            "SELECT declaration_value FROM carrinho_items WHERE pacote_id = ? AND tipo_item = 'pacote_redirecionamento' ORDER BY id DESC LIMIT 1"
                        );
                        $stDecl->execute([$pacoteIdItem]);
                        $declFromCart = (float) ($stDecl->fetchColumn() ?: 0);
                        if ($declFromCart > 0) $declarationVal = $declFromCart;
                    } catch (\Throwable $e) {}
                }

                // comprovante_url: buscar do carrinho_items se não veio
                $comprovanteUrl = $item['comprovante_url'] ?? null;
                if (empty($comprovanteUrl) && $pacoteIdItem > 0) {
                    try {
                        $stComp = $db->prepare(
                            "SELECT comprovante_url FROM carrinho_items WHERE pacote_id = ? AND tipo_item = 'pacote_redirecionamento' ORDER BY id DESC LIMIT 1"
                        );
                        $stComp->execute([$pacoteIdItem]);
                        $compFromCart = $stComp->fetchColumn();
                        if ($compFromCart) $comprovanteUrl = $compFromCart;
                    } catch (\Throwable $e) {}
                }

                if (in_array('nome', $colsItens, true)) { $colsInsP[] = 'nome'; $valsInsP[] = $nomePacote; $phP[] = '?'; }
                elseif (in_array('produto_nome', $colsItens, true)) { $colsInsP[] = 'produto_nome'; $valsInsP[] = $nomePacote; $phP[] = '?'; }
                if (in_array('preco_unitario', $colsItens, true)) { $colsInsP[] = 'preco_unitario'; $valsInsP[] = ($declarationVal > 0 ? $declarationVal : $precoPacote); $phP[] = '?'; }
                elseif (in_array('valor_unitario', $colsItens, true)) { $colsInsP[] = 'valor_unitario'; $valsInsP[] = ($declarationVal > 0 ? $declarationVal : $precoPacote); $phP[] = '?'; }
                if (in_array('subtotal', $colsItens, true)) { $colsInsP[] = 'subtotal'; $valsInsP[] = ($declarationVal > 0 ? $declarationVal : $precoPacote) * $qtdPacote; $phP[] = '?'; }
                if (in_array('peso_kg', $colsItens, true)) { $colsInsP[] = 'peso_kg'; $valsInsP[] = $pesoPacote; $phP[] = '?'; }
                elseif (in_array('peso', $colsItens, true)) { $colsInsP[] = 'peso'; $valsInsP[] = $pesoPacote; $phP[] = '?'; }
                if (in_array('declaration_value', $colsItens, true)) { $colsInsP[] = 'declaration_value'; $valsInsP[] = $declarationVal; $phP[] = '?'; }
                if (in_array('tipo_item', $colsItens, true)) { $colsInsP[] = 'tipo_item'; $valsInsP[] = $tipoItemSalvar; $phP[] = '?'; }
                if (in_array('pacote_id', $colsItens, true)) { $colsInsP[] = 'pacote_id'; $valsInsP[] = $pacoteIdItem > 0 ? $pacoteIdItem : null; $phP[] = '?'; }
                if (in_array('foto_url', $colsItens, true)) { $colsInsP[] = 'foto_url'; $valsInsP[] = $item['foto_url'] ?? null; $phP[] = '?'; }
                if (in_array('comprovante_url', $colsItens, true)) { $colsInsP[] = 'comprovante_url'; $valsInsP[] = $comprovanteUrl; $phP[] = '?'; }
                if (in_array('ncm', $colsItens, true)) { $colsInsP[] = 'ncm'; $valsInsP[] = $ncmPacote; $phP[] = '?'; }
                if (in_array('nome_item', $colsItens, true)) { $colsInsP[] = 'nome_item'; $valsInsP[] = $nomePacote; $phP[] = '?'; }
                if (in_array('nome_produto', $colsItens, true)) { $colsInsP[] = 'nome_produto'; $valsInsP[] = $nomePacote; $phP[] = '?'; }

                $sqlInsP = 'INSERT INTO ' . $itensTable . ' (' . implode(', ', $colsInsP) . ') VALUES (' . implode(', ', $phP) . ')';
                $stInsP = $db->prepare($sqlInsP);
                $stInsP->execute($valsInsP);

                // Atualizar status do pacote E salvar declaration_value como backup no pacotes_recebidos
                if ($pacoteIdItem > 0) {
                    try {
                        // Garantir coluna declaration_value no pacotes_recebidos
                        try {
                            $db->exec("ALTER TABLE pacotes_recebidos ADD COLUMN declaration_value DECIMAL(10,2) NULL");
                        } catch (\Throwable $e) {} // ignora se já existe

                        $updateFields = ['status = ?', 'pedido_id = ?'];
                        $updateParams = ['pedido_criado', (int) $pedidoId];
                        if ($declarationVal > 0) {
                            $updateFields[] = 'declaration_value = ?';
                            $updateParams[] = $declarationVal;
                        }
                        $updateParams[] = $pacoteIdItem;
                        $db->prepare('UPDATE pacotes_recebidos SET ' . implode(', ', $updateFields) . ' WHERE id = ?')
                           ->execute($updateParams);
                    } catch (\Throwable $e) {}
                }

                continue;
            }
            
            $stmt = $db->prepare("SELECT id FROM produtos WHERE id = ?");
            $stmt->execute([$produtoId]);
            $produto = $stmt->fetch(\PDO::FETCH_ASSOC);
            
            if (!$produto) {
                $this->debugLog('[CHECKOUT_ITENS] Produto ID ' . $produtoId . ' nao encontrado, pulando item');
                continue;
            }
            
            $this->debugLog('[CHECKOUT_ITENS] Produto ID ' . $produtoId . ' validado');

            // Buscar dados do produto para persistir no pedido
            $produtoRow = null;
            try {
                $colsProd = [];
                try {
                    $stDesc = $db->query('DESCRIBE produtos');
                    $colsProd = $stDesc ? ($stDesc->fetchAll(\PDO::FETCH_COLUMN) ?: []) : [];
                } catch (\Exception $e) { $colsProd = []; }

                $select = ['id'];
                if (in_array('name', $colsProd, true)) $select[] = 'name';
                if (in_array('nome', $colsProd, true)) $select[] = 'nome';
                if (in_array('sku', $colsProd, true)) $select[] = 'sku';
                if (in_array('url_original', $colsProd, true)) $select[] = 'url_original';
                if (!empty($prodControlaCol) && in_array($prodControlaCol, $colsProd, true)) {
                    $select[] = $prodControlaCol;
                }
                if (!empty($prodStockCol) && in_array($prodStockCol, $colsProd, true) && !in_array($prodStockCol, $select, true)) {
                    $select[] = $prodStockCol;
                }
                if (in_array('venda_sob_demanda', $colsProd, true)) {
                    $select[] = 'venda_sob_demanda';
                }
                $stmtP = $db->prepare('SELECT ' . implode(', ', array_values(array_unique($select))) . ' FROM produtos WHERE id = ? LIMIT 1');
                $stmtP->execute([$produtoId]);
                $produtoRow = $stmtP->fetch(\PDO::FETCH_ASSOC);
            } catch (\Exception $e) {
                $produtoRow = null;
            }

            $nomeProduto = (string) (
                $item['nome'] ??
                $item['name'] ??
                ($item['produto_nome'] ?? null) ??
                ($produtoRow['nome'] ?? ($produtoRow['name'] ?? ''))
            );
            if (trim($nomeProduto) === '') {
                $nomeProduto = 'Produto #' . $produtoId;
            }
            $skuProduto = (string) (
                $item['sku'] ??
                ($item['referencia'] ?? null) ??
                ($produtoRow['sku'] ?? '')
            );
            $urlOriginal = (string) (
                $item['url_original'] ??
                ($item['url'] ?? null) ??
                ($produtoRow['url_original'] ?? '')
            );

            $variacaoId = null;
            $variacaoLabel = null;
            $variacaoAtributos = null;
            if (isset($item['variacao']) && is_array($item['variacao'])) {
                $variacaoId = $item['variacao']['id'] ?? null;
                $variacaoLabel = $item['variacao']['label'] ?? null;
                $variacaoAtributos = $item['variacao']['atributos'] ?? null;
            }

            $produtoVariacaoId = null;
            if (isset($item['produto_variacao_id']) && $item['produto_variacao_id'] !== '' && $item['produto_variacao_id'] !== null) {
                $pv = (int) $item['produto_variacao_id'];
                if ($pv > 0) {
                    $produtoVariacaoId = $pv;
                }
            }
            
            // Verificar diferentes campos de preço
            $precoUnitario = $item['preco_unitario'] ?? $item['price'] ?? $item['preco'] ?? 0;
            $quantidade = $item['quantidade'] ?? 1;
            
            $this->debugLog('[CHECKOUT_ITENS] Preco unitario: ' . $precoUnitario . ', Quantidade: ' . $quantidade);
            
            $cols = ['pedido_id', 'produto_id', 'quantidade', 'preco_unitario', 'subtotal', 'created_at'];
            $vals = [$pedidoId, $produtoId, $quantidade, $precoUnitario, $precoUnitario * $quantidade];
            $placeholders = ['?', '?', '?', '?', '?', 'NOW()'];

            // Campos de auditoria para o admin (se existirem no schema)
            if (is_array($colsItens) && in_array('nome_produto', $colsItens, true)) {
                $cols[] = 'nome_produto';
                $vals[] = $nomeProduto;
                $placeholders[] = '?';
            }
            if (is_array($colsItens) && in_array('nome_produto_sku', $colsItens, true)) {
                $cols[] = 'nome_produto_sku';
                $vals[] = $skuProduto;
                $placeholders[] = '?';
            }
            if (is_array($colsItens) && in_array('url_original', $colsItens, true)) {
                $cols[] = 'url_original';
                $vals[] = $urlOriginal;
                $placeholders[] = '?';
            }
            if (is_array($colsItens) && in_array('variacao_id', $colsItens, true)) {
                $cols[] = 'variacao_id';
                // variacao_id pode vir como hash (assessoria) - só inserir se for numérico
                $variacaoIdVal = $variacaoId;
                if ($variacaoIdVal !== null && !is_numeric($variacaoIdVal)) {
                    $variacaoIdVal = null;
                }
                $vals[] = $variacaoIdVal;
                $placeholders[] = '?';
            }
            if (is_array($colsItens) && in_array('variacao_label', $colsItens, true)) {
                $cols[] = 'variacao_label';
                $vals[] = $variacaoLabel;
                $placeholders[] = '?';
            }
            if (is_array($colsItens) && in_array('variacao_atributos', $colsItens, true)) {
                $cols[] = 'variacao_atributos';
                $vals[] = (is_array($variacaoAtributos) ? json_encode($variacaoAtributos) : null);
                $placeholders[] = '?';
            }

            if (is_array($colsItens) && in_array('produto_variacao_id', $colsItens, true)) {
                $cols[] = 'produto_variacao_id';
                $vals[] = $produtoVariacaoId;
                $placeholders[] = '?';
            }

            // Dados do item gratuito promocional
            $isFreeOffer = !empty($item['is_free_offer']);
            if ($isFreeOffer && is_array($colsItens) && in_array('is_free_offer', $colsItens, true)) {
                $cols[] = 'is_free_offer';
                $vals[] = 1;
                $placeholders[] = '?';
            }
            if ($isFreeOffer && is_array($colsItens) && in_array('free_offer_original_price', $colsItens, true)) {
                $cols[] = 'free_offer_original_price';
                $vals[] = (float) ($item['free_offer_original_price'] ?? $precoUnitario);
                $placeholders[] = '?';
            }
            if ($isFreeOffer && is_array($colsItens) && in_array('free_offer_exempt_tax', $colsItens, true)) {
                $cols[] = 'free_offer_exempt_tax';
                $vals[] = 1;
                $placeholders[] = '?';
            }

            // Valor informado manualmente pelo cliente (assessoria - revisão pendente)
            if (!empty($item['valor_informado_cliente']) && is_array($colsItens) && in_array('valor_informado_cliente', $colsItens, true)) {
                $cols[] = 'valor_informado_cliente';
                $vals[] = 1;
                $placeholders[] = '?';
            }
            if (!empty($item['observacao_cliente']) && is_array($colsItens) && in_array('observacao_cliente', $colsItens, true)) {
                $cols[] = 'observacao_cliente';
                $vals[] = (string) $item['observacao_cliente'];
                $placeholders[] = '?';
            }
            // Peso manual informado pelo cliente (assessoria - revisão pendente)
            if (!empty($item['peso_manual']) && is_array($colsItens) && in_array('peso_manual', $colsItens, true)) {
                $cols[] = 'peso_manual';
                $vals[] = (float) $item['peso_manual'];
                $placeholders[] = '?';
            }

            // Item de brinde vinculado
            $isBrindeItem = !empty($item['is_brinde']);
            if ($isBrindeItem && is_array($colsItens) && in_array('is_brinde', $colsItens, true)) {
                $cols[] = 'is_brinde';
                $vals[] = 1;
                $placeholders[] = '?';
            }

                $sql = 'INSERT INTO ' . $itensTable . ' (' . implode(', ', $cols) . ') VALUES (' . implode(', ', $placeholders) . ')';
                $stmt = $db->prepare($sql);
                $stmt->execute($vals);
            
                $this->debugLog('[CHECKOUT_ITENS] Item inserido: produto_id=' . $produtoId . ', quantidade=' . $quantidade . ', valor=' . ($precoUnitario * $quantidade));

                // Registrar devolução de impostos pendente para itens de brinde
                $isBrinde = !empty($item['is_brinde']);
                if ($isBrinde) {
                    try {
                        $brindeService = new \App\Services\BrindeService();
                        $brindePrecoOriginal = (float) ($item['brinde_preco_original'] ?? 0);
                        if ($brindePrecoOriginal > 0) {
                            $impostosBrinde = $brindeService->calcularImpostosBrinde($brindePrecoOriginal);
                            if ($impostosBrinde > 0 && $pedidoId > 0 && $uid > 0) {
                                $brindeService->registrarDevolucaoPendente(
                                    (int) $pedidoId,
                                    (int) $uid,
                                    (int) $produtoId,
                                    $impostosBrinde,
                                    null,
                                    null
                                );
                                error_log("[BRINDE] Devolução pendente registrada: pedido={$pedidoId} produto={$produtoId} imposto=US\${$impostosBrinde}");
                            }
                        }
                    } catch (\Exception $e) {
                        error_log('[BRINDE] Erro ao registrar devolução no checkout: ' . $e->getMessage());
                    }
                }

                $controlaEstoque = !empty($prodStockCol);
                if (!empty($prodControlaCol) && is_array($produtoRow) && array_key_exists($prodControlaCol, $produtoRow)) {
                    $raw = $produtoRow[$prodControlaCol];
                    $controlaEstoque = !empty($raw) && (string) $raw !== '0' && strtolower((string) $raw) !== 'false';
                }
                // Venda sob demanda: não debita estoque físico. Toda a quantidade vira
                // pendência em lista_compras (ramo 'else' abaixo), igual ao PaymentService.
                if (is_array($produtoRow) && (int) ($produtoRow['venda_sob_demanda'] ?? 0) === 1) {
                    $controlaEstoque = false;
                }

                if ($controlaEstoque) {
                    if ($produtoVariacaoId !== null) {
                        if (!$stmtStockVariacao) {
                            throw new \Exception('Estoque insuficiente');
                        }
                        $stmtStockVariacao->execute([(int) $quantidade, (int) $produtoVariacaoId, (int) $quantidade]);
                        if ((int) $stmtStockVariacao->rowCount() <= 0) {
                            throw new \Exception('Estoque insuficiente');
                        }
                    } else {
                        if (!$stmtStockProduto) {
                            throw new \Exception('Estoque insuficiente');
                        }
                        $stmtStockProduto->execute([(int) $quantidade, (int) $produtoId, (int) $quantidade]);
                        if ((int) $stmtStockProduto->rowCount() <= 0) {
                            throw new \Exception('Estoque insuficiente');
                        }
                    }
                } else {
                    if ($temListaCompras && $listaTemPedidoId && $listaTemProdutoId && $listaQtdCol !== '') {
                        try {
                            $faltante = (int) $quantidade;

                            // Considerar estoque cadastrado para registrar apenas o faltante (quando houver coluna)
                            if ($produtoVariacaoId !== null && !empty($varStockCol)) {
                                try {
                                    $stS = $db->prepare('SELECT ' . $varStockCol . ' FROM produto_variacoes WHERE id = ? LIMIT 1');
                                    $stS->execute([(int) $produtoVariacaoId]);
                                    $stockAtual = (int) ($stS->fetchColumn() ?: 0);
                                    $faltante = max(0, ((int) $quantidade) - $stockAtual);
                                } catch (\Exception $e) {
                                }
                            } elseif ($produtoVariacaoId === null && !empty($prodStockCol)
                                && !(is_array($produtoRow) && (int) ($produtoRow['venda_sob_demanda'] ?? 0) === 1)) {
                                // Para venda sob demanda, NÃO descontar estoque: a quantidade
                                // inteira vira pendência (igual ao PaymentService).
                                try {
                                    $stS = $db->prepare('SELECT ' . $prodStockCol . ' FROM produtos WHERE id = ? LIMIT 1');
                                    $stS->execute([(int) $produtoId]);
                                    $stockAtual = (int) ($stS->fetchColumn() ?: 0);
                                    $faltante = max(0, ((int) $quantidade) - $stockAtual);
                                } catch (\Exception $e) {
                                }
                            }

                            if ($faltante <= 0) {
                                continue;
                            }

                            $sqlFind = 'SELECT id, ' . $listaQtdCol . ' AS qtd FROM lista_compras WHERE pedido_id = ? AND produto_id = ?';
                            $params = [(int) $pedidoId, (int) $produtoId];
                            if ($listaTemStatus) {
                                $sqlFind .= " AND status = 'pendente'";
                            }
                            if ($listaTemTipo) {
                                $sqlFind .= ' AND (tipo_compra = ? OR tipo_compra IS NULL OR tipo_compra = \"\")';
                                $params[] = 'online';
                            }
                            $sqlFind .= ' ORDER BY id DESC LIMIT 1';
                            $stFind = $db->prepare($sqlFind);
                            $stFind->execute($params);
                            $ex = $stFind->fetch(\PDO::FETCH_ASSOC);
                            if (is_array($ex) && !empty($ex['id'])) {
                                $newQtd = ((int) ($ex['qtd'] ?? 0)) + (int) $faltante;
                                $stUpd = $db->prepare('UPDATE lista_compras SET ' . $listaQtdCol . ' = ? WHERE id = ?');
                                $stUpd->execute([$newQtd, (int) $ex['id']]);
                                $criouPendenciaLista = true;
                            } else {
                                $colsIns = ['produto_id', 'pedido_id', $listaQtdCol];
                                $valsIns = [':produto_id', ':pedido_id', ':q'];
                                $pIns = [':produto_id' => (int) $produtoId, ':pedido_id' => (int) $pedidoId, ':q' => (int) $faltante];
                                if ($listaTemStatus) {
                                    $colsIns[] = 'status';
                                    $valsIns[] = "'pendente'";
                                }
                                if ($listaTemTipo) {
                                    $colsIns[] = 'tipo_compra';
                                    $valsIns[] = ':tipo_compra';
                                    $pIns[':tipo_compra'] = 'online';
                                }
                                if (in_array('data_solicitacao', $colsLista, true)) {
                                    $colsIns[] = 'data_solicitacao';
                                    $valsIns[] = 'CURDATE()';
                                }
                                $sqlIns = 'INSERT INTO lista_compras (' . implode(',', $colsIns) . ') VALUES (' . implode(',', $valsIns) . ')';
                                $stIns = $db->prepare($sqlIns);
                                $stIns->execute($pIns);
                                error_log('[LISTA_COMPRAS_INSERT] pedido=' . $pedidoId . ' produto=' . ($produtoId ?? '?') . ' caller=CheckoutController');
                                $criouPendenciaLista = true;
                            }
                        } catch (\Exception $e) {
                        }
                    }
                }
            }

            // Se gerou pendência na lista de compras, marcar pedido como pendente de conferência (quando colunas existirem)
            if ($criouPendenciaLista) {
                try {
                    $colsPed = [];
                    try {
                        $st = $db->query('DESCRIBE pedidos');
                        $colsPed = $st ? ($st->fetchAll(\PDO::FETCH_COLUMN) ?: []) : [];
                    } catch (\Exception $e) {
                        $colsPed = [];
                    }

                    $set = [];
                    $params = [':id' => (int) $pedidoId];
                    if (is_array($colsPed) && in_array('status_conferencia', $colsPed, true)) {
                        $set[] = 'status_conferencia = :sc';
                        $params[':sc'] = 'pendente';
                    }
                    if (is_array($colsPed) && in_array('origem_pedido', $colsPed, true)) {
                        $set[] = 'origem_pedido = :op';
                        $params[':op'] = 'online';
                    }
                    if (!empty($set)) {
                        $st = $db->prepare('UPDATE pedidos SET ' . implode(', ', $set) . ' WHERE id = :id');
                        $st->execute($params);
                    }
                } catch (\Exception $e) {
                }
            }

            if ($startedTx && $db->inTransaction()) {
                $db->commit();
            }
        } catch (\Exception $e) {
            if ($startedTx && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }
    
    private function salvarDadosCliente($pedidoId, $dados, $usuario) {
        try {
            $db = \Config\Database::getConnection();

            $stmtPedido = $db->prepare('SELECT usuario_id, cliente_id FROM pedidos WHERE id = ? LIMIT 1');
            $stmtPedido->execute([$pedidoId]);
            $pedidoRow = $stmtPedido->fetch(\PDO::FETCH_ASSOC);

            $usuarioId = $pedidoRow['usuario_id'] ?? null;
            $clienteId = $pedidoRow['cliente_id'] ?? null;

            // Atualizar usuario (se existir)
            if (!empty($usuarioId)) {
                $colsU = [];
                try {
                    $stmtColsU = $db->query('DESCRIBE usuarios');
                    $colsU = $stmtColsU->fetchAll(\PDO::FETCH_COLUMN);
                } catch (\Exception $e) {
                }

                $setU = [];
                $paramsU = ['id' => $usuarioId];

                if (!empty($dados['email']) && is_array($colsU) && in_array('email', $colsU, true)) {
                    $setU[] = 'email = :email';
                    $paramsU['email'] = $dados['email'];
                }

                if (!empty($dados['nome'])) {
                    if (is_array($colsU) && in_array('nome', $colsU, true)) {
                        $setU[] = 'nome = :nome';
                        $paramsU['nome'] = $dados['nome'];
                    } elseif (is_array($colsU) && in_array('name', $colsU, true)) {
                        $setU[] = 'name = :nome';
                        $paramsU['nome'] = $dados['nome'];
                    }
                }

                if (!empty($dados['telefone'])) {
                    $telefoneCol = null;
                    foreach (['telefone', 'celular', 'phone', 'whatsapp'] as $c) {
                        if (is_array($colsU) && in_array($c, $colsU, true)) {
                            $telefoneCol = $c;
                            break;
                        }
                    }
                    if (!empty($telefoneCol)) {
                        $setU[] = "{$telefoneCol} = :telefone";
                        $paramsU['telefone'] = $dados['telefone'];
                    }
                }

                if (!empty($dados['documento']) && is_array($colsU) && in_array('documento', $colsU, true)) {
                    $setU[] = 'documento = :documento';
                    $paramsU['documento'] = preg_replace('/\D+/', '', (string) $dados['documento']);
                }

                if (!empty($dados['data_nascimento']) && is_array($colsU) && in_array('data_nascimento', $colsU, true)) {
                    $setU[] = 'data_nascimento = :data_nascimento';
                    $paramsU['data_nascimento'] = $dados['data_nascimento'];
                }

                if (!empty($setU)) {
                    $sqlU = 'UPDATE usuarios SET ' . implode(', ', $setU) . ' WHERE id = :id';
                    $stmtU = $db->prepare($sqlU);
                    $stmtU->execute($paramsU);
                }
            }

            // Atualizar cliente (se existir)
            if (!empty($clienteId)) {
                $colsC = [];
                try {
                    $stmtColsC = $db->query('DESCRIBE clientes');
                    $colsC = $stmtColsC->fetchAll(\PDO::FETCH_COLUMN);
                } catch (\Exception $e) {
                }

                $setC = [];
                $paramsC = ['id' => $clienteId];

                if (!empty($dados['nome'])) {
                    if (is_array($colsC) && in_array('nome_razao_social', $colsC, true)) {
                        $setC[] = 'nome_razao_social = :nome';
                        $paramsC['nome'] = $dados['nome'];
                    } elseif (is_array($colsC) && in_array('nome', $colsC, true)) {
                        $setC[] = 'nome = :nome';
                        $paramsC['nome'] = $dados['nome'];
                    }
                }

                if (!empty($dados['email']) && is_array($colsC) && in_array('email', $colsC, true)) {
                    $setC[] = 'email = :email';
                    $paramsC['email'] = $dados['email'];
                }

                if (!empty($dados['telefone'])) {
                    $telefoneCol = null;
                    foreach (['telefone', 'celular', 'phone', 'whatsapp'] as $c) {
                        if (is_array($colsC) && in_array($c, $colsC, true)) {
                            $telefoneCol = $c;
                            break;
                        }
                    }
                    if (!empty($telefoneCol)) {
                        $setC[] = "{$telefoneCol} = :telefone";
                        $paramsC['telefone'] = $dados['telefone'];
                    }
                }

                if (!empty($dados['documento'])) {
                    $docNorm = preg_replace('/\D+/', '', (string) $dados['documento']);
                    if (is_array($colsC) && in_array('cpf_cnpj', $colsC, true)) {
                        $setC[] = 'cpf_cnpj = :documento';
                        $paramsC['documento'] = $docNorm;
                    } elseif (is_array($colsC) && in_array('documento', $colsC, true)) {
                        $setC[] = 'documento = :documento';
                        $paramsC['documento'] = $docNorm;
                    }
                }

                if (!empty($setC)) {
                    $sqlC = 'UPDATE clientes SET ' . implode(', ', $setC) . ' WHERE id = :id';
                    $stmtC = $db->prepare($sqlC);
                    $stmtC->execute($paramsC);
                }
            }

            return true;
            
        } catch (\Exception $e) {
            $this->debugLog('[CHECKOUT_DADOS_CLIENTE] Erro: ' . $e->getMessage());
            return false;
        }
    }
    
    private function obterPedidoCompleto($pedidoId) {
        $db = \Config\Database::getConnection();

        $enderecoCol = 'endereco';
        try {
            $stmtCols = $db->query('DESCRIBE enderecos');
            $cols = $stmtCols->fetchAll(\PDO::FETCH_COLUMN);
            if (is_array($cols)) {
                if (in_array('endereco', $cols, true)) {
                    $enderecoCol = 'endereco';
                } elseif (in_array('logradouro', $cols, true)) {
                    $enderecoCol = 'logradouro';
                }
            }
        } catch (\Exception $e) {
        }

        $usuarioNomeCol = null;
        $usuarioTelefoneCol = null;
        try {
            $stmtColsU = $db->query('DESCRIBE usuarios');
            $colsU = $stmtColsU->fetchAll(\PDO::FETCH_COLUMN);
            if (is_array($colsU)) {
                if (in_array('nome', $colsU, true)) {
                    $usuarioNomeCol = 'nome';
                } elseif (in_array('name', $colsU, true)) {
                    $usuarioNomeCol = 'name';
                }

                foreach (['telefone', 'celular', 'phone', 'whatsapp'] as $c) {
                    if (in_array($c, $colsU, true)) {
                        $usuarioTelefoneCol = $c;
                        break;
                    }
                }
            }
        } catch (\Exception $e) {
        }

        $clienteTemTabela = false;
        $clienteNomeCol = null;
        $clienteEmailCol = null;
        $clienteTelefoneCol = null;
        try {
            $stmtColsC = $db->query('DESCRIBE clientes');
            $colsC = $stmtColsC->fetchAll(\PDO::FETCH_COLUMN);
            if (is_array($colsC) && !empty($colsC)) {
                $clienteTemTabela = true;
                if (in_array('nome_razao_social', $colsC, true)) {
                    $clienteNomeCol = 'nome_razao_social';
                } elseif (in_array('nome', $colsC, true)) {
                    $clienteNomeCol = 'nome';
                }
                if (in_array('email', $colsC, true)) {
                    $clienteEmailCol = 'email';
                }
                foreach (['telefone', 'celular', 'phone', 'whatsapp'] as $c) {
                    if (in_array($c, $colsC, true)) {
                        $clienteTelefoneCol = $c;
                        break;
                    }
                }
            }
        } catch (\Exception $e) {
        }

        $uNomeExpr = $usuarioNomeCol ? ("u.{$usuarioNomeCol}") : 'NULL';
        $uTelExpr = $usuarioTelefoneCol ? ("u.{$usuarioTelefoneCol}") : 'NULL';
        $cNomeExpr = ($clienteTemTabela && $clienteNomeCol) ? ("c.{$clienteNomeCol}") : 'NULL';
        $cEmailExpr = ($clienteTemTabela && $clienteEmailCol) ? ("c.{$clienteEmailCol}") : 'NULL';
        $cTelExpr = ($clienteTemTabela && $clienteTelefoneCol) ? ("c.{$clienteTelefoneCol}") : 'NULL';

        $sql = "SELECT 
                    p.*,
                    p.servicos AS taxa_servico,
                    COALESCE({$cNomeExpr}, {$uNomeExpr}, p.nome) AS cliente_nome,
                    COALESCE({$cEmailExpr}, u.email) AS cliente_email,
                    COALESCE({$cTelExpr}, {$uTelExpr}) AS cliente_telefone,
                    e_ent.cep AS cep,
                    e_ent.{$enderecoCol} AS endereco,
                    e_ent.numero AS numero,
                    e_ent.complemento AS complemento,
                    e_ent.bairro AS bairro,
                    e_ent.cidade AS cidade,
                    e_ent.estado AS estado
                FROM pedidos p
                LEFT JOIN usuarios u ON p.usuario_id = u.id
                " . ($clienteTemTabela ? " LEFT JOIN clientes c ON p.cliente_id = c.id" : "") . "
                LEFT JOIN enderecos e_ent ON p.endereco_entrega_id = e_ent.id
                WHERE p.id = ?";

        $stmt = $db->prepare($sql);
        $stmt->execute([$pedidoId]);

        $pedido = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (is_array($pedido)) {
            $stPag = $pedido['pagamento_status'] ?? ($pedido['payment_status'] ?? null);
            if (is_string($stPag)) {
                $stPag = strtoupper(trim($stPag));
            }
            if (!empty($stPag) && in_array($stPag, ['APPROVED', 'CONFIRMED', 'RECEIVED', 'PAID', 'SUCCEEDED', 'SUCCESS'], true)) {
                $pedido['status'] = 'pago';
            }
        }

        return $pedido;
    }
    
    private function obterItensPedido($pedidoId) {
        $db = \Config\Database::getConnection();

        $itensTable = $this->pickPedidoItensTable($db, (int) $pedidoId);

        $produtoNomeCol = null;
        try {
            $stmtCols = $db->query('DESCRIBE produtos');
            $cols = $stmtCols->fetchAll(\PDO::FETCH_COLUMN);
            if (is_array($cols)) {
                if (in_array('nome', $cols, true)) {
                    $produtoNomeCol = 'nome';
                } elseif (in_array('name', $cols, true)) {
                    $produtoNomeCol = 'name';
                } elseif (in_array('titulo', $cols, true)) {
                    $produtoNomeCol = 'titulo';
                }
            }
        } catch (\Exception $e) {
        }

        if (!empty($produtoNomeCol)) {
            $sql = "SELECT 
                        pi.*,
                        COALESCE(pi.nome_produto, pr.{$produtoNomeCol}) AS nome
                    FROM {$itensTable} pi
                    LEFT JOIN produtos pr ON pi.produto_id = pr.id
                    WHERE pi.pedido_id = ?";
        } else {
            $sql = "SELECT 
                        pi.*,
                        pi.nome_produto AS nome
                    FROM {$itensTable} pi
                    WHERE pi.pedido_id = ?";
        }
        
        $stmt = $db->prepare($sql);
        $stmt->execute([$pedidoId]);

        $itens = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (is_array($itens)) {
            // Mapear descrições de variação (quando existir produto_variacao_id)
            $colsItens = [];
            try {
                $stmtCols = $db->query('DESCRIBE ' . $itensTable);
                $colsItens = $stmtCols ? ($stmtCols->fetchAll(\PDO::FETCH_COLUMN) ?: []) : [];
            } catch (\Exception $e) {
                $colsItens = [];
            }

            $hasProdutoVariacaoId = (is_array($colsItens) && in_array('produto_variacao_id', $colsItens, true));
            $variacaoDescById = [];
            if ($hasProdutoVariacaoId) {
                $pvIds = [];
                foreach ($itens as $it) {
                    $pvi = (int) ($it['produto_variacao_id'] ?? 0);
                    if ($pvi > 0) {
                        $pvIds[$pvi] = true;
                    }
                }
                $pvIds = array_keys($pvIds);
                if (!empty($pvIds)) {
                    try {
                        $in = implode(',', array_fill(0, count($pvIds), '?'));
                        $sqlVar = '
                            SELECT pvi.produto_variacao_id, vt.nome AS tipo_nome, vo.valor AS opcao_valor
                            FROM produto_variacao_itens pvi
                            INNER JOIN variacao_tipos vt ON vt.id = pvi.tipo_id
                            INNER JOIN variacao_opcoes vo ON vo.id = pvi.opcao_id
                            WHERE pvi.produto_variacao_id IN (' . $in . ')
                            ORDER BY pvi.produto_variacao_id ASC, vt.nome ASC, vo.valor ASC
                        ';
                        $stVar = $db->prepare($sqlVar);
                        $stVar->execute($pvIds);
                        $rows = $stVar->fetchAll(\PDO::FETCH_ASSOC) ?: [];

                        $tmpPairs = [];
                        foreach ($rows as $r) {
                            $vid = (int) ($r['produto_variacao_id'] ?? 0);
                            if ($vid <= 0) continue;
                            $tn = (string) ($r['tipo_nome'] ?? '');
                            $ov = (string) ($r['opcao_valor'] ?? '');
                            if ($tn === '' || $ov === '') continue;
                            if (!isset($tmpPairs[$vid])) $tmpPairs[$vid] = [];
                            $tmpPairs[$vid][] = $tn . '=' . $ov;
                        }
                        foreach ($tmpPairs as $vid => $parts) {
                            $variacaoDescById[(int) $vid] = implode(' / ', $parts);
                        }
                    } catch (\Exception $e) {
                        $variacaoDescById = [];
                    }
                }
            }

            foreach ($itens as &$item) {
                if (empty($item['nome'])) {
                    $produtoId = $item['produto_id'] ?? null;
                    $item['nome'] = !empty($produtoId) ? ('Produto #' . $produtoId) : 'Produto';
                }

                $pvId = (int) ($item['produto_variacao_id'] ?? 0);
                if ($pvId > 0) {
                    $desc = (string) ($variacaoDescById[$pvId] ?? '');
                    if ($desc !== '') {
                        $item['variacao_descricao'] = $desc;
                        $item['variacao_label'] = $desc;
                    }
                }
            }
        }

        return $itens;
    }
    
    private function obterCarrinho($usuario) {
        $sessionId = session_id();
        
        if ($usuario) {
            return $this->carrinhoModel->getOrCreateCarrinho($usuario['id'], null, 'USD');
        } else {
            return $this->carrinhoModel->getOrCreateCarrinho(null, $sessionId, 'USD');
        }
    }
    
    private function validarDadosCheckout($dados) {
        $erros = [];

        $paisEntrega = strtoupper(trim((string) ($dados['pais'] ?? 'BR')));
        if ($paisEntrega === '') {
            $paisEntrega = 'BR';
        }
        $pais = $paisEntrega;

        // Validar forma de pagamento por país
        $formaPag = strtolower(trim((string) ($dados['forma_pagamento'] ?? '')));
        if ($pais !== 'BR' && !in_array($formaPag, ['', 'cartao_credito', 'pix'], true)) {
            $erros[] = 'Para endereços fora do Brasil, apenas Cartão de Crédito e PIX (Stripe) estão disponíveis.';
        }

        // Validar Carnê Braziliana
        if ($formaPag === 'carne_braziliana') {
            // Bloquear carnê para pedidos de assessoria
            if (!empty($_SESSION['checkout_assessoria_orcamento_id'])) {
                $erros[] = 'O Carnê Braziliana não está disponível para pedidos de assessoria.';
            }
            // Verificar se o método está ativo
            try {
                $carneServiceVal = new \App\Services\CarneService();
                $moedaVal = strtoupper(trim((string) ($dados['moeda'] ?? 'BRL')));
                $paisVal = strtoupper(trim((string) ($dados['pais'] ?? $pais)));
                if (!$carneServiceVal->isCarneDisponivel($moedaVal, $paisVal)) {
                    $erros[] = 'O método Carnê Braziliana não está disponível no momento.';
                }
            } catch (\Exception $e) {
                $erros[] = 'Erro ao verificar disponibilidade do Carnê Braziliana.';
            }
            if ($pais !== 'BR') {
                $erros[] = 'Carnê Braziliana está disponível apenas para envios ao Brasil.';
            }
            $moedaCheckout = strtoupper(trim((string) ($dados['moeda'] ?? 'BRL')));
            if ($moedaCheckout !== 'BRL') {
                $erros[] = 'Carnê Braziliana está disponível apenas para pagamentos em Reais (BRL).';
            }
            if (empty($dados['carne_termos_aceitos'])) {
                $erros[] = 'Você precisa aceitar os termos do Carnê Braziliana.';
            }
            $parcelas = (int) ($dados['carne_parcelas'] ?? 0);
            if ($parcelas < 1 || $parcelas > 12) {
                $erros[] = 'Selecione a quantidade de parcelas (1 a 12).';
            }
        }
        
        // Dados pessoais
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
        if (empty($dados['email'])) {
            $erros[] = 'E-mail é obrigatório';
        } elseif (!filter_var(trim((string) $dados['email']), FILTER_VALIDATE_EMAIL)) {
            $erros[] = 'E-mail inválido';
        }
        $doc = CpfValidator::onlyDigits((string) ($dados['documento'] ?? ''));
        if ($pais === 'BR') {
            // No Brasil o documento é obrigatório e precisa ser CPF ou CNPJ válido.
            if ($doc === '') {
                $erros[] = 'CPF/CNPJ é obrigatório para residentes no Brasil';
            } elseif (!CpfValidator::isValidDocumento($doc)) {
                $erros[] = 'CPF/CNPJ inválido';
            }
        } else {
            // Fora do BR o documento é opcional, mas se informado precisa ser válido.
            if ($doc !== '' && !CpfValidator::isValidDocumento($doc)) {
                $erros[] = 'CPF/CNPJ inválido';
            }
        }
        if (empty($dados['telefone'])) $erros[] = 'Telefone é obrigatório';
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
        
        // Endereço
        if (empty($dados['cep'])) $erros[] = 'CEP é obrigatório';
        if (empty($dados['endereco'])) $erros[] = 'Endereço é obrigatório';
        if ($pais === 'BR' && empty($dados['numero'])) $erros[] = 'Número é obrigatório';
        if ($pais === 'BR' && empty($dados['bairro'])) $erros[] = 'Bairro é obrigatório';
        if (empty($dados['cidade'])) {
            $erros[] = 'Cidade é obrigatório';
        } elseif (mb_strlen(trim((string) $dados['cidade'])) < 3) {
            $erros[] = 'Cidade deve ter no mínimo 3 caracteres';
        }
        if (in_array($pais, ['BR','US','CA'], true) && empty($dados['estado'])) $erros[] = 'Estado é obrigatório';

        // Destinatário (quando entregar para outra pessoa)
        $entregaOutro = (string) ($dados['entrega_para_outro'] ?? '0');
        $entregaOutro = ($entregaOutro === '1' || strtolower($entregaOutro) === 'true' || $entregaOutro === 'on');
        if ($entregaOutro) {
            if (empty($dados['destinatario_nome'])) {
                $erros[] = 'Nome do destinatário é obrigatório';
            }
            if (empty($dados['destinatario_telefone'])) {
                $erros[] = 'Telefone do destinatário é obrigatório';
            }
            if ($pais === 'BR') {
                $docDest = CpfValidator::onlyDigits((string) ($dados['destinatario_documento'] ?? ''));
                if ($docDest === '') {
                    $erros[] = 'CPF/CNPJ do destinatário é obrigatório para entregas no Brasil';
                } elseif (!CpfValidator::isValidDocumento($docDest)) {
                    $erros[] = 'CPF/CNPJ do destinatário inválido';
                }
            } else {
                $docDest = CpfValidator::onlyDigits((string) ($dados['destinatario_documento'] ?? ''));
                if ($docDest !== '' && !CpfValidator::isValidDocumento($docDest)) {
                    $erros[] = 'CPF/CNPJ do destinatário inválido';
                }
            }
        }
        
        // Pagamento
        if (empty($dados['forma_pagamento'])) $erros[] = 'Método de pagamento é obrigatório';
        
        // Senha (se não estiver logado)
        if (!$this->authService->estaLogado()) {
            if (empty($dados['senha'])) $erros[] = 'Senha é obrigatória';
            if (empty($dados['senha_confirmacao'])) $erros[] = 'Confirmação de senha é obrigatória';
            if ($dados['senha'] !== $dados['senha_confirmacao']) $erros[] = 'Senhas não conferem';
        }
        
        return $erros;
    }

    /**
     * Barreira final antes de criar o pedido: garante que os dados essenciais
     * (identificação, contato, documento e endereço de entrega conforme o país)
     * estejam presentes e válidos. Lança \Exception no primeiro problema para
     * IMPEDIR a criação do pedido — não deve existir pedido com dado faltando.
     *
     * Considera também o endereço selecionado (endereco_selecionado/endereco_entrega_id),
     * quando os campos de endereço não vierem soltos no formulário.
     */
    private function assertDadosPedidoCompletos(array $dados): void {
        // Resolver endereço a partir de um endereço salvo, se os campos vierem vazios.
        $endereco = [
            'pais' => trim((string) ($dados['pais'] ?? '')),
            'cep' => trim((string) ($dados['cep'] ?? '')),
            'endereco' => trim((string) ($dados['endereco'] ?? '')),
            'numero' => trim((string) ($dados['numero'] ?? '')),
            'bairro' => trim((string) ($dados['bairro'] ?? '')),
            'cidade' => trim((string) ($dados['cidade'] ?? '')),
            'estado' => trim((string) ($dados['estado'] ?? ($dados['estado_text'] ?? ''))),
        ];

        $enderecoId = 0;
        foreach (['endereco_selecionado', 'endereco_entrega_id', 'endereco_id'] as $k) {
            if (!empty($dados[$k])) {
                $enderecoId = (int) $dados[$k];
                if ($enderecoId > 0) break;
            }
        }
        if ($enderecoId > 0) {
            try {
                $addr = $this->enderecoModel->find($enderecoId);
                if (is_array($addr) && !empty($addr)) {
                    foreach ($endereco as $campo => $valor) {
                        if ($valor === '' && !empty($addr[$campo])) {
                            $endereco[$campo] = trim((string) $addr[$campo]);
                        }
                    }
                }
            } catch (\Throwable $e) {
            }
        }

        $pais = strtoupper($endereco['pais'] !== '' ? $endereco['pais'] : 'BR');

        // Dados pessoais obrigatórios
        $nome = trim((string) ($dados['nome'] ?? ''));
        if ($nome === '') {
            throw new \Exception('Nome é obrigatório para finalizar o pedido.');
        }
        $partesNome = array_values(array_filter(preg_split('/\s+/', $nome) ?: [], static fn($p) => mb_strlen(trim((string) $p)) >= 2));
        if (count($partesNome) < 2) {
            throw new \Exception('Informe nome e sobrenome para finalizar o pedido.');
        }

        $email = trim((string) ($dados['email'] ?? ''));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \Exception('E-mail válido é obrigatório para finalizar o pedido.');
        }

        $telefone = trim((string) ($dados['telefone'] ?? ''));
        if ($telefone === '') {
            throw new \Exception('Telefone é obrigatório para finalizar o pedido.');
        }

        if (trim((string) ($dados['data_nascimento'] ?? '')) === '') {
            throw new \Exception('Data de nascimento é obrigatória para finalizar o pedido.');
        }

        // Documento (CPF/CNPJ)
        $doc = CpfValidator::onlyDigits((string) ($dados['documento'] ?? ''));
        if ($pais === 'BR') {
            if ($doc === '') {
                throw new \Exception('CPF/CNPJ é obrigatório para entregas no Brasil.');
            }
            if (!CpfValidator::isValidDocumento($doc)) {
                throw new \Exception('CPF/CNPJ inválido. Corrija o documento para finalizar o pedido.');
            }
        } elseif ($doc !== '' && !CpfValidator::isValidDocumento($doc)) {
            throw new \Exception('CPF/CNPJ inválido. Corrija o documento para finalizar o pedido.');
        }

        // Endereço de entrega obrigatório
        if ($endereco['cep'] === '') {
            throw new \Exception('CEP é obrigatório para finalizar o pedido.');
        }
        if ($endereco['endereco'] === '') {
            throw new \Exception('Endereço (rua) é obrigatório para finalizar o pedido.');
        }
        if ($endereco['cidade'] === '') {
            throw new \Exception('Cidade é obrigatória para finalizar o pedido.');
        }
        if (in_array($pais, ['BR', 'US', 'CA'], true) && $endereco['estado'] === '') {
            throw new \Exception('Estado é obrigatório para finalizar o pedido.');
        }
        if ($pais === 'BR') {
            if ($endereco['numero'] === '') {
                throw new \Exception('Número do endereço é obrigatório para entregas no Brasil.');
            }
            if ($endereco['bairro'] === '') {
                throw new \Exception('Bairro é obrigatório para entregas no Brasil.');
            }
        }

        // Forma de pagamento
        if (trim((string) ($dados['forma_pagamento'] ?? '')) === '') {
            throw new \Exception('Selecione uma forma de pagamento para finalizar o pedido.');
        }
    }
    
    private function criarOuAtualizarUsuario($dados, $usuario) {
        if ($usuario) {
            // Usuário já está logado, apenas retornar ID
            return $usuario['id'];
        }
        
        // Verificar se usuário já existe
        $usuarioExistente = $this->usuarioModel->findByEmail($dados['email']);
        
        if ($usuarioExistente) {
            // Verificar senha
            if ($this->usuarioModel->authenticate($dados['email'], $dados['senha'])) {
                return $usuarioExistente['id'];
            } else {
                throw new \Exception('E-mail já cadastrado com senha diferente');
            }
        }
        
        // Criar novo usuário
        $docToSave = preg_replace('/\D+/', '', (string) ($dados['documento'] ?? ''));
        return $this->usuarioModel->create([
            'nome' => $dados['nome'],
            'email' => $dados['email'],
            'senha' => $dados['senha'],
            'telefone' => $dados['telefone'],
            'documento' => $docToSave,
            'data_nascimento' => $dados['data_nascimento'] ?? null,
            'perfil' => 'cliente'
        ]);
    }
    
    private function criarEndereco($usuarioId, $dados, $tipo) {
        $enderecoData = [
            'usuario_id' => $usuarioId,
            'tipo' => $tipo,
            'cep' => $dados['cep'],
            'endereco' => $dados['endereco'],
            'numero' => $dados['numero'] ?? '',
            'complemento' => $dados['complemento'] ?? '',
            'bairro' => $dados['bairro'] ?? '',
            'cidade' => $dados['cidade'],
            'estado' => $dados['estado'] ?? '',
            'pais' => (string) ($dados['pais'] ?? 'BR'),
            'principal' => false
        ];
        
        $this->enderecoModel->create($enderecoData);
        return $this->enderecoModel->getConnection()->lastInsertId();
    }
    
    private function registrarConsentimentoLegal($usuarioId, $dados) {
        // Aqui poderia ser implementado um registro mais detalhado do consentimento
        // Por enquanto, apenas registrar no log de auditoria
        $this->authService->registrarLogAuditoria(
            $usuarioId,
            'consentimento_legal_aceito',
            'usuarios',
            $usuarioId,
            null,
            [
                'ip' => $_SERVER['REMOTE_ADDR'],
                'data_hora' => date('Y-m-d H:i:s'),
                'versao_termo' => '1.0',
                'idioma' => 'pt-BR'
            ]
        );
    }
    
    public function calcular(Request $request) {
        if (!$this->requireFromCartOrRedirect(true)) {
            return;
        }
        if (!$this->validatePesoMaximoCarrinhoAtivoOrFail(true)) {
            return;
        }

        $dados = $request->getParams();
        
        try {
            // Obter carrinho
            $usuario = $this->authService->getUsuarioLogado();
            $carrinho = $this->obterCarrinho($usuario);
            
            if (!$carrinho) {
                $this->json(['error' => 'Carrinho não encontrado'], 400);
            }
            
            // Atualizar frete manual se informado
            if (isset($dados['frete_manual'])) {
                $this->carrinhoModel->update($carrinho['id'], [
                    'frete_manual' => floatval($dados['frete_manual'])
                ]);
                $this->carrinhoModel->atualizarTotais($carrinho['id']);
                
                // Recarregar carrinho atualizado
                $carrinho = $this->carrinhoModel->find($carrinho['id']);
            }
            
            // Obter taxa de câmbio atual
            $taxaConversao = $this->carrinhoModel->getTaxaConversao($carrinho['moeda']);
            
            $this->json([
                'success' => true,
                'carrinho' => [
                    'subtotal_produtos' => number_format($carrinho['subtotal_produtos'], 2, ',', '.'),
                    'valor_frete' => number_format($carrinho['frete_manual'], 2, ',', '.'),
                    'taxa_servico' => number_format($carrinho['taxa_servico'], 2, ',', '.'),
                    'taxa_servico_original' => isset($carrinho['taxa_servico_original']) ? number_format((float) $carrinho['taxa_servico_original'], 2, ',', '.') : null,
                    'taxa_servico_desconto_aplicado' => isset($carrinho['taxa_servico_desconto_aplicado']) ? number_format((float) $carrinho['taxa_servico_desconto_aplicado'], 2, ',', '.') : null,
                    'valor_impostos' => number_format($carrinho['valor_impostos'], 2, ',', '.'),
                    'valor_total' => number_format($carrinho['valor_total'], 2, ',', '.'),
                    'valor_total_brl' => number_format($carrinho['valor_total'] * $taxaConversao, 2, ',', '.'),
                    'peso_total' => number_format($carrinho['peso_total'], 3, ',', '.'),
                    'moeda' => $carrinho['moeda'],
                    'taxa_conversao' => $taxaConversao
                ]
            ]);
            
        } catch (\Exception $e) {
            $this->json(['error' => 'Erro ao calcular valores: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Recalcula a regra de envio para um país de destino informado, SEM recarregar
     * a página. Usado no checkout quando o cliente troca/preenche o país de entrega.
     *
     * Retorna a categoria (US/BR/OTHER), o método de envio, o frete/estimativa
     * (Shippo + markup) e, para os "demais países", a flag de atendimento manual
     * com o link de WhatsApp já montado a partir do carrinho.
     */
    public function calcularEnvioPais(Request $request) {
        if (!$this->requireFromCartOrRedirect(true)) {
            return;
        }

        $dados = $request->getParams();
        $pais = strtoupper(trim((string) ($dados['pais'] ?? 'BR')));
        if ($pais === '') {
            $pais = 'BR';
        }

        try {
            $usuario = $this->authService->getUsuarioLogado();
            $carrinho = $this->getCarrinhoForCheckout(is_array($usuario) ? $usuario : null);

            if (empty($carrinho)) {
                $this->json(['success' => false, 'error' => 'Carrinho vazio'], 400);
                return;
            }

            // Montar itens + peso total (mesma lógica de peso do index()).
            $itens = [];
            $pesoTotal = 0.0;
            foreach ($carrinho as $item) {
                $qtd = (int) ($item['quantidade'] ?? 1);
                if ($qtd < 1) $qtd = 1;
                $pesoUnit = (float) ($item['peso'] ?? ($item['peso_kg'] ?? ($item['weight'] ?? 0)));
                if ($pesoUnit <= 0) {
                    $pesoUnit = 0.5;
                }
                $pesoTotal += ($pesoUnit * $qtd);
                $preco = (float) ($item['preco_unitario'] ?? ($item['price'] ?? ($item['preco'] ?? 0)));
                $itens[] = [
                    'nome' => (string) ($item['nome'] ?? ($item['name'] ?? 'Produto')),
                    'quantidade' => $qtd,
                    'preco' => $preco,
                    'peso' => $pesoUnit,
                    'subtotal' => (float) ($item['subtotal'] ?? ($preco * $qtd)),
                ];
            }

            $enderecoTo = [
                'name' => (string) ($usuario['nome'] ?? ($usuario['name'] ?? 'Cliente')),
                'endereco' => (string) ($dados['endereco'] ?? ''),
                'complemento' => (string) ($dados['complemento'] ?? ''),
                'cidade' => (string) ($dados['cidade'] ?? ''),
                'estado' => (string) ($dados['estado'] ?? ($dados['estado_text'] ?? '')),
                'cep' => (string) ($dados['cep'] ?? ''),
                'country' => $pais,
                'telefone' => (string) ($usuario['telefone'] ?? ''),
                'email' => (string) ($usuario['email'] ?? ''),
            ];

            $envio = $this->resolverEnvioPorPais($pais, $enderecoTo, $itens, (float) $pesoTotal);
            $estimativa = $envio['estimativa'] ?? null;
            $whatsappUrl = !empty($envio['atendimento_manual'])
                ? $this->montarWhatsappAtendimento($itens, $pais, is_array($estimativa) ? $estimativa : null)
                : '';

            $this->json([
                'success' => true,
                'categoria' => (string) $envio['categoria'],
                'metodo_envio' => (string) $envio['metodo_envio'],
                'frete' => (float) $envio['frete'],
                'frete_gratis' => (bool) $envio['frete_gratis'],
                'atendimento_manual' => (bool) $envio['atendimento_manual'],
                'estimativa' => $estimativa,
                'whatsapp_url' => $whatsappUrl,
            ]);
        } catch (\Throwable $e) {
            $this->json(['success' => false, 'error' => 'Não foi possível calcular o envio para este destino.'], 500);
        }
    }

    /**
     * Salva um novo endereço de entrega a partir do checkout (via AJAX), sem
     * finalizar o pedido, e o retorna já normalizado para que o front-end possa
     * inseri-lo no seletor e marcá-lo como endereço de entrega selecionado.
     *
     * Requer usuário logado (o endereço é vinculado à conta).
     */
    public function salvarEnderecoCheckout(Request $request) {
        if (!$this->requireFromCartOrRedirect(true)) {
            return;
        }

        $usuario = $this->authService->getUsuarioLogado();
        $usuarioId = (int) ($usuario['id'] ?? 0);
        if ($usuarioId <= 0) {
            $this->json(['success' => false, 'error' => 'É necessário estar logado para salvar um endereço.'], 401);
            return;
        }

        $dados = $request->getParams();

        $pais = strtoupper(trim((string) ($dados['pais'] ?? 'BR')));
        if ($pais === '') {
            $pais = 'BR';
        }
        $cep = trim((string) ($dados['cep'] ?? ''));
        $endereco = trim((string) ($dados['endereco'] ?? ''));
        $cidade = trim((string) ($dados['cidade'] ?? ''));
        $estado = trim((string) ($dados['estado'] ?? ($dados['estado_text'] ?? '')));
        $numero = trim((string) ($dados['numero'] ?? ''));
        $complemento = trim((string) ($dados['complemento'] ?? ''));
        $bairro = trim((string) ($dados['bairro'] ?? ''));

        // Validação mínima (campos obrigatórios variam por país).
        $faltando = [];
        if ($cep === '') $faltando[] = 'CEP/ZIP';
        if ($endereco === '') $faltando[] = 'Rua';
        if (mb_strlen($cidade) < 3) $faltando[] = 'Cidade';
        if ($pais === 'BR') {
            if ($numero === '') $faltando[] = 'Número';
            if ($bairro === '') $faltando[] = 'Bairro';
        }
        if (in_array($pais, ['BR', 'US', 'CA'], true) && $estado === '') {
            $faltando[] = 'Estado';
        }
        if (!empty($faltando)) {
            $this->json(['success' => false, 'error' => 'Preencha: ' . implode(', ', $faltando) . '.'], 400);
            return;
        }

        try {
            $enderecoData = [
                'usuario_id' => $usuarioId,
                'tipo' => 'entrega',
                'cep' => $cep,
                'endereco' => $endereco,
                'numero' => $numero,
                'complemento' => $complemento,
                'bairro' => $bairro,
                'cidade' => $cidade,
                'estado' => $estado,
                'pais' => $pais,
                'principal' => false,
            ];

            $ok = $this->enderecoModel->create($enderecoData);
            if (!$ok) {
                $this->json(['success' => false, 'error' => 'Não foi possível salvar o endereço.'], 500);
                return;
            }

            $novoId = (int) $this->enderecoModel->getConnection()->lastInsertId();

            $this->json([
                'success' => true,
                'endereco' => [
                    'id' => $novoId,
                    'pais' => $pais,
                    'cep' => $cep,
                    'endereco' => $endereco,
                    'numero' => $numero,
                    'complemento' => $complemento,
                    'bairro' => $bairro,
                    'cidade' => $cidade,
                    'estado' => $estado,
                ],
            ]);
        } catch (\Throwable $e) {
            $this->json(['success' => false, 'error' => 'Erro ao salvar o endereço: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Atualiza um endereço existente do usuário logado (via AJAX, sem finalizar
     * o pedido). Verifica a posse do endereço antes de alterar.
     */
    public function atualizarEnderecoCheckout(Request $request) {
        if (!$this->requireFromCartOrRedirect(true)) {
            return;
        }

        $usuario = $this->authService->getUsuarioLogado();
        $usuarioId = (int) ($usuario['id'] ?? 0);
        if ($usuarioId <= 0) {
            $this->json(['success' => false, 'error' => 'É necessário estar logado para editar um endereço.'], 401);
            return;
        }

        $dados = $request->getParams();
        $enderecoId = (int) ($dados['id'] ?? 0);
        if ($enderecoId <= 0) {
            $this->json(['success' => false, 'error' => 'Endereço inválido.'], 400);
            return;
        }

        // Verificar posse.
        try {
            $addr = $this->enderecoModel->find($enderecoId);
        } catch (\Throwable $e) {
            $addr = null;
        }
        if (!is_array($addr) || (int) ($addr['usuario_id'] ?? 0) !== $usuarioId) {
            $this->json(['success' => false, 'error' => 'Endereço não encontrado.'], 404);
            return;
        }

        $pais = strtoupper(trim((string) ($dados['pais'] ?? 'BR')));
        if ($pais === '') {
            $pais = 'BR';
        }
        $cep = trim((string) ($dados['cep'] ?? ''));
        $endereco = trim((string) ($dados['endereco'] ?? ''));
        $cidade = trim((string) ($dados['cidade'] ?? ''));
        $estado = trim((string) ($dados['estado'] ?? ($dados['estado_text'] ?? '')));
        $numero = trim((string) ($dados['numero'] ?? ''));
        $complemento = trim((string) ($dados['complemento'] ?? ''));
        $bairro = trim((string) ($dados['bairro'] ?? ''));

        $faltando = [];
        if ($cep === '') $faltando[] = 'CEP/ZIP';
        if ($endereco === '') $faltando[] = 'Rua';
        if (mb_strlen($cidade) < 3) $faltando[] = 'Cidade';
        if ($pais === 'BR') {
            if ($numero === '') $faltando[] = 'Número';
            if ($bairro === '') $faltando[] = 'Bairro';
        }
        if (in_array($pais, ['BR', 'US', 'CA'], true) && $estado === '') {
            $faltando[] = 'Estado';
        }
        if (!empty($faltando)) {
            $this->json(['success' => false, 'error' => 'Preencha: ' . implode(', ', $faltando) . '.'], 400);
            return;
        }

        try {
            $ok = $this->enderecoModel->update($enderecoId, [
                'tipo' => (string) ($addr['tipo'] ?? 'entrega'),
                'cep' => $cep,
                'logradouro' => $endereco,
                'endereco' => $endereco,
                'numero' => $numero,
                'complemento' => $complemento,
                'bairro' => $bairro,
                'cidade' => $cidade,
                'estado' => $estado,
                'pais' => $pais,
            ]);
            if (!$ok) {
                $this->json(['success' => false, 'error' => 'Não foi possível atualizar o endereço.'], 500);
                return;
            }

            $this->json([
                'success' => true,
                'endereco' => [
                    'id' => $enderecoId,
                    'pais' => $pais,
                    'cep' => $cep,
                    'endereco' => $endereco,
                    'numero' => $numero,
                    'complemento' => $complemento,
                    'bairro' => $bairro,
                    'cidade' => $cidade,
                    'estado' => $estado,
                ],
            ]);
        } catch (\Throwable $e) {
            $this->json(['success' => false, 'error' => 'Erro ao atualizar o endereço: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Exclui um endereço do usuário logado (via AJAX). Verifica a posse antes.
     */
    public function excluirEnderecoCheckout(Request $request) {
        if (!$this->requireFromCartOrRedirect(true)) {
            return;
        }

        $usuario = $this->authService->getUsuarioLogado();
        $usuarioId = (int) ($usuario['id'] ?? 0);
        if ($usuarioId <= 0) {
            $this->json(['success' => false, 'error' => 'É necessário estar logado para excluir um endereço.'], 401);
            return;
        }

        $dados = $request->getParams();
        $enderecoId = (int) ($dados['id'] ?? 0);
        if ($enderecoId <= 0) {
            $this->json(['success' => false, 'error' => 'Endereço inválido.'], 400);
            return;
        }

        try {
            $addr = $this->enderecoModel->find($enderecoId);
        } catch (\Throwable $e) {
            $addr = null;
        }
        if (!is_array($addr) || (int) ($addr['usuario_id'] ?? 0) !== $usuarioId) {
            $this->json(['success' => false, 'error' => 'Endereço não encontrado.'], 404);
            return;
        }

        try {
            $ok = $this->enderecoModel->delete($enderecoId);
            if (!$ok) {
                $this->json(['success' => false, 'error' => 'Não foi possível excluir o endereço.'], 500);
                return;
            }
            $this->json(['success' => true, 'id' => $enderecoId]);
        } catch (\Throwable $e) {
            $this->json(['success' => false, 'error' => 'Erro ao excluir o endereço: ' . $e->getMessage()], 500);
        }
    }

    private function criarPedido($dados, $carrinho, $usuario) {
        try {
            $this->debugLog('[CRIAR_PEDIDO] Iniciando criacao do pedido');
            
            // Garantir usuário e cliente válidos - fluxo correto obrigatório
            $db = \Config\Database::getConnection();
            
            if (empty($usuario) || empty($usuario['email'])) {
                $usuario = [
                    'nome' => $dados['nome'] ?? 'Cliente',
                    'email' => $dados['email'] ?? null,
                    'documento' => $dados['documento'] ?? null,
                    'telefone' => $dados['telefone'] ?? null,
                    'senha' => $dados['senha'] ?? null,
                ];
            }

            // Garantir que documento venha do formulário se a sessão estiver vazia
            // Priorizar SEMPRE o que veio do checkout (a pessoa pode ter corrigido)
            if (!empty($dados['documento'])) {
                $usuario['documento'] = $dados['documento'];
            }

            $usuario['documento'] = preg_replace('/\D+/', '', (string) ($usuario['documento'] ?? ''));
            if (($usuario['documento'] ?? '') === '') {
                $usuario['documento'] = null;
            }

            if (empty($usuario['email'])) {
                throw new \Exception('E-mail é obrigatório para criar pedido');
            }

            $emailInformado = $usuario['email'];
            
            // 1. Buscar/criar usuário na tabela usuarios
            $stmt = $db->prepare("SELECT id FROM usuarios WHERE email = ?");
            $stmt->execute([$usuario['email']]);
            $existingUser = $stmt->fetch(\PDO::FETCH_ASSOC);

            // Se não encontrou por e-mail, tentar por documento (CPF/CNPJ) pois pode ser UNIQUE
            if ((!$existingUser || empty($existingUser['id'])) && !empty($usuario['documento'])) {
                $stmtDoc = $db->prepare("SELECT id, email, name, password, senha, role, perfil FROM usuarios WHERE REPLACE(REPLACE(REPLACE(documento, '.', ''), '-', ''), '/', '') = ? LIMIT 1");
                $stmtDoc->execute([$usuario['documento']]);
                $existingUserByDoc = $stmtDoc->fetch(\PDO::FETCH_ASSOC);
                if ($existingUserByDoc && !empty($existingUserByDoc['id'])) {
                    // Se encontrou pelo CPF mas o e-mail informado é diferente, exigir login com o e-mail correto
                    if (!$this->authService->estaLogado() && !empty($existingUserByDoc['email']) && strcasecmp((string) $existingUserByDoc['email'], (string) $emailInformado) !== 0) {
                        throw new \Exception('Já existe uma conta com esse CPF. Faça login com o e-mail cadastrado para finalizar a compra.');
                    }
                    $existingUser = ['id' => $existingUserByDoc['id']];
                    // Preferir dados já existentes do cadastro
                    if (!empty($existingUserByDoc['email'])) {
                        $usuario['email'] = $existingUserByDoc['email'];
                    }
                    if (!empty($existingUserByDoc['name']) || !empty($existingUserByDoc['nome'])) {
                        $usuario['nome'] = $existingUserByDoc['nome'] ?? $existingUserByDoc['name'];
                    }
                }
            }
            
            if ($existingUser && !empty($existingUser['id'])) {
                $usuarioId = $existingUser['id'];
                $this->debugLog('[CRIAR_PEDIDO] Usuario encontrado: ' . $usuarioId);

                // Se não estiver logado, exigir que a senha informada seja válida
                if (!$this->authService->estaLogado()) {
                    $senhaInformada = $dados['senha'] ?? $usuario['senha'] ?? null;
                    if (empty($senhaInformada)) {
                        throw new \Exception('Senha é obrigatória para concluir com este e-mail');
                    }

                    $usuarioModelApp = new \App\Models\Usuario();
                    $authOk = $usuarioModelApp->authenticate($usuario['email'], $senhaInformada);
                    if (!$authOk) {
                        throw new \Exception('E-mail já cadastrado com senha diferente');
                    }
                }
            } else {
                // Detectar colunas da tabela para compatibilidade
                $colsUsr = [];
                try {
                    $stCols = $db->query('DESCRIBE usuarios');
                    $colsUsr = $stCols ? $stCols->fetchAll(\PDO::FETCH_COLUMN) : [];
                } catch (\Exception $e) { $colsUsr = []; }

                $nomeVal = $usuario['nome'] ?? 'Cliente';
                $emailVal = $usuario['email'];
                $senhaPlano = $usuario['senha'] ?? 'temp123';
                $senhaHash = password_hash((string) $senhaPlano, PASSWORD_DEFAULT);
                $docVal = $usuario['documento'] ?? null;

                $insCols = [];
                $insPlc = [];
                $insVals = [];

                // nome / name
                if (in_array('name', $colsUsr, true)) { $insCols[] = 'name'; $insPlc[] = '?'; $insVals[] = $nomeVal; }
                if (in_array('nome', $colsUsr, true)) { $insCols[] = 'nome'; $insPlc[] = '?'; $insVals[] = $nomeVal; }
                // email
                $insCols[] = 'email'; $insPlc[] = '?'; $insVals[] = $emailVal;
                // senha / password
                if (in_array('password', $colsUsr, true)) { $insCols[] = 'password'; $insPlc[] = '?'; $insVals[] = $senhaHash; }
                if (in_array('senha', $colsUsr, true)) { $insCols[] = 'senha'; $insPlc[] = '?'; $insVals[] = $senhaHash; }
                // documento / cpf
                if (in_array('documento', $colsUsr, true)) { $insCols[] = 'documento'; $insPlc[] = '?'; $insVals[] = $docVal; }
                if (in_array('cpf', $colsUsr, true) && !in_array('documento', $colsUsr, true)) { $insCols[] = 'cpf'; $insPlc[] = '?'; $insVals[] = $docVal; }
                // timestamps
                if (in_array('created_at', $colsUsr, true)) { $insCols[] = 'created_at'; $insPlc[] = 'NOW()'; }
                if (in_array('updated_at', $colsUsr, true)) { $insCols[] = 'updated_at'; $insPlc[] = 'NOW()'; }

                $stmt = $db->prepare("INSERT INTO usuarios (" . implode(', ', $insCols) . ") VALUES (" . implode(', ', $insPlc) . ")");
                $stmt->execute($insVals);
                $usuarioId = $db->lastInsertId();
                $this->debugLog('[CRIAR_PEDIDO] Usuario criado: ' . $usuarioId);
            }

            // Garantir suite e aceite de termos para conta criada/associada no checkout
            try {
                $colsU = [];
                try {
                    $stmtColsU = $db->query('DESCRIBE usuarios');
                    $colsU = $stmtColsU ? ($stmtColsU->fetchAll(\PDO::FETCH_COLUMN) ?: []) : [];
                } catch (\Exception $e) {
                    $colsU = [];
                }

                if (!empty($usuarioId) && is_array($colsU) && !empty($colsU)) {
                    // suite: quando vazio, usar o próprio id
                    if (in_array('suite', $colsU, true)) {
                        try {
                            $stSuite = $db->prepare('UPDATE usuarios SET `suite` = ? WHERE id = ? AND (`suite` IS NULL OR `suite` = 0)');
                            $stSuite->execute([(int) $usuarioId, (int) $usuarioId]);
                        } catch (\Exception $e) {
                        }
                    }

                    // termos aceitos: o checkout sempre exige consentimento_legal, então persistimos no usuário
                    $hasConsent = !empty($dados['consentimento_legal']);
                    if ($hasConsent) {
                        $upd = [];
                        if (in_array('termos_aceitos_em', $colsU, true)) {
                            $upd['termos_aceitos_em'] = date('Y-m-d H:i:s');
                        }
                        if (in_array('termos_aceitos_ip', $colsU, true)) {
                            $upd['termos_aceitos_ip'] = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
                        }
                        if (in_array('termos_versao', $colsU, true)) {
                            $upd['termos_versao'] = '1.0';
                        }
                        if (!empty($upd)) {
                            $sets = [];
                            $params = [':id' => (int) $usuarioId];
                            foreach ($upd as $k => $v) {
                                $sets[] = $k . ' = :' . $k;
                                $params[':' . $k] = $v;
                            }
                            $sql = 'UPDATE usuarios SET ' . implode(', ', $sets) . ' WHERE id = :id';
                            $stUpd = $db->prepare($sql);
                            $stUpd->execute($params);
                        }
                    }
                }
            } catch (\Exception $e) {
            }

            // Login automático quando não estava logado
            if (!$this->authService->estaLogado()) {
                try {
                    $stmtUser = $db->prepare('SELECT * FROM usuarios WHERE id = ? LIMIT 1');
                    $stmtUser->execute([$usuarioId]);
                    $rowUser = $stmtUser->fetch(\PDO::FETCH_ASSOC);

                    if ($rowUser) {
                        $rowUser['perfil'] = $rowUser['perfil'] ?? ($rowUser['role'] ?? 'cliente');
                        $rowUser['nome'] = $rowUser['nome'] ?? ($rowUser['name'] ?? ($usuario['nome'] ?? 'Cliente'));
                        $this->authService->criarSessao($rowUser);
                    }
                } catch (\Exception $e) {
                }
            }
            
            // 2. Buscar/criar cliente na tabela clientes (foreign key obrigatória)
            $stmt = $db->prepare("SELECT id FROM clientes WHERE email = ?");
            $stmt->execute([$usuario['email']]);
            $existingClient = $stmt->fetch(\PDO::FETCH_ASSOC);

            // Se não encontrou por email, tentar por documento (cpf_cnpj pode ter UNIQUE)
            if ((!$existingClient || empty($existingClient['id'])) && !empty($usuario['documento'])) {
                try {
                    $stmtCliDoc = $db->prepare("SELECT id FROM clientes WHERE REPLACE(REPLACE(REPLACE(cpf_cnpj, '.', ''), '-', ''), '/', '') = ? LIMIT 1");
                    $stmtCliDoc->execute([$usuario['documento']]);
                    $existingClientByDoc = $stmtCliDoc->fetch(\PDO::FETCH_ASSOC);
                    if ($existingClientByDoc && !empty($existingClientByDoc['id'])) {
                        $existingClient = $existingClientByDoc;
                    }
                } catch (\Exception $e) {
                }
            }

            // Se não encontrou por email nem documento, tentar por usuario_id
            if ((!$existingClient || empty($existingClient['id'])) && !empty($usuarioId)) {
                try {
                    $stmtCliUid = $db->prepare("SELECT id FROM clientes WHERE usuario_id = ? LIMIT 1");
                    $stmtCliUid->execute([$usuarioId]);
                    $existingClientByUid = $stmtCliUid->fetch(\PDO::FETCH_ASSOC);
                    if ($existingClientByUid && !empty($existingClientByUid['id'])) {
                        $existingClient = $existingClientByUid;
                    }
                } catch (\Exception $e) {
                }
            }
            
            if ($existingClient && !empty($existingClient['id'])) {
                $clienteId = $existingClient['id'];
                $this->debugLog('[CRIAR_PEDIDO] Cliente encontrado: ' . $clienteId);
            } else {
                // Usar estrutura REAL da tabela clientes
                $stmt = $db->prepare("INSERT INTO clientes (usuario_id, nome_razao_social, cpf_cnpj, telefone, email) VALUES (?, ?, ?, ?, ?)");
                $stmt->execute([
                    $usuarioId,
                    $usuario['nome'] ?? 'Cliente',
                    $usuario['documento'] ?? '',
                    $usuario['telefone'] ?? '',
                    $usuario['email']
                ]);
                $clienteId = $db->lastInsertId();
                $this->debugLog('[CRIAR_PEDIDO] Cliente criado com estrutura real: ' . $clienteId);
            }
            
            // 3. Validar IDs antes de continuar
            if (empty($usuarioId) || empty($clienteId)) {
                throw new \Exception('Falha ao obter IDs válidos de usuário/cliente');
            }
            
            // Obter moeda selecionada pelo cliente
            // Default deve ser BRL (a loja opera em BRL por padrão; USD é opcional)
            $moedaSelecionada = strtoupper(trim((string) ($dados['moeda'] ?? 'BRL')));
            if (!in_array($moedaSelecionada, ['BRL', 'USD', 'EUR'], true)) {
                $moedaSelecionada = 'BRL';
            }

            // Endereço internacional exige pagamento em USD (gateways BR não aceitam).
            // Usamos o país do formulário (pais) como referência do endereço de entrega.
            $paisEntrega = strtoupper(trim((string) ($dados['pais'] ?? 'BR')));
            if ($paisEntrega !== '' && $paisEntrega !== 'BR') {
                $moedaSelecionada = 'USD';
            }
            $this->debugLog('[CRIAR_PEDIDO] Moeda selecionada pelo cliente: ' . $moedaSelecionada);
            
            // Calcular totais
            $subtotal = 0;
            $pesoTotal = 0;

            // Descobrir coluna de peso em produtos (peso/weight)
            $pesoCol = null;
            $pesoCache = [];
            try {
                $stmtColsProd = $db->query('DESCRIBE produtos');
                $colsProd = $stmtColsProd ? ($stmtColsProd->fetchAll(\PDO::FETCH_COLUMN) ?: []) : [];
                foreach (['peso', 'weight'] as $c) {
                    if (is_array($colsProd) && in_array($c, $colsProd, true)) {
                        $pesoCol = $c;
                        break;
                    }
                }
            } catch (\Exception $e) {
                $pesoCol = null;
            }

            $stPeso = null;
            if ($pesoCol) {
                try {
                    $stPeso = $db->prepare('SELECT ' . $pesoCol . ' AS peso FROM produtos WHERE id = ? LIMIT 1');
                } catch (\Exception $e) {
                    $stPeso = null;
                }
            }
            
            $this->debugLog('[CRIAR_PEDIDO] Calculando totais...');
            
            foreach ($carrinho as $item) {
                // Verificar diferentes campos de preço
                $precoUnitario = $item['preco_unitario'] ?? $item['price'] ?? $item['preco'] ?? 0;
                $quantidade = $item['quantidade'] ?? 1;
                
                // Item gratuito: não entra no subtotal, mas entra no peso
                $isFreeOfferItem = !empty($item['is_free_offer']);
                if (!$isFreeOfferItem) {
                    $subtotal += $precoUnitario * $quantidade;
                }

                // Peso real (kg) quando disponível
                $pesoUnit = (float) ($item['peso'] ?? ($item['weight'] ?? 0));
                if ($pesoUnit <= 0) {
                    $pid = (int) ($item['produto_id'] ?? 0);
                    if ($pid > 0) {
                        if (array_key_exists($pid, $pesoCache)) {
                            $pesoUnit = (float) $pesoCache[$pid];
                        } elseif ($stPeso) {
                            try {
                                $stPeso->execute([$pid]);
                                $pesoDb = (float) ($stPeso->fetchColumn() ?: 0);
                                if ($pesoDb > 0) {
                                    $pesoUnit = $pesoDb;
                                }
                                $pesoCache[$pid] = $pesoUnit;
                            } catch (\Exception $e) {
                                $pesoCache[$pid] = 0.0;
                            }
                        }
                    }
                }
                if ($pesoUnit <= 0) {
                    $pesoUnit = 0.5;
                }
                $pesoTotal += ($pesoUnit * (int) $quantidade);
                
                $this->debugLog('[CRIAR_PEDIDO] Item processado: ' . json_encode($item));
                $this->debugLog('[CRIAR_PEDIDO] Preco unitario: ' . $precoUnitario . ', Quantidade: ' . $quantidade . ', Peso unit: ' . $pesoUnit . ', Peso item: ' . ($pesoUnit * (int) $quantidade));
            }
            
            $this->debugLog('[CRIAR_PEDIDO] Subtotal: ' . $subtotal);
            $this->debugLog('[CRIAR_PEDIDO] Peso total: ' . $pesoTotal);
            
            // Taxas baseadas na moeda selecionada
            // Base dos cálculos é USD (produtos/carrinho normalmente estão em USD). Se BRL, converter no final.
            $taxaConversao = 1.0;
            if ($moedaSelecionada === 'BRL') {
                try {
                    $r = (float) $this->carrinhoModel->getTaxaConversao('BRL');
                    if ($r > 1.01) {
                        $taxaConversao = $r;
                    }
                } catch (\Exception $e) {
                }

                // Fallback robusto: se a taxa não veio válida (<=1.01), NÃO podemos gravar
                // valores em USD rotulados como BRL. Buscar a taxa central (ExchangeRate).
                if ($taxaConversao <= 1.01) {
                    try {
                        $rFb = (float) \App\Core\ExchangeRate::getUsdToBrl();
                        if ($rFb > 1.01) {
                            $taxaConversao = $rFb;
                        }
                    } catch (\Throwable $e) {
                    }
                }

                // Se AINDA assim não há taxa válida, é mais seguro tratar o pedido como USD
                // (valores permanecem na moeda base de cálculo) do que gravar valores USD
                // com o rótulo BRL, o que corromperia a exibição.
                if ($taxaConversao <= 1.01) {
                    $this->debugLog('[CRIAR_PEDIDO] Taxa USD->BRL indisponível; revertendo moeda para USD para preservar coerência valor<->moeda.');
                    $moedaSelecionada = 'USD';
                }
            }

            // Calcular em USD (mesma regra do carrinho/checkout)
            $freteUsd = $this->calcularFrete($subtotal, $pesoTotal, 'USD');
            $taxaServicoBrutaUsd = (float) $this->carrinhoModel->calcularTaxaServico($pesoTotal, 'USD', 1.0);

            // Aplicar desconto promocional na taxa de serviço (compra orgânica)
            $descontoTaxaInfo = $this->carrinhoModel->calcularDescontoTaxaServico($taxaServicoBrutaUsd);
            $taxaServicoUsd = $descontoTaxaInfo['final'];

            // === Taxa de Seguro + Taxa de Armazenamento (somadas à taxa de serviço para ir para CR2) ===
            $taxaSeguroUsd = 0.0;
            $taxaArmazenamentoUsd = 0.0;
            try {
                $dbTaxas = \Config\Database::getConnection();
                $taxaSeguroPercent = (float) $this->getConfigValue('pacote_taxa_seguro_percentual', '3.00');
                $diasMultaInicio = (int) $this->getConfigValue('pacote_dias_multa_inicio', '15');
                $valorDiaUsd = (float) $this->getConfigValue('pacote_multa_valor_dia_usd', '2.00');

                foreach ($carrinho as $cItem) {
                    $tipoC = $cItem['tipo_item'] ?? 'produto';
                    if ($tipoC !== 'pacote_redirecionamento') continue;
                    $declVal = (float) ($cItem['declaration_value'] ?? 0);
                    $qtdC = (int) ($cItem['quantidade'] ?? 1);

                    // Taxa de seguro
                    if ($taxaSeguroPercent > 0 && $declVal > 0) {
                        $taxaSeguroUsd += $declVal * $qtdC * ($taxaSeguroPercent / 100.0);
                    }

                    // Taxa de armazenamento
                    $pacoteIdC = (int) ($cItem['pacote_id'] ?? 0);
                    if ($pacoteIdC > 0 && $diasMultaInicio > 0 && $valorDiaUsd > 0) {
                        try {
                            $stD = $dbTaxas->prepare('SELECT dias_armazenamento FROM pacotes_recebidos WHERE id = ? LIMIT 1');
                            $stD->execute([$pacoteIdC]);
                            $diasArm = (int) ($stD->fetchColumn() ?: 0);
                            if ($diasArm > $diasMultaInicio) {
                                $taxaArmazenamentoUsd += ($diasArm - $diasMultaInicio) * $valorDiaUsd;
                            }
                        } catch (\Throwable $e) {}
                    }
                }
            } catch (\Throwable $e) {}

            // Somar ao taxaServicoUsd (vai para CR2 no split)
            $taxaServicoUsd += $taxaSeguroUsd + $taxaArmazenamentoUsd;

            $impostosUsd = (float) $this->carrinhoModel->calcularImpostos($subtotal, $freteUsd);

            // Somar preço real dos brindes para cálculo de impostos no processar
            $subtotalParaImpostosProc = $subtotal;
            if (is_array($carrinho ?? null)) {
                $pdoImp = \Config\Database::getConnection();
                foreach ($carrinho as $prod) {
                    $subItem = (float) ($prod['subtotal'] ?? ($prod['preco_unitario'] ?? 1));
                    if ($subItem === 0.0 && !empty($prod['produto_id'])) {
                        try {
                            $stBr = $pdoImp->prepare('SELECT price FROM produtos WHERE id = ? LIMIT 1');
                            $stBr->execute([(int) $prod['produto_id']]);
                            $precoReal = (float) ($stBr->fetchColumn() ?: 0);
                            $subtotalParaImpostosProc += $precoReal * (int) ($prod['quantidade'] ?? 1);
                        } catch (\Exception $e) {}
                    }
                }
            }
            if ($subtotalParaImpostosProc > $subtotal) {
                $impostosUsd = (float) $this->carrinhoModel->calcularImpostos($subtotalParaImpostosProc, $freteUsd);
            }

            // Admin: modo teste — taxa de serviço fixa em $2.50
            if (!empty($dados['admin_taxa_teste'])) {
                $perfilSessao = strtolower(trim((string) ($_SESSION['usuario_perfil'] ?? '')));
                if ($perfilSessao === 'admin') {
                    $taxaServicoUsd = 2.50;
                    $this->debugLog('[CRIAR_PEDIDO] Admin modo teste: taxa de serviço forçada para $2.50');
                }
            }

            $paisEntrega = strtoupper(trim((string) ($dados['pais'] ?? 'BR')));
            if ($paisEntrega === '') {
                $paisEntrega = 'BR';
            }
            if ($paisEntrega !== 'BR') {
                $impostosUsd = 0.0;
            }

            // Admin: modo teste — impostos fixos em $2.50
            if (!empty($dados['admin_impostos_teste']) && $paisEntrega === 'BR') {
                $perfilSessao = strtolower(trim((string) ($_SESSION['usuario_perfil'] ?? '')));
                if ($perfilSessao === 'admin') {
                    $impostosUsd = 2.50;
                    $this->debugLog('[CRIAR_PEDIDO] Admin modo teste: impostos forçados para $2.50');
                }
            }

            // Imposto local POR ITEM (em USD): cada produto usa seu próprio percentual
            // (ou o do seu grupo de compras) aplicado apenas sobre o valor daquele item.
            // Produtos sem imposto local configurado não são taxados.
            $impostoLocalUsd = 0.0;
            try {
                $dbImp = \Config\Database::getConnection();
                $produtoIds = [];
                foreach ($carrinho as $cItem) {
                    $pid = (int) ($cItem['produto_id'] ?? ($cItem['id'] ?? 0));
                    if ($pid > 0) $produtoIds[$pid] = true;
                }
                $produtoIds = array_keys($produtoIds);
                if (!empty($produtoIds)) {
                    $in = implode(',', array_fill(0, count($produtoIds), '?'));

                    // Percentual do grupo de compras por produto
                    $pctGrupoPorProduto = [];
                    $stImp = $dbImp->prepare("SELECT p.id, g.imposto_local_percent FROM grupos_compras g INNER JOIN produtos p ON p.grupo_compras_id = g.id WHERE p.id IN ($in) AND g.imposto_local_percent > 0");
                    $stImp->execute($produtoIds);
                    foreach ($stImp->fetchAll(\PDO::FETCH_ASSOC) ?: [] as $row) {
                        $pctGrupoPorProduto[(int) $row['id']] = (float) $row['imposto_local_percent'];
                    }

                    // Percentual direto do produto
                    $pctProdutoPorProduto = [];
                    try {
                        $prodCols = [];
                        $stCols = $dbImp->query('DESCRIBE produtos');
                        $prodCols = $stCols ? ($stCols->fetchAll(\PDO::FETCH_COLUMN) ?: []) : [];
                        if (in_array('imposto_local_percent', $prodCols, true)) {
                            $stImpP = $dbImp->prepare("SELECT id, imposto_local_percent FROM produtos WHERE id IN ($in) AND imposto_local_percent > 0");
                            $stImpP->execute($produtoIds);
                            foreach ($stImpP->fetchAll(\PDO::FETCH_ASSOC) ?: [] as $row) {
                                $pctProdutoPorProduto[(int) $row['id']] = (float) $row['imposto_local_percent'];
                            }
                        }
                    } catch (\Throwable $e) {}

                    // Soma o imposto local item a item (valor do item × percentual do item)
                    foreach ($carrinho as $cItem) {
                        $pid = (int) ($cItem['produto_id'] ?? ($cItem['id'] ?? 0));
                        if ($pid <= 0) continue;

                        $pct = max(
                            (float) ($pctGrupoPorProduto[$pid] ?? 0),
                            (float) ($pctProdutoPorProduto[$pid] ?? 0)
                        );
                        if ($pct <= 0) continue;

                        $qtdItem = (int) ($cItem['quantidade'] ?? 1);
                        if ($qtdItem < 1) $qtdItem = 1;
                        $valUnit = (float) ($cItem['preco_unitario'] ?? ($cItem['price'] ?? ($cItem['preco'] ?? 0)));
                        $valorItem = (float) ($cItem['subtotal'] ?? ($valUnit * $qtdItem));
                        if ($valorItem <= 0) continue;

                        $impostoLocalUsd += $valorItem * ($pct / 100.0);
                    }
                }
            } catch (\Throwable $e) {}

            $totalUsd = $subtotal + $taxaServicoUsd + $impostosUsd + $freteUsd + $impostoLocalUsd;

            // === Redirecionamento: zerar subtotal e impostos, cobrar apenas taxa de serviço ===
            // Quando o carrinho contém SOMENTE pacotes de redirecionamento (sem produtos normais),
            // o cliente paga apenas a taxa de serviço (inclui seguro + armazenamento). Subtotal e impostos ficam zerados.
            $isSomenteRedirecionamentoCheckout = true;
            foreach ($carrinho as $cItemRedirCheck) {
                $tipoRedirCheck = $cItemRedirCheck['tipo_item'] ?? 'produto';
                $pidRedirCheck = (int) ($cItemRedirCheck['produto_id'] ?? 0);
                if ($tipoRedirCheck !== 'pacote_redirecionamento' && $pidRedirCheck < 999990 && $tipoRedirCheck !== 'fatura_adicional') {
                    $isSomenteRedirecionamentoCheckout = false;
                    break;
                }
            }
            if ($isSomenteRedirecionamentoCheckout) {
                $this->debugLog('[CRIAR_PEDIDO] Carrinho somente redirecionamento: zerando subtotal/impostos, cobrando só taxa de serviço');
                $subtotal = 0.0;
                $impostosUsd = 0.0;
                $freteUsd = 0.0;
                $impostoLocalUsd = 0.0;
                $totalUsd = $taxaServicoUsd;
            }

            // === Cupom de desconto (incide APENAS sobre o valor do produto/subtotal, em USD) ===
            // Não afeta taxa de serviço, impostos, imposto local nem frete (cobrados em conta separada).
            $descontoCupomUsd = 0.0;
            $cupomAplicadoInfo = null;
            if (!$isSomenteRedirecionamentoCheckout && $subtotal > 0) {
                try {
                    $resCupomPedido = $this->resolverCupomAplicado((float) $subtotal, (int) ($usuario['id'] ?? 0));
                    if ($resCupomPedido !== null) {
                        $descontoCupomUsd = min((float) $resCupomPedido['desconto'], (float) $subtotal);
                        $descontoCupomUsd = round(max(0.0, $descontoCupomUsd), 2);
                        if ($descontoCupomUsd > 0) {
                            $cupomAplicadoInfo = $resCupomPedido;
                            $totalUsd = max(0.0, $totalUsd - $descontoCupomUsd);
                            $this->debugLog('[CRIAR_PEDIDO] Cupom ' . $resCupomPedido['cupom_codigo'] . ' desconto USD: ' . $descontoCupomUsd);
                        }
                    }
                } catch (\Throwable $e) {
                    $descontoCupomUsd = 0.0;
                    $cupomAplicadoInfo = null;
                }
            }

            if ($moedaSelecionada === 'BRL' && $taxaConversao > 1.01) {
                $taxaServico = $taxaServicoUsd * $taxaConversao;
                $impostos = $impostosUsd * $taxaConversao;
                $frete = $freteUsd * $taxaConversao;
                $impostoLocal = $impostoLocalUsd * $taxaConversao;
                $subtotal = $subtotal * $taxaConversao;
                $total = $totalUsd * $taxaConversao;
                $this->debugLog('[CRIAR_PEDIDO] Calculo em BRL (convertido de USD) - Taxa conversao: ' . $taxaConversao);
            } else {
                $taxaServico = $taxaServicoUsd;
                $impostos = $impostosUsd;
                $frete = $freteUsd;
                $impostoLocal = $impostoLocalUsd;
                $total = $totalUsd;
                // Pedido em USD: valores permanecem na moeda base (USD) e a taxa é sempre 1.
                // Isso garante a invariante "valores gravados estão na moeda do pedido".
                $taxaConversao = 1.0;
                $this->debugLog('[CRIAR_PEDIDO] Calculo em USD - Taxa conversao: ' . $taxaConversao);
            }

            // === Salvaguarda de coerência valor<->moeda ===
            // Invariante do sistema: os valores gravados DEVEM estar na moeda do pedido.
            // - moeda=USD  => taxa_conversao = 1 e valores em USD
            // - moeda=BRL  => taxa_conversao > 1.01 e valores em BRL (USD * taxa)
            // Se algo violar isso, registramos para auditoria (não silenciar corrupção).
            if ($moedaSelecionada === 'USD' && $taxaConversao > 1.01) {
                $this->debugLog('[CRIAR_PEDIDO][ALERTA] Pedido USD com taxa>1 detectado; forçando taxa=1.');
                $taxaConversao = 1.0;
            }
            if ($moedaSelecionada === 'BRL' && $taxaConversao <= 1.01) {
                $this->debugLog('[CRIAR_PEDIDO][ALERTA] Pedido BRL sem taxa válida após cálculo; valores podem estar em USD.');
            }
            
            // Desconto do cupom na moeda final do pedido (mesmo fator de conversão do total)
            $desconto = 0.0;
            if ($descontoCupomUsd > 0) {
                if ($moedaSelecionada === 'BRL' && $taxaConversao > 1.01) {
                    $desconto = round($descontoCupomUsd * $taxaConversao, 2);
                } else {
                    $desconto = round($descontoCupomUsd, 2);
                }
            }

            $this->debugLog('[CRIAR_PEDIDO] Taxa de servico: ' . $taxaServico);
            $this->debugLog('[CRIAR_PEDIDO] Impostos: ' . $impostos);
            $this->debugLog('[CRIAR_PEDIDO] Frete: ' . $frete . ' (' . (($frete == 0) ? 'GRATIS' : 'PAGO') . ')');
            $this->debugLog('[CRIAR_PEDIDO] Desconto (cupom): ' . $desconto);
            $this->debugLog('[CRIAR_PEDIDO] Total: ' . $total);

            // Idempotência: evitar pedidos duplicados para a mesma tentativa de checkout
            $usuarioIdForIdem = (int) ($usuarioId ?? 0);
            $usuarioForIdem = is_array($usuario) ? $usuario : [];
            $usuarioForIdem['id'] = $usuarioIdForIdem;
            if (empty($usuarioForIdem['email']) && !empty($dados['email'])) {
                $usuarioForIdem['email'] = (string) $dados['email'];
            }
            $idemHash = $this->getIdempotencySignature((array) $dados, (array) $carrinho, (array) $usuarioForIdem, (float) $total, (string) $moedaSelecionada);
            $this->debugLog('[CRIAR_PEDIDO] Idempotency hash: ' . $idemHash);

            $existingPedidoId = $this->findExistingPedidoByIdempotency($usuarioIdForIdem, (string) $moedaSelecionada, (float) $total, $idemHash);
            if (!empty($existingPedidoId)) {
                $this->debugLog('[CRIAR_PEDIDO] Pedido já existe para esta assinatura. Reutilizando ID: ' . $existingPedidoId);
                return ['pedido_id' => (int) $existingPedidoId, 'reused' => true, 'idem' => $idemHash];
            }
            
            // Criar número do pedido
            $numeroPedido = 'BZS' . date('YmdHis') . rand(1000, 9999);
            $this->debugLog('[CRIAR_PEDIDO] Numero do pedido: ' . $numeroPedido);
            
            // Inserir pedido com todos os campos originais
            $db = \Config\Database::getConnection();
            $this->debugLog('[CRIAR_PEDIDO] Conexao com banco obtida');

            // ===== RESOLVER ENDEREÇO ANTES DO INSERT =====
            $enderecoEntregaIdFinal = null;
            $enderecoCobrancaIdFinal = null;
            try {
                $enderecoModelApp = new \App\Models\Endereco();

                // Se o usuário selecionou um endereço já cadastrado, reutilizar
                $enderecoEntregaId = 0;
                foreach (['endereco_entrega_id', 'endereco_id', 'enderecoEntregaId', 'enderecoId'] as $k) {
                    if (isset($dados[$k])) {
                        $enderecoEntregaId = (int) $dados[$k];
                        if ($enderecoEntregaId > 0) break;
                    }
                }

                $enderecoCobrancaId = 0;
                foreach (['endereco_cobranca_id', 'enderecoCobrancaId'] as $k) {
                    if (isset($dados[$k])) {
                        $enderecoCobrancaId = (int) $dados[$k];
                        if ($enderecoCobrancaId > 0) break;
                    }
                }

                // Validar que pertence ao usuário
                if ($enderecoEntregaId > 0) {
                    try {
                        $stVal = $db->prepare('SELECT usuario_id FROM enderecos WHERE id = ? LIMIT 1');
                        $stVal->execute([(int) $enderecoEntregaId]);
                        $uidEnd = (int) ($stVal->fetchColumn() ?: 0);
                        if ($uidEnd !== (int) $usuarioId) $enderecoEntregaId = 0;
                    } catch (\Exception $e) { $enderecoEntregaId = 0; }
                }
                if ($enderecoCobrancaId > 0) {
                    try {
                        $stVal = $db->prepare('SELECT usuario_id FROM enderecos WHERE id = ? LIMIT 1');
                        $stVal->execute([(int) $enderecoCobrancaId]);
                        $uidEnd = (int) ($stVal->fetchColumn() ?: 0);
                        if ($uidEnd !== (int) $usuarioId) $enderecoCobrancaId = 0;
                    } catch (\Exception $e) { $enderecoCobrancaId = 0; }
                }

                if ($enderecoEntregaId > 0) {
                    $enderecoEntregaIdFinal = $enderecoEntregaId;
                    $enderecoCobrancaIdFinal = $enderecoCobrancaId > 0 ? $enderecoCobrancaId : $enderecoEntregaId;
                } else {
                    // Criar novo endereço
                    $enderecosExistentes = [];
                    try {
                        $usuarioModelApp = new \App\Models\Usuario();
                        $enderecosExistentes = $usuarioModelApp->getEnderecos($usuarioId);
                    } catch (\Exception $e) {}

                    $principal = empty($enderecosExistentes) ? 1 : 0;
                    $estadoVal = $dados['estado'] ?? '';
                    // Converter nome de estado para sigla se necessário
                    if (strlen($estadoVal) > 2) {
                        $estadoVal = $this->estadoParaUf($estadoVal);
                    }

                    $enderecoEntregaData = [
                        'usuario_id' => $usuarioId,
                        'tipo' => 'entrega',
                        'cep' => $dados['cep'] ?? '',
                        'endereco' => $dados['endereco'] ?? '',
                        'numero' => $dados['numero'] ?? '',
                        'complemento' => $dados['complemento'] ?? '',
                        'bairro' => $dados['bairro'] ?? '',
                        'cidade' => $dados['cidade'] ?? '',
                        'estado' => $estadoVal,
                        'pais' => (string) (($dados['pais'] ?? '') !== '' ? $dados['pais'] : 'BR'),
                        'principal' => $principal,
                    ];

                    if ($enderecoModelApp->create($enderecoEntregaData)) {
                        $enderecoEntregaIdFinal = (int) $enderecoModelApp->getConnection()->lastInsertId();
                        $enderecoCobrancaIdFinal = $enderecoEntregaIdFinal;
                    }
                }
                $this->debugLog('[CRIAR_PEDIDO] Endereco resolvido: entrega=' . ($enderecoEntregaIdFinal ?? 'NULL') . ' cobranca=' . ($enderecoCobrancaIdFinal ?? 'NULL'));
            } catch (\Exception $e) {
                $this->debugLog('[CRIAR_PEDIDO] Falha ao resolver endereco pre-insert: ' . $e->getMessage());
            }
            
            $sql = "INSERT INTO pedidos (
                usuario_id, nome, numero_pedido, cliente_id, status, 
                subtotal, servicos, impostos, frete, desconto, total, 
                moeda, taxa_conversao, endereco_entrega_id, endereco_cobranca_id, 
                observacoes, created_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
            
            $stmt = $db->prepare($sql);
            $this->debugLog('[CRIAR_PEDIDO] SQL preparado');
            
            $params = [
                $usuarioId,
                $usuario['nome'] ?? 'Cliente', // OBRIGATÓRIO (NOT NULL)
                $numeroPedido,
                $clienteId,
                'pagamento', // ENUM válido
                $subtotal,
                $taxaServico, // MAPEIA PARA servicos
                $impostos,
                $frete,
                $desconto ?? 0, // desconto (cupom aplicado sobre o valor do produto)
                $total,
                $moedaSelecionada, // Usar moeda selecionada pelo cliente
                $taxaConversao, // Taxa de conversão aplicada
                $enderecoEntregaIdFinal, // endereco_entrega_id (já resolvido)
                $enderecoCobrancaIdFinal, // endereco_cobranca_id (já resolvido)
                trim((string) (($dados['observacoes'] ?? '') . ' [IDEMPOTENCY:' . $idemHash . ']')),
                date('Y-m-d H:i:s') // created_at no fuso do PHP (America/Sao_Paulo)
            ];
            
            $this->debugLog('[CRIAR_PEDIDO] Parametros: ' . json_encode($params));
            
            $stmt->execute($params);
            $this->debugLog('[CRIAR_PEDIDO] Query executado com sucesso');
            
            $pedidoId = $db->lastInsertId();
            $this->debugLog('[CRIAR_PEDIDO] ID gerado: ' . $pedidoId);

            // Registrar o uso do cupom (se houve desconto aplicado) e limpar da sessão
            if (!empty($cupomAplicadoInfo) && ($descontoCupomUsd ?? 0) > 0) {
                try {
                    $cupomModelUso = new Cupom();
                    $cupomModelUso->registrarUso(
                        (int) ($cupomAplicadoInfo['cupom_id'] ?? 0),
                        (int) ($usuario['id'] ?? 0),
                        (int) $pedidoId,
                        (float) $descontoCupomUsd,
                        'USD'
                    );
                    if (session_status() === PHP_SESSION_NONE) { session_start(); }
                    unset($_SESSION[self::CUPOM_SESSION_KEY]);
                } catch (\Throwable $e) {
                    error_log('[CRIAR_PEDIDO] Falha ao registrar uso do cupom: ' . $e->getMessage());
                }
            }

            // Persistir dados do cliente/endereço no pedido quando o schema suportar
            try {
                $colsPed = [];
                try {
                    $stmtColsPed = $db->query('DESCRIBE pedidos');
                    $colsPed = $stmtColsPed ? $stmtColsPed->fetchAll(\PDO::FETCH_COLUMN) : [];
                } catch (\Exception $e) {
                    $colsPed = [];
                }

                if (is_array($colsPed) && !empty($colsPed)) {
                    $set = [];
                    $p = [];

                    // Salvar imposto local do grupo de compras
                    if (in_array('imposto_local', $colsPed, true) && isset($impostoLocal)) {
                        $set[] = 'imposto_local = :imposto_local';
                        $p[':imposto_local'] = (float) $impostoLocal;
                    }

                    foreach ([
                        'cliente_nome' => (string) ($dados['nome'] ?? ($usuario['nome'] ?? '')),
                        'cliente_email' => (string) ($dados['email'] ?? ($usuario['email'] ?? '')),
                        'email' => (string) ($dados['email'] ?? ($usuario['email'] ?? '')),
                        'customer_email' => (string) ($dados['email'] ?? ($usuario['email'] ?? '')),
                        'cliente_telefone' => (string) ($dados['telefone'] ?? ''),
                        'cliente_documento' => (string) ($dados['documento'] ?? ''),
                        'documento' => (string) ($dados['documento'] ?? ''),
                    ] as $col => $val) {
                        if (in_array($col, $colsPed, true) && $val !== '') {
                            $set[] = $col . ' = :' . $col;
                            $p[$col] = $val;
                        }
                    }

                    foreach ([
                        'destinatario_nome' => (string) ($dados['destinatario_nome'] ?? ''),
                        'destinatario_documento' => (string) ($dados['destinatario_documento'] ?? ''),
                        'destinatario_telefone' => (string) ($dados['destinatario_telefone'] ?? ''),
                    ] as $col => $val) {
                        if (in_array($col, $colsPed, true) && trim($val) !== '') {
                            $set[] = $col . ' = :' . $col;
                            $p[$col] = $val;
                        }
                    }

                    foreach ([
                        'endereco' => (string) ($dados['endereco'] ?? ''),
                        'numero' => (string) ($dados['numero'] ?? ''),
                        'complemento' => (string) ($dados['complemento'] ?? ''),
                        'bairro' => (string) ($dados['bairro'] ?? ''),
                        'cidade' => (string) ($dados['cidade'] ?? ''),
                        'estado' => (string) ($dados['estado'] ?? ''),
                        'cep' => (string) ($dados['cep'] ?? ''),
                        'pais_entrega' => (string) ($dados['pais'] ?? 'BR'),
                        'endereco_entrega' => (string) ($dados['endereco'] ?? ''),
                        'numero_entrega' => (string) ($dados['numero'] ?? ''),
                        'complemento_entrega' => (string) ($dados['complemento'] ?? ''),
                        'bairro_entrega' => (string) ($dados['bairro'] ?? ''),
                        'cidade_entrega' => (string) ($dados['cidade'] ?? ''),
                        'estado_entrega' => (string) ($dados['estado'] ?? ''),
                        'cep_entrega' => (string) ($dados['cep'] ?? ''),
                    ] as $col => $val) {
                        if (in_array($col, $colsPed, true) && $val !== '') {
                            $set[] = $col . ' = :' . $col;
                            $p[$col] = $val;
                        }
                    }

                    if (!empty($set)) {
                        $p['id'] = (int) $pedidoId;
                        $stmtUpd = $db->prepare('UPDATE pedidos SET ' . implode(', ', array_unique($set)) . ' WHERE id = :id');
                        $stmtUpd->execute($p);
                    }
                }
            } catch (\Exception $e) {
            }

            // Origem do pedido (orgânico/checkout) quando a coluna existir
            try {
                $colsPed = [];
                try {
                    $stmtColsPed = $db->query('DESCRIBE pedidos');
                    $colsPed = $stmtColsPed ? $stmtColsPed->fetchAll(\PDO::FETCH_COLUMN) : [];
                } catch (\Exception $e) {
                    $colsPed = [];
                }

                if (is_array($colsPed) && in_array('origem_pedido', $colsPed, true)) {
                    $stmtOrigem = $db->prepare('UPDATE pedidos SET origem_pedido = ? WHERE id = ?');
                    $stmtOrigem->execute(['organico', $pedidoId]);
                }

                // Persistir desconto promocional na taxa de serviço (histórico fixo)
                if (isset($descontoTaxaInfo) && !empty($descontoTaxaInfo['desconto_aplicado']) && (float) $descontoTaxaInfo['desconto_aplicado'] > 0) {
                    $setDesc = [];
                    $pDesc = [':id' => (int) $pedidoId];

                    if (is_array($colsPed) && in_array('taxa_servico_original', $colsPed, true)) {
                        $origVal = (float) $descontoTaxaInfo['original'];
                        if ($moedaSelecionada === 'BRL' && $taxaConversao > 1.01) {
                            $origVal = $origVal * $taxaConversao;
                        }
                        $setDesc[] = 'taxa_servico_original = :tso';
                        $pDesc[':tso'] = round($origVal, 2);
                    }
                    if (is_array($colsPed) && in_array('taxa_servico_desconto_tipo', $colsPed, true)) {
                        $setDesc[] = 'taxa_servico_desconto_tipo = :tsdt';
                        $pDesc[':tsdt'] = (string) $descontoTaxaInfo['tipo'];
                    }
                    if (is_array($colsPed) && in_array('taxa_servico_desconto_valor', $colsPed, true)) {
                        $setDesc[] = 'taxa_servico_desconto_valor = :tsdv';
                        $pDesc[':tsdv'] = (float) $descontoTaxaInfo['valor_config'];
                    }
                    if (is_array($colsPed) && in_array('taxa_servico_desconto_aplicado', $colsPed, true)) {
                        $descAplicado = (float) $descontoTaxaInfo['desconto_aplicado'];
                        if ($moedaSelecionada === 'BRL' && $taxaConversao > 1.01) {
                            $descAplicado = $descAplicado * $taxaConversao;
                        }
                        $setDesc[] = 'taxa_servico_desconto_aplicado = :tsda';
                        $pDesc[':tsda'] = round($descAplicado, 2);
                    }

                    if (!empty($setDesc)) {
                        $stmtDesc = $db->prepare('UPDATE pedidos SET ' . implode(', ', $setDesc) . ' WHERE id = :id');
                        $stmtDesc->execute($pDesc);
                    }
                }
            } catch (\Exception $e) {
            }

            // Endereço já vinculado no INSERT — bloco de segurança caso algo tenha falhado
            if (empty($enderecoEntregaIdFinal)) {
                try {
                    // Última tentativa: buscar endereço principal do usuário
                    $stFind = $db->prepare('SELECT id FROM enderecos WHERE usuario_id = ? ORDER BY principal DESC, id DESC LIMIT 1');
                    $stFind->execute([(int) $usuarioId]);
                    $fallbackEndId = (int) ($stFind->fetchColumn() ?: 0);
                    if ($fallbackEndId > 0) {
                        $db->prepare('UPDATE pedidos SET endereco_entrega_id = ?, endereco_cobranca_id = ? WHERE id = ? AND endereco_entrega_id IS NULL')
                            ->execute([$fallbackEndId, $fallbackEndId, (int) $pedidoId]);
                    }
                } catch (\Exception $e) {
                    $this->debugLog('[CRIAR_PEDIDO] Fallback endereco falhou: ' . $e->getMessage());
                }
            }
            
            return ['pedido_id' => (int) $pedidoId, 'reused' => false, 'idem' => $idemHash];
            
        } catch (\Exception $e) {
            $rawMsg = (string) $e->getMessage();
            $this->debugLog('[CRIAR_PEDIDO] Erro ao criar pedido: ' . $rawMsg);
            $this->debugLog('[CRIAR_PEDIDO] Stack: ' . $e->getTraceAsString());

            $friendly = 'Não foi possível finalizar o pedido. Verifique seus dados e tente novamente.';
            $m = strtolower($rawMsg);
            if (
                strpos($m, 'cpf_cnpj') !== false ||
                strpos($m, 'cpf/cnpj') !== false ||
                strpos($m, 'cpf') !== false ||
                strpos($m, 'cnpj') !== false ||
                strpos($m, 'documento') !== false
            ) {
                if (
                    strpos($m, 'cannot be null') !== false ||
                    strpos($m, 'não pode ser nulo') !== false ||
                    strpos($m, 'not null') !== false
                ) {
                    $friendly = 'Informe um CPF/CNPJ válido para continuar. Confira se os números estão corretos e se o documento é realmente seu. Se estiver correto e o erro persistir, entre em contato com o suporte para verificarmos.';
                } elseif (strpos($m, 'duplicate entry') !== false || strpos($m, 'duplic') !== false || strpos($m, 'já cadastrado') !== false) {
                    $friendly = 'Este CPF/CNPJ já está cadastrado. Confira se o CPF/CNPJ é realmente seu e se os números estão corretos. Se estiver correto e o erro persistir, entre em contato com o suporte para verificarmos.';
                } elseif (strpos($m, 'inválido') !== false || strpos($m, 'invalido') !== false || strpos($m, 'invalid') !== false) {
                    $friendly = 'CPF/CNPJ inválido. Confira se os números estão corretos e tente novamente. Se o documento estiver correto e o erro persistir, entre em contato com o suporte para verificarmos.';
                } else {
                    $friendly = 'Houve um problema com seu CPF/CNPJ. Confira se o documento é realmente seu e se os números estão corretos. Se estiver correto e o erro persistir, entre em contato com o suporte para verificarmos.';
                }
            }
            
            // Retornar JSON válido em caso de erro
            $this->json([
                'success' => false,
                'error' => $friendly,
                'code' => 500
            ], 500);
            return false;
        }
    }
}

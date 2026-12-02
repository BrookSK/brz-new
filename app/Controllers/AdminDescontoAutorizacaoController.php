<?php
namespace App\Controllers;

use App\Core\Request;
use App\Services\AuthService;
use Config\Database;

class AdminDescontoAutorizacaoController
{
    private const SENHA_AUTORIZACAO = 'LRV#web#2026';

    private function getEmailsAutorizadores(): array
    {
        $emails = [];
        try {
            $pdo = Database::getConnection();
            $candidates = [
                "SELECT valor FROM configuracoes_sistema WHERE categoria = 'desconto' AND chave = 'emails_autorizadores' LIMIT 1",
                "SELECT valor FROM configuracoes_sistema WHERE chave = 'desconto_emails_autorizadores' LIMIT 1",
                "SELECT valor FROM configuracoes WHERE chave = 'desconto_emails_autorizadores' LIMIT 1",
            ];
            foreach ($candidates as $sql) {
                try {
                    $st = $pdo->query($sql);
                    if ($st) {
                        $v = $st->fetchColumn();
                        if ($v !== false && trim((string) $v) !== '') {
                            $lines = preg_split('/[\r\n,;]+/', (string) $v);
                            foreach ($lines as $line) {
                                $e = trim($line);
                                if ($e !== '' && filter_var($e, FILTER_VALIDATE_EMAIL)) {
                                    $emails[] = $e;
                                }
                            }
                            if (!empty($emails)) return array_unique($emails);
                        }
                    }
                } catch (\Exception $ex) {
                    continue;
                }
            }
        } catch (\Exception $e) {}
        return $emails;
    }

    private function garantirTabela(\PDO $pdo): void
    {
        try {
            $pdo->exec("CREATE TABLE IF NOT EXISTS `desconto_autorizacoes` (
                `id` INT(11) NOT NULL AUTO_INCREMENT,
                `token` VARCHAR(64) NOT NULL,
                `vendedor_id` INT(11) NOT NULL,
                `vendedor_nome` VARCHAR(191) DEFAULT NULL,
                `produto_id` INT(11) NOT NULL DEFAULT 0,
                `produto_nome` VARCHAR(255) DEFAULT NULL,
                `desconto_tipo` ENUM('percentual','fixo') NOT NULL DEFAULT 'percentual',
                `desconto_valor` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                `preco_original` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                `preco_final` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                `moeda` VARCHAR(3) NOT NULL DEFAULT 'USD',
                `status` ENUM('pendente','aprovado','negado','expirado') NOT NULL DEFAULT 'pendente',
                `aprovado_por` VARCHAR(191) DEFAULT NULL,
                `motivo` VARCHAR(500) DEFAULT NULL,
                `tipo_solicitacao` VARCHAR(30) NOT NULL DEFAULT 'desconto',
                `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uk_token` (`token`),
                KEY `idx_vendedor` (`vendedor_id`),
                KEY `idx_status` (`status`),
                KEY `idx_created` (`created_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        } catch (\Exception $e) {}

        // Garantir coluna tipo_solicitacao (pode não existir em tabelas já criadas)
        try {
            $pdo->exec("ALTER TABLE `desconto_autorizacoes` ADD COLUMN `tipo_solicitacao` VARCHAR(30) NOT NULL DEFAULT 'desconto' AFTER `motivo`");
        } catch (\Exception $e) {}
    }

    /** API: vendedor solicita desconto */
    public function solicitar(Request $request)
    {
        header('Content-Type: application/json; charset=utf-8');
        try {
            $auth = new AuthService();
            $auth->requerPerfis(['admin', 'vendedor']);
            $u = $auth->getUsuarioLogado();

            $pdo = Database::getConnection();
            $this->garantirTabela($pdo);

            $produtoId    = (int) $request->getParam('produto_id', 0);
            $produtoNome  = trim((string) $request->getParam('produto_nome', ''));
            $descontoTipo = trim((string) $request->getParam('desconto_tipo', 'percentual'));
            $descontoValor = (float) str_replace(',', '.', (string) $request->getParam('desconto_valor', '0'));
            $precoOriginal = (float) str_replace(',', '.', (string) $request->getParam('preco_original', '0'));
            $moeda         = strtoupper(trim((string) $request->getParam('moeda', 'USD')));

            if (!in_array($descontoTipo, ['percentual', 'fixo'], true)) {
                $descontoTipo = 'percentual';
            }
            if ($descontoValor <= 0) {
                echo json_encode(['ok' => false, 'error' => __('admin.discount_auth.err_discount_gt_zero', 'Valor do desconto deve ser maior que zero')]);
                exit;
            }
            if ($precoOriginal <= 0) {
                echo json_encode(['ok' => false, 'error' => __('admin.discount_auth.err_invalid_original_price', 'Preço original inválido')]);
                exit;
            }

            if ($descontoTipo === 'percentual') {
                if ($descontoValor > 100) $descontoValor = 100;
                $precoFinal = round($precoOriginal * (1 - $descontoValor / 100), 2);
            } else {
                if ($descontoValor > $precoOriginal) $descontoValor = $precoOriginal;
                $precoFinal = round($precoOriginal - $descontoValor, 2);
            }
            if ($precoFinal < 0) $precoFinal = 0;

            $token = bin2hex(random_bytes(32));
            $vendedorId   = (int) ($u['id'] ?? 0);
            $vendedorNome = trim((string) ($u['nome'] ?? ($u['name'] ?? '')));

            $st = $pdo->prepare("INSERT INTO desconto_autorizacoes
                (token, vendedor_id, vendedor_nome, produto_id, produto_nome, desconto_tipo, desconto_valor, preco_original, preco_final, moeda, status)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pendente')");
            $st->execute([$token, $vendedorId, $vendedorNome, $produtoId, $produtoNome, $descontoTipo, $descontoValor, $precoOriginal, $precoFinal, $moeda]);

            // Enviar email para autorizadores
            $envio = $this->enviarEmailSolicitacao($token, $vendedorNome, $produtoNome, $descontoTipo, $descontoValor, $precoOriginal, $precoFinal, $moeda);

            echo json_encode([
                'ok' => true,
                'token' => $token,
                'preco_final' => $precoFinal,
                'email_enviado' => ((int) ($envio['enviados'] ?? 0)) > 0,
                'email_aviso' => empty($envio['erros']) ? null : implode(' | ', $envio['erros']),
            ]);
        } catch (\Exception $e) {
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /** API: polling — vendedor verifica status */
    public function verificar(Request $request)
    {
        header('Content-Type: application/json; charset=utf-8');
        try {
            $auth = new AuthService();
            $auth->requerPerfis(['admin', 'vendedor']);

            $token = trim((string) $request->getParam('token', ''));
            if ($token === '') {
                echo json_encode(['ok' => false, 'error' => __('admin.discount_auth.err_invalid_token', 'Token inválido')]);
                exit;
            }

            $pdo = Database::getConnection();
            $this->garantirTabela($pdo);

            $st = $pdo->prepare("SELECT status, aprovado_por, motivo, preco_final FROM desconto_autorizacoes WHERE token = ? LIMIT 1");
            $st->execute([$token]);
            $row = $st->fetch(\PDO::FETCH_ASSOC);

            if (!$row) {
                echo json_encode(['ok' => false, 'error' => __('admin.discount_auth.err_request_not_found', 'Solicitação não encontrada')]);
                exit;
            }

            echo json_encode([
                'ok' => true,
                'status' => $row['status'],
                'aprovado_por' => $row['aprovado_por'] ?? '',
                'motivo' => $row['motivo'] ?? '',
                'preco_final' => (float) ($row['preco_final'] ?? 0),
            ]);
        } catch (\Exception $e) {
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /** Tela de autorização com senha */
    public function autorizarTela(Request $request)
    {
        $token = trim((string) $request->getParam('token', ''));
        $acao  = trim((string) $request->getParam('acao', ''));

        $pdo = Database::getConnection();
        $this->garantirTabela($pdo);

        $solicitacao = null;
        if ($token !== '') {
            $st = $pdo->prepare("SELECT * FROM desconto_autorizacoes WHERE token = ? LIMIT 1");
            $st->execute([$token]);
            $solicitacao = $st->fetch(\PDO::FETCH_ASSOC) ?: null;
        }

        $mensagem = '';
        $tipo = '';

        // Processar ação via POST
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && $solicitacao && $solicitacao['status'] === 'pendente') {
            $senha = trim((string) $request->getParam('senha', ''));
            if ($senha !== self::SENHA_AUTORIZACAO) {
                $mensagem = __('admin.discount_auth.wrong_password', 'Senha incorreta.');
                $tipo = 'danger';
            } else {
                if ($acao === 'aprovar') {
                    $st = $pdo->prepare("UPDATE desconto_autorizacoes SET status = 'aprovado', aprovado_por = 'painel', updated_at = NOW() WHERE token = ? AND status = 'pendente'");
                    $st->execute([$token]);
                    $mensagem = __('admin.discount_auth.approved_success', 'Desconto aprovado com sucesso.');
                    $tipo = 'success';
                    $solicitacao['status'] = 'aprovado';
                } elseif ($acao === 'negar') {
                    $motivo = trim((string) $request->getParam('motivo', ''));
                    $st = $pdo->prepare("UPDATE desconto_autorizacoes SET status = 'negado', aprovado_por = 'painel', motivo = ?, updated_at = NOW() WHERE token = ? AND status = 'pendente'");
                    $st->execute([$motivo, $token]);
                    $mensagem = __('admin.discount_auth.denied', 'Desconto negado.');
                    $tipo = 'warning';
                    $solicitacao['status'] = 'negado';
                }
            }
        }

        $this->renderTela($solicitacao, $mensagem, $tipo, $token);
        exit;
    }

    /** Autorizar/negar via link do email (GET com token + ação) */
    public function autorizarEmail(Request $request)
    {
        $token = trim((string) $request->getParam('token', ''));
        $acao  = trim((string) $request->getParam('acao', ''));

        $pdo = Database::getConnection();
        $this->garantirTabela($pdo);

        $solicitacao = null;
        if ($token !== '') {
            $st = $pdo->prepare("SELECT * FROM desconto_autorizacoes WHERE token = ? LIMIT 1");
            $st->execute([$token]);
            $solicitacao = $st->fetch(\PDO::FETCH_ASSOC) ?: null;
        }

        $mensagem = '';
        $tipo = '';

        if ($solicitacao && $solicitacao['status'] === 'pendente') {
            if ($acao === 'aprovar') {
                $st = $pdo->prepare("UPDATE desconto_autorizacoes SET status = 'aprovado', aprovado_por = 'email', updated_at = NOW() WHERE token = ? AND status = 'pendente'");
                $st->execute([$token]);
                $mensagem = __('admin.discount_auth.approved_success_email', 'Desconto aprovado com sucesso via email.');
                $tipo = 'success';
                $solicitacao['status'] = 'aprovado';
            } elseif ($acao === 'negar') {
                $st = $pdo->prepare("UPDATE desconto_autorizacoes SET status = 'negado', aprovado_por = 'email', updated_at = NOW() WHERE token = ? AND status = 'pendente'");
                $st->execute([$token]);
                $mensagem = __('admin.discount_auth.denied_email', 'Desconto negado via email.');
                $tipo = 'warning';
                $solicitacao['status'] = 'negado';
            }
        } elseif ($solicitacao) {
            $mensagem = __('admin.discount_auth.already_processed', 'Esta solicitação já foi {n}.', ['n'=>($solicitacao['status'] === 'aprovado' ? __('admin.discount_auth.approved_lc', 'aprovada') : __('admin.discount_auth.denied_lc', 'negada'))]);
            $tipo = 'info';
        } else {
            $mensagem = __('admin.discount_auth.request_not_found_period', 'Solicitação não encontrada.');
            $tipo = 'danger';
        }

        $this->renderTela($solicitacao, $mensagem, $tipo, $token);
        exit;
    }

    /** Configuração dos emails autorizadores (admin) */
    public function configuracao(Request $request)
    {
        $auth = new AuthService();
        $auth->requerPerfil('admin');

        $pdo = Database::getConnection();
        $mensagem = '';
        $tipo = '';

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $emails = trim((string) $request->getParam('emails_autorizadores', ''));
            try {
                // Tentar salvar no formato categoria/chave
                $saved = false;
                try {
                    $st = $pdo->prepare("SELECT COUNT(*) FROM configuracoes_sistema WHERE categoria = 'desconto' AND chave = 'emails_autorizadores'");
                    $st->execute();
                    if ((int) $st->fetchColumn() > 0) {
                        $st = $pdo->prepare("UPDATE configuracoes_sistema SET valor = ?, updated_at = NOW() WHERE categoria = 'desconto' AND chave = 'emails_autorizadores'");
                        $st->execute([$emails]);
                    } else {
                        $st = $pdo->prepare("INSERT INTO configuracoes_sistema (categoria, chave, valor, updated_at) VALUES ('desconto', 'emails_autorizadores', ?, NOW())");
                        $st->execute([$emails]);
                    }
                    $saved = true;
                } catch (\Exception $e) {}

                if (!$saved) {
                    try {
                        $st = $pdo->prepare("SELECT COUNT(*) FROM configuracoes_sistema WHERE chave = 'desconto_emails_autorizadores'");
                        $st->execute();
                        if ((int) $st->fetchColumn() > 0) {
                            $st = $pdo->prepare("UPDATE configuracoes_sistema SET valor = ? WHERE chave = 'desconto_emails_autorizadores'");
                            $st->execute([$emails]);
                        } else {
                            $st = $pdo->prepare("INSERT INTO configuracoes_sistema (chave, valor) VALUES ('desconto_emails_autorizadores', ?)");
                            $st->execute([$emails]);
                        }
                    } catch (\Exception $e) {}
                }

                $mensagem = __('admin.discount_auth.emails_saved', 'Emails salvos com sucesso.');
                $tipo = 'success';
            } catch (\Exception $e) {
                $mensagem = __('admin.discount_auth.save_error', 'Erro ao salvar:') . ' ' . $e->getMessage();
                $tipo = 'danger';
            }
        }

        $emailsAtuais = implode("\n", $this->getEmailsAutorizadores());

        include_once __DIR__ . '/../Views/partials/admin_sidebar.php';
        echo '<!DOCTYPE html><html lang="' . \App\Core\I18n::getLocaleHtml() . '"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
        <title>' . htmlspecialchars(__('admin.discount_auth.config_page_title', 'Configuração de Desconto - Admin'), ENT_QUOTES, 'UTF-8') . '</title>
        <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
        <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">';
        renderAdminSidebarStyles();
        echo '</head><body><div class="container-fluid"><div class="row">';
        renderAdminSidebar('configuracoes');
        echo '<main class="col-md-9 ms-sm-auto col-lg-10 px-md-4">
            <div class="pt-3 pb-2 mb-3 border-bottom"><h1 class="page-title">' . __('admin.discount_auth.config_title', 'Configuração de Desconto com Autorização') . '</h1></div>';
        if ($mensagem) echo '<div class="alert alert-' . $tipo . '">' . htmlspecialchars($mensagem) . '</div>';
        echo '<form method="POST"><div class="card"><div class="card-body">
            <div class="mb-3">
                <label class="form-label">' . __('admin.discount_auth.authorizer_emails_label', 'Emails autorizadores (um por linha)') . '</label>
                <textarea class="form-control" name="emails_autorizadores" rows="5" placeholder="admin@exemplo.com">' . htmlspecialchars($emailsAtuais) . '</textarea>
                <div class="form-text">' . __('admin.discount_auth.authorizer_emails_hint', 'Esses emails receberão solicitações de desconto com botões para aprovar/negar.') . '</div>
            </div>
            <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> ' . __('admin.discount_auth.save', 'Salvar') . '</button>
        </div></div></form></main></div></div></body></html>';
        exit;
    }

    /**
     * Envia para cada autorizador e devolve o resultado (antes era silencioso: sem e-mails
     * configurados ou com SMTP falhando, a solicitação ficava "aguardando" sem ninguém saber).
     * Um destinatário com erro não impede os outros.
     *
     * @return array{enviados:int, total:int, erros:string[]}
     */
    private function enviarParaAutorizadores(string $subject, string $html, string $dedupePrefixo): array
    {
        $res = ['enviados' => 0, 'total' => 0, 'erros' => []];
        $emails = $this->getEmailsAutorizadores();
        $res['total'] = count($emails);
        if (empty($emails)) {
            $res['erros'][] = 'Nenhum e-mail autorizador configurado (Autorizações Desconto > Configurar emails).';
            error_log('[DESCONTO] Nenhum e-mail autorizador configurado; solicitação ' . $dedupePrefixo . ' sem aviso por e-mail.');
            return $res;
        }

        $emailService = new \App\Services\EmailService();
        foreach ($emails as $to) {
            try {
                if ($emailService->send($to, $subject, $html, $dedupePrefixo . ':' . strtolower($to))) {
                    $res['enviados']++;
                } else {
                    $res['erros'][] = $to . ': ' . ($emailService->getUltimoErro() ?? 'não enviado');
                }
            } catch (\Throwable $e) {
                $res['erros'][] = $to . ': ' . $e->getMessage();
            }
        }
        if (!empty($res['erros'])) {
            error_log('[DESCONTO] Falha no envio (' . $dedupePrefixo . '): ' . implode(' | ', $res['erros']));
        }
        return $res;
    }

    private function enviarEmailSolicitacao(string $token, string $vendedor, string $produto, string $tipo, float $valor, float $original, float $final, string $moeda): array
    {

        try {
            $baseUrl = rtrim((string) ($_SERVER['REQUEST_SCHEME'] ?? 'https') . '://' . ($_SERVER['HTTP_HOST'] ?? ''), '/');
            $urlAprovar = $baseUrl . '/admin/configuracoes/desconto/email-autorizar?token=' . urlencode($token) . '&acao=aprovar';
            $urlNegar   = $baseUrl . '/admin/configuracoes/desconto/email-autorizar?token=' . urlencode($token) . '&acao=negar';
            $urlPainel  = $baseUrl . '/admin/configuracoes/desconto/autorizar?token=' . urlencode($token);

            $sym = $moeda === 'BRL' ? 'R$' : '$';
            $descontoLabel = $tipo === 'percentual' ? number_format($valor, 2, ',', '.') . '%' : $sym . ' ' . number_format($valor, 2, ',', '.');

            $subject = __('admin.discount_auth.email_discount_subject', 'Solicitação de Desconto -') . ' ' . $produto;
            $html = '<div style="font-family:Arial,sans-serif;max-width:600px;margin:0 auto;padding:20px;">
                <h2 style="color:#333;">' . __('admin.discount_auth.email_discount_heading', 'Solicitação de Desconto') . '</h2>
                <p>' . __('admin.discount_auth.email_discount_intro', 'O vendedor') . ' <strong>' . htmlspecialchars($vendedor) . '</strong> ' . __('admin.discount_auth.email_discount_intro2', 'está solicitando autorização para aplicar um desconto:') . '</p>
                <table style="width:100%;border-collapse:collapse;margin:15px 0;">
                    <tr><td style="padding:8px;border:1px solid #ddd;background:#f8f9fa;"><strong>' . __('admin.discount_auth.product', 'Produto') . '</strong></td><td style="padding:8px;border:1px solid #ddd;">' . htmlspecialchars($produto) . '</td></tr>
                    <tr><td style="padding:8px;border:1px solid #ddd;background:#f8f9fa;"><strong>' . __('admin.discount_auth.discount', 'Desconto') . '</strong></td><td style="padding:8px;border:1px solid #ddd;">' . $descontoLabel . ' (' . $tipo . ')</td></tr>
                    <tr><td style="padding:8px;border:1px solid #ddd;background:#f8f9fa;"><strong>' . __('admin.discount_auth.original_price', 'Preço original') . '</strong></td><td style="padding:8px;border:1px solid #ddd;">' . $sym . ' ' . number_format($original, 2, ',', '.') . '</td></tr>
                    <tr><td style="padding:8px;border:1px solid #ddd;background:#f8f9fa;"><strong>' . __('admin.discount_auth.discounted_price', 'Preço com desconto') . '</strong></td><td style="padding:8px;border:1px solid #ddd;color:#28a745;font-weight:bold;">' . $sym . ' ' . number_format($final, 2, ',', '.') . '</td></tr>
                </table>
                <div style="margin:20px 0;text-align:center;">
                    <a href="' . htmlspecialchars($urlAprovar) . '" style="display:inline-block;padding:12px 30px;background:#28a745;color:#fff;text-decoration:none;border-radius:5px;margin:5px;font-weight:bold;">✅ ' . __('admin.discount_auth.approve', 'Aprovar') . '</a>
                    <a href="' . htmlspecialchars($urlNegar) . '" style="display:inline-block;padding:12px 30px;background:#dc3545;color:#fff;text-decoration:none;border-radius:5px;margin:5px;font-weight:bold;">❌ ' . __('admin.discount_auth.deny', 'Negar') . '</a>
                </div>
                <p style="color:#666;font-size:12px;">' . __('admin.discount_auth.or_access_panel', 'Ou acesse o painel:') . ' <a href="' . htmlspecialchars($urlPainel) . '">' . htmlspecialchars($urlPainel) . '</a></p>
            </div>';

            return $this->enviarParaAutorizadores($subject, $html, 'desconto:' . $token);
        } catch (\Throwable $e) {
            error_log('[DESCONTO] Falha ao enviar email: ' . $e->getMessage());
            return ['enviados' => 0, 'total' => 0, 'erros' => [$e->getMessage()]];
        }
    }

    private function renderTela(?array $sol, string $msg, string $tipo, string $token): void
    {
        $h = fn($v) => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
        echo '<!DOCTYPE html><html lang="' . \App\Core\I18n::getLocaleHtml() . '"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
        <title>' . htmlspecialchars(__('admin.discount_auth.authorize_page_title', 'Autorização de Desconto'), ENT_QUOTES, 'UTF-8') . '</title>
        <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
        <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
        </head><body class="bg-light"><div class="container py-5"><div class="row justify-content-center"><div class="col-md-6">';

        if ($msg) echo '<div class="alert alert-' . $tipo . '">' . $h($msg) . '</div>';

        if (!$sol) {
            echo '<div class="card"><div class="card-body text-center"><p class="text-muted">' . __('admin.discount_auth.request_not_found_or_invalid', 'Solicitação não encontrada ou token inválido.') . '</p></div></div>';
        } else {
            $sym = ($sol['moeda'] ?? 'USD') === 'BRL' ? 'R$' : '$';
            $statusBadge = match ($sol['status']) {
                'aprovado' => '<span class="badge bg-success">' . __('admin.discount_auth.status_approved', 'Aprovado') . '</span>',
                'negado'   => '<span class="badge bg-danger">' . __('admin.discount_auth.status_denied', 'Negado') . '</span>',
                'expirado' => '<span class="badge bg-secondary">' . __('admin.discount_auth.status_expired', 'Expirado') . '</span>',
                default    => '<span class="badge bg-warning text-dark">' . __('admin.discount_auth.status_pending', 'Pendente') . '</span>',
            };

            echo '<div class="card"><div class="card-header"><strong>' . __('admin.discount_auth.email_discount_heading', 'Solicitação de Desconto') . '</strong> ' . $statusBadge . '</div><div class="card-body">
                <table class="table table-sm mb-0">
                    <tr><th>' . __('admin.discount_auth.seller', 'Vendedor') . '</th><td>' . $h($sol['vendedor_nome']) . '</td></tr>
                    <tr><th>' . __('admin.discount_auth.product', 'Produto') . '</th><td>' . $h($sol['produto_nome']) . '</td></tr>
                    <tr><th>' . __('admin.discount_auth.discount', 'Desconto') . '</th><td>' . ($sol['desconto_tipo'] === 'percentual' ? number_format((float) $sol['desconto_valor'], 2, ',', '.') . '%' : $sym . ' ' . number_format((float) $sol['desconto_valor'], 2, ',', '.')) . ' (' . $h($sol['desconto_tipo']) . ')</td></tr>
                    <tr><th>' . __('admin.discount_auth.original_price', 'Preço original') . '</th><td>' . $sym . ' ' . number_format((float) $sol['preco_original'], 2, ',', '.') . '</td></tr>
                    <tr><th>' . __('admin.discount_auth.final_price', 'Preço final') . '</th><td class="text-success fw-bold">' . $sym . ' ' . number_format((float) $sol['preco_final'], 2, ',', '.') . '</td></tr>
                    <tr><th>' . __('admin.discount_auth.date', 'Data') . '</th><td>' . $h($sol['created_at']) . '</td></tr>
                </table></div>';

            if ($sol['status'] === 'pendente') {
                echo '<div class="card-footer">
                    <form method="POST" action="/admin/configuracoes/desconto/autorizar?token=' . $h($token) . '">
                        <div class="mb-3">
                            <label class="form-label fw-bold">' . __('admin.discount_auth.authorization_password', 'Senha de autorização') . '</label>
                            <input type="password" class="form-control" name="senha" required placeholder="' . htmlspecialchars(__('admin.discount_auth.enter_password_placeholder', 'Digite a senha...'), ENT_QUOTES, 'UTF-8') . '">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">' . __('admin.discount_auth.reason_optional', 'Motivo (opcional, para negação)') . '</label>
                            <input type="text" class="form-control" name="motivo" placeholder="' . htmlspecialchars(__('admin.discount_auth.reason_placeholder', 'Ex: desconto muito alto'), ENT_QUOTES, 'UTF-8') . '">
                        </div>
                        <div class="d-flex gap-2">
                            <button type="submit" name="acao" value="aprovar" class="btn btn-success"><i class="fas fa-check"></i> ' . __('admin.discount_auth.approve', 'Aprovar') . '</button>
                            <button type="submit" name="acao" value="negar" class="btn btn-danger"><i class="fas fa-times"></i> ' . __('admin.discount_auth.deny', 'Negar') . '</button>
                        </div>
                    </form>
                </div>';
            }
            echo '</div>';
        }

        echo '</div></div></div></body></html>';
    }

    /** Painel de solicitações — acesso restrito a admin logado (sem senha adicional) */
    public function painel(Request $request)
    {
        // A tela deixou de exigir senha própria: basta estar logado como admin.
        // O login do admin já protege o acesso, então removemos o campo de senha.
        $auth = new AuthService();
        $auth->requerPerfil('admin');

        $pdo = Database::getConnection();
        $this->garantirTabela($pdo);

        if (session_status() === PHP_SESSION_NONE) @session_start();

        $mensagem = '';
        $tipo = '';
        // Sem senha: quem chegou aqui já passou pela verificação de perfil admin.
        $autenticado = true;

        // Ação de aprovar/negar
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && $autenticado) {
            $acao = trim((string) $request->getParam('acao', ''));
            $token = trim((string) $request->getParam('token', ''));
            $motivo = trim((string) $request->getParam('motivo', ''));
            if ($token !== '' && in_array($acao, ['aprovar', 'negar'], true)) {
                if ($acao === 'aprovar') {
                    $st = $pdo->prepare("UPDATE desconto_autorizacoes SET status = 'aprovado', aprovado_por = 'painel', updated_at = NOW() WHERE token = ? AND status = 'pendente'");
                    $st->execute([$token]);
                    $mensagem = __('admin.discount_auth.approved', 'Desconto aprovado.');
                    $tipo = 'success';
                } else {
                    $st = $pdo->prepare("UPDATE desconto_autorizacoes SET status = 'negado', aprovado_por = 'painel', motivo = ?, updated_at = NOW() WHERE token = ? AND status = 'pendente'");
                    $st->execute([$motivo, $token]);
                    $mensagem = __('admin.discount_auth.denied', 'Desconto negado.');
                    $tipo = 'warning';
                }
            }
        }

        $h = fn($v) => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');

        include_once __DIR__ . '/../Views/partials/admin_sidebar.php';
        echo '<!DOCTYPE html><html lang="' . \App\Core\I18n::getLocaleHtml() . '"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
        <title>' . htmlspecialchars(__('admin.discount_auth.panel_page_title', 'Autorizações de Desconto'), ENT_QUOTES, 'UTF-8') . '</title>
        <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
        <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">';
        renderAdminSidebarStyles();
        echo '</head><body><div class="container-fluid"><div class="row">';
        renderAdminSidebar('descontos');
        echo '<main class="col-md-9 ms-sm-auto col-lg-10 px-md-4">
            <div class="pt-3 pb-2 mb-3 border-bottom">
                <h1 class="page-title">' . __('admin.discount_auth.panel_title', 'Autorizações de Desconto') . '</h1>
            </div>';

        if ($mensagem) echo '<div class="alert alert-' . $tipo . '">' . $h($mensagem) . '</div>';

        {
            // Listar solicitações
            $pendentes = $pdo->query("SELECT * FROM desconto_autorizacoes WHERE status = 'pendente' ORDER BY created_at DESC")->fetchAll(\PDO::FETCH_ASSOC) ?: [];
            $recentes = $pdo->query("SELECT * FROM desconto_autorizacoes WHERE status != 'pendente' ORDER BY updated_at DESC LIMIT 20")->fetchAll(\PDO::FETCH_ASSOC) ?: [];

            echo '<div class="d-flex justify-content-between align-items-center mb-3">
                <span class="badge bg-warning text-dark fs-6">' . __('admin.discount_auth.pending_count', '{n} pendente(s)', ['n'=>count($pendentes)]) . '</span>
                <a href="/admin/configuracoes/desconto/configuracao" class="btn btn-outline-secondary btn-sm"><i class="fas fa-cog"></i> ' . __('admin.discount_auth.configure_emails', 'Configurar emails') . '</a>
            </div>';

            if (empty($pendentes)) {
                echo '<div class="alert alert-info">' . __('admin.discount_auth.no_pending', 'Nenhuma solicitação pendente.') . '</div>';
            } else {
                echo '<div class="table-responsive"><table class="table table-hover">
                    <thead><tr><th>' . __('admin.discount_auth.date', 'Data') . '</th><th>' . __('admin.discount_auth.seller', 'Vendedor') . '</th><th>' . __('admin.discount_auth.product', 'Produto') . '</th><th>' . __('admin.discount_auth.discount', 'Desconto') . '</th><th>' . __('admin.discount_auth.original', 'Original') . '</th><th>' . __('admin.discount_auth.final', 'Final') . '</th><th>' . __('admin.discount_auth.actions', 'Ações') . '</th></tr></thead><tbody>';
                foreach ($pendentes as $s) {
                    $sym = ($s['moeda'] ?? 'USD') === 'BRL' ? 'R$' : '$';
                    $descLabel = $s['desconto_tipo'] === 'percentual'
                        ? number_format((float) $s['desconto_valor'], 2, ',', '.') . '%'
                        : $sym . ' ' . number_format((float) $s['desconto_valor'], 2, ',', '.');
                    echo '<tr>
                        <td class="small">' . $h($s['created_at']) . '</td>
                        <td>' . $h($s['vendedor_nome']) . '</td>
                        <td>' . $h($s['produto_nome']) . '</td>
                        <td><span class="badge bg-info">' . $descLabel . '</span></td>
                        <td>' . $sym . ' ' . number_format((float) $s['preco_original'], 2, ',', '.') . '</td>
                        <td class="text-success fw-bold">' . $sym . ' ' . number_format((float) $s['preco_final'], 2, ',', '.') . '</td>
                        <td>
                            <form method="POST" class="d-inline">
                                <input type="hidden" name="token" value="' . $h($s['token']) . '">
                                <button type="submit" name="acao" value="aprovar" class="btn btn-success btn-sm"><i class="fas fa-check"></i></button>
                                <button type="submit" name="acao" value="negar" class="btn btn-danger btn-sm"><i class="fas fa-times"></i></button>
                            </form>
                        </td>
                    </tr>';
                }
                echo '</tbody></table></div>';
            }

            if (!empty($recentes)) {
                echo '<h5 class="mt-4 mb-3">' . __('admin.discount_auth.recent_history', 'Histórico recente') . '</h5>
                <div class="table-responsive"><table class="table table-sm table-striped">
                    <thead><tr><th>' . __('admin.discount_auth.date', 'Data') . '</th><th>' . __('admin.discount_auth.seller', 'Vendedor') . '</th><th>' . __('admin.discount_auth.product', 'Produto') . '</th><th>' . __('admin.discount_auth.discount', 'Desconto') . '</th><th>' . __('admin.discount_auth.status', 'Status') . '</th><th>' . __('admin.discount_auth.by', 'Por') . '</th></tr></thead><tbody>';
                foreach ($recentes as $s) {
                    $sym = ($s['moeda'] ?? 'USD') === 'BRL' ? 'R$' : '$';
                    $descLabel = $s['desconto_tipo'] === 'percentual'
                        ? number_format((float) $s['desconto_valor'], 2, ',', '.') . '%'
                        : $sym . ' ' . number_format((float) $s['desconto_valor'], 2, ',', '.');
                    $badge = match ($s['status']) {
                        'aprovado' => '<span class="badge bg-success">' . __('admin.discount_auth.status_approved', 'Aprovado') . '</span>',
                        'negado' => '<span class="badge bg-danger">' . __('admin.discount_auth.status_denied', 'Negado') . '</span>',
                        default => '<span class="badge bg-secondary">' . $h($s['status']) . '</span>',
                    };
                    echo '<tr>
                        <td class="small">' . $h($s['updated_at']) . '</td>
                        <td>' . $h($s['vendedor_nome']) . '</td>
                        <td>' . $h($s['produto_nome']) . '</td>
                        <td>' . $descLabel . '</td>
                        <td>' . $badge . '</td>
                        <td class="small">' . $h($s['aprovado_por']) . '</td>
                    </tr>';
                }
                echo '</tbody></table></div>';
            }
        }

        echo '</main></div></div>
        <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>';
        // Auto-refresh pendentes a cada 10s
        if ($autenticado) {
            echo '<script>setTimeout(()=>location.reload(), 10000);</script>';
        }
        echo '</body></html>';
        exit;
    }

    /** API: vendedor solicita autorização para usar PagDev */
    public function solicitarPagdev(Request $request)
    {
        header('Content-Type: application/json; charset=utf-8');
        try {
            $auth = new AuthService();
            $auth->requerPerfis(['admin', 'vendedor']);
            $u = $auth->getUsuarioLogado();

            $pdo = Database::getConnection();
            $this->garantirTabela($pdo);

            $vendedorId   = (int) ($u['id'] ?? 0);
            $vendedorNome = trim((string) ($u['nome'] ?? ($u['name'] ?? '')));
            $clienteNome  = trim((string) $request->getParam('cliente_nome', ''));
            $valorTotal   = (float) str_replace(',', '.', (string) $request->getParam('valor_total', '0'));
            $moeda        = strtoupper(trim((string) $request->getParam('moeda', 'USD')));

            $token = bin2hex(random_bytes(32));

            $st = $pdo->prepare("INSERT INTO desconto_autorizacoes
                (token, vendedor_id, vendedor_nome, produto_id, produto_nome, desconto_tipo, desconto_valor, preco_original, preco_final, moeda, status, tipo_solicitacao)
                VALUES (?, ?, ?, 0, ?, 'fixo', 0, ?, ?, ?, 'pendente', 'pagdev')");
            $st->execute([$token, $vendedorId, $vendedorNome, $clienteNome, $valorTotal, $valorTotal, $moeda]);

            // Enviar email para autorizadores
            $envio = $this->enviarEmailSolicitacaoPagdev($token, $vendedorNome, $clienteNome, $valorTotal, $moeda);

            echo json_encode([
                'ok' => true,
                'token' => $token,
                'email_enviado' => ((int) ($envio['enviados'] ?? 0)) > 0,
                'email_aviso' => empty($envio['erros']) ? null : implode(' | ', $envio['erros']),
            ]);
        } catch (\Exception $e) {
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /** API: polling — vendedor verifica status da solicitação PagDev */
    public function verificarPagdev(Request $request)
    {
        header('Content-Type: application/json; charset=utf-8');
        try {
            $auth = new AuthService();
            $auth->requerPerfis(['admin', 'vendedor']);

            $token = trim((string) $request->getParam('token', ''));
            if ($token === '') {
                echo json_encode(['ok' => false, 'error' => __('admin.discount_auth.err_invalid_token', 'Token inválido')]);
                exit;
            }

            $pdo = Database::getConnection();
            $this->garantirTabela($pdo);

            $st = $pdo->prepare("SELECT status, aprovado_por, motivo FROM desconto_autorizacoes WHERE token = ? AND tipo_solicitacao = 'pagdev' LIMIT 1");
            $st->execute([$token]);
            $row = $st->fetch(\PDO::FETCH_ASSOC);

            if (!$row) {
                echo json_encode(['ok' => false, 'error' => __('admin.discount_auth.err_request_not_found', 'Solicitação não encontrada')]);
                exit;
            }

            echo json_encode([
                'ok' => true,
                'status' => $row['status'],
                'aprovado_por' => $row['aprovado_por'] ?? '',
                'motivo' => $row['motivo'] ?? '',
            ]);
        } catch (\Exception $e) {
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    private function enviarEmailSolicitacaoPagdev(string $token, string $vendedor, string $clienteNome, float $valorTotal, string $moeda): array
    {
        try {
            $baseUrl = rtrim((string) ($_SERVER['REQUEST_SCHEME'] ?? 'https') . '://' . ($_SERVER['HTTP_HOST'] ?? ''), '/');
            $urlAprovar = $baseUrl . '/admin/configuracoes/desconto/email-autorizar?token=' . urlencode($token) . '&acao=aprovar';
            $urlNegar   = $baseUrl . '/admin/configuracoes/desconto/email-autorizar?token=' . urlencode($token) . '&acao=negar';
            $urlPainel  = $baseUrl . '/admin/configuracoes/desconto/autorizar?token=' . urlencode($token);

            $sym = $moeda === 'BRL' ? 'R$' : '$';

            $subject = __('admin.discount_auth.email_pagdev_subject', 'Solicitação de PagDev -') . ' ' . ($clienteNome !== '' ? $clienteNome : __('admin.discount_auth.manual_order', 'Pedido Manual'));
            $html = '<div style="font-family:Arial,sans-serif;max-width:600px;margin:0 auto;padding:20px;">
                <h2 style="color:#333;">' . __('admin.discount_auth.email_pagdev_heading', 'Solicitação de Pagamento PagDev') . '</h2>
                <p>' . __('admin.discount_auth.email_discount_intro', 'O vendedor') . ' <strong>' . htmlspecialchars($vendedor) . '</strong> ' . __('admin.discount_auth.email_pagdev_intro2', 'está solicitando autorização para usar o método de pagamento') . ' <strong>PagDev (offline)</strong>:</p>
                <table style="width:100%;border-collapse:collapse;margin:15px 0;">
                    <tr><td style="padding:8px;border:1px solid #ddd;background:#f8f9fa;"><strong>' . __('admin.discount_auth.seller', 'Vendedor') . '</strong></td><td style="padding:8px;border:1px solid #ddd;">' . htmlspecialchars($vendedor) . '</td></tr>
                    <tr><td style="padding:8px;border:1px solid #ddd;background:#f8f9fa;"><strong>' . __('admin.discount_auth.customer', 'Cliente') . '</strong></td><td style="padding:8px;border:1px solid #ddd;">' . htmlspecialchars($clienteNome !== '' ? $clienteNome : '—') . '</td></tr>
                    <tr><td style="padding:8px;border:1px solid #ddd;background:#f8f9fa;"><strong>' . __('admin.discount_auth.total_amount', 'Valor Total') . '</strong></td><td style="padding:8px;border:1px solid #ddd;font-weight:bold;">' . $sym . ' ' . number_format($valorTotal, 2, ',', '.') . '</td></tr>
                    <tr><td style="padding:8px;border:1px solid #ddd;background:#f8f9fa;"><strong>' . __('admin.discount_auth.method', 'Método') . '</strong></td><td style="padding:8px;border:1px solid #ddd;">PagDev (offline)</td></tr>
                </table>
                <div style="margin:20px 0;text-align:center;">
                    <a href="' . htmlspecialchars($urlAprovar) . '" style="display:inline-block;padding:12px 30px;background:#28a745;color:#fff;text-decoration:none;border-radius:5px;margin:5px;font-weight:bold;">✅ ' . __('admin.discount_auth.approve', 'Aprovar') . '</a>
                    <a href="' . htmlspecialchars($urlNegar) . '" style="display:inline-block;padding:12px 30px;background:#dc3545;color:#fff;text-decoration:none;border-radius:5px;margin:5px;font-weight:bold;">❌ ' . __('admin.discount_auth.deny', 'Negar') . '</a>
                </div>
                <p style="color:#666;font-size:12px;">' . __('admin.discount_auth.or_access_panel', 'Ou acesse o painel:') . ' <a href="' . htmlspecialchars($urlPainel) . '">' . htmlspecialchars($urlPainel) . '</a></p>
            </div>';

            return $this->enviarParaAutorizadores($subject, $html, 'pagdev:' . $token);
        } catch (\Throwable $e) {
            error_log('[PAGDEV] Falha ao enviar email: ' . $e->getMessage());
            return ['enviados' => 0, 'total' => 0, 'erros' => [$e->getMessage()]];
        }
    }
}

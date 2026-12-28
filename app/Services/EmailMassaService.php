<?php
namespace App\Services;

/**
 * Envio de e-mails para clientes (um, vários ou todos) com fila e limite por hora.
 *
 * Para não sobrecarregar o servidor nem cair em spam, nada é enviado na hora do clique:
 * cada destinatário vira uma linha em email_massa_fila e processarFila() (cron ou tela aberta)
 * envia aos poucos, respeitando o limite configurado.
 */
class EmailMassaService {
    public const LIMITE_PADRAO = 300;
    public const LIMITE_MAXIMO = 1000;
    private const MAX_POR_EXECUCAO = 100;
    private const MAX_TENTATIVAS = 3;
    private const SITE = 'https://brazilianashop.com.br';

    private \PDO $pdo;
    private EmailService $email;
    private ?array $colunasUsuarios = null;

    public function __construct(?\PDO $pdo = null, ?EmailService $email = null) {
        $this->pdo = $pdo ?? \Config\Database::getConnection();
        $this->email = $email ?? new EmailService();
        $this->garantirTabelas();
    }

    /** Mesmo conteúdo da migration 226; cria as tabelas se ela não tiver rodado. */
    private function garantirTabelas(): void {
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS email_massa_envios (
            id INT AUTO_INCREMENT PRIMARY KEY,
            chave VARCHAR(64) NOT NULL,
            assunto VARCHAR(255) NOT NULL,
            conteudo MEDIUMTEXT NOT NULL,
            destino VARCHAR(20) NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'enviando',
            total INT NOT NULL DEFAULT 0,
            criado_por INT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            concluido_em DATETIME NULL,
            UNIQUE KEY uniq_chave (chave),
            KEY idx_status (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS email_massa_fila (
            id INT AUTO_INCREMENT PRIMARY KEY,
            envio_id INT NOT NULL,
            usuario_id INT NOT NULL,
            email VARCHAR(190) NOT NULL,
            nome VARCHAR(255) NULL,
            suite VARCHAR(30) NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'pendente',
            tentativas INT NOT NULL DEFAULT 0,
            erro VARCHAR(500) NULL,
            tentado_em DATETIME NULL,
            enviado_em DATETIME NULL,
            UNIQUE KEY uniq_envio_email (envio_id, email),
            KEY idx_status (status, envio_id),
            KEY idx_tentado (tentado_em)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS email_massa_modelos (
            id INT AUTO_INCREMENT PRIMARY KEY,
            nome VARCHAR(120) NOT NULL,
            assunto VARCHAR(255) NOT NULL,
            conteudo MEDIUMTEXT NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS email_massa_descadastros (
            email VARCHAR(190) NOT NULL PRIMARY KEY,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS email_massa_config (
            chave VARCHAR(60) NOT NULL PRIMARY KEY,
            valor VARCHAR(500) NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    // ── Configuração ────────────────────────────────────────────────────

    public function getConfig(string $chave, string $padrao = ''): string {
        $st = $this->pdo->prepare('SELECT valor FROM email_massa_config WHERE chave = ?');
        $st->execute([$chave]);
        $v = $st->fetchColumn();
        return ($v === false || $v === null) ? $padrao : (string) $v;
    }

    public function setConfig(string $chave, ?string $valor): void {
        $this->pdo->prepare('INSERT INTO email_massa_config (chave, valor) VALUES (?, ?) ON DUPLICATE KEY UPDATE valor = VALUES(valor)')
            ->execute([$chave, $valor]);
    }

    public function getLimiteHora(): int {
        return max(1, min(self::LIMITE_MAXIMO, (int) $this->getConfig('limite_hora', (string) self::LIMITE_PADRAO)));
    }

    /** Segredo gerado uma única vez (token do cron, assinatura do link de descadastro). */
    public function getSegredo(string $chave): string {
        $this->pdo->prepare('INSERT IGNORE INTO email_massa_config (chave, valor) VALUES (?, ?)')
            ->execute([$chave, bin2hex(random_bytes(20))]);
        return $this->getConfig($chave);
    }

    // ── Destinatários ───────────────────────────────────────────────────

    private function colunas(): array {
        if ($this->colunasUsuarios === null) {
            $this->colunasUsuarios = $this->pdo->query('DESCRIBE usuarios')->fetchAll(\PDO::FETCH_COLUMN) ?: [];
        }
        return $this->colunasUsuarios;
    }

    /** SELECT de clientes ativos com e-mail. Equipe (admin, vendedor, suporte...) fica de fora. */
    private function sqlClientes(string $filtroExtra = ''): string {
        $cols = $this->colunas();
        $nomes = array_values(array_intersect(['nome', 'name'], $cols));
        $nome = $nomes
            ? 'COALESCE(' . implode(', ', array_map(fn($c) => "NULLIF(TRIM(u.`{$c}`), '')", $nomes)) . ", '')"
            : "''";
        $colSuite = in_array('suite', $cols, true) ? 'suite' : (in_array('switch', $cols, true) ? 'switch' : null);
        $suite = $colSuite ? "COALESCE(CAST(u.`{$colSuite}` AS CHAR), '')" : "''";

        $where = ["u.email IS NOT NULL", "u.email <> ''"];
        foreach (['perfil', 'role'] as $c) {
            if (in_array($c, $cols, true)) {
                $where[] = "LOWER(COALESCE(u.`{$c}`, '')) IN ('cliente', 'customer', 'subscriber', '')";
            }
        }
        if (in_array('ativo', $cols, true)) $where[] = 'COALESCE(u.ativo, 1) = 1';
        if (in_array('status', $cols, true)) $where[] = "LOWER(COALESCE(u.status, '')) NOT IN ('inativo', 'bloqueado')";
        if (in_array('deleted_at', $cols, true)) $where[] = 'u.deleted_at IS NULL';

        return "SELECT * FROM (SELECT u.id, u.email, {$nome} AS nome, {$suite} AS suite FROM usuarios u WHERE "
            . implode(' AND ', $where) . ') c WHERE 1 = 1 ' . $filtroExtra;
    }

    public function buscarClientes(string $busca): array {
        $like = '%' . addcslashes($busca, '%_\\') . '%';
        $st = $this->pdo->prepare($this->sqlClientes('AND (c.nome LIKE ? OR c.email LIKE ? OR c.suite = ?) ORDER BY c.nome LIMIT 15'));
        $st->execute([$like, $like, $busca]);
        return $st->fetchAll(\PDO::FETCH_ASSOC) ?: [];
    }

    /** Destinatários finais: e-mails válidos, sem repetição e sem quem se descadastrou. */
    public function listarDestinatarios(string $destino, array $ids = []): array {
        $params = [];
        if ($destino === 'todos') {
            $sql = $this->sqlClientes('ORDER BY c.id');
        } elseif ($destino === 'com_suite') {
            $sql = $this->sqlClientes("AND c.suite NOT IN ('', '0') ORDER BY c.id");
        } elseif ($destino === 'selecionados') {
            $params = array_values(array_unique(array_filter(array_map('intval', $ids), fn($i) => $i > 0)));
            if (!$params) return [];
            $sql = $this->sqlClientes('AND c.id IN (' . implode(',', array_fill(0, count($params), '?')) . ') ORDER BY c.id');
        } else {
            throw new \InvalidArgumentException('Destino inválido');
        }
        $st = $this->pdo->prepare($sql);
        $st->execute($params);

        $fora = array_flip($this->pdo->query('SELECT email FROM email_massa_descadastros')->fetchAll(\PDO::FETCH_COLUMN) ?: []);
        $lista = [];
        while ($c = $st->fetch(\PDO::FETCH_ASSOC)) {
            $email = strtolower(trim((string) $c['email']));
            if (strlen($email) > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL)) continue;
            if (isset($fora[$email]) || isset($lista[$email])) continue;
            $c['email'] = $email;
            $lista[$email] = $c;
        }
        return array_values($lista);
    }

    // ── Envios ──────────────────────────────────────────────────────────

    /** Cria o envio e a fila. A mesma $chave (clique duplo, reenvio do form) nunca cria dois envios. */
    public function criarEnvio(string $chave, string $assunto, string $conteudo, string $destino, array $ids, ?int $usuarioId): array {
        $st = $this->pdo->prepare('SELECT id, total FROM email_massa_envios WHERE chave = ?');
        $st->execute([$chave]);
        if ($ja = $st->fetch(\PDO::FETCH_ASSOC)) {
            return ['id' => (int) $ja['id'], 'total' => (int) $ja['total']];
        }

        $lista = $this->listarDestinatarios($destino, $ids);
        if (!$lista) return ['id' => 0, 'total' => 0];

        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare('INSERT INTO email_massa_envios (chave, assunto, conteudo, destino, total, criado_por) VALUES (?, ?, ?, ?, ?, ?)')
                ->execute([$chave, $assunto, $conteudo, $destino, count($lista), $usuarioId]);
            $envioId = (int) $this->pdo->lastInsertId();
            foreach (array_chunk($lista, 300) as $lote) {
                $vals = [];
                foreach ($lote as $c) {
                    array_push($vals, $envioId, (int) $c['id'], $c['email'], mb_substr((string) $c['nome'], 0, 255), $c['suite']);
                }
                $this->pdo->prepare('INSERT INTO email_massa_fila (envio_id, usuario_id, email, nome, suite) VALUES '
                    . implode(',', array_fill(0, count($lote), '(?, ?, ?, ?, ?)')))->execute($vals);
            }
            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
        return ['id' => $envioId, 'total' => count($lista)];
    }

    public function contarEnvios(): int {
        return (int) $this->pdo->query('SELECT COUNT(*) FROM email_massa_envios')->fetchColumn();
    }

    /** Envios ainda com e-mail para sair (não depende da página aberta na lista). */
    public function contarEmAndamento(): int {
        return (int) $this->pdo->query("SELECT COUNT(*) FROM email_massa_envios WHERE status = 'enviando'")->fetchColumn();
    }

    public function listarEnvios(int $pagina = 1, int $porPagina = 10): array {
        return $this->pdo->query("SELECT e.id, e.assunto, e.destino, e.status, e.total, e.created_at,
                SUM(f.status = 'enviado') AS enviados,
                SUM(f.status = 'falhou') AS falhas,
                SUM(f.status IN ('pendente', 'enviando')) AS pendentes
            FROM email_massa_envios e LEFT JOIN email_massa_fila f ON f.envio_id = e.id
            GROUP BY e.id, e.assunto, e.destino, e.status, e.total, e.created_at
            ORDER BY e.id DESC LIMIT " . $porPagina . ' OFFSET ' . (max(1, $pagina) - 1) * $porPagina)->fetchAll(\PDO::FETCH_ASSOC) ?: [];
    }

    public function detalhes(int $id, int $pagina = 1, int $porPagina = 25): ?array {
        $st = $this->pdo->prepare('SELECT * FROM email_massa_envios WHERE id = ?');
        $st->execute([$id]);
        $envio = $st->fetch(\PDO::FETCH_ASSOC);
        if (!$envio) return null;
        $st = $this->pdo->prepare('SELECT COUNT(*) FROM email_massa_fila WHERE envio_id = ?');
        $st->execute([$id]);
        $paginas = max(1, (int) ceil((int) $st->fetchColumn() / $porPagina));
        $pagina = max(1, min($paginas, $pagina));
        // Falhas primeiro: é o que a pessoa precisa ver.
        $st = $this->pdo->prepare("SELECT nome, email, status, erro, enviado_em FROM email_massa_fila
            WHERE envio_id = ? ORDER BY (status = 'falhou') DESC, (status = 'enviado') DESC, id LIMIT {$porPagina} OFFSET " . ($pagina - 1) * $porPagina);
        $st->execute([$id]);
        return ['envio' => $envio, 'destinatarios' => $st->fetchAll(\PDO::FETCH_ASSOC) ?: [], 'pagina' => $pagina, 'paginas' => $paginas];
    }

    public function acao(int $id, string $acao): void {
        switch ($acao) {
            case 'pausar':
                $this->pdo->prepare("UPDATE email_massa_envios SET status = 'pausado' WHERE id = ? AND status = 'enviando'")->execute([$id]);
                break;
            case 'retomar':
                $this->pdo->prepare("UPDATE email_massa_envios SET status = 'enviando' WHERE id = ? AND status = 'pausado'")->execute([$id]);
                break;
            case 'cancelar':
                $this->pdo->prepare("UPDATE email_massa_envios SET status = 'cancelado', concluido_em = NOW() WHERE id = ? AND status IN ('enviando', 'pausado')")->execute([$id]);
                $this->pdo->prepare("UPDATE email_massa_fila f JOIN email_massa_envios e ON e.id = f.envio_id
                    SET f.status = 'cancelado' WHERE f.envio_id = ? AND f.status = 'pendente' AND e.status = 'cancelado'")->execute([$id]);
                break;
            case 'reenviar_falhas':
                // Só em envio concluído/ativo; um cancelado não volta a enviar.
                $this->pdo->prepare("UPDATE email_massa_fila f JOIN email_massa_envios e ON e.id = f.envio_id
                    SET f.status = 'pendente', f.tentativas = 0, f.erro = NULL
                    WHERE f.envio_id = ? AND f.status = 'falhou' AND e.status <> 'cancelado'")->execute([$id]);
                $this->pdo->prepare("UPDATE email_massa_envios SET status = 'enviando', concluido_em = NULL WHERE id = ? AND status = 'concluido'")->execute([$id]);
                break;
            default:
                throw new \InvalidArgumentException('Ação inválida');
        }
    }

    // ── Fila ────────────────────────────────────────────────────────────

    /** Quantos e-mails ainda cabem na última hora (janela móvel, somando todos os envios). */
    public function vagasNaHora(): int {
        $usados = (int) $this->pdo->query('SELECT COUNT(*) FROM email_massa_fila WHERE tentado_em > DATE_SUB(NOW(), INTERVAL 1 HOUR)')->fetchColumn();
        return max(0, $this->getLimiteHora() - $usados);
    }

    /**
     * Envia o que couber no limite da hora. Só uma execução por vez (GET_LOCK), para o cron
     * e a tela aberta não passarem juntos do limite nem mandarem o mesmo e-mail duas vezes.
     */
    public function processarFila(int $maximo = self::MAX_POR_EXECUCAO, int $segundos = 50): array {
        $r = ['enviados' => 0, 'falhas' => 0, 'motivo' => ''];
        if ((int) $this->pdo->query("SELECT GET_LOCK('brz_email_massa', 0)")->fetchColumn() !== 1) {
            $r['motivo'] = 'em_execucao';
            return $r;
        }
        try {
            // Interrompido no meio (servidor reiniciou): pode ter saído, então não reenvia sozinho.
            $this->pdo->exec("UPDATE email_massa_fila SET status = 'falhou', erro = 'Envio interrompido; pode ter sido entregue' WHERE status = 'enviando'");

            $inicio = time();
            for ($i = 0; $i < $maximo && time() - $inicio < $segundos; $i++) {
                if ($this->getConfig('pausa_ate') > (string) $this->pdo->query('SELECT NOW()')->fetchColumn()) {
                    $r['motivo'] = 'pausa_servidor';
                    break;
                }
                if ($this->vagasNaHora() <= 0) {
                    $r['motivo'] = 'limite_hora';
                    break;
                }
                // E-mail para clientes específicos passa na frente: não espera dias atrás de um envio geral.
                $item = $this->pdo->query("SELECT f.*, e.assunto, e.conteudo FROM email_massa_fila f
                    JOIN email_massa_envios e ON e.id = f.envio_id
                    WHERE f.status = 'pendente' AND e.status = 'enviando'
                    ORDER BY (e.destino = 'selecionados') DESC, f.id LIMIT 1")->fetch(\PDO::FETCH_ASSOC);
                if (!$item) {
                    $r['motivo'] = 'fila_vazia';
                    break;
                }
                $res = $this->enviarItem($item);
                if ($res === 'enviado') $r['enviados']++;
                if ($res === 'falhou') $r['falhas']++;
                if ($res === 'parar') {
                    $r['motivo'] = 'erro_servidor';
                    break;
                }
            }
            $this->pdo->exec("UPDATE email_massa_envios e SET e.status = 'concluido', e.concluido_em = NOW()
                WHERE e.status = 'enviando' AND NOT EXISTS (
                    SELECT 1 FROM email_massa_fila f WHERE f.envio_id = e.id AND f.status IN ('pendente', 'enviando'))");
        } finally {
            $this->pdo->query("SELECT RELEASE_LOCK('brz_email_massa')")->fetchColumn();
        }
        return $r;
    }

    private function enviarItem(array $item): string {
        $id = (int) $item['id'];
        $st = $this->pdo->prepare('SELECT 1 FROM email_massa_descadastros WHERE email = ?');
        $st->execute([$item['email']]);
        if ($st->fetchColumn()) {
            $this->pdo->prepare("UPDATE email_massa_fila SET status = 'descadastrado' WHERE id = ?")->execute([$id]);
            return 'descadastrado';
        }

        $this->pdo->prepare("UPDATE email_massa_fila SET status = 'enviando', tentado_em = NOW(), tentativas = tentativas + 1 WHERE id = ?")->execute([$id]);
        $erro = '';
        try {
            $ok = $this->email->send(
                $item['email'],
                $this->aplicarVariaveis($item['assunto'], $item),
                $this->montarHtml($item['conteudo'], $item, $this->linkDescadastro($item['email']))
            );
            if (!$ok) $erro = (string) $this->email->getUltimoErro();
        } catch (\Throwable $e) {
            $ok = false;
            $erro = $e->getMessage();
        }

        if ($ok) {
            $this->pdo->prepare("UPDATE email_massa_fila SET status = 'enviado', enviado_em = NOW(), erro = NULL WHERE id = ?")->execute([$id]);
            $this->setConfig('ultimo_erro', '');
            return 'enviado';
        }

        $erro = mb_substr($erro !== '' ? $erro : 'Erro desconhecido', 0, 480);
        $tipo = self::classificarErro($erro);
        if ($tipo === 'servidor' || $tipo === 'limite') {
            // Problema do servidor, não do cliente: devolve para a fila sem gastar tentativa e tenta depois.
            $this->pdo->prepare("UPDATE email_massa_fila SET status = 'pendente', tentativas = tentativas - 1, tentado_em = NULL, erro = ? WHERE id = ?")->execute([$erro, $id]);
            $this->setConfig('ultimo_erro', $erro);
            if ($tipo === 'limite') {
                $this->setConfig('pausa_ate', (string) $this->pdo->query('SELECT DATE_ADD(NOW(), INTERVAL 1 HOUR)')->fetchColumn());
            }
            return 'parar';
        }
        if ($tipo === 'temporario' && (int) $item['tentativas'] + 1 < self::MAX_TENTATIVAS) {
            $this->pdo->prepare("UPDATE email_massa_fila SET status = 'pendente', erro = ? WHERE id = ?")->execute([$erro, $id]);
            return 'parar';
        }
        $this->pdo->prepare("UPDATE email_massa_fila SET status = 'falhou', erro = ? WHERE id = ?")->execute([$erro, $id]);
        return 'falhou';
    }

    /** limite = servidor recusou por excesso; servidor = conexão/login; temporario = 4xx; destinatario = definitivo. */
    public static function classificarErro(string $erro): string {
        if (preg_match('/exceed|quota.*(hour|day|send)|too many|rate.?limit|sending limit|max.*(per hour|emails)|limite/i', $erro)
            && !preg_match('/mailbox|over quota|5\.2\.2/i', $erro)) {
            return 'limite';
        }
        if (preg_match('/Falha ao conectar|STARTTLS|não configurados|desativado|Falha ao enviar e-mail \(mail/iu', $erro)
            || preg_match('/inesperada: (421|432|454|530|534|535|538)\b/', $erro)) {
            return 'servidor';
        }
        if (preg_match('/inesperada: 4\d\d\b/', $erro)) {
            return 'temporario';
        }
        return 'destinatario';
    }

    // ── Conteúdo ────────────────────────────────────────────────────────

    public function aplicarVariaveis(string $texto, array $c): string {
        $nome = trim((string) ($c['nome'] ?? ''));
        $suite = trim((string) ($c['suite'] ?? ''));
        if ($suite === '0') $suite = '';
        return strtr($texto, [
            '{{nome}}' => $nome !== '' ? $nome : 'cliente',
            '{{primeiro_nome}}' => $nome !== '' ? (string) strtok($nome, ' ') : 'cliente',
            '{{suite}}' => $suite !== '' ? $suite : '(número da sua suíte)',
            '{{nome_entrega}}' => ($nome !== '' ? $nome : 'Seu nome') . ' - ' . ($suite !== '' ? $suite : '(número da sua suíte)'),
        ]);
    }

    /**
     * Coloca o texto digitado dentro do layout padrão dos e-mails da loja (o mesmo da migration 223).
     * O texto é sempre escapado; a formatação vem só das marcações de formatarTexto().
     */
    public function montarHtml(string $conteudo, array $cliente, string $linkDescadastro = '#'): string {
        $corpo = $this->formatarTexto($this->aplicarVariaveis($conteudo, $cliente));
        $html = implode("\n", [
            '<!DOCTYPE html>',
            '<html lang="pt-BR"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"></head>',
            '<body style="margin:0;padding:0;background:#f4f5f7;">',
            '<div style="margin:0;padding:0;background:#f4f5f7;font-family:Arial,Helvetica,sans-serif;">',
            '<div style="max-width:600px;margin:0 auto;padding:24px 12px;">',
            '<div style="background:#0b1f3a;border-radius:10px 10px 0 0;padding:22px 28px;text-align:center;">',
            '<span style="color:#ffffff;font-size:20px;font-weight:bold;letter-spacing:.5px;">BRAZILIANA</span>',
            '</div>',
            '<div style="background:#ffffff;padding:28px;border:1px solid #e6e8eb;border-top:0;">',
            $corpo,
            '</div>',
            '<div style="background:#f4f5f7;padding:18px;text-align:center;color:#9aa2ad;font-size:12px;line-height:1.6;border:1px solid #e6e8eb;border-top:0;border-radius:0 0 10px 10px;">',
            'Braziliana • Este é um e-mail automático, não responda.<br>',
            'Não quer mais receber estes avisos? <a href="' . htmlspecialchars($linkDescadastro, ENT_QUOTES, 'UTF-8') . '" style="color:#9aa2ad;">Descadastrar</a>',
            '</div>',
            '</div></div>',
            '</body></html>',
        ]);
        return str_replace("\n", "\r\n", $html);
    }

    /**
     * Marcações: **negrito**, "# título", "- item", "> caixa azul", "! caixa amarela",
     * "[[Texto do botão|https://link]]". Links soltos viram clicáveis.
     */
    public function formatarTexto(string $texto, bool $dentroDeCaixa = false): string {
        $linhas = explode("\n", str_replace(["\r\n", "\r"], "\n", trim($texto)));
        $grupos = [];
        foreach ($linhas as $linha) {
            $l = trim($linha);
            if ($l === '') { $tipo = 'vazio'; }
            elseif (!$dentroDeCaixa && preg_match('/^>\s?(.*)$/u', $l, $m)) { $tipo = 'azul'; $l = $m[1]; }
            elseif (!$dentroDeCaixa && preg_match('/^!\s(.*)$/u', $l, $m)) { $tipo = 'amarela'; $l = $m[1]; }
            elseif (preg_match('/^#+\s+(.*)$/u', $l, $m)) { $tipo = 'titulo'; $l = $m[1]; }
            elseif (preg_match('/^[-•]\s+(.*)$/u', $l, $m)) { $tipo = 'lista'; $l = $m[1]; }
            elseif (preg_match('/^\[\[(.+?)\|\s*(https?:\/\/[^\s\]]+)\s*\]\]$/u', $l)) { $tipo = 'botao'; }
            else { $tipo = 'texto'; }

            $ult = count($grupos) - 1;
            if ($ult >= 0 && $grupos[$ult][0] === $tipo && !in_array($tipo, ['titulo', 'botao'], true)) {
                $grupos[$ult][1][] = $l;
            } else {
                $grupos[] = [$tipo, [$l]];
            }
        }

        $cor = $dentroDeCaixa ? 'inherit' : '#444';
        $out = [];
        foreach ($grupos as [$tipo, $ls]) {
            switch ($tipo) {
                case 'titulo':
                    $out[] = '<p style="margin:0 0 8px;color:' . ($dentroDeCaixa ? 'inherit' : '#0b1f3a') . ';font-size:15px;font-weight:bold;">' . $this->formatarLinha($ls[0]) . '</p>';
                    break;
                case 'lista':
                    $out[] = '<ul style="margin:0 0 16px;padding-left:20px;color:' . $cor . ';font-size:14px;line-height:1.6;">';
                    foreach ($ls as $l) $out[] = '<li style="margin-bottom:6px;">' . $this->formatarLinha($l) . '</li>';
                    $out[] = '</ul>';
                    break;
                case 'azul':
                    $out[] = '<div style="background:#f4f7ff;border:1px solid #dbe4ff;border-radius:8px;padding:16px 20px 2px;margin:20px 0;color:#0b1f3a;">';
                    $out[] = $this->formatarTexto(implode("\n", $ls), true);
                    $out[] = '</div>';
                    break;
                case 'amarela':
                    $out[] = '<div style="background:#fff8e1;border:1px solid #ffe08a;border-radius:8px;padding:14px 18px 1px;margin:20px 0;color:#6b5300;">';
                    $out[] = $this->formatarTexto(implode("\n", $ls), true);
                    $out[] = '</div>';
                    break;
                case 'botao':
                    preg_match('/^\[\[(.+?)\|\s*(https?:\/\/[^\s\]]+)\s*\]\]$/u', $ls[0], $m);
                    $out[] = '<div style="text-align:center;margin:26px 0;">';
                    $out[] = '<a href="' . htmlspecialchars($m[2], ENT_QUOTES, 'UTF-8') . '" style="display:inline-block;background:#0b1f3a;color:#ffffff;text-decoration:none;font-size:14px;font-weight:bold;padding:13px 30px;border-radius:6px;">'
                        . htmlspecialchars(trim($m[1]), ENT_QUOTES, 'UTF-8') . '</a>';
                    $out[] = '</div>';
                    break;
                case 'texto':
                    $out[] = '<p style="margin:0 0 16px;color:' . $cor . ';font-size:14px;line-height:1.6;">' . implode("<br>\n", array_map([$this, 'formatarLinha'], $ls)) . '</p>';
                    break;
            }
        }
        return implode("\n", $out);
    }

    private function formatarLinha(string $linha): string {
        // Quebra textos enormes: o SMTP não aceita linha com mais de 998 bytes.
        $h = htmlspecialchars(wordwrap($linha, 300, "\n"), ENT_QUOTES, 'UTF-8');
        $h = preg_replace('/\*\*(.+?)\*\*/su', '<strong>$1</strong>', $h) ?? $h;
        return preg_replace('/(https?:\/\/[^\s<]+[^\s<.,;:!?)])/u', '<a href="$1" style="color:#0b1f3a;">$1</a>', $h) ?? $h;
    }

    // ── Descadastro ─────────────────────────────────────────────────────

    public function assinaturaDescadastro(string $email): string {
        return hash_hmac('sha256', strtolower(trim($email)), $this->getSegredo('segredo_descadastro'));
    }

    private function linkDescadastro(string $email): string {
        return self::SITE . '/email/descadastrar?e=' . rawurlencode($email) . '&t=' . $this->assinaturaDescadastro($email);
    }

    public function descadastrar(string $email): void {
        $this->pdo->prepare('INSERT IGNORE INTO email_massa_descadastros (email) VALUES (?)')->execute([strtolower(trim($email))]);
    }

    // ── Modelos ─────────────────────────────────────────────────────────

    public function modelosSalvos(): array {
        return $this->pdo->query('SELECT id, nome, assunto, conteudo FROM email_massa_modelos ORDER BY nome')->fetchAll(\PDO::FETCH_ASSOC) ?: [];
    }

    public function salvarModelo(string $nome, string $assunto, string $conteudo): int {
        $this->pdo->prepare('INSERT INTO email_massa_modelos (nome, assunto, conteudo) VALUES (?, ?, ?)')->execute([$nome, $assunto, $conteudo]);
        return (int) $this->pdo->lastInsertId();
    }

    public function excluirModelo(int $id): void {
        $this->pdo->prepare('DELETE FROM email_massa_modelos WHERE id = ?')->execute([$id]);
    }

    /**
     * Modelos prontos. Ficam em português porque são o texto que vai para o cliente.
     * O endereço é o mesmo de app/Views/usuario/minha-conta.php: se mudar lá, mudar aqui.
     */
    public static function modelosProntos(): array {
        $conta = self::SITE . '/minha-conta';
        return [
            'novo_endereco' => [
                'nome' => 'Novo endereço de redirecionamento',
                'assunto' => 'Importante: nosso endereço de entrega nos EUA mudou',
                'destino' => 'com_suite',
                'conteudo' => <<<TXT
Olá {{nome}},

O endereço do nosso armazém nos Estados Unidos **mudou**. A partir de agora, use somente o endereço abaixo nas suas compras em lojas americanas:

> # Seu novo endereço de entrega
> **Nome:** {{nome_entrega}}
> **Endereço 1:** 7120 Sampey Rd.
> **Endereço 2:** Suite 106
> **Cidade:** Groveland
> **Estado:** FL
> **CEP (ZIP Code):** 34736
> **País:** Estados Unidos

# Como preencher
- No campo de nome, coloque o seu nome, um traço e o número da sua suíte, exatamente como acima. É assim que identificamos o seu pacote.
- A "Suite 106" do Endereço 2 é a sala do nosso armazém e também precisa estar no endereço.
- Atualize o endereço salvo na Amazon e nas outras lojas antes da próxima compra.

! # ⚠️ IMPORTANTE - AMAZON:
! Na sua conta da Amazon, você precisa configurar a entrega para o nosso endereço como endereço comercial.
! Selecione a opção de entrega:
! - Segunda a sexta, em horário comercial, das 9h às 17h.
! - Fechado aos sábados e domingos. Não recebemos entregas nesses dias.
! Se não configurar assim, a Amazon não vai conseguir entregar e seu pacote pode voltar.

[[Ver meu endereço na minha conta|{$conta}]]

Já tem uma compra a caminho do endereço antigo ou ficou com alguma dúvida? Fale com a nossa equipe.

Equipe Braziliana
TXT,
            ],
            'aviso_geral' => [
                'nome' => 'Aviso geral',
                'assunto' => 'Um aviso importante da Braziliana',
                'destino' => '',
                'conteudo' => <<<TXT
Olá {{nome}},

Temos um aviso importante para você:

> Escreva aqui o aviso.

Se tiver qualquer dúvida, fale com a nossa equipe.

Equipe Braziliana
TXT,
            ],
            'horario_especial' => [
                'nome' => 'Feriado / horário especial',
                'assunto' => 'Horário especial de atendimento',
                'destino' => '',
                'conteudo' => <<<TXT
Olá {{nome}},

Nosso atendimento e o recebimento de pacotes terão horário especial:

> **Fechado em:** (preencha a data)
> **Voltamos em:** (preencha a data)

Os pacotes que chegarem nesse período serão cadastrados quando voltarmos.

Equipe Braziliana
TXT,
            ],
            'novidades' => [
                'nome' => 'Novidades da loja',
                'assunto' => 'Novidades na Braziliana',
                'destino' => '',
                'conteudo' => <<<TXT
Olá {{primeiro_nome}},

Temos novidades na loja! Veja os destaques:

- (primeira novidade)
- (segunda novidade)
- (terceira novidade)

[[Visitar a loja|https://brazilianashop.com.br]]

Equipe Braziliana
TXT,
            ],
            'pacotes_armazem' => [
                'nome' => 'Lembrete: pacotes no armazém',
                'assunto' => 'Você tem pacotes no nosso armazém?',
                'destino' => 'selecionados',
                'conteudo' => <<<TXT
Olá {{nome}},

Este é um lembrete para conferir os produtos que estão guardados no nosso armazém, na sua suíte **{{suite}}**, e solicitar o envio.

! Fique atento ao prazo de armazenamento para evitar taxas.

[[Acessar minha conta|{$conta}]]

Se precisar de ajuda, fale com a nossa equipe.

Equipe Braziliana
TXT,
            ],
        ];
    }
}

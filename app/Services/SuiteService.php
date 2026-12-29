<?php
namespace App\Services;

/**
 * Atribui a suite de um cliente que ficou sem número.
 *
 * Regras (as mesmas do cadastro):
 *  - a suite do cliente é o próprio ID;
 *  - o número nunca se repete e quem já tem suite não é alterado.
 *
 * O cliente fica sem suite quando o ID dele já está em uso como suite de outra pessoa
 * (contas importadas do site antigo). Nesse caso usamos o ID de um cliente que já tem outra
 * suite: esse número está livre e nunca será pedido por um cadastro novo. Usar "maior + 1"
 * tomaria o ID do próximo cliente, que também ficaria sem suite.
 */
class SuiteService {
    private \PDO $pdo;

    public function __construct(?\PDO $pdo = null) {
        $this->pdo = $pdo ?? \Config\Database::getConnection();
    }

    public static function ehCliente(array $usuario): bool {
        $perfil = trim((string) ($usuario['perfil'] ?? ''));
        if ($perfil === '') {
            $perfil = trim((string) ($usuario['role'] ?? ''));
        }
        $perfil = strtolower($perfil);
        return in_array($perfil, ['', 'cliente', 'subscriber'], true) || str_contains($perfil, 'customer');
    }

    /**
     * @return array{suite:int, nova:bool} nova=false quando o cliente já tinha suite
     * @throws \RuntimeException com mensagem pronta para a tela
     */
    public function gerar(int $usuarioId): array {
        $st = $this->pdo->query("SELECT GET_LOCK(CONCAT(DATABASE(), '.gerar_suite'), 10)");
        if ((int) $st->fetchColumn() !== 1) {
            throw new \RuntimeException(__('admin.users.suite_busy', 'Outra suite está sendo gerada agora. Tente de novo em alguns segundos.'));
        }

        try {
            $st = $this->pdo->prepare('SELECT * FROM usuarios WHERE id = ? LIMIT 1');
            $st->execute([$usuarioId]);
            $usuario = $st->fetch(\PDO::FETCH_ASSOC);
            if (!$usuario) {
                throw new \RuntimeException(__('admin.users.not_found_dot', 'Usuário não encontrado.'));
            }
            if ((int) ($usuario['suite'] ?? 0) > 0) {
                return ['suite' => (int) $usuario['suite'], 'nova' => false];
            }
            if (!self::ehCliente($usuario)) {
                throw new \RuntimeException(__('admin.users.suite_only_clients', 'Só clientes podem receber uma suite.'));
            }

            // Um cadastro feito no mesmo instante pode pegar o número escolhido: tenta com o próximo livre
            for ($tentativa = 0; $tentativa < 5; $tentativa++) {
                $suite = $this->escolherNumero($usuario);
                if ($suite <= 0) {
                    break;
                }
                try {
                    $up = $this->pdo->prepare('UPDATE usuarios SET `suite` = ? WHERE id = ? AND (`suite` IS NULL OR `suite` = 0)');
                    $up->execute([$suite, $usuarioId]);
                    return ['suite' => $suite, 'nova' => true];
                } catch (\PDOException $e) {
                    if ((int) ($e->errorInfo[1] ?? 0) !== 1062) {
                        throw $e;
                    }
                }
            }
            throw new \RuntimeException(__('admin.users.suite_no_number', 'Não foi possível encontrar um número de suite livre. Avise o suporte técnico.'));
        } finally {
            $this->pdo->query("SELECT RELEASE_LOCK(CONCAT(DATABASE(), '.gerar_suite'))")->fetchColumn();
        }
    }

    private function escolherNumero(array $usuario): int {
        $id = (int) $usuario['id'];

        // `switch` é o nome antigo da coluna: se o cliente tinha número lá, é o dele (migration 041)
        foreach ([(int) ($usuario['switch'] ?? 0), $id] as $numero) {
            if ($numero > 0 && $this->estaLivre($numero, $id)) {
                return $numero;
            }
        }

        $st = $this->pdo->query(
            'SELECT u.id FROM usuarios u
             LEFT JOIN usuarios s ON s.`suite` = u.id
             WHERE u.`suite` > 0 AND u.`suite` <> u.id AND s.id IS NULL
             ORDER BY u.id DESC LIMIT 200'
        );
        foreach ($st->fetchAll(\PDO::FETCH_COLUMN) as $numero) {
            if ($this->estaLivre((int) $numero, $id)) {
                return (int) $numero;
            }
        }
        return 0;
    }

    /** Livre = nenhum outro cliente usa e nenhum pacote de outra pessoa foi registrado com o número. */
    private function estaLivre(int $numero, int $usuarioId): bool {
        $st = $this->pdo->prepare('SELECT 1 FROM usuarios WHERE `suite` = ? AND id <> ? LIMIT 1');
        $st->execute([$numero, $usuarioId]);
        if ($st->fetchColumn()) {
            return false;
        }
        // Os pacotes entram no carrinho pelo número da suite: não herdar os de outro cliente
        try {
            $st = $this->pdo->prepare('SELECT 1 FROM pacotes_recebidos WHERE numero_suite = ? AND usuario_id <> ? LIMIT 1');
            $st->execute([$numero, $usuarioId]);
            return !$st->fetchColumn();
        } catch (\PDOException $e) {
            if ((int) ($e->errorInfo[1] ?? 0) === 1146) {
                return true; // tabela de pacotes ainda não existe
            }
            throw $e;
        }
    }
}

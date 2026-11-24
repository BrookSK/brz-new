<?php
namespace App\Services;

/**
 * Regra de negócio do rastreio Correios Internacional (PACKET):
 * o cliente só recebe (e-mail/WhatsApp) e só vê o código de rastreio no painel
 * depois que o pacote entra em um CONTAINER. Gerar a etiqueta não libera o rastreio.
 *
 * Controle local: coluna correios_packet_etiquetas.aguardando_container
 *  - 1 = etiqueta gerada, rastreio ainda retido (não aparece para o cliente)
 *  - 0 = liberado (pacote em container) ou etiqueta antiga, anterior a esta regra
 */
class RastreioContainerService
{
    private \PDO $db;
    private static ?bool $colunaOk = null;

    public function __construct(?\PDO $db = null)
    {
        $this->db = $db ?: \Config\Database::getConnection();
    }

    /**
     * Garante a coluna de controle (best-effort). Retorna false se não existir/não puder criar.
     */
    public function garantirColuna(): bool
    {
        if (self::$colunaOk !== null) {
            return self::$colunaOk;
        }
        try {
            $st = $this->db->query("SHOW COLUMNS FROM correios_packet_etiquetas LIKE 'aguardando_container'");
            if ($st && $st->fetchColumn()) {
                return self::$colunaOk = true;
            }
            $this->db->exec('ALTER TABLE correios_packet_etiquetas ADD COLUMN aguardando_container TINYINT(1) NOT NULL DEFAULT 0');
            return self::$colunaOk = true;
        } catch (\Throwable $e) {
            error_log('[RASTREIO_CONTAINER] Não foi possível garantir a coluna aguardando_container: ' . $e->getMessage());
            return self::$colunaOk = false;
        }
    }

    /**
     * Marca a etiqueta recém-gerada do pedido como "aguardando container" (rastreio retido).
     */
    public function marcarAguardandoContainer(int $pedidoId): void
    {
        if ($pedidoId <= 0 || !$this->garantirColuna()) {
            return;
        }
        try {
            $st = $this->db->prepare('UPDATE correios_packet_etiquetas SET aguardando_container = 1 WHERE pedido_id = ?');
            $st->execute([$pedidoId]);
        } catch (\Throwable $e) {
            error_log('[RASTREIO_CONTAINER] Falha ao marcar pedido #' . $pedidoId . ': ' . $e->getMessage());
        }
    }

    /**
     * Chamado quando um container é criado com estes códigos de rastreio:
     * libera o rastreio no painel do cliente e envia a notificação (e-mail + WhatsApp)
     * somente para as etiquetas que estavam retidas, para não notificar de novo
     * quem já tinha recebido pela regra antiga.
     *
     * @param string[] $trackings
     */
    public function liberarENotificar(array $trackings): array
    {
        $resumo = ['liberados' => 0, 'notificados' => 0, 'falhas' => 0, 'pedidos' => []];

        $trackings = array_values(array_unique(array_filter(array_map(
            fn($t) => strtoupper(trim((string) $t)),
            $trackings
        ), fn($t) => $t !== '')));
        if (empty($trackings) || !$this->garantirColuna()) {
            return $resumo;
        }

        try {
            $in = implode(',', array_fill(0, count($trackings), '?'));
            $st = $this->db->prepare("SELECT pedido_id, tracking_number FROM correios_packet_etiquetas WHERE aguardando_container = 1 AND UPPER(tracking_number) IN ({$in})");
            $st->execute($trackings);
            $linhas = $st->fetchAll(\PDO::FETCH_ASSOC) ?: [];
        } catch (\Throwable $e) {
            error_log('[RASTREIO_CONTAINER] Falha ao buscar etiquetas do container: ' . $e->getMessage());
            return $resumo;
        }

        $notif = new NotificationService();
        foreach ($linhas as $l) {
            $pedidoId = (int) ($l['pedido_id'] ?? 0);
            $tracking = trim((string) ($l['tracking_number'] ?? ''));
            if ($pedidoId <= 0 || $tracking === '') {
                continue;
            }

            try {
                $up = $this->db->prepare('UPDATE correios_packet_etiquetas SET aguardando_container = 0 WHERE pedido_id = ? AND tracking_number = ?');
                $up->execute([$pedidoId, $tracking]);
                $resumo['liberados']++;
            } catch (\Throwable $e) {
                error_log('[RASTREIO_CONTAINER] Falha ao liberar pedido #' . $pedidoId . ': ' . $e->getMessage());
                continue;
            }

            try {
                $r = $notif->notificarEventoPedido('correios_packet_label_created', $pedidoId, [
                    'tracking_number' => $tracking,
                ]);
                if (!empty($r['email_enviado']) || !empty($r['whatsapp_enviado'])) {
                    $resumo['notificados']++;
                } else {
                    $resumo['falhas']++;
                }
                $resumo['pedidos'][] = $pedidoId;
            } catch (\Throwable $e) {
                $resumo['falhas']++;
                error_log('[RASTREIO_CONTAINER] Falha ao notificar pedido #' . $pedidoId . ': ' . $e->getMessage());
            }
        }

        return $resumo;
    }
}

<?php
namespace App\Services;

/**
 * Configurações > Pagamentos > "Pagamentos do cliente via WhatsApp".
 *
 * Quando ativo, o cliente não paga mais nada pelo Câmbio Real por conta própria
 * (checkout do site, parcelas do carnê na área do cliente, recarga PIX do Clube).
 * Ele é direcionado ao WhatsApp e a equipe cobra por pedido manual / link de pagamento,
 * que continuam usando o Câmbio Real normalmente.
 */
class PagamentoWhatsappService
{
    private static ?bool $ativoCache = null;
    private static ?string $numeroCache = null;

    public static function ativo(): bool
    {
        if (self::$ativoCache === null) {
            $v = strtolower(trim((string) self::config('pagamentos_cambioreal_checkout_whatsapp', '0')));
            self::$ativoCache = in_array($v, ['1', 'true', 'on', 'yes'], true);
        }
        return self::$ativoCache;
    }

    /** Número (só dígitos, com DDI) que recebe os pedidos de pagamento. */
    public static function numero(): string
    {
        if (self::$numeroCache === null) {
            $v = preg_replace('/\D+/', '', (string) self::config('pagamentos_whatsapp_pagamento_numero', ''));
            if ($v === '') {
                $v = preg_replace('/\D+/', '', (string) self::config('contato_whatsapp', ''));
            }
            if ($v === '') {
                $v = \App\Controllers\ClubeController::CLUBE_WHATSAPP;
            }
            self::$numeroCache = (string) $v;
        }
        return self::$numeroCache;
    }

    /** Número de atendimento geral (contato_whatsapp; padrão: número do Clube). */
    public static function numeroAtendimento(): string
    {
        $v = preg_replace('/\D+/', '', (string) self::config('contato_whatsapp', ''));
        if ($v === '') {
            $v = \App\Controllers\ClubeController::CLUBE_WHATSAPP;
        }
        return (string) $v;
    }

    /** Link wa.me do atendimento geral com a mensagem pronta. */
    public static function urlAtendimento(string $texto): string
    {
        return 'https://wa.me/' . self::numeroAtendimento() . '?text=' . rawurlencode($texto);
    }

    /** Link wa.me com a mensagem pronta. */
    public static function url(string $texto): string
    {
        return 'https://wa.me/' . self::numero() . '?text=' . rawurlencode($texto);
    }

    public static function mensagemBloqueio(): string
    {
        return 'Este pagamento agora é feito pelo WhatsApp. Clique em "Pagar via WhatsApp" para falar com a nossa equipe.';
    }

    private static function config(string $chave, string $default): string
    {
        try {
            $db = \Config\Database::getConnection();
            $st = $db->prepare('SELECT valor FROM configuracoes_sistema WHERE chave = ? LIMIT 1');
            $st->execute([$chave]);
            $v = $st->fetchColumn();
            if ($v !== false && $v !== null) {
                return (string) $v;
            }
        } catch (\Throwable $e) {
        }
        return $default;
    }
}

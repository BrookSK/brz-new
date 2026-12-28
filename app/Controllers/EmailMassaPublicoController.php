<?php
namespace App\Controllers;

use App\Core\Request;
use App\Services\EmailMassaService;

/** Rotas sem login do envio de e-mails: cron da fila e descadastro. */
class EmailMassaPublicoController extends Controller {

    /** GET /cron/envio-emails?token=... (a cada 5 minutos) */
    public function cron(Request $request) {
        header('Content-Type: text/plain; charset=UTF-8');
        $service = new EmailMassaService();
        if (!hash_equals($service->getSegredo('cron_token'), (string) $request->getParam('token', ''))) {
            http_response_code(403);
            echo 'forbidden';
            exit;
        }
        @set_time_limit(120);
        ignore_user_abort(true);
        $service->setConfig('ultimo_cron', date('Y-m-d H:i:s'));
        $r = $service->processarFila();
        echo "enviados={$r['enviados']} falhas={$r['falhas']} motivo={$r['motivo']}\n";
        exit;
    }

    /** GET mostra a confirmação; só o POST descadastra (antivírus de e-mail abre os links sozinho). */
    public function descadastrar(Request $request) {
        $email = (string) $request->getParam('e', '');
        $token = (string) $request->getParam('t', '');
        $service = new EmailMassaService();
        $valido = $email !== '' && hash_equals($service->assinaturaDescadastro($email), $token);
        $feito = false;
        if ($valido && $request->getMethod() === 'POST') {
            $service->descadastrar($email);
            $feito = true;
        }
        if (!$valido) http_response_code(400);

        $h = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        header('Content-Type: text/html; charset=UTF-8');
        echo '<!DOCTYPE html><html lang="' . $h(\App\Core\I18n::getLocaleHtml()) . '"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><meta name="robots" content="noindex"><title>Braziliana</title></head>'
            . '<body style="margin:0;background:#f4f5f7;font-family:Arial,Helvetica,sans-serif;"><div style="max-width:480px;margin:48px auto;padding:0 12px;">'
            . '<div style="background:#0b1f3a;border-radius:10px 10px 0 0;padding:22px;text-align:center;color:#fff;font-size:20px;font-weight:bold;">BRAZILIANA</div>'
            . '<div style="background:#fff;border:1px solid #e6e8eb;border-top:0;border-radius:0 0 10px 10px;padding:28px;text-align:center;color:#444;font-size:15px;line-height:1.6;">';
        if (!$valido) {
            echo '<p>' . $h(__('bulk_email.unsub_invalid', 'Link inválido ou incompleto. Abra novamente pelo e-mail que você recebeu.')) . '</p>';
        } elseif ($feito) {
            echo '<p>' . $h(__('bulk_email.unsub_done', 'Pronto! Você não vai mais receber estes avisos por e-mail. Os e-mails sobre os seus pedidos continuam normalmente.')) . '</p>';
        } else {
            echo '<p>' . $h(__('bulk_email.unsub_question', 'Parar de enviar avisos para este e-mail?')) . '<br><strong>' . $h($email) . '</strong></p>'
                . '<form method="POST" action="/email/descadastrar"><input type="hidden" name="e" value="' . $h($email) . '"><input type="hidden" name="t" value="' . $h($token) . '">'
                . '<button type="submit" style="background:#0b1f3a;color:#fff;border:0;border-radius:6px;padding:13px 30px;font-size:14px;font-weight:bold;cursor:pointer;">'
                . $h(__('bulk_email.unsub_confirm', 'Descadastrar')) . '</button></form>';
        }
        echo '</div></div></body></html>';
        exit;
    }
}

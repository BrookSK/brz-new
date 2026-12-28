<?php
namespace App\Controllers;

use App\Core\Request;
use App\Services\AuthService;
use App\Services\EmailMassaService;
use App\Services\EmailService;

/** Tela de envio de e-mails para clientes: /admin/envio-emails */
class AdminEnvioEmailsController extends Controller {
    private AuthService $auth;
    private EmailMassaService $service;

    public function __construct() {
        $this->auth = new AuthService();
        $this->auth->requerPerfis(['admin']);
        $this->service = new EmailMassaService();
    }

    public function index(Request $request) {
        $this->view('admin/envio-emails/index', [
            'csrf' => $this->auth->getCSRFToken(),
            'modelosProntos' => EmailMassaService::modelosProntos(),
            'modelosSalvos' => $this->service->modelosSalvos(),
            'limiteHora' => $this->service->getLimiteHora(),
            'cronUrl' => 'https://' . ($_SERVER['HTTP_HOST'] ?? 'brazilianashop.com.br') . '/cron/envio-emails?token=' . $this->service->getSegredo('cron_token'),
            'emailUsuario' => (string) ($this->auth->getUsuarioLogado()['email'] ?? ''),
        ]);
    }

    private function exigirCsrf(Request $request): void {
        if (!$this->auth->validarCSRF((string) $request->getParam('csrf_token', ''))) {
            $this->json(['success' => false, 'error' => __('admin.bulk_email.err_session', 'Sua sessão expirou. Recarregue a página e tente de novo.')], 403);
        }
    }

    /** Lê e valida assunto/conteúdo do formulário. */
    private function lerMensagem(Request $request): array {
        $assunto = trim((string) preg_replace('/\s+/u', ' ', (string) $request->getParam('assunto', '')));
        $conteudo = trim((string) $request->getParam('conteudo', ''));
        if ($assunto === '' || $conteudo === '') {
            $this->json(['success' => false, 'error' => __('admin.bulk_email.err_empty', 'Preencha o assunto e o conteúdo.')]);
        }
        if (mb_strlen($assunto) > 200) {
            $this->json(['success' => false, 'error' => __('admin.bulk_email.err_subject_long', 'O assunto pode ter no máximo 200 caracteres.')]);
        }
        return [$assunto, $conteudo];
    }

    private function lerIds(Request $request): array {
        return array_map('intval', array_filter(explode(',', (string) $request->getParam('ids', ''))));
    }

    private function lerDestino(Request $request): string {
        $destino = (string) $request->getParam('destino', '');
        if (!in_array($destino, ['todos', 'com_suite', 'selecionados'], true)) {
            $this->json(['success' => false, 'error' => __('admin.bulk_email.err_target', 'Escolha para quem enviar.')]);
        }
        return $destino;
    }

    public function clientes(Request $request) {
        $busca = trim((string) $request->getParam('q', ''));
        $this->json(['success' => true, 'clientes' => $busca === '' ? [] : $this->service->buscarClientes($busca)]);
    }

    public function contar(Request $request) {
        $this->exigirCsrf($request);
        $this->json([
            'success' => true,
            'total' => count($this->service->listarDestinatarios($this->lerDestino($request), $this->lerIds($request))),
            'limite' => $this->service->getLimiteHora(),
        ]);
    }

    public function previa(Request $request) {
        $this->exigirCsrf($request);
        $this->json(['success' => true, 'html' => $this->service->montarHtml(
            (string) $request->getParam('conteudo', ''),
            ['nome' => 'Maria Silva', 'suite' => '1234']
        )]);
    }

    public function teste(Request $request) {
        $this->exigirCsrf($request);
        [$assunto, $conteudo] = $this->lerMensagem($request);
        $para = trim((string) $request->getParam('email_teste', ''));
        if (!filter_var($para, FILTER_VALIDATE_EMAIL)) {
            $this->json(['success' => false, 'error' => __('admin.bulk_email.err_test_email', 'Informe um e-mail válido para o teste.')]);
        }
        $exemplo = ['nome' => 'Maria Silva', 'suite' => '1234'];
        $email = new EmailService();
        try {
            $ok = $email->send($para, '[TESTE] ' . $this->service->aplicarVariaveis($assunto, $exemplo), $this->service->montarHtml($conteudo, $exemplo));
        } catch (\Throwable $e) {
            $ok = false;
        }
        $this->json($ok
            ? ['success' => true, 'message' => __('admin.bulk_email.test_sent', 'Teste enviado para {email}.', ['email' => $para])]
            : ['success' => false, 'error' => __('admin.bulk_email.err_test', 'O teste não foi enviado:') . ' ' . $email->getUltimoErro()]);
    }

    public function enviar(Request $request) {
        $this->exigirCsrf($request);
        [$assunto, $conteudo] = $this->lerMensagem($request);
        $destino = $this->lerDestino($request);
        $chave = (string) $request->getParam('chave', '');
        if (!preg_match('/^[a-f0-9]{16,64}$/', $chave)) {
            $this->json(['success' => false, 'error' => __('admin.bulk_email.err_session', 'Sua sessão expirou. Recarregue a página e tente de novo.')]);
        }
        try {
            $r = $this->service->criarEnvio($chave, $assunto, $conteudo, $destino, $this->lerIds($request), (int) ($_SESSION['usuario_id'] ?? 0) ?: null);
        } catch (\Throwable $e) {
            error_log('[EnvioEmails] ' . $e->getMessage());
            $this->json(['success' => false, 'error' => __('admin.bulk_email.err_create', 'Não foi possível criar o envio. Nada foi enviado.')]);
        }
        if ($r['total'] === 0) {
            $this->json(['success' => false, 'error' => __('admin.bulk_email.err_no_recipients', 'Nenhum cliente com e-mail válido para este envio.')]);
        }
        $this->json(['success' => true, 'message' => __('admin.bulk_email.queued', 'Envio criado para {n} cliente(s). Os e-mails saem aos poucos, dentro do limite por hora.', ['n' => $r['total']])]);
    }

    public function envios(Request $request) {
        $agora = date('Y-m-d H:i:s');
        $pausa = $this->service->getConfig('pausa_ate');
        $total = $this->service->contarEnvios();
        $paginas = max(1, (int) ceil($total / 10));
        $pagina = max(1, min($paginas, (int) $request->getParam('pagina', 1)));
        $this->json([
            'success' => true,
            'envios' => $this->service->listarEnvios($pagina, 10),
            'total' => $total,
            'pagina' => $pagina,
            'paginas' => $paginas,
            'em_andamento' => $this->service->contarEmAndamento(),
            'limite' => $this->service->getLimiteHora(),
            'vagas' => $this->service->vagasNaHora(),
            'ultimo_cron' => $this->service->getConfig('ultimo_cron'),
            'cron_ok' => $this->service->getConfig('ultimo_cron') > date('Y-m-d H:i:s', time() - 3600),
            'ultimo_erro' => $this->service->getConfig('ultimo_erro'),
            'pausa_ate' => $pausa > $agora ? $pausa : '',
        ]);
    }

    public function detalhes(Request $request) {
        $d = $this->service->detalhes((int) $request->getParam('id', 0), (int) $request->getParam('pagina', 1));
        $this->json($d ? ['success' => true] + $d : ['success' => false, 'error' => __('admin.bulk_email.err_not_found', 'Envio não encontrado.')]);
    }

    public function acao(Request $request) {
        $this->exigirCsrf($request);
        $acao = (string) $request->getParam('acao', '');
        if (!in_array($acao, ['pausar', 'retomar', 'cancelar', 'reenviar_falhas'], true)) {
            $this->json(['success' => false, 'error' => __('admin.bulk_email.err_action', 'Ação inválida.')]);
        }
        $this->service->acao((int) $request->getParam('id', 0), $acao);
        $this->json(['success' => true]);
    }

    /** Chamado pela tela aberta: poucos por vez, para funcionar mesmo antes de o cron ser configurado. */
    public function processar(Request $request) {
        $this->exigirCsrf($request);
        session_write_close(); // não travar as outras abas do painel durante o SMTP
        $this->json(['success' => true] + $this->service->processarFila(10, 20));
    }

    public function salvarModelo(Request $request) {
        $this->exigirCsrf($request);
        [$assunto, $conteudo] = $this->lerMensagem($request);
        $nome = mb_substr(trim((string) $request->getParam('nome', '')), 0, 120);
        if ($nome === '') {
            $this->json(['success' => false, 'error' => __('admin.bulk_email.err_template_name', 'Dê um nome ao modelo.')]);
        }
        $this->json(['success' => true, 'id' => $this->service->salvarModelo($nome, $assunto, $conteudo), 'nome' => $nome]);
    }

    public function excluirModelo(Request $request) {
        $this->exigirCsrf($request);
        $this->service->excluirModelo((int) $request->getParam('id', 0));
        $this->json(['success' => true]);
    }

    public function config(Request $request) {
        $this->exigirCsrf($request);
        $this->service->setConfig('limite_hora', (string) max(1, min(EmailMassaService::LIMITE_MAXIMO, (int) $request->getParam('limite_hora', EmailMassaService::LIMITE_PADRAO))));
        $this->json(['success' => true, 'limite' => $this->service->getLimiteHora()]);
    }
}

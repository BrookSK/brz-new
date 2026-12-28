<?php
$title = __('admin.bulk_email.page_title', 'Envio de E-mails - Admin');
$sidebarActive = 'envio-emails';
$h = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$js = [
    'pagina' => __('admin.bulk_email.page_of', 'Página {p} de {t}'),
    'andamento' => __('admin.bulk_email.in_progress', '{n} em andamento'),
    'avisoLimite' => __('admin.bulk_email.limit_notice', 'Os e-mails não saem todos de uma vez: o sistema envia até {n} por hora, para não sobrecarregar o servidor nem cair no spam. Você pode mudar esse limite no fim da página.'),
    'erro' => __('admin.bulk_email.js_error', 'Algo deu errado. Recarregue a página e tente de novo.'),
    'carregando' => __('admin.bulk_email.js_loading', 'Carregando...'),
    'nenhum' => __('admin.bulk_email.js_none', 'Nenhum cliente encontrado.'),
    'substituir' => __('admin.bulk_email.js_replace', 'Trocar o assunto e o conteúdo atuais pelos do modelo?'),
    'confirmar' => __('admin.bulk_email.js_confirm', "Enviar para {n} cliente(s)?\n\nAssunto: {assunto}\nTempo estimado: {tempo} (limite de {limite} por hora)"),
    'semDest' => __('admin.bulk_email.err_no_recipients', 'Nenhum cliente com e-mail válido para este envio.'),
    'resumo' => __('admin.bulk_email.js_summary', '{n} cliente(s) vão receber, até {limite} por hora. Tempo estimado: {tempo}.'),
    'menosHora' => __('admin.bulk_email.js_under_hour', 'menos de 1 hora'),
    'horas' => __('admin.bulk_email.js_hours', 'cerca de {n} hora(s)'),
    'dias' => __('admin.bulk_email.js_days', 'cerca de {n} dia(s)'),
    'nomeModelo' => __('admin.bulk_email.js_template_name', 'Nome do modelo:'),
    'modeloSalvo' => __('admin.bulk_email.js_template_saved', 'Modelo salvo.'),
    'excluirModelo' => __('admin.bulk_email.js_template_delete', 'Excluir este modelo?'),
    'cancelar' => __('admin.bulk_email.js_cancel', 'Cancelar este envio? Quem ainda não recebeu não vai receber.'),
    'vazio' => __('admin.bulk_email.js_no_sends', 'Nenhum envio ainda.'),
    'salvo' => __('admin.bulk_email.js_saved', 'Salvo.'),
    'textoBotao' => __('admin.bulk_email.js_button_text', 'Texto do botão:'),
    'linkBotao' => __('admin.bulk_email.js_button_link', 'Link do botão:'),
    'vagas' => __('admin.bulk_email.js_quota', 'Usados na última hora: {usados} de {limite}'),
    'pausaServidor' => __('admin.bulk_email.js_server_pause', 'O servidor de e-mail recusou por excesso de envios. A fila volta sozinha às {hora}.'),
    'erroServidor' => __('admin.bulk_email.js_server_error', 'Último erro do servidor de e-mail:'),
    'b_pausar' => __('admin.bulk_email.btn_pause', 'Pausar'),
    'b_retomar' => __('admin.bulk_email.btn_resume', 'Retomar'),
    'b_cancelar' => __('admin.bulk_email.btn_cancel', 'Cancelar'),
    'b_reenviar' => __('admin.bulk_email.btn_retry', 'Reenviar falhas'),
    'b_detalhes' => __('admin.bulk_email.btn_details', 'Detalhes'),
    'falhas' => __('admin.bulk_email.failures', 'falha(s)'),
    's_enviando' => __('admin.bulk_email.st_sending', 'Enviando'),
    's_pausado' => __('admin.bulk_email.st_paused', 'Pausado'),
    's_concluido' => __('admin.bulk_email.st_done', 'Concluído'),
    's_cancelado' => __('admin.bulk_email.st_cancelled', 'Cancelado'),
    's_pendente' => __('admin.bulk_email.st_pending', 'Na fila'),
    's_enviado' => __('admin.bulk_email.st_sent', 'Enviado'),
    's_falhou' => __('admin.bulk_email.st_failed', 'Falhou'),
    's_descadastrado' => __('admin.bulk_email.st_unsubscribed', 'Descadastrado'),
    'd_todos' => __('admin.bulk_email.to_all', 'Todos os clientes'),
    'd_com_suite' => __('admin.bulk_email.to_suite', 'Clientes com suíte (redirecionamento)'),
    'd_selecionados' => __('admin.bulk_email.to_selected', 'Clientes específicos'),
];
$jsonFlags = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
?>
<?php ob_start(); ?>
<div class="container-fluid py-3">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h1 class="page-title h3 mb-0"><?= __('admin.bulk_email.title', 'Envio de E-mails') ?></h1>
        <button type="button" class="btn btn-warning" data-modelo="p:novo_endereco">
            <i class="fas fa-warehouse me-1"></i><?= __('admin.bulk_email.btn_new_address', 'Avisar novo endereço de redirecionamento') ?>
        </button>
    </div>

    <div class="alert alert-info small"><i class="fas fa-info-circle me-1"></i><span id="avisoLimite"></span></div>

    <div id="aviso" class="alert d-none" role="alert"></div>

    <div class="row g-3">
        <div class="col-xl-7">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <label class="form-label fw-semibold" for="modelo"><?= __('admin.bulk_email.template', 'Modelo') ?></label>
                    <div class="input-group mb-3">
                        <select id="modelo" class="form-select">
                            <option value=""><?= __('admin.bulk_email.template_choose', 'Começar de um modelo...') ?></option>
                            <optgroup label="<?= $h(__('admin.bulk_email.template_ready', 'Prontos')) ?>">
                                <?php foreach ($modelosProntos as $k => $m): ?>
                                    <option value="p:<?= $h($k) ?>"><?= $h($m['nome']) ?></option>
                                <?php endforeach; ?>
                            </optgroup>
                            <optgroup id="modelosSalvos" label="<?= $h(__('admin.bulk_email.template_saved', 'Salvos por você')) ?>">
                                <?php foreach ($modelosSalvos as $m): ?>
                                    <option value="s:<?= (int) $m['id'] ?>"><?= $h($m['nome']) ?></option>
                                <?php endforeach; ?>
                            </optgroup>
                        </select>
                        <button type="button" class="btn btn-outline-secondary" id="btnSalvarModelo"><i class="far fa-save me-1"></i><?= __('admin.bulk_email.btn_save_template', 'Salvar como modelo') ?></button>
                        <button type="button" class="btn btn-outline-danger d-none" id="btnExcluirModelo" title="<?= $h(__('admin.bulk_email.btn_delete_template', 'Excluir modelo')) ?>" aria-label="<?= $h(__('admin.bulk_email.btn_delete_template', 'Excluir modelo')) ?>"><i class="far fa-trash-alt"></i></button>
                    </div>

                    <label class="form-label fw-semibold" for="destino"><?= __('admin.bulk_email.to', 'Para quem') ?></label>
                    <select id="destino" class="form-select mb-2">
                        <option value=""><?= __('admin.bulk_email.to_choose', 'Selecione...') ?></option>
                        <option value="selecionados"><?= $h($js['d_selecionados']) ?></option>
                        <option value="com_suite"><?= $h($js['d_com_suite']) ?></option>
                        <option value="todos"><?= $h($js['d_todos']) ?></option>
                    </select>
                    <div id="boxClientes" class="d-none mb-2">
                        <input type="search" id="buscaCliente" class="form-control" autocomplete="off" placeholder="<?= $h(__('admin.bulk_email.search_client', 'Buscar por nome, e-mail ou suíte...')) ?>">
                        <div id="resultados" class="list-group mt-1" style="max-height:240px;overflow:auto;"></div>
                        <div id="escolhidos" class="d-flex flex-wrap gap-1 mt-2"></div>
                    </div>
                    <p id="resumo" class="small text-muted mb-3"></p>

                    <label class="form-label fw-semibold" for="assunto"><?= __('admin.bulk_email.subject', 'Assunto') ?></label>
                    <input type="text" id="assunto" class="form-control mb-3" maxlength="200">

                    <label class="form-label fw-semibold" for="conteudo"><?= __('admin.bulk_email.content', 'Conteúdo') ?></label>
                    <div class="d-flex flex-wrap gap-1 mb-1" id="barra">
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-envolver="**"><b><?= __('admin.bulk_email.fmt_bold', 'Negrito') ?></b></button>
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-prefixo="# "><?= __('admin.bulk_email.fmt_title', 'Título') ?></button>
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-prefixo="- "><?= __('admin.bulk_email.fmt_list', 'Lista') ?></button>
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-prefixo="> "><?= __('admin.bulk_email.fmt_blue', 'Caixa azul') ?></button>
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-prefixo="! "><?= __('admin.bulk_email.fmt_yellow', 'Caixa amarela') ?></button>
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="btnBotao"><?= __('admin.bulk_email.fmt_button', 'Botão com link') ?></button>
                        <button type="button" class="btn btn-sm btn-outline-primary" data-inserir="{{nome}}"><?= __('admin.bulk_email.var_name', 'Nome do cliente') ?></button>
                        <button type="button" class="btn btn-sm btn-outline-primary" data-inserir="{{suite}}"><?= __('admin.bulk_email.var_suite', 'Suíte') ?></button>
                    </div>
                    <textarea id="conteudo" class="form-control" rows="16"></textarea>
                    <p class="small text-muted mt-1"><?= __('admin.bulk_email.content_hint', 'Escreva o texto normalmente. O cabeçalho, as cores e o rodapé da Braziliana entram sozinhos, como nos outros e-mails do site.') ?></p>

                    <div class="d-flex flex-wrap gap-2 align-items-end border-top pt-3">
                        <div class="flex-grow-1">
                            <label class="form-label small mb-1" for="emailTeste"><?= __('admin.bulk_email.test_to', 'Enviar um teste para') ?></label>
                            <div class="input-group">
                                <input type="email" id="emailTeste" class="form-control" value="<?= $h($emailUsuario) ?>">
                                <button type="button" class="btn btn-outline-primary" id="btnTeste"><?= __('admin.bulk_email.btn_test', 'Enviar teste') ?></button>
                            </div>
                        </div>
                        <button type="button" class="btn btn-primary" id="btnEnviar"><i class="fas fa-paper-plane me-1"></i><?= __('admin.bulk_email.btn_send', 'Enviar para os clientes') ?></button>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-5">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-white fw-semibold"><?= __('admin.bulk_email.preview', 'Como o cliente vai ver') ?></div>
                <iframe id="previa" title="<?= $h(__('admin.bulk_email.preview', 'Como o cliente vai ver')) ?>" sandbox="" style="width:100%;height:100%;min-height:680px;border:0;background:#f4f5f7;"></iframe>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm mt-3">
        <button type="button" class="card-header bg-white border-0 w-100 text-start d-flex flex-wrap justify-content-between align-items-center gap-2 collapsed" data-bs-toggle="collapse" data-bs-target="#boxEnvios" aria-expanded="false" aria-controls="boxEnvios">
            <span class="fw-semibold"><?= __('admin.bulk_email.sends', 'Envios') ?> <span class="badge bg-secondary" id="totalEnvios">0</span> <span class="badge bg-primary d-none" id="andamento"></span></span>
            <i class="fas fa-chevron-down small"></i>
        </button>
        <div id="statusServidor" class="alert alert-danger small m-3 d-none"></div>
        <div class="collapse" id="boxEnvios">
        <p class="small text-muted px-3 pt-2 mb-1" id="vagas"></p>
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead><tr>
                    <th><?= __('admin.bulk_email.col_date', 'Data') ?></th>
                    <th><?= __('admin.bulk_email.subject', 'Assunto') ?></th>
                    <th><?= __('admin.bulk_email.to', 'Para quem') ?></th>
                    <th style="min-width:180px;"><?= __('admin.bulk_email.col_progress', 'Progresso') ?></th>
                    <th><?= __('admin.bulk_email.col_status', 'Situação') ?></th>
                    <th></th>
                </tr></thead>
                <tbody id="envios"></tbody>
            </table>
        </div>
        <div id="pagEnvios" class="p-2"></div>
        </div>
    </div>

    <div class="card border-0 shadow-sm mt-3">
        <button type="button" class="card-header bg-white border-0 w-100 text-start d-flex justify-content-between align-items-center gap-2 collapsed" data-bs-toggle="collapse" data-bs-target="#boxLimite" aria-expanded="false" aria-controls="boxLimite">
            <span class="fw-semibold"><?= __('admin.bulk_email.settings', 'Limite e envio automático') ?> <span class="badge bg-warning text-dark d-none" id="cronSelo"><?= __('admin.bulk_email.cron_badge', 'Envio automático desligado') ?></span></span>
            <i class="fas fa-chevron-down small"></i>
        </button>
        <div class="collapse" id="boxLimite"><div class="card-body">
            <label class="form-label" for="limite"><?= __('admin.bulk_email.limit', 'Máximo de e-mails por hora') ?></label>
            <div class="input-group mb-1" style="max-width:260px;">
                <input type="number" id="limite" class="form-control" min="1" max="<?= \App\Services\EmailMassaService::LIMITE_MAXIMO ?>" value="<?= (int) $limiteHora ?>">
                <button type="button" class="btn btn-outline-primary" id="btnLimite"><?= __('admin.bulk_email.btn_save', 'Salvar') ?></button>
            </div>
            <p class="small text-muted"><?= __('admin.bulk_email.limit_hint', 'De 1 a 1.000. Números muito altos aumentam a chance de os e-mails caírem no spam. Se o servidor recusar por excesso, o envio pausa por 1 hora e continua sozinho.') ?></p>
            <div id="cronAviso" class="alert alert-warning small mb-0 d-none">
                <strong><?= __('admin.bulk_email.cron_off', 'O envio automático não está ativo.') ?></strong>
                <?= __('admin.bulk_email.cron_hint', 'Por enquanto, os e-mails só saem com esta página aberta. Para enviar com a página fechada, cadastre esta tarefa agendada (cron) no servidor:') ?>
                <code class="d-block mt-2 user-select-all" style="word-break:break-all;">*/5 * * * * curl -fsS "<?= $h($cronUrl) ?>" &gt;/dev/null 2&gt;&amp;1</code>
            </div>
            <p id="cronOk" class="small text-success mb-0 d-none"><i class="fas fa-check-circle me-1"></i><?= __('admin.bulk_email.cron_on', 'Envio automático ativo. Pode fechar esta página.') ?></p>
        </div></div>
    </div>
</div>

<div class="modal fade" id="modalDetalhes" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable"><div class="modal-content">
        <div class="modal-header"><h5 class="modal-title" id="detTitulo"></h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= $h(__('admin.bulk_email.close', 'Fechar')) ?>"></button></div>
        <div class="modal-body">
            <p class="small text-muted"><?= __('admin.bulk_email.details_hint', 'As falhas aparecem primeiro.') ?></p>
            <table class="table table-sm"><tbody id="detLinhas"></tbody></table>
            <div id="pagDetalhes"></div>
        </div>
    </div></div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var T = <?= json_encode($js, $jsonFlags) ?>;
    var CSRF = <?= json_encode($csrf, $jsonFlags) ?>;
    var PRONTOS = <?= json_encode($modelosProntos, $jsonFlags) ?>;
    var SALVOS = {};
    <?= json_encode(array_values($modelosSalvos), $jsonFlags) ?>.forEach(function (m) { SALVOS[m.id] = m; });
    var BASE = '/admin/envio-emails';
    var $ = function (id) { return document.getElementById(id); };
    var escolhidos = {}, chave = novaChave(), limite = <?= (int) $limiteHora ?>;
    var textoCarregado = '';

    function novaChave() {
        var a = new Uint8Array(16); crypto.getRandomValues(a);
        return Array.prototype.map.call(a, function (b) { return ('0' + b.toString(16)).slice(-2); }).join('');
    }
    function fmt(s, v) { return s.replace(/\{(\w+)\}/g, function (m, k) { return k in v ? v[k] : m; }); }
    function el(tag, classe, texto) { var e = document.createElement(tag); if (classe) e.className = classe; if (texto !== undefined) e.textContent = texto; return e; }
    function aviso(msg, ok) {
        var a = $('aviso'); a.className = 'alert alert-' + (ok ? 'success' : 'danger'); a.textContent = msg;
        a.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
    }
    function get(p) { return fetch(BASE + p).then(function (r) { return r.json(); }); }
    function post(p, dados) {
        var f = new FormData(); f.append('csrf_token', CSRF);
        Object.keys(dados || {}).forEach(function (k) { f.append(k, dados[k]); });
        return fetch(BASE + p, { method: 'POST', body: f }).then(function (r) { return r.json(); });
    }
    // Desabilita o botão enquanto roda e mostra qualquer erro na tela.
    function rodar(btn, promessa) {
        btn.disabled = true;
        return promessa.catch(function () { return { success: false, error: T.erro }; }).then(function (d) {
            btn.disabled = false;
            if (!d.success) aviso(d.error || T.erro, false);
            return d;
        });
    }
    function mensagem() { return { assunto: $('assunto').value, conteudo: $('conteudo').value }; }
    function alvo() { return { destino: $('destino').value, ids: Object.keys(escolhidos).join(',') }; }
    function tempo(n) {
        var h = n / limite;
        if (h <= 1) return T.menosHora;
        return h < 48 ? fmt(T.horas, { n: Math.ceil(h) }) : fmt(T.dias, { n: Math.ceil(h / 24) });
    }

    // Prévia
    var tPrevia;
    function previa() {
        clearTimeout(tPrevia);
        tPrevia = setTimeout(function () {
            post('/previa', { conteudo: $('conteudo').value }).then(function (d) { if (d.success) $('previa').srcdoc = d.html; }).catch(function () {});
        }, 350);
    }
    $('conteudo').addEventListener('input', previa);

    // Destinatários
    var pedidoResumo = 0;
    function resumo() {
        var a = alvo(), n = ++pedidoResumo;
        $('boxClientes').classList.toggle('d-none', a.destino !== 'selecionados');
        if (!a.destino || (a.destino === 'selecionados' && !a.ids)) { $('resumo').textContent = ''; return; }
        $('resumo').textContent = T.carregando;
        post('/contar', a).then(function (d) {
            if (n !== pedidoResumo) return;
            if (!d.success) { $('resumo').textContent = d.error; return; }
            limite = d.limite;
            $('resumo').textContent = d.total ? fmt(T.resumo, { n: d.total, limite: d.limite, tempo: tempo(d.total) }) : T.semDest;
        }).catch(function () { if (n === pedidoResumo) $('resumo').textContent = T.erro; });
    }
    $('destino').addEventListener('change', resumo);

    var tBusca, pedidoBusca = 0;
    $('buscaCliente').addEventListener('input', function () {
        clearTimeout(tBusca);
        var q = this.value.trim(), n = ++pedidoBusca;
        if (!q) { $('resultados').replaceChildren(); return; }
        tBusca = setTimeout(function () {
            get('/clientes?q=' + encodeURIComponent(q)).then(function (d) {
                if (n !== pedidoBusca) return;
                var box = $('resultados'); box.replaceChildren();
                if (!d.clientes.length) box.append(el('div', 'list-group-item small text-muted', T.nenhum));
                d.clientes.forEach(function (c) {
                    var b = el('button', 'list-group-item list-group-item-action small', c.nome + ' - ' + c.email + (c.suite && c.suite !== '0' ? ' (' + c.suite + ')' : ''));
                    b.type = 'button';
                    b.addEventListener('click', function () {
                        escolhidos[c.id] = c; $('buscaCliente').value = ''; box.replaceChildren(); $('buscaCliente').focus(); desenharEscolhidos();
                    });
                    box.append(b);
                });
            }).catch(function () { aviso(T.erro, false); });
        }, 300);
    });
    function desenharEscolhidos() {
        var box = $('escolhidos'); box.replaceChildren();
        Object.keys(escolhidos).forEach(function (id) {
            var b = el('button', 'btn btn-sm btn-light border', (escolhidos[id].nome || escolhidos[id].email) + ' ×');
            b.type = 'button'; b.title = escolhidos[id].email;
            b.addEventListener('click', function () { delete escolhidos[id]; desenharEscolhidos(); });
            box.append(b);
        });
        resumo();
    }

    // Modelos
    function usarModelo(v) {
        var m = v.indexOf('p:') === 0 ? PRONTOS[v.slice(2)] : SALVOS[v.slice(2)];
        if (!m) return;
        var atual = $('assunto').value + $('conteudo').value;
        if (atual.trim() && atual !== textoCarregado && !confirm(T.substituir)) return;
        $('modelo').value = v;
        $('btnExcluirModelo').classList.toggle('d-none', v.indexOf('s:') !== 0);
        $('assunto').value = m.assunto; $('conteudo').value = m.conteudo;
        textoCarregado = $('assunto').value + $('conteudo').value;
        if (m.destino) { $('destino').value = m.destino; resumo(); }
        previa();
    }
    $('modelo').addEventListener('change', function () { usarModelo(this.value); $('btnExcluirModelo').classList.toggle('d-none', this.value.indexOf('s:') !== 0); });
    document.querySelectorAll('[data-modelo]').forEach(function (b) { b.addEventListener('click', function () { usarModelo(b.dataset.modelo); }); });
    $('btnSalvarModelo').addEventListener('click', function () {
        var nome = prompt(T.nomeModelo); if (!nome) return;
        var m = mensagem();
        rodar(this, post('/salvar-modelo', { nome: nome, assunto: m.assunto, conteudo: m.conteudo })).then(function (d) {
            if (!d.success) return;
            SALVOS[d.id] = m;
            var o = el('option', '', d.nome); o.value = 's:' + d.id; $('modelosSalvos').append(o); $('modelo').value = o.value;
            $('btnExcluirModelo').classList.remove('d-none');
            textoCarregado = m.assunto + m.conteudo;
            aviso(T.modeloSalvo, true);
        });
    });
    $('btnExcluirModelo').addEventListener('click', function () {
        var v = $('modelo').value;
        if (v.indexOf('s:') !== 0 || !confirm(T.excluirModelo)) return;
        rodar(this, post('/excluir-modelo', { id: v.slice(2) })).then(function (d) {
            if (!d.success) return;
            delete SALVOS[v.slice(2)]; $('modelo').selectedOptions[0].remove(); $('modelo').value = '';
            $('btnExcluirModelo').classList.add('d-none');
        });
    });

    // Barra de formatação
    function trocar(ini, fim, texto) {
        var c = $('conteudo'); c.focus(); c.setRangeText(texto, ini, fim, 'end'); previa();
    }
    $('barra').addEventListener('click', function (ev) {
        var b = ev.target.closest('button'); if (!b) return;
        var c = $('conteudo'), i = c.selectionStart, f = c.selectionEnd, v = c.value;
        if (b.dataset.envolver) {
            trocar(i, f, b.dataset.envolver + v.slice(i, f) + b.dataset.envolver);
        } else if (b.dataset.prefixo) {
            var ini = v.lastIndexOf('\n', i - 1) + 1, fim = v.indexOf('\n', f); if (fim < 0) fim = v.length;
            trocar(ini, fim, v.slice(ini, fim).split('\n').map(function (l) { return b.dataset.prefixo + l; }).join('\n'));
        } else if (b.dataset.inserir) {
            trocar(i, f, b.dataset.inserir);
        } else if (b.id === 'btnBotao') {
            var t = prompt(T.textoBotao); if (!t) return;
            var l = prompt(T.linkBotao, 'https://brazilianashop.com.br/'); if (!l) return;
            trocar(f, f, '\n\n[[' + t + '|' + l.trim() + ']]\n\n');
        }
    });

    // Teste e envio
    $('btnTeste').addEventListener('click', function () {
        var m = mensagem(); m.email_teste = $('emailTeste').value;
        rodar(this, post('/teste', m)).then(function (d) { if (d.success) aviso(d.message, true); });
    });
    $('btnEnviar').addEventListener('click', function () {
        var btn = this, m = mensagem(), a = alvo();
        rodar(btn, post('/contar', a)).then(function (d) {
            if (!d.success) return;
            if (!d.total) { aviso(T.semDest, false); return; }
            limite = d.limite;
            if (!confirm(fmt(T.confirmar, { n: d.total, assunto: m.assunto, tempo: tempo(d.total), limite: d.limite }))) return;
            rodar(btn, post('/enviar', { assunto: m.assunto, conteudo: m.conteudo, destino: a.destino, ids: a.ids, chave: chave })).then(function (r) {
                if (!r.success) return;
                chave = novaChave();
                aviso(r.message, true);
                pagina = 1; bootstrap.Collapse.getOrCreateInstance($('boxEnvios'), { toggle: false }).show();
                atualizar().then(processar);
            });
        });
    });

    // Lista de envios
    var CORES = { enviando: 'primary', pausado: 'warning text-dark', concluido: 'success', cancelado: 'secondary', pendente: 'light text-dark', enviado: 'success', falhou: 'danger', descadastrado: 'secondary' };
    function selo(s) { return el('span', 'badge bg-' + (CORES[s] || 'secondary'), T['s_' + s] || s); }
    function dataBr(s) { var p = (s || '').split(/[- :]/); return p.length < 5 ? '' : p[2] + '/' + p[1] + ' ' + p[3] + ':' + p[4]; }
    var temFila = false, pagina = 1, pedidoEnvios = 0;
    function paginar(box, atual, total, ir) {
        box.replaceChildren();
        if (total < 2) return;
        var n = el('div', 'd-flex justify-content-center align-items-center gap-2');
        function bt(rotulo, p, off) { var b = el('button', 'btn btn-sm btn-outline-secondary', rotulo); b.type = 'button'; b.disabled = off; b.addEventListener('click', function () { ir(p, b); }); return b; }
        n.append(bt('‹', atual - 1, atual <= 1), el('span', 'small text-muted', fmt(T.pagina, { p: atual, t: total })), bt('›', atual + 1, atual >= total));
        box.append(n);
    }
    function atualizar() {
        var n = ++pedidoEnvios;
        return get('/envios?pagina=' + pagina).then(function (d) {
            if (n !== pedidoEnvios) return; // chegou resposta de uma página que já foi trocada
            pagina = d.pagina; temFila = d.em_andamento > 0;
            $('totalEnvios').textContent = d.total;
            $('andamento').textContent = fmt(T.andamento, { n: d.em_andamento }); $('andamento').classList.toggle('d-none', !temFila);
            $('cronSelo').classList.toggle('d-none', d.cron_ok);
            paginar($('pagEnvios'), d.pagina, d.paginas, function (p) { pagina = p; atualizar(); });
            limite = d.limite;
            $('avisoLimite').textContent = fmt(T.avisoLimite, { n: d.limite });
            $('vagas').textContent = fmt(T.vagas, { usados: Math.max(0, d.limite - d.vagas), limite: d.limite });
            $('cronAviso').classList.toggle('d-none', d.cron_ok); $('cronOk').classList.toggle('d-none', !d.cron_ok);
            var msg = d.pausa_ate ? fmt(T.pausaServidor, { hora: d.pausa_ate.slice(11, 16) }) : '';
            if (d.ultimo_erro) msg += (msg ? ' ' : '') + T.erroServidor + ' ' + d.ultimo_erro;
            $('statusServidor').textContent = msg; $('statusServidor').classList.toggle('d-none', !msg);

            var tb = $('envios'); tb.replaceChildren();
            if (!d.envios.length) { var tr0 = el('tr'), td0 = el('td', 'text-muted text-center py-4', T.vazio); td0.colSpan = 6; tr0.append(td0); tb.append(tr0); }
            d.envios.forEach(function (e) {
                var env = +e.enviados, fal = +e.falhas, tot = +e.total;
                var tr = el('tr');
                tr.append(el('td', 'small text-nowrap', dataBr(e.created_at)), el('td', '', e.assunto), el('td', 'small', T['d_' + e.destino] || e.destino));
                var p = el('td'), barra = el('div', 'progress'), bar = el('div', 'progress-bar'); barra.style.height = '6px'; bar.style.width = (tot ? (env + fal) / tot * 100 : 0) + '%'; barra.append(bar);
                p.append(barra, el('div', 'small text-muted', env + ' / ' + tot + (fal ? ' · ' + fal + ' ' + T.falhas : ''))); tr.append(p);
                var s = el('td'); s.append(selo(e.status)); tr.append(s);
                var ac = el('td', 'text-end text-nowrap');
                function botao(rotulo, cor, fn) { var b = el('button', 'btn btn-sm btn-outline-' + cor + ' ms-1', rotulo); b.type = 'button'; b.addEventListener('click', function () { fn(b); }); ac.append(b); }
                function acao(nome) { return function (b) { rodar(b, post('/acao', { id: e.id, acao: nome })).then(atualizar); }; }
                if (e.status === 'enviando') botao(T.b_pausar, 'warning', acao('pausar'));
                if (e.status === 'pausado') botao(T.b_retomar, 'primary', acao('retomar'));
                if (e.status === 'enviando' || e.status === 'pausado') botao(T.b_cancelar, 'danger', function (b) { if (confirm(T.cancelar)) acao('cancelar')(b); });
                if (fal && e.status !== 'cancelado') botao(T.b_reenviar, 'secondary', acao('reenviar_falhas'));
                botao(T.b_detalhes, 'secondary', function (b) { abrirDetalhes(b, e.id); });
                tr.append(ac); tb.append(tr);
            });
        }).catch(function () {});
    }
    function abrirDetalhes(btn, id, pag) {
        rodar(btn, get('/detalhes?id=' + id + '&pagina=' + (pag || 1))).then(function (d) {
            if (!d.success) return;
            $('detTitulo').textContent = d.envio.assunto;
            var tb = $('detLinhas'); tb.replaceChildren();
            d.destinatarios.forEach(function (c) {
                var tr = el('tr'), a = el('td'), s = el('td', 'small'); a.append(el('div', '', c.nome || ''), el('div', 'small text-muted', c.email));
                s.append(selo(c.status)); if (c.enviado_em) s.append(' ' + dataBr(c.enviado_em)); if (c.erro) s.append(el('div', 'text-danger', c.erro));
                tr.append(a, s); tb.append(tr);
            });
            paginar($('pagDetalhes'), d.pagina, d.paginas, function (p, b) { abrirDetalhes(b, id, p); });
            bootstrap.Modal.getOrCreateInstance($('modalDetalhes')).show();
        });
    }

    // Com a página aberta, a fila anda mesmo sem o cron.
    var processando = false;
    function processar() {
        if (!temFila || processando) return;
        processando = true;
        post('/processar').catch(function () {}).then(function () { processando = false; return atualizar(); });
    }
    $('btnLimite').addEventListener('click', function () {
        rodar(this, post('/config', { limite_hora: $('limite').value })).then(function (d) {
            if (d.success) { limite = d.limite; $('limite').value = d.limite; aviso(T.salvo, true); atualizar(); resumo(); }
        });
    });

    $('avisoLimite').textContent = fmt(T.avisoLimite, { n: limite });
    atualizar().then(processar);
    setInterval(function () { atualizar().then(processar); }, 30000);
    previa();
});
</script>
<?php $content = ob_get_clean(); ?>
<?php include __DIR__ . '/../../layouts/admin.php'; ?>

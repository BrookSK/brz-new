<?php
use App\Core\Router;

$router = new Router();

// Rotas Públicas
$router->get('/', 'HomeController', 'index');
$router->get('/produtos', 'ProdutoController', 'index');
$router->get('/produtos/rep-{slug}', 'ProdutoController', 'representante');
$router->get('/produto/detalhes/{id}', 'ProdutoController', 'detalhes');
$router->get('/produto/variacoes/{id}', 'ProdutoController', 'variacoes');
$router->get('/produtos/selecionar', 'ProdutoController', 'selecionar');
$router->get('/grupo/{slug}', 'AdminGruposComprasController', 'paginaPublica');
$router->get('/receita-federal/grupo/{slug}', 'AdminGruposComprasController', 'paginaReceitaFederal');
$router->get('/receita-federal/grupo/{slug}/{snapshot_id}', 'AdminGruposComprasController', 'paginaReceitaFederal');
$router->get('/grupos-compras', 'AdminGruposComprasController', 'todosGrupos');
$router->post('/produtos/carrinho', 'ProdutoController', 'adicionarAoCarrinho');
$router->get('/clube-brasiliana', function($request) {
    header('Location: /como-funciona-clube');
    exit;
});
$router->get('/produtos-clube', 'ClubeController', 'produtosClube');
$router->get('/clube/recarga', 'ClubeRecargaController', 'index');
$router->get('/clube/recarga/email-check', 'ClubeRecargaController', 'emailCheck');
$router->post('/clube/recarga/criar', 'ClubeRecargaController', 'criar');
$router->get('/clube/recarga/status', 'ClubeRecargaController', 'status');
$router->get('/clube/recarga/comprovante/{id}', 'ClubeRecargaController', 'comprovante');
$router->get('/carrinho', 'CarrinhoController', 'index');
$router->post('/carrinho/adicionar', 'CarrinhoController', 'adicionar');
$router->post('/carrinho/remover', 'CarrinhoController', 'remover');
$router->post('/carrinho/atualizar', 'CarrinhoController', 'atualizar');
$router->post('/carrinho/toggle-ativo', 'CarrinhoController', 'toggleAtivo');
$router->post('/carrinho/declaration-value', 'CarrinhoController', 'salvarDeclarationValue');
$router->post('/carrinho/upload-comprovante', 'CarrinhoController', 'uploadComprovante');
$router->post('/carrinho/limpar', 'CarrinhoController', 'limpar');
$router->get('/carrinho/checkout', 'CarrinhoController', 'checkout');

// Oferta Gratuita (Frontend AJAX)
$router->get('/oferta-gratuita/verificar', 'OfertaGratuitaController', 'verificar');
$router->post('/oferta-gratuita/aceitar', 'OfertaGratuitaController', 'aceitar');
$router->post('/oferta-gratuita/recusar', 'OfertaGratuitaController', 'recusar');
$router->post('/oferta-gratuita/remover', 'OfertaGratuitaController', 'removerDoCarrinho');
$router->get('/cobranca', 'CobrancaController', 'index');
$router->post('/cobranca/calcular', 'CobrancaController', 'calcular');
$router->get('/rastreamento', 'RastreamentoController', 'index');
$router->get('/faq', 'FaqController', 'index');
$router->get('/como-funciona', 'ComoFuncionaController', 'index');
$router->get('/seja-redirecionador', 'RedirecionadorController', 'index');
$router->get('/status-pedido', 'StatusPedidosController', 'index');
$router->get('/como-funciona-clube', 'ClubeController', 'comoFuncionaClube');
$router->get('/contato', 'ContatoController', 'index');
$router->post('/contato', 'ContatoController', 'index');

// Suporte e políticas
$router->get('/suporte', 'SuporteController', 'index');
$router->get('/politicas', 'PoliticasController', 'index');

// Páginas institucionais
$router->get('/politica-privacidade', 'PoliticaPrivacidadeController', 'index');
$router->get('/termos-uso', 'TermosUsoController', 'index');
$router->get('/outlet', 'OutletController', 'index');
$router->get('/desapego', 'DesapegoController', 'index');

// Site lock (pré-publicação)
$router->get('/site-lock', 'SiteLockController', 'index');
$router->post('/site-lock/unlock', 'SiteLockController', 'unlock');

// Autenticação
$router->get('/login', 'AuthController', 'login');
$router->post('/login', 'AuthController', 'login');
$router->get('/loginadmin', 'AuthController', 'loginAdmin');
$router->post('/loginadmin', 'AuthController', 'loginAdmin');
$router->get('/logout', 'AuthController', 'logout');
$router->get('/impersonacao/sair', 'AuthController', 'sairImpersonacao');
$router->post('/impersonacao/sair', 'AuthController', 'sairImpersonacao');
$router->get('/lang/{locale}', 'LangController', 'set');
$router->get('/recuperar-senha', 'AuthController', 'recuperarSenha');
$router->post('/recuperar-senha', 'AuthController', 'recuperarSenha');
$router->get('/redefinir-senha/{token}', 'AuthController', 'redefinirSenha');
$router->post('/redefinir-senha/{token}', 'AuthController', 'redefinirSenha');
$router->get('/register', 'AuthController', 'register');
$router->post('/register', 'AuthController', 'register');
$router->get('/perfil', 'AuthController', 'perfil');
$router->post('/perfil', 'AuthController', 'perfil');

// Área do Usuário
$router->get('/minha-conta', 'UsuarioController', 'minhaConta');
$router->get('/meu-painel', 'RepresentantePainelController', 'index');
$router->get('/meus-dados', 'UsuarioController', 'meusDados');
$router->post('/meus-dados', 'UsuarioController', 'meusDados');
$router->post('/meus-dados/avatar', 'UsuarioController', 'avatarUpload');
$router->post('/meus-dados/avatar/remover', 'UsuarioController', 'avatarRemover');
$router->get('/meus-enderecos', 'UsuarioController', 'meusEnderecos');
$router->post('/meus-enderecos/salvar', 'UsuarioController', 'salvarEndereco');
$router->post('/meus-enderecos/excluir/{id}', 'UsuarioController', 'excluirEndereco');
$router->post('/meus-enderecos/principal/{id}', 'UsuarioController', 'definirEnderecoPrincipal');
$router->post('/carteira/recarga/criar', 'UsuarioController', 'carteiraRecargaCriar');
$router->post('/carteira/recarga/stripe/finalizar', 'UsuarioController', 'carteiraRecargaStripeFinalizar');
$router->get('/meus-pedidos', 'UsuarioController', 'meusPedidos');
$router->get('/pedido/detalhes/{id}', 'UsuarioController', 'pedidoDetalhes');
$router->get('/pedido/detalhes/{id}/pdf', 'UsuarioController', 'pedidoPdf');

// Invoice - Conferência pelo cliente
$router->get('/minha-conta/invoice', 'InvoiceController', 'conferir');
$router->post('/minha-conta/invoice/finalizar', 'InvoiceController', 'finalizar');
$router->post('/minha-conta/invoice/contestar', 'InvoiceController', 'contestar');
$router->post('/pedido/reemitir-pagamento/{id}', 'UsuarioController', 'reemitirPagamento');

// Tickets (Cliente)
$router->get('/meus-tickets', 'SupportTicketsController', 'index');
$router->get('/meu-ticket/{id}', 'SupportTicketsController', 'ver');
$router->post('/meu-ticket/{id}/mensagem', 'SupportTicketsController', 'enviarMensagem');
$router->post('/meu-ticket/{id}/fechar', 'SupportTicketsController', 'fechar');
$router->get('/meu-ticket/abrir/pedido/{id}', 'SupportTicketsController', 'abrirPorPedido');
$router->post('/meu-ticket/abrir/pedido/{id}', 'SupportTicketsController', 'abrirPorPedido');

// Checkout
$router->get('/checkout', 'CheckoutController', 'index');
$router->post('/checkout/processar', 'CheckoutController', 'processar');
$router->post('/checkout/stripe/payment-intent', 'CheckoutController', 'stripePaymentIntent');
$router->post('/checkout/stripe/finalizar', 'CheckoutController', 'stripeFinalizar');
$router->get('/checkout/conclusao/{id}', 'CheckoutController', 'conclusao');
$router->post('/checkout/calcular', 'CheckoutController', 'calcular');
$router->post('/checkout/cupom/aplicar', 'CheckoutController', 'aplicarCupom');
$router->post('/checkout/cupom/remover', 'CheckoutController', 'removerCupom');
$router->post('/checkout/envio-pais', 'CheckoutController', 'calcularEnvioPais');
$router->post('/checkout/salvar-endereco', 'CheckoutController', 'salvarEnderecoCheckout');
$router->post('/checkout/atualizar-endereco', 'CheckoutController', 'atualizarEnderecoCheckout');
$router->post('/checkout/excluir-endereco', 'CheckoutController', 'excluirEnderecoCheckout');

// Assessoria de Compras
$router->get('/assessoria', 'AssessoriaController', 'index');
$router->post('/assessoria/processar', 'AssessoriaController', 'processarLinks');
$router->post('/assessoria/processar-um', 'AssessoriaController', 'processarLinkUnico');
$router->post('/assessoria/enfileirar', 'AssessoriaController', 'enfileirarLinks');
$router->get('/assessoria/status', 'AssessoriaController', 'statusJob');
$router->get('/assessoria/orcamento', 'AssessoriaController', 'orcamento');
$router->get('/assessoria/reprocessar', 'AssessoriaController', 'reprocessarOrcamento');
$router->post('/assessoria/adicionar-ao-carrinho', 'AssessoriaController', 'adicionarAoCarrinho');
$router->post('/assessoria/aceitar-disclaimer', 'AssessoriaController', 'aceitarDisclaimer');

// Cron / Manutenção
$router->get('/cron/assessoria/limpar-temporarios', 'AssessoriaController', 'cronLimparTemporarios');
$router->get('/cron/clube/rendimento', 'ClubeController', 'cronRendimento');
$router->get('/cron/backup', 'CronBackupController', 'run');
$router->get('/cron/envio-emails', 'EmailMassaPublicoController', 'cron');
$router->get('/cron/pacotes/armazenamento', 'CronPacotesController', 'verificarArmazenamento');

// Área Administrativa - Novos Controllers
$router->get('/admin', function($request) {
    $perfil = '';
    try {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        $perfil = (string) ($_SESSION['usuario_perfil'] ?? '');
        if ($perfil === '') {
            $perfil = (string) ($_SESSION['usuario_role'] ?? '');
        }
    } catch (\Exception $e) {
        $perfil = '';
    }
    $perfil = strtolower(trim($perfil));

    if ($perfil === 'administrator' || $perfil === 'administrador') {
        $perfil = 'admin';
    } elseif ($perfil === 'seller') {
        $perfil = 'vendedor';
    } elseif ($perfil === 'support') {
        $perfil = 'suporte';
    }
    if ($perfil === '') {
        $perfil = 'cliente';
    }

    // Bloquear acesso ao admin para usuários sem permissão
    $adminAllowed = ['admin', 'vendedor', 'suporte', 'redirecionador', 'representante', 'conferente'];
    if (!in_array($perfil, $adminAllowed, true)) {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        $_SESSION['message'] = 'Acesso negado. Permissão insuficiente.';
        $_SESSION['message_type'] = 'danger';

        $isLogged = !empty($_SESSION['logado']);
        header('Location: ' . ($isLogged ? '/' : '/loginadmin'));
        exit;
    }

    if ($perfil === 'conferente') {
        header('Location: /admin/remessa-wp');
        exit;
    }

    if ($perfil === 'representante') {
        header('Location: /meu-painel');
        exit;
    }

    $menuItems = [
        ['icon' => 'fas fa-tachometer-alt', 'label' => 'Dashboard', 'url' => '/admin/dashboard', 'roles' => ['admin','vendedor','suporte','redirecionador']],
        ['icon' => 'fas fa-box', 'label' => 'Produtos', 'url' => '/admin/produtos', 'roles' => ['admin','vendedor','suporte']],
        ['icon' => 'fas fa-shopping-cart', 'label' => 'Pedidos', 'url' => '/admin/pedidos', 'roles' => ['admin','vendedor','suporte']],
        ['icon' => 'fas fa-box-open', 'label' => 'Pacotes Recebidos', 'url' => '/admin/pacotes-recebidos', 'roles' => ['admin','vendedor','conferente']],
        ['icon' => 'fas fa-file-invoice-dollar', 'label' => 'Faturas Adicionais', 'url' => '/admin/faturas-adicionais', 'roles' => ['admin','vendedor']],
        ['icon' => 'fas fa-warehouse', 'label' => 'Estoque', 'url' => '/admin/estoque', 'roles' => ['admin','vendedor','suporte']],
        ['icon' => 'fas fa-shopping-basket', 'label' => 'Compras', 'url' => '/admin/estoque/compras', 'roles' => ['admin','vendedor']],
        ['icon' => 'fas fa-file-pdf', 'label' => 'Relatórios', 'url' => '/admin/estoque/relatorios', 'roles' => ['admin','vendedor']],
        ['icon' => 'fas fa-plane', 'label' => 'Remessa ShipStation (UPS)', 'url' => '/admin/remessa-shipstation', 'roles' => ['admin','vendedor']],
        ['icon' => 'fas fa-users', 'label' => 'Usuários', 'url' => '/admin/usuarios', 'roles' => ['admin','vendedor','suporte']],
        ['icon' => 'fas fa-wallet', 'label' => 'Recargas Clube (Quick)', 'url' => '/admin/clube/recargas', 'roles' => ['admin','vendedor','suporte','redirecionador']],
        ['icon' => 'fas fa-credit-card', 'label' => 'Pagamentos', 'url' => '/admin/pagamentos', 'roles' => ['admin','vendedor']],
        ['icon' => 'fas fa-file-invoice-dollar', 'label' => 'Carnê Braziliana', 'url' => '/admin/carnes', 'roles' => ['admin','vendedor']],
        ['icon' => 'fas fa-cog', 'label' => 'Configurações', 'url' => '/admin/configuracoes', 'roles' => ['admin']],
        ['icon' => 'fas fa-database', 'label' => 'Backup', 'url' => '/admin/backup', 'roles' => ['admin']],
    ];

    $renderItems = $menuItems;
    if ($perfil !== 'cliente') {
        $renderItems = array_values(array_filter($menuItems, function ($it) use ($perfil) {
            $roles = isset($it['roles']) && is_array($it['roles']) ? $it['roles'] : [];
            if (empty($roles)) {
                return true;
            }
            return in_array($perfil, $roles, true);
        }));
    }

    echo '<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Braziliana Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        :root {
            --primary: #0b1f3a;
            --bg-surface: #f6f8fb;
            --radius-md: 16px;
            --shadow-sm: 0 10px 28px rgba(15, 23, 42, 0.10);
        }
        body {
            background: var(--bg-surface);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .admin-card {
            background: #ffffff;
            border-radius: var(--radius-md);
            box-shadow: var(--shadow-sm);
            padding: 3rem;
            max-width: 800px;
            width: 100%;
        }
        .admin-logo {
            font-size: 3rem;
            color: var(--primary);
            margin-bottom: 1rem;
        }
        .admin-title {
            font-size: 2.5rem;
            font-weight: bold;
            color: var(--primary);
            margin-bottom: 2rem;
        }
        .admin-menu {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin-top: 2rem;
        }
        .admin-menu-item {
            background: var(--primary);
            color: #ffffff;
            padding: 1.5rem;
            border-radius: var(--radius-md);
            text-decoration: none;
            transition: background-color 0.2s ease, box-shadow 0.2s ease;
            text-align: center;
        }
        .admin-menu-item:hover {
            box-shadow: 0 12px 30px rgba(15, 23, 42, 0.14);
            color: #ffffff;
        }
        .admin-menu-item i {
            font-size: 2rem;
            display: block;
            margin-bottom: 0.5rem;
        }
    </style>
</head>
<body>
    <div class="admin-card">
        <div class="text-center">
            <div class="admin-logo">
                <i class="fas fa-shipping-fast"></i>
            </div>
            <h1 class="admin-title">Braziliana Admin</h1>
            <p class="text-muted mb-4">Painel Administrativo da Loja</p>
            
            <div class="admin-menu">';

    foreach ($renderItems as $item) {
        echo '<a href="' . $item['url'] . '" class="admin-menu-item">'
            . '<i class="' . $item['icon'] . '"></i>'
            . '<span>' . htmlspecialchars((string) $item['label']) . '</span>'
            . '</a>';
    }

    echo '</div>
            
            <div class="mt-4">
                <a href="/" class="btn btn-outline-secondary">
                    <i class="fas fa-home"></i> Ir para a Loja
                </a>
            </div>
        </div>
    </div>
</body>
</html>';
});

// Tickets (Admin)
$router->get('/admin/tickets', 'AdminTicketsController', 'index');
$router->get('/admin/tickets/{id}', 'AdminTicketsController', 'ver');
$router->post('/admin/tickets/{id}/mensagem', 'AdminTicketsController', 'enviarMensagem');
$router->post('/admin/tickets/{id}/fechar', 'AdminTicketsController', 'fechar');
$router->post('/admin/tickets/{id}/reabrir', 'AdminTicketsController', 'reabrir');
$router->post('/admin/tickets/{id}/notas-internas', 'AdminTicketsController', 'salvarNotasInternas');
$router->post('/admin/tickets/{id}/arquivos', 'AdminTicketsController', 'uploadArquivoTicket');
$router->post('/admin/tickets/{id}/contatar-vendedor', 'AdminTicketsController', 'contatarVendedor');
$router->post('/admin/tickets/{id}/vendor-chat/seen', 'AdminTicketsController', 'marcarVendorChatVisto');

// Dashboard
$router->get('/admin/dashboard', 'AdminDashboardController', 'index');

// Produtos
$router->get('/admin/produtos', 'AdminProdutosController', 'index');
$router->get('/admin/produtos/novo', 'AdminProdutosNovoController', 'index');
$router->get('/admin/produtos/novo-simples', 'AdminProdutosController', 'novo');
$router->get('/admin/produtos/cadastro-rapido', 'AdminProdutosController', 'cadastroRapido');
$router->post('/admin/produtos/cadastro-rapido', 'AdminProdutosController', 'cadastroRapido');
$router->post('/admin/produtos/cadastro-rapido/salvar', 'AdminProdutosController', 'cadastroRapidoSalvar');
$router->get('/admin/produtos/cadastro-representante', 'AdminProdutosNovoController', 'index');
$router->post('/admin/produtos/salvar', 'AdminProdutosController', 'salvar');
$router->post('/admin/produtos/excluir/{id}', 'AdminProdutosController', 'excluir');
$router->get('/admin/produtos/excluir/{id}', 'AdminProdutosController', 'excluir');
$router->post('/admin/produtos/acoes-massa', 'AdminProdutosController', 'acoesMassa');
$router->post('/admin/produtos/excluir-massa', 'AdminProdutosController', 'excluirMassa');
$router->get('/admin/produtos/importar/modelo', 'AdminProdutosController', 'importarProdutosModelo');
$router->post('/admin/produtos/importar/iniciar', 'AdminProdutosController', 'importarProdutosIniciar');
$router->post('/admin/produtos/importar/processar', 'AdminProdutosController', 'importarProdutosProcessar');
$router->post('/admin/produtos/variavel/salvar', 'AdminProdutosNovoController', 'salvarVariavel');
$router->get('/admin/produtos/busca-ajax', 'AdminProdutosController', 'buscaAjax');
$router->get('/admin/produtos/brindes/listar', 'AdminProdutosController', 'brindesListar');
$router->post('/admin/produtos/brindes/salvar', 'AdminProdutosController', 'brindeSalvar');
$router->post('/admin/produtos/brindes/remover', 'AdminProdutosController', 'brindeRemover');
$router->get('/admin/produtos/editar/{id}', 'AdminProdutosController', 'editar');
$router->post('/admin/produtos/atualizar/{id}', 'AdminProdutosController', 'atualizar');
$router->post('/admin/produtos/{id}/variacoes/atributos', 'AdminProdutosController', 'salvarAtributosVariacoes');
$router->post('/admin/produtos/{id}/variacoes/gerar', 'AdminProdutosController', 'gerarVariacoes');
$router->post('/admin/produtos/{id}/variacoes/apagar', 'AdminProdutosController', 'apagarVariacoes');
$router->post('/admin/produtos/{id}/variacoes/salvar', 'AdminProdutosController', 'salvarVariacoes');
$router->post('/admin/produtos/{id}/variacoes/criar', 'AdminProdutosController', 'criarVariacaoIndividual');
$router->post('/admin/produtos/upload-capa/{id}', 'AdminProdutosController', 'uploadCapa');
$router->post('/admin/produtos/upload-galeria/{id}', 'AdminProdutosController', 'uploadGaleria');
$router->post('/admin/produtos/remover-capa/{id}', 'AdminProdutosController', 'removerCapa');
$router->post('/admin/produtos/remover-foto/{id}', 'AdminProdutosController', 'removerFoto');
$router->post('/admin/produtos/galeria/ordem/{id}', 'AdminProdutosController', 'salvarOrdemGaleria');
$router->post('/admin/produtos/variacoes/{id}/fotos/upload', 'AdminProdutosController', 'uploadFotosVariacao');
$router->post('/admin/produtos/variacoes/fotos/remover/{id}', 'AdminProdutosController', 'removerFotoVariacao');
$router->post('/admin/produtos/variacoes/{id}/fotos/ordem', 'AdminProdutosController', 'salvarOrdemFotosVariacao');

// Lojas
$router->get('/admin/lojas', 'AdminLojasController', 'index');
$router->get('/admin/lojas/novo', 'AdminLojasController', 'novo');
$router->get('/admin/lojas/editar/{id}', 'AdminLojasController', 'editar');
$router->post('/admin/lojas/salvar', 'AdminLojasController', 'salvar');
$router->post('/admin/lojas/excluir/{id}', 'AdminLojasController', 'excluir');

// Categorias
$router->get('/admin/categorias', 'AdminCategoriasController', 'index');
$router->get('/admin/categorias/novo', 'AdminCategoriasController', 'novo');
$router->get('/admin/categorias/editar/{id}', 'AdminCategoriasController', 'editar');
$router->post('/admin/categorias/salvar', 'AdminCategoriasController', 'salvar');
$router->post('/admin/categorias/excluir/{id}', 'AdminCategoriasController', 'excluir');

// Variações (tipos/opções)
$router->get('/admin/variacoes', 'AdminVariacoesController', 'index');
$router->post('/admin/variacoes/tipos/salvar', 'AdminVariacoesController', 'salvarTipo');
$router->post('/admin/variacoes/tipos/inativar/{id}', 'AdminVariacoesController', 'inativarTipo');
$router->post('/admin/variacoes/opcoes/salvar', 'AdminVariacoesController', 'salvarOpcao');
$router->post('/admin/variacoes/opcoes/inativar/{id}', 'AdminVariacoesController', 'inativarOpcao');

// Pedidos
$router->get('/admin/pedidos', 'AdminPedidosController', 'index');
$router->get('/admin/pedidos/comissoes', 'AdminPedidosController', 'comissoes');
$router->get('/admin/pedidos/detalhes/{id}', 'AdminPedidosController', 'detalhes');
$router->get('/admin/pedidos/detalhes/{id}/pdf', 'AdminPedidosController', 'pdf');
$router->get('/admin/pedidos/detalhes/{id}/debug-pagamento', 'AdminPedidosController', 'debugPagamento');
$router->post('/admin/pedidos/upload-comprovante/{id}', 'AdminPedidosController', 'uploadComprovante');
$router->post('/admin/pedidos/reemitir-pagamento/{id}', 'AdminPedidosController', 'reemitirPagamento');
$router->get('/admin/pedidos/conferencia', 'AdminPedidosConferenciaController', 'index');
$router->post('/admin/pedidos/conferencia/confirmar/{id}', 'AdminPedidosConferenciaController', 'confirmar');
$router->post('/admin/pedidos/conferencia/cancelar/{id}', 'AdminPedidosConferenciaController', 'cancelar');
$router->get('/admin/pedidos-wp', 'AdminPedidosWpController', 'index');
$router->get('/admin/pedidos-wp/detalhes/{id}', 'AdminPedidosWpController', 'detalhes');
$router->get('/admin/pedidos/importar/modelo', 'AdminPedidosController', 'importarPedidosModelo');
$router->post('/admin/pedidos/importar/iniciar', 'AdminPedidosController', 'importarPedidosIniciar');
$router->post('/admin/pedidos/importar/processar', 'AdminPedidosController', 'importarPedidosProcessar');
$router->get('/admin/pedidos/novo-manual', 'AdminPedidosManualController', 'novo');
$router->get('/admin/pedidos/novo-manual/clientes', 'AdminPedidosManualController', 'clientesBusca');
$router->get('/admin/pedidos/novo-manual/cliente-endereco/{id}', 'AdminPedidosManualController', 'clienteEndereco');
$router->post('/admin/pedidos/novo-manual/salvar', 'AdminPedidosManualController', 'salvar');
$router->post('/admin/pedidos/novo-manual/criar', 'AdminPedidosManualController', 'criar');
$router->post('/admin/pedidos/novo-manual/rascunho', 'AdminPedidosManualController', 'criarRascunho');
$router->post('/admin/pedidos/novo-manual/rascunho/excluir', 'AdminPedidosManualController', 'excluirRascunho');
$router->get('/admin/pedidos/rascunhos', 'AdminPedidosManualController', 'rascunhos');
$router->post('/admin/pedidos/novo-manual/gerar-link', 'AdminPedidosManualController', 'gerarLink');
$router->post('/admin/pedidos/novo-manual/calcular-resumo', 'AdminPedidosManualController', 'calcularResumo');

// Payment Links (Admin)
$router->get('/admin/payment-links', 'AdminPaymentLinksController', 'index');
$router->post('/admin/payment-links/criar', 'AdminPaymentLinksController', 'criar');
$router->post('/admin/payment-links/duplicar/{id}', 'AdminPaymentLinksController', 'duplicar');
$router->get('/admin/payment-links/{id}', 'AdminPaymentLinksController', 'detalhes');

// Payment Links (Público)
$router->get('/pagar/{token}', 'PaymentLinkController', 'index');
$router->post('/pagar/{token}', 'PaymentLinkController', 'processar');
$router->post('/pagar/{token}/processar', 'PaymentLinkController', 'processar');
$router->get('/pagar/{token}/resultado', 'PaymentLinkController', 'resultado');
$router->get('/pagar/{token}/comprovante', 'PaymentLinkController', 'comprovante');
$router->get('/admin/pedidos/editar/{id}', 'AdminPedidosEditController', 'editar');
$router->post('/admin/pedidos/salvar', 'AdminPedidosEditController', 'salvar');
$router->post('/admin/pedidos/gerar-link-diferenca', 'AdminPedidosEditController', 'gerarLinkDiferenca');
$router->get('/admin/pedidos/lixeira', 'AdminPedidosController', 'lixeira');
$router->get('/admin/pedidos/arquivados', 'AdminPedidosController', 'arquivados');
$router->post('/admin/pedidos/restaurar/{id}', 'AdminPedidosController', 'restaurar');
$router->get('/admin/pedidos/excluir/{id}', 'AdminPedidosController', 'excluir');
$router->post('/admin/pedidos/excluir/{id}', 'AdminPedidosController', 'excluir');
$router->post('/admin/pedidos/{id}/criar-ticket', 'AdminPedidosController', 'criarTicket');
$router->get('/admin/pedidos/atualizar-status/{id}/{status}', 'AdminPedidosController', 'atualizarStatus');
$router->post('/admin/pedidos/atualizar-status-massa', 'AdminPedidosController', 'atualizarStatusMassa');
$router->post('/admin/pedidos/atualizar-cliente/{id}', 'AdminPedidosController', 'atualizarCliente');

// Pacotes Recebidos (Admin)
$router->get('/admin/pacotes-recebidos', 'AdminPacotesRecebidosController', 'index');
$router->get('/admin/pacotes-recebidos/novo', 'AdminPacotesRecebidosController', 'novo');
$router->get('/admin/pacotes-recebidos/configuracoes', 'AdminPacotesRecebidosController', 'configuracoes');
$router->post('/admin/pacotes-recebidos/configuracoes/salvar', 'AdminPacotesRecebidosController', 'salvarConfiguracoes');
$router->post('/admin/pacotes-recebidos/salvar', 'AdminPacotesRecebidosController', 'salvar');
$router->get('/admin/pacotes-recebidos/{id}', 'AdminPacotesRecebidosController', 'editar');
$router->post('/admin/pacotes-recebidos/{id}/excluir', 'AdminPacotesRecebidosController', 'excluir');

// Faturas Adicionais (Admin)
$router->get('/admin/faturas-adicionais', 'AdminFaturasAdicionaisController', 'index');
$router->post('/admin/faturas-adicionais/criar', 'AdminFaturasAdicionaisController', 'criar');
$router->post('/admin/faturas-adicionais/{id}/cancelar', 'AdminFaturasAdicionaisController', 'cancelar');

// Invoice - Liberação (Admin)
$router->post('/admin/pedidos/{id}/liberar-invoice', 'AdminInvoiceController', 'liberar');

// API - Buscar usuario por suite
$router->get('/api/buscar-usuario-suite', 'AdminPacotesRecebidosController', 'buscarSuite');

// Split Order
$router->get('/admin/pedidos/split', 'AdminPedidosSplitController', 'index');
$router->post('/admin/pedidos/split', 'AdminPedidosSplitController', 'processar');

// Usuários
$router->get('/admin/usuarios', 'AdminUsuariosController', 'index');
$router->get('/admin/usuarios/detalhes/{id}', 'AdminUsuariosController', 'detalhes');
$router->post('/admin/usuarios/atualizar-status/{id}', 'AdminUsuariosController', 'atualizarStatus');

// Pagamentos
$router->get('/admin/pagamentos', 'AdminPagamentosController', 'index');
$router->post('/admin/pagamentos/confirmar/{id}', 'AdminPagamentosController', 'confirmarPagamento');

$router->get('/admin/pagamentos/configuracoes', 'AdminPagamentosController', 'configuracoes');
$router->post('/admin/pagamentos/salvar-configuracoes', 'AdminPagamentosController', 'salvarConfiguracoes');

// Comissões gerais
$router->get('/admin/pagamentos/comissoes-gerais', 'AdminPagamentosController', 'comissoesGerais');
$router->post('/admin/pagamentos/comissoes-gerais/ajuste', 'AdminPagamentosController', 'criarAjusteComissaoGeral');
$router->post('/admin/pagamentos/comissoes-gerais/pagamento', 'AdminPagamentosController', 'criarPagamentoComissaoGeral');
$router->post('/admin/pagamentos/comissoes-gerais/aprovar/{id}', 'AdminPagamentosController', 'aprovarPagamentoComissaoGeral');
$router->post('/admin/pagamentos/comissoes-gerais/deletar/{id}', 'AdminPagamentosController', 'deletarPagamentoComissaoGeral');

// Clube (checkout rápido)
$router->get('/admin/clube/recargas', 'AdminClubeRecargasController', 'index');

// Configurações
$router->get('/admin/configuracoes', 'AdminConfiguracoesController', 'index');
$router->post('/admin/configuracoes/salvar', 'AdminConfiguracoesController', 'salvar');
$router->get('/admin/configuracoes/importar-usuarios/modelo', 'AdminConfiguracoesController', 'importarUsuariosModelo');
$router->post('/admin/configuracoes/importar-usuarios/iniciar', 'AdminConfiguracoesController', 'importarUsuariosIniciar');
$router->post('/admin/configuracoes/importar-usuarios/processar', 'AdminConfiguracoesController', 'importarUsuariosProcessar');
$router->post('/admin/configuracoes/testar-sigep', 'AdminConfiguracoesController', 'testarSigep');

// Backup do sistema
$router->get('/admin/backup', 'AdminBackupController', 'index');
$router->post('/admin/backup/salvar', 'AdminBackupController', 'salvar');
$router->post('/admin/backup/agora', 'AdminBackupController', 'agora');
$router->get('/admin/backup/status', 'AdminBackupController', 'status');
$router->post('/admin/backup/destravar', 'AdminBackupController', 'destravar');
$router->get('/admin/backup/download/{id}/{tipo}', 'AdminBackupController', 'download');
$router->post('/admin/backup/restaurar/{id}', 'AdminBackupController', 'restaurar');
$router->post('/admin/backup/excluir/{id}', 'AdminBackupController', 'excluir');
$router->post('/admin/backup/enviar-externo/{id}', 'AdminBackupController', 'enviarExterno');

// Busca de Logs do Servidor
$router->get('/admin/server-logs', 'AdminServerLogsController', 'index');

// Log de Emails do sistema
$router->get('/admin/emails', 'AdminEmailLogsController', 'index');

// Histórico/gestão de notificações de pedido (e-mail + WhatsApp) com reenvio
$router->get('/admin/notificacoes', 'AdminNotificacoesController', 'index');
$router->post('/admin/notificacoes/reenviar', 'AdminNotificacoesController', 'reenviar');

// Mercado Pago OAuth (conectar conta do produto)
$router->get('/mercadopago/oauth/start', 'MercadoPagoOAuthController', 'start');
$router->get('/mercadopago/oauth/callback', 'MercadoPagoOAuthController', 'callback');

// Mapa de calor (segmentação)
$router->get('/admin/configuracoes/mapa-calor/clientes', 'AdminConfiguracoesController', 'mapaCalorClientes');
$router->get('/admin/configuracoes/mapa-calor/export-emails', 'AdminConfiguracoesController', 'mapaCalorExportEmails');

// Notificações (Webhooks / Email teste)
$router->post('/admin/salvar-notificacao', 'AdminNotificacoesController', 'salvarNotificacao');
$router->get('/admin/notificacao', 'AdminNotificacoesController', 'obterNotificacao');
$router->get('/admin/logs-webhook', 'AdminNotificacoesController', 'logsWebhook');
$router->get('/admin/log-webhook/{id}', 'AdminNotificacoesController', 'logWebhook');
$router->post('/admin/log-webhook/{id}/excluir', 'AdminNotificacoesController', 'excluirLogWebhook');
$router->post('/admin/logs-webhook/limpar', 'AdminNotificacoesController', 'limparLogsWebhook');
$router->post('/admin/testar-email', 'AdminNotificacoesController', 'testarEmail');
$router->post('/admin/testar-webhook', 'AdminNotificacoesController', 'testarWebhook');

// Templates de E-mail
$router->post('/admin/salvar-email-template', 'AdminNotificacoesController', 'salvarEmailTemplate');
$router->get('/admin/email-templates', 'AdminNotificacoesController', 'listarEmailTemplates');
$router->get('/admin/email-template', 'AdminNotificacoesController', 'obterEmailTemplate');
$router->post('/admin/testar-email-template', 'AdminNotificacoesController', 'testarEmailTemplate');

// Webhooks
$router->post('/webhook/asaas', 'WebhookController', 'asaas');
$router->post('/webhook/stripe', 'WebhookController', 'stripe');
$router->post('/webhook/appmax', 'WebhookController', 'appmax');
$router->post('/webhook/mercadopago', 'WebhookController', 'mercadopago');
$router->post('/webhook/cambioreal', 'WebhookController', 'cambioreal');
$router->post('/webhook/quickbooks', 'WebhookController', 'quickbooks');
$router->post('/webhook/cambioreal-taxas', 'WebhookController', 'cambiorealTaxas');

// Webhooks Carnê Braziliana
$router->post('/webhook/carne/cambioreal', 'WebhookCarneController', 'cambioReal');
$router->post('/webhook/carne/cambioreal-taxas', 'WebhookCarneController', 'cambiorealTaxas');
$router->post('/webhook/carne/appmax', 'WebhookCarneController', 'appmax');

// Webhook Ticket (WhatsApp → criar ticket)
$router->post('/webhook/criar-ticket', 'WebhookTicketController', 'criarTicket');
$router->get('/admin/documentacao/webhook-ticket', 'AdminDocumentacaoController', 'webhookTicket');
$router->post('/admin/documentacao/webhook-ticket', 'AdminDocumentacaoController', 'webhookTicket');

// API
$router->get('/api/produtos/buscar', 'ApiController', 'buscarProdutos');
$router->get('/api/produtos/buscar-todos', 'ApiController', 'buscarProdutosTodos');
$router->get('/api/produtos/destaque', 'ApiController', 'produtosDestaque');
$router->get('/api/carrinho/totais', 'ApiController', 'totaisCarrinho');
$router->post('/api/carrinho/adicionar', 'ApiController', 'adicionarAoCarrinho');
$router->post('/api/carrinho/remover', 'ApiController', 'removerDoCarrinho');
$router->post('/api/carrinho/atualizar', 'ApiController', 'atualizarCarrinho');
$router->post('/api/carrinho/limpar', 'ApiController', 'limparCarrinho');
$router->get('/api/cep/{cep}', 'ApiController', 'consultarCEP');
$router->get('/api/frete/calcular', 'ApiController', 'calcularFrete');

// Relatório de Pedidos
$router->get('/admin/relatorio-pedidos', 'AdminRelatorioPedidosController', 'index');
$router->get('/admin/relatorio-geral', 'AdminRelatorioGeralController', 'index');
$router->get('/admin/relatorio-trimestral', 'AdminRelatorioTrimestralController', 'index');
$router->get('/admin/relatorio-pedidos/imprimir/{id}', 'AdminRelatorioPedidosController', 'imprimir');
$router->post('/admin/relatorio-pedidos/registrar-impressao', 'AdminRelatorioPedidosController', 'registrarImpressao');

// Rotas do Módulo de Estoque Interno
$router->get('/admin/estoque', 'AdminEstoqueController', 'index');
$router->get('/admin/estoque/entrada', 'AdminEstoqueController', 'entrada');
$router->get('/admin/estoque/buscar-produtos', 'AdminEstoqueController', 'buscarProdutos');
$router->get('/admin/estoque/editar/{produto_id}', 'AdminEstoqueController', 'editar');
$router->post('/admin/estoque/editar/salvar', 'AdminEstoqueController', 'salvarEdicao');
$router->post('/admin/estoque/editar/excluir', 'AdminEstoqueController', 'excluirEntrada');
$router->post('/admin/estoque/salvar', 'AdminEstoqueController', 'salvar');
$router->post('/admin/estoque/marcar-comprado', 'AdminEstoqueController', 'marcarComprado');
$router->get('/admin/estoque/reservas', 'AdminEstoqueController', 'reservasProduto');

// Rotas de Lista de Compras
$router->get('/admin/estoque/compras', 'AdminComprasController', 'index');
$router->get('/admin/estoque/compras/novo', 'AdminComprasController', 'novoItem');
$router->get('/admin/estoque/compras/pedidos-usuario', 'AdminComprasController', 'pedidosUsuario');
$router->post('/admin/estoque/compras/salvar', 'AdminComprasController', 'salvar');
$router->post('/admin/estoque/compras/editar-item', 'AdminComprasController', 'editarItem');
$router->post('/admin/estoque/compras/remover-item', 'AdminComprasController', 'removerItem');
$router->post('/admin/estoque/compras/reabrir', 'AdminComprasController', 'reabrirCompras');
$router->get('/admin/estoque/compras/pedidos', 'AdminComprasController', 'pedidosItem');
$router->post('/admin/estoque/compras/gerar-link-diferenca', 'AdminComprasController', 'gerarLinkDiferenca');
$router->post('/admin/estoque/compras/definir-loja', 'AdminComprasController', 'definirLojaProduto');
$router->post('/admin/estoque/compras/mudar-status', 'AdminComprasController', 'mudarStatus');
$router->post('/admin/estoque/compras/concluir', 'AdminComprasController', 'concluirCompras');
$router->get('/admin/estoque/compras/pdf', 'AdminComprasController', 'gerarPDF');
$router->get('/admin/estoque/verificar-estoque/{produto_id}', 'AdminComprasController', 'verificarEstoque');

// Rotas de Relatórios
$router->get('/admin/estoque/relatorios', 'AdminRelatoriosController', 'index');
$router->get('/admin/estoque/relatorios/financeiro', 'AdminRelatoriosController', 'financeiro');
$router->get('/admin/estoque/relatorios/financeiro/export', 'AdminRelatoriosController', 'exportFinanceiro');
$router->get('/admin/estoque/relatorios/movimentacao', 'AdminRelatoriosController', 'movimentacao');
$router->get('/admin/estoque/relatorio-pdf', 'AdminRelatoriosController', 'gerarPDF');

// Rotas de Remessa Internacional
$router->get('/admin/remessa-internacional', 'AdminRemessaInternacionalController', 'index');
$router->get('/admin/remessa-internacional/buscar-pedido/{id}', 'AdminRemessaInternacionalController', 'buscarPedido');
$router->post('/admin/remessa-internacional/gerar/{id}', 'AdminRemessaInternacionalController', 'gerarRemessa');
$router->post('/admin/remessa-internacional/reenviar-webhook/{id}', 'AdminRemessaInternacionalController', 'reenviarWebhook');
$router->get('/admin/remessa-internacional/janela/{id}', 'AdminRemessaInternacionalController', 'verJanela');
$router->get('/admin/remessa-internacional/janela/{janelaId}/pedido/{pedidoId}', 'AdminRemessaInternacionalController', 'detalhesPedidoJanela');
$router->post('/admin/remessa-internacional/janela/{janelaId}/pedido/{pedidoId}/etiqueta-gerada', 'AdminRemessaInternacionalController', 'marcarEtiquetaGerada');
$router->post('/admin/remessa-internacional/janela/{janelaId}/pedido/{pedidoId}/resetar-etiqueta', 'AdminRemessaInternacionalController', 'resetarEtiqueta');
$router->get('/admin/remessa-internacional/janela/{janelaId}/pedido/{pedidoId}/etiqueta-download', 'AdminRemessaInternacionalController', 'baixarEtiquetaWexpress');
$router->post('/admin/remessa-internacional/janela/{id}/fechar', 'AdminRemessaInternacionalController', 'fecharJanela');

// Rotas de Conferência de Remessa (acessível para conferente)
$router->get('/admin/remessa-conferencia', 'AdminRemessaConferenciaController', 'index');
$router->get('/admin/remessa-conferencia/janela/{id}', 'AdminRemessaConferenciaController', 'verJanela');
$router->get('/admin/remessa-conferencia/janela/{janelaId}/pedido/{pedidoId}', 'AdminRemessaConferenciaController', 'detalhesPedido');
$router->post('/admin/remessa-conferencia/janela/{janelaId}/pedido/{pedidoId}/medicamento', 'AdminRemessaConferenciaController', 'salvarMedicamento');
$router->post('/admin/remessa-conferencia/janela/{janelaId}/pedido/{pedidoId}/documento/{tipo}', 'AdminRemessaConferenciaController', 'uploadDocumento');
$router->post('/admin/remessa-conferencia/janela/{janelaId}/pedido/{pedidoId}/confirmar-recebimento', 'AdminRemessaConferenciaController', 'confirmarRecebimento');
$router->get('/admin/remessa-conferencia/janela/{janelaId}/pedido/{pedidoId}/comprovante/{gateway}', 'AdminRemessaConferenciaController', 'gerarComprovante');
$router->get('/admin/remessa-conferencia/janela/{janelaId}/pedido/{pedidoId}/invoice', 'AdminRemessaConferenciaController', 'gerarInvoice');
$router->get('/admin/remessa-conferencia/janela/{id}/exportar-documentos', 'AdminRemessaConferenciaController', 'exportarDocumentos');
$router->get('/admin/remessa-conferencia/exportar-documentos', 'AdminRemessaConferenciaController', 'exportarDocumentosGlobal');

// Rotas de Remessa WP
$router->get('/admin/remessa-wp', 'AdminRemessaWpController', 'index');
$router->get('/admin/remessa-wp/janela/{id}', 'AdminRemessaWpController', 'verJanela');
$router->get('/admin/remessa-wp/janela/{janelaId}/pedido/{pedidoId}', 'AdminRemessaWpController', 'detalhesPedidoJanela');
$router->post('/admin/remessa-wp/janela/{janelaId}/pedido/{pedidoId}/confirmar-recebimento', 'AdminRemessaWpController', 'confirmarRecebimento');
$router->post('/admin/remessa-wp/janela/{janelaId}/pedido/{pedidoId}/medicamento', 'AdminRemessaWpController', 'salvarMedicamento');
$router->post('/admin/remessa-wp/janela/{janelaId}/pedido/{pedidoId}/documento/{tipo}', 'AdminRemessaWpController', 'uploadDocumento');
$router->post('/admin/remessa-wp/primeira-remessa/popular', 'AdminRemessaWpController', 'popularPrimeiraRemessa');

// Rotas de Remessa Correios
$router->get('/admin/remessa-correios', 'AdminRemessaCorreiosController', 'index');
$router->post('/admin/remessa-correios/gerar-etiqueta/{id}', 'AdminRemessaCorreiosController', 'gerarEtiqueta');
$router->post('/admin/remessa-correios/regerar-etiqueta/{id}', 'AdminRemessaCorreiosController', 'regerarEtiqueta');
$router->post('/admin/remessa-correios/deletar-etiqueta/{id}', 'AdminRemessaCorreiosController', 'deletarEtiqueta');
$router->post('/admin/remessa-correios/gerar-lote-etiquetas', 'AdminRemessaCorreiosController', 'gerarLoteEtiquetas');
$router->get('/admin/remessa-correios/imprimir-etiqueta/{id}', 'AdminRemessaCorreiosController', 'imprimirEtiqueta');
$router->get('/admin/remessa-correios/imprimir-todas-etiquetas', 'AdminRemessaCorreiosController', 'imprimirTodasEtiquetas');
$router->post('/admin/remessa-correios/confirmar-postagem/{id}', 'AdminRemessaCorreiosController', 'confirmarPostagem');
$router->get('/admin/remessa-correios/rastrear/{id}', 'AdminRemessaCorreiosController', 'rastrearEtiqueta');

// Rotas de Remessa Stamps (UPS) - pedidos exterior
$router->get('/admin/remessa-stamps', 'AdminRemessaStampsController', 'index');
$router->post('/admin/remessa-stamps/gerar-etiqueta', 'AdminRemessaStampsController', 'gerarEtiqueta');

// Rotas de Remessa ShipStation (UPS) - pedidos exterior
$router->get('/admin/remessa-shipstation', 'AdminRemessaShipstationController', 'index');
$router->post('/admin/remessa-shipstation/gerar-etiqueta', 'AdminRemessaShipstationController', 'gerarEtiqueta');

// Shippo - Etiquetas internacionais (mundo todo, exceto Brasil)
$router->get('/admin/shippo', 'AdminShippoController', 'index');
$router->get('/admin/shippo/diagnostico-carriers', 'AdminShippoController', 'diagnosticoCarriers');
$router->get('/admin/shippo/pedido/{id}', 'AdminShippoController', 'pedido');
$router->post('/admin/shippo/pedido/{id}/gerar-etiqueta', 'AdminShippoController', 'gerarEtiqueta');
$router->post('/admin/shippo/pedido/{id}/confirmar-etiqueta', 'AdminShippoController', 'confirmarEtiqueta');
$router->post('/admin/shippo/pedido/{id}/regerar', 'AdminShippoController', 'regerarEtiqueta');
$router->post('/admin/shippo/gerar-etiquetas-massa', 'AdminShippoController', 'gerarEtiquetasMassa');
$router->get('/admin/shippo/pedido/{id}/rates', 'AdminShippoController', 'rates');

// Rotas de Carteira
$router->post('/admin/usuarios/adicionar-credito', 'AdminCarteiraController', 'adicionarCredito');
$router->post('/admin/usuarios/debitar-credito', 'AdminCarteiraController', 'debitarCredito');
$router->post('/admin/carteira/converter-para-brl', 'AdminCarteiraController', 'converterParaBRL');
$router->post('/admin/carteira/adicionar-creditos-em-lote', 'AdminCarteiraController', 'adicionarCreditosEmLote');
$router->get('/admin/carteira/saldo/{usuario_id}', 'AdminCarteiraController', 'getSaldo');
$router->get('/admin/carteira/extrato/{usuario_id}', 'AdminCarteiraController', 'getExtrato');
$router->get('/admin/carteira/stats', 'AdminCarteiraController', 'getStatsGerais');

// Rotas de Usuários
$router->get('/admin/usuarios/editar/{id}', 'AdminUsuariosController', 'editar');
$router->post('/admin/usuarios/salvar', 'AdminUsuariosController', 'salvar');
$router->get('/admin/usuarios/excluir/{id}', 'AdminUsuariosController', 'excluir');
$router->post('/admin/usuarios/excluir/{id}', 'AdminUsuariosController', 'excluir');
$router->get('/admin/usuarios/novo', 'AdminUsuariosController', 'novo');
$router->post('/admin/usuarios/atualizar-status/{id}', 'AdminUsuariosController', 'atualizarStatus');

// =====================================================
// CARNÊ BRAZILIANA
// =====================================================

// Público / Cliente
$router->get('/carne/termos', 'CarneController', 'termos');
$router->get('/carne/conclusao/{id}', 'CarneController', 'conclusao');
$router->get('/meus-carnes', 'CarneController', 'meusCarnes');
$router->get('/meu-carne/{id}', 'CarneController', 'detalhe');
$router->post('/carne/segunda-via/{parcelaId}', 'CarneController', 'segundaVia');
$router->post('/carne/regerar-pix/{parcelaId}', 'CarneController', 'regerarPix');
$router->post('/carne/antecipar/{parcelaId}', 'CarneController', 'antecipar');
$router->get('/carne/calcular-parcelas', 'CarneController', 'calcularParcelas');

// Cron
$router->get('/cron/carne/processar', 'CarneController', 'cron');

// Admin
$router->get('/admin/carnes', 'AdminCarneController', 'index');
$router->get('/admin/carnes/logs', 'AdminCarneController', 'logs');
$router->get('/admin/carnes/detalhes/{id}', 'AdminCarneController', 'detalhes');
$router->get('/admin/carnes/compras-internas', 'AdminCarneController', 'comprasInternas');
$router->get('/admin/carnes/compras-mensal', 'AdminCarneController', 'comprasMensal');
$router->get('/admin/carnes/compras', 'AdminCarneController', 'compras');
$router->get('/admin/carnes/reconciliar', 'AdminCarneController', 'reconciliar');
$router->post('/admin/carnes/reemitir-boleto/{parcelaId}', 'AdminCarneController', 'reemitirBoleto');
$router->post('/admin/carnes/marcar-comprado/{id}', 'AdminCarneController', 'marcarComprado');
$router->post('/admin/carnes/desfazer-compra/{id}', 'AdminCarneController', 'desfazerCompra');
$router->post('/admin/carnes/marcar-recebido/{id}', 'AdminCarneController', 'marcarRecebido');
$router->post('/admin/carnes/produto-indisponivel/{id}', 'AdminCarneController', 'produtoIndisponivel');
$router->post('/admin/carnes/gerar-link-diferenca/{id}', 'AdminCarneController', 'gerarLinkDiferenca');
$router->post('/admin/carnes/liberar-envio/{id}', 'AdminCarneController', 'liberarEnvio');
$router->post('/admin/carnes/reenviar-notificacao/{carneId}', 'AdminCarneController', 'reenviarNotificacao');
$router->get('/admin/carnes/configuracoes', 'AdminCarneController', 'configuracoes');
$router->post('/admin/carnes/configuracoes', 'AdminCarneController', 'configuracoes');
$router->post('/admin/carnes/recriar', 'AdminCarneController', 'recriarCarne');
$router->post('/admin/carnes/marcar-parcela-paga/{parcelaId}', 'AdminCarneController', 'marcarParcelaPaga');
$router->post('/admin/carnes/enviar-cobranca/{parcelaId}', 'AdminCarneController', 'enviarCobranca');
$router->get('/admin/carnes/buscar-pedido', 'AdminCarneController', 'buscarPedido');
$router->post('/admin/carnes/arquivar/{id}', 'AdminCarneController', 'arquivar');
$router->get('/admin/carnes/arquivados', 'AdminCarneController', 'arquivados');

// Área do Representante
$router->get('/admin/representante/produtos', 'AdminProdutosController', 'index');
$router->get('/admin/representante/produtos/editar/{id}', 'AdminProdutosController', 'editar');
$router->post('/admin/representante/produtos/atualizar/{id}', 'AdminProdutosController', 'atualizar');
$router->post('/admin/representante/produtos/toggle-publicacao/{id}', 'AdminProdutosController', 'togglePublicacao');
$router->get('/admin/representante/comissoes', 'RepresentanteComissoesController', 'index');

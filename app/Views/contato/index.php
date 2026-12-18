<?php ob_start(); ?>
<div class="container py-5">
    <div class="row">
        <div class="col-lg-8 mx-auto">
            <div class="text-center mb-5">
                <h1 class="display-4 mb-3"><?= __('contact.title', 'Entre em Contato') ?></h1>
                <p class="lead text-muted"><?= __('contact.subtitle', 'Estamos aqui para ajudar. Fale conosco!') ?></p>
            </div>
            
            <div class="row g-3 mb-4 contact-info-cards">
                <div class="col-md-4">
                    <div class="card shadow-sm h-100">
                        <div class="card-body">
                            <h5 class="card-title"><i class="fas fa-map-marker-alt text-primary"></i> <?= __('contact.address', 'Endereço') ?></h5>
                            <p class="text-muted mb-0">
                                <?= __('contact.address_value', 'Estados Unidos - Groveland, Flórida') ?>
                            </p>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card shadow-sm h-100">
                        <div class="card-body">
                            <h5 class="card-title"><i class="fab fa-whatsapp text-success"></i> WhatsApp</h5>
                            <div class="text-muted contact-lines">
                                <div class="d-flex align-items-center justify-content-between gap-2">
                                    <strong class="contact-label"><?= __('contact.support', 'Suporte:') ?></strong>
                                    <a class="contact-wa-link" href="https://wa.me/13053638204" target="_blank" rel="noopener">+1 305-363-8204</a>
                                </div>
                                <div class="d-flex align-items-center justify-content-between gap-2 mt-2">
                                    <strong class="contact-label"><?= __('contact.sales', 'Vendas:') ?></strong>
                                    <a class="contact-wa-link" href="https://wa.me/13053638204" target="_blank" rel="noopener">+1 305-363-8204</a>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card shadow-sm h-100">
                        <div class="card-body">
                            <h5 class="card-title"><i class="fas fa-envelope text-warning"></i> <?= __('contact.business_email', 'E-mail comercial') ?></h5>
                            <p class="text-muted mb-0">
                                <a class="contact-email-link" href="mailto:contato@brazilianashop.com.br">contato@brazilianashop.com.br</a>
                            </p>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card shadow-sm">
                <div class="card-body p-4">
                    <form method="POST" action="/contato" id="contactForm">
                        <input type="hidden" name="contact_token" value="<?= htmlspecialchars((string)($contactToken ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="nome" class="form-label"><?= __('contact.full_name', 'Nome Completo') ?></label>
                                <input type="text" class="form-control" id="nome" name="nome" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="email" class="form-label"><?= __('contact.email', 'E-mail') ?></label>
                                <input type="email" class="form-control" id="email" name="email" required>
                            </div>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="telefone" class="form-label"><?= __('contact.phone', 'Telefone') ?></label>
                                <input type="tel" class="form-control" id="telefone" name="telefone" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="assunto" class="form-label"><?= __('contact.subject', 'Assunto') ?></label>
                                <select class="form-select" id="assunto" name="assunto" required>
                                    <option value=""><?= __('contact.subject_select', 'Selecione...') ?></option>
                                    <option value="duvida"><?= __('contact.subject_question', 'Dúvida') ?></option>
                                    <option value="suporte"><?= __('contact.subject_support', 'Suporte Técnico') ?></option>
                                    <option value="pedido"><?= __('contact.subject_order', 'Sobre Pedido') ?></option>
                                    <option value="parceria"><?= __('contact.subject_partnership', 'Parceria') ?></option>
                                    <option value="outro"><?= __('contact.subject_other', 'Outro') ?></option>
                                </select>
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <label for="mensagem" class="form-label"><?= __('contact.message', 'Mensagem') ?></label>
                            <textarea class="form-control" id="mensagem" name="mensagem" rows="5" required></textarea>
                        </div>
                        
                        <div class="d-grid">
                            <button type="submit" class="btn btn-primary btn-lg" id="contactBtn">
                                <i class="fas fa-paper-plane me-2"></i> <?= __('contact.send_message', 'Enviar Mensagem') ?>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
            
            <!-- Redes Sociais -->
            <div class="text-center mt-5">
                <h4 class="mb-3"><?= __('contact.follow_us', 'Siga-nos nas Redes Sociais') ?></h4>
                <div class="d-flex justify-content-center gap-3">
                    <a href="#" class="btn btn-outline-primary btn-lg">
                        <i class="fab fa-facebook-f"></i>
                    </a>
                    <a href="#" class="btn btn-outline-info btn-lg">
                        <i class="fab fa-twitter"></i>
                    </a>
                    <a href="#" class="btn btn-outline-danger btn-lg">
                        <i class="fab fa-instagram"></i>
                    </a>
                    <a href="#" class="btn btn-outline-dark btn-lg">
                        <i class="fab fa-linkedin-in"></i>
                    </a>
                    <a href="#" class="btn btn-outline-success btn-lg">
                        <i class="fab fa-whatsapp"></i>
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
window.CONTACT_I18N = {
    sending: <?= json_encode(__('contact.js.sending', 'Enviando...'), JSON_UNESCAPED_UNICODE) ?>,
    duplicate: <?= json_encode(__('contact.js.duplicate', 'Mensagem já foi enviada. Se precisar, envie uma nova mensagem atualizando o texto.'), JSON_UNESCAPED_UNICODE) ?>,
    success: <?= json_encode(__('contact.js.success', 'Mensagem enviada com sucesso! Entraremos em contato em breve.'), JSON_UNESCAPED_UNICODE) ?>,
    error: <?= json_encode(__('contact.js.error', 'Erro ao enviar mensagem'), JSON_UNESCAPED_UNICODE) ?>,
    connection_error: <?= json_encode(__('contact.js.connection_error', 'Erro de conexão. Tente novamente.'), JSON_UNESCAPED_UNICODE) ?>
};
$(document).ready(function() {
    $('#contactForm').on('submit', function(e) {
        if (!this.checkValidity()) {
            e.preventDefault();
            if (typeof this.reportValidity === 'function') {
                this.reportValidity();
            }
            return;
        }
        e.preventDefault();
        
        const btn = $('#contactBtn');
        const originalText = btn.html();
        
        btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-2"></i> ' + window.CONTACT_I18N.sending);
        
        $.ajax({
            url: '/contato',
            method: 'POST',
            data: $(this).serialize(),
            success: function(response) {
                let data = response;
                if (typeof response === 'string') {
                    try {
                        data = JSON.parse(response);
                    } catch (e) {
                        data = null;
                    }
                }

                if (data && data.success) {
                    if (data.duplicate) {
                        showAlert('success', window.CONTACT_I18N.duplicate);
                    } else {
                        showAlert('success', window.CONTACT_I18N.success);
                        $('#contactForm')[0].reset();
                    }
                } else {
                    showAlert('danger', (data && data.error) ? data.error : window.CONTACT_I18N.error);
                }
            },
            error: function(xhr) {
                // Pode acontecer do servidor responder 200 com conteúdo não-JSON, e o frontend tratar como erro.
                // Tentamos interpretar a resposta antes de mostrar erro de conexão.
                try {
                    const txt = (xhr && xhr.responseText) ? xhr.responseText : '';
                    if (txt) {
                        const parsed = JSON.parse(txt);
                        if (parsed && parsed.success) {
                            if (parsed.duplicate) {
                                showAlert('success', window.CONTACT_I18N.duplicate);
                            } else {
                                showAlert('success', window.CONTACT_I18N.success);
                                $('#contactForm')[0].reset();
                            }
                            return;
                        }
                        if (parsed && parsed.error) {
                            showAlert('danger', parsed.error);
                            return;
                        }
                    }
                } catch (e) {
                }

                showAlert('danger', window.CONTACT_I18N.connection_error);
            },
            complete: function() {
                btn.prop('disabled', false).html(originalText);
            }
        });
    });
    
    // Phone mask
    $('#telefone').on('input', function() {
        let value = $(this).val().replace(/\D/g, '');
        
        if (value.length <= 10) {
            value = value.replace(/(\d{2})(\d{4})(\d{4})/, '($1) $2-$3');
        } else {
            value = value.replace(/(\d{2})(\d{5})(\d{4})/, '($1) $2-$3');
        }
        
        $(this).val(value);
    });
});

function showAlert(type, message) {
    const alertHtml = `
        <div class="alert alert-${type} alert-dismissible fade show" role="alert">
            ${message}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    `;
    
    $('.card').first().prepend(alertHtml);
    
    setTimeout(function() {
        $('.alert').alert('close');
    }, 5000);
}
</script>

<style>
.card {
    transition: none;
}

.card:hover {
    transform: none;
}

.btn-primary {
    transition: none;
}

.btn-primary:hover {
    transform: none;
    box-shadow: none;
}

.contact-info-cards .card-title {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-bottom: 12px;
}

.contact-info-cards .card-title i {
    font-size: 1.15rem;
}

.contact-info-cards .card-body {
    padding: 18px;
}

.contact-lines {
    font-size: 0.98rem;
}

.contact-label {
    font-weight: 600;
    color: rgba(15, 23, 42, 0.78);
}

.contact-wa-link {
    color: rgba(15, 23, 42, 0.86);
    font-weight: 700;
    text-decoration: none;
    white-space: nowrap;
}

.contact-wa-link:hover {
    text-decoration: underline;
}

.contact-email-link {
    color: inherit;
    text-decoration: none;
    font-weight: 600;
    word-break: break-word;
}

.contact-email-link:hover {
    text-decoration: underline;
}

@media (max-width: 575.98px) {
    .contact-lines .d-flex {
        flex-direction: column;
        align-items: flex-start !important;
    }
}

</style>
<?php $content = ob_get_clean(); ?>
<?php include __DIR__ . '/../layouts/main.php'; ?>

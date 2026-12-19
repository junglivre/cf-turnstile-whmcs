<?php
if (!defined('WHMCS')) {
    die('This file cannot be accessed directly');
}

// Área do cliente
$_ADDONLANG['client_required'] = 'Conclua a verificação de segurança antes de enviar.';
$_ADDONLANG['client_failed'] = 'A verificação de segurança falhou. Tente novamente.';
$_ADDONLANG['client_unavailable'] = 'A verificação de segurança está indisponível agora. Tente novamente em alguns minutos.';

// Página do módulo
$_ADDONLANG['admin_intro'] = 'O Cloudflare Turnstile barra robôs nos formulários da área do cliente que você proteger, sem desafios para a maioria dos visitantes. Cada envio é conferido com a Cloudflare no servidor antes de o WHMCS agir.';
$_ADDONLANG['native_captcha_warning'] = 'O captcha nativo do WHMCS também está ligado. Desligue em Configuração > Configurações do Sistema > Configurações Gerais > Segurança para o visitante não receber dois captchas.';

$_ADDONLANG['status_title'] = 'Situação';
$_ADDONLANG['site_key'] = 'Site key';
$_ADDONLANG['secret_key'] = 'Secret key';
$_ADDONLANG['configured'] = 'Configurada';
$_ADDONLANG['missing'] = 'Faltando';
$_ADDONLANG['protection'] = 'Proteção';
$_ADDONLANG['protection_active'] = 'Ativa em %s formulário(s)';
$_ADDONLANG['protection_inactive'] = 'Inativa';
$_ADDONLANG['native_captcha'] = 'Captcha nativo do WHMCS';
$_ADDONLANG['on'] = 'Ligado';
$_ADDONLANG['off'] = 'Desligado';
$_ADDONLANG['failmode'] = 'Se a Cloudflare não responder';
$_ADDONLANG['failmode_open'] = 'Deixar passar (fica registrado)';
$_ADDONLANG['failmode_closed'] = 'Bloquear o envio';
$_ADDONLANG['logging'] = 'Log de atividades';
$_ADDONLANG['logging_on'] = 'Envios bloqueados são registrados';
$_ADDONLANG['logging_off'] = 'Não registra';

$_ADDONLANG['test_button'] = 'Testar secret key';
$_ADDONLANG['configure_link'] = 'Configurações';
$_ADDONLANG['configure_hint'] = 'Chaves, formulários e aparência ficam em Configuração > Configurações do Sistema > Módulos Addon > CF Turnstile > Configurar.';
$_ADDONLANG['test_no_secret'] = 'Salve a secret key primeiro.';
$_ADDONLANG['test_ok'] = 'A Cloudflare aceitou a secret key, e este servidor consegue falar com ela.';
$_ADDONLANG['test_testing_key'] = 'Esta é uma das chaves de teste da Cloudflare: o resultado é fixo, faça o visitante o que fizer. Use suas chaves reais em produção.';
$_ADDONLANG['test_bad_secret'] = 'A Cloudflare recusou a secret key. Copie de novo do seu widget Turnstile.';
$_ADDONLANG['test_unreachable'] = 'Este servidor não conseguiu falar com a Cloudflare (%s). É preciso liberar HTTPS de saída para challenges.cloudflare.com.';
$_ADDONLANG['test_unexpected'] = 'Resposta inesperada da Cloudflare: %s';

$_ADDONLANG['forms_title'] = 'Formulários protegidos';
$_ADDONLANG['col_form'] = 'Formulário';
$_ADDONLANG['col_status'] = 'Situação';
$_ADDONLANG['col_where'] = 'Conferido';
$_ADDONLANG['form_login'] = 'Login';
$_ADDONLANG['form_register'] = 'Cadastro';
$_ADDONLANG['form_pwreset'] = 'Recuperação de senha';
$_ADDONLANG['form_contact'] = 'Formulário de contato';
$_ADDONLANG['form_ticket'] = 'Novo ticket';
$_ADDONLANG['form_cart'] = 'Finalização do pedido';
$_ADDONLANG['where_login'] = 'Antes de conferir a senha';
$_ADDONLANG['where_register'] = 'Antes de criar a conta';
$_ADDONLANG['where_pwreset'] = 'Antes de enviar o e-mail de recuperação';
$_ADDONLANG['where_contact'] = 'Antes de enviar a mensagem';
$_ADDONLANG['where_ticket'] = 'Antes de abrir o ticket';
$_ADDONLANG['where_cart'] = 'Antes de criar o pedido e a fatura';

$_ADDONLANG['recent_title'] = 'Bloqueios recentes';
$_ADDONLANG['recent_empty'] = 'Nada bloqueado até agora.';
$_ADDONLANG['recent_disabled'] = 'Ligue "Log blocked submissions" nas configurações para ver os bloqueios aqui.';
$_ADDONLANG['col_date'] = 'Data';
$_ADDONLANG['col_event'] = 'Evento';
$_ADDONLANG['col_ip'] = 'IP';

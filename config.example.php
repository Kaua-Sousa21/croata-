<?php
// Copie este arquivo para config.php e preencha os dados da hospedagem.
return [
    'db_host' => 'localhost',
    'db_port' => 3306,
    'db_name' => 'NOME_DO_BANCO',
    'db_user' => 'USUARIO_DO_BANCO',
    'db_pass' => 'SENHA_DO_BANCO',
    // Gere uma chave aleatória longa; ela autoriza instalação inicial e atualização autenticada.
    'install_key' => 'ALTERE_POR_UMA_CHAVE_SECRETA_DE_PELO_MENOS_32_CARACTERES',
    // Defina um caminho absoluto FORA de public_html (indicado).
    // Se vazio, usa uma pasta irmã da raiz pública indicada pelo servidor.
    'private_storage' => '',
    // URL pública canônica com HTTPS e sem /index.php no final.
    'public_base_url' => 'https://kzoralabs.com.br/croataplus',
    // URL de convite do canal oficial: https://whatsapp.com/channel/...
    'whatsapp_channel_url' => '',
    // Web Push: siga README.md, instale Composer e gere chaves VAPID únicas.
    'push_enabled' => false,
    'push_public_key' => '',
    'push_private_key' => '',
    'push_subject' => 'mailto:contato@seudominio.com.br',
    // PHP mail() sem Composer, ou SMTP autenticado com PHPMailer.
    'mail_enabled' => false,
    'mail_application_enabled' => false, // avisos de candidatura por e-mail (opcionais)
    'mail_transport' => 'mail', // 'mail' ou 'smtp'
    'mail_from' => 'nao-responda@seudominio.com.br',
    'smtp_host' => 'smtp.hostinger.com',
    'smtp_port' => 465,
    'smtp_encryption' => 'ssl', // 'ssl' em 465; 'tls' em 587
    'smtp_user' => '',
    'smtp_pass' => '', // senha da caixa de e-mail, não do hPanel

    'contact_email' => 'contato@seudominio.com.br',
    'privacy_days' => 180,
    // Opcional para ativar TOTP: base64 de 32 bytes aleatórios, independente da chave de instalação.
    'totp_key' => '',
];

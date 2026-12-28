<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$autoload=__DIR__.'/../vendor/autoload.php';
if(!is_file($autoload)){fwrite(STDERR,"Execute composer install --no-dev na pasta do portal.\n");exit(1);}
require $autoload;
$keys=Minishlink\WebPush\VAPID::createVapidKeys();
echo "Copie para config.php. Guarde a chave privada em segredo e não gere novamente para uma instalação ativa.\n";
echo "'push_public_key' => ".var_export($keys['publicKey'],true).",\n";
echo "'push_private_key' => ".var_export($keys['privateKey'],true).",\n";

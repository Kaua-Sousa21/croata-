<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../app/bootstrap.php';
require __DIR__.'/../app/platform.php';
require __DIR__.'/../app/security200.php';
$tests=[
    'TOTP RFC 4226 (6 dígitos)' => totp_value('12345678901234567890',1)==='287082',
    'Codificação Base32' => base32_secret('12345678901234567890')==='GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ',
    'Iniciais válidas' => initials('[TESTE] Nuvem do Sertão')==='NS',
    'Busca normalizada' => normalized_search('INFORMÁTICA')==='informatica',
    'Sinônimos profissionais' => in_array('tecnologia',search_variants('TI'),true),
];
foreach($tests as $name=>$ok)echo ($ok?'OK ':'FALHA ').$name.PHP_EOL;
exit(in_array(false,$tests,true)?1:0);

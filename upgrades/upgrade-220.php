<?php
declare(strict_types=1);
// Compatível com bootstrap 2.1.0. Envie este arquivo e migrations antes do restante do código.
ini_set('display_errors','0');
require __DIR__.'/app/bootstrap.php';
require __DIR__.'/database/005.php';
require __DIR__.'/database/020.php';
require __DIR__.'/database/021.php';
require __DIR__.'/database/022.php';
require __DIR__.'/app/security200.php';
$error='';$done=false;
try{
    if(!$config)throw new InputError('Configure o portal antes da atualização.');
    if($_SERVER['REQUEST_METHOD']==='POST'){
        assert_csrf();throttle('upgrade220',5,30);
        if(!empty($_POST['backup'])&&is_string($_POST['key']??null)&&hash_equals((string)($config['install_key']??''),$_POST['key'])&&strlen((string)($config['install_key']??''))>=32){
            $admin=one("SELECT * FROM users WHERE email=? AND role='admin'",[email_input()]);
            if(!$admin||!password_verify(text_input('password',200),$admin['password_hash'])||($admin['admin_scope']??'root')!=='root'||!empty($admin['disabled_at']))throw new InputError('Credenciais inválidas.');
            // Uma base concluída não precisa de alterações: não contorna o 2FA.
            if(!empty($admin['totp_secret'])){
                db()->beginTransaction();try{
                    $locked=one('SELECT totp_secret,totp_last_step FROM users WHERE id=? FOR UPDATE',[$admin['id']]);
                    $step=totp_step(decrypt_totp($locked['totp_secret']),text_input('totp',6),(int)($locked['totp_last_step']??-1));
                    if($step===null)throw new InputError('Código 2FA inválido ou já usado.');
                    query('UPDATE users SET totp_last_step=? WHERE id=?',[$step,$admin['id']]);db()->commit();
                }catch(Throwable $ex){if(db()->inTransaction())db()->rollBack();throw $ex;}
            }
            $lock='croata_upgrade_'.substr(hash('sha256',$config['db_name']),0,32);
            if((int)query('SELECT GET_LOCK(?,10)',[$lock])->fetchColumn()!==1)throw new InputError('Atualização ocupada.');
            try{
                migrate_220();$done=true;
            }finally{query('SELECT RELEASE_LOCK(?)',[$lock]);}
        }else throw new InputError('Confirme o backup e informe a chave de instalação válida.');
    }
}catch(InputError $ex){$error=$ex->getMessage();}catch(Throwable $ex){error_log('Croata+ upgrade 2.2: '.get_class($ex).' '.$ex->getCode().' em '.basename($ex->getFile()).':'.$ex->getLine());$error='Não foi possível concluir a atualização. Confira o log da hospedagem e UPGRADE.md. Não apague o banco; a migração aditiva pode ser reexecutada.';}
?><!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>Atualização Croatá+ 2.2</title><link rel="stylesheet" href="assets/install.css"></head><body><main class="installer"><section class="panel"><h1>Croatá+ · Atualização 2.2</h1><?php if($error):?><p role="alert" class="alert error"><?=e($error)?></p><?php endif;?><?php if($done):?><p class="alert success">Estrutura 2.2 concluída. Envie os demais arquivos da atualização, faça os testes e remova upgrade-220.php.</p><?php else:?><p>Para a versão 2.1.0. Não use para instalar do zero. Guarde o backup antes de continuar.</p><form method="post"><?=csrf_field()?><label>E-mail do administrador geral<input type="email" name="email" required></label><label>Senha administrativa<input type="password" name="password" required autocomplete="current-password"></label><label>Código 2FA (se ativado)<input name="totp" inputmode="numeric" maxlength="6" autocomplete="one-time-code"></label><label>Chave de instalação (config.php)<input type="password" name="key" required autocomplete="off"></label><label><input type="checkbox" name="backup" value="1" required> Fiz backup completo e suspendi o tráfego e o cron.</label><button type="submit" class="button">Atualizar estrutura</button></form><?php endif;?></section></main></body></html>

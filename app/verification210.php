<?php
const VERIFICATION_STATES=['requested'=>'Solicitação enviada','review'=>'Em análise','correction'=>'Correção necessária','verified'=>'Verificada','rejected'=>'Reprovada'];
function verification_request():never {
    $c=approved_company();
    if($c['verified_at'])throw new InputError('A empresa já está verificada.');
    throttle('verification-request',3,60,(string)$c['id']);
    db()->beginTransaction();try{
        $row=one('SELECT state FROM company_verification WHERE company_id=? FOR UPDATE',[$c['id']]);
        if($row&&in_array($row['state'],['requested','review'],true))throw new InputError('Já existe uma solicitação em andamento.');
        query("INSERT INTO company_verification(company_id,state) VALUES(?,'requested') ON DUPLICATE KEY UPDATE state='requested',note='',requested_at=NOW()",[$c['id']]);
        audit('verification_request','company',(int)$c['id']);admin_notice('verification-'.$c['id'].'-'.bin2hex(random_bytes(4)),'Solicitação de verificação','Uma empresa solicitou verificação de identidade.','companies');db()->commit();
    }catch(Throwable $ex){if(db()->inTransaction())db()->rollBack();throw $ex;}
    flash('Solicitação registrada. Acompanhe nesta página.');go('talents');
}
function verification_review():never {
    admin_require('companies');$id=positive_id($_POST['id']??0);$state=choice('state',['review','correction','verified','rejected']);$note=text_input('note',500,false);
    if(in_array($state,['correction','rejected'],true)&&$note==='')throw new InputError('Informe a orientação para a empresa.');
    if($state==='verified'&&empty($_POST['checked']))throw new InputError('Confirme que a identidade foi revisada por um meio seguro.');
    db()->beginTransaction();try{
        $c=one('SELECT id,status FROM companies WHERE id=? FOR UPDATE',[$id]);if(!$c||$c['status']!=='approved')throw new InputError('A empresa precisa estar aprovada.');
        if(!one('SELECT company_id FROM company_verification WHERE company_id=? FOR UPDATE',[$id]))throw new InputError('Solicitação não encontrada.');
        query('UPDATE company_verification SET state=?,note=? WHERE company_id=?',[$state,$note,$id]);
        query("UPDATE companies SET verified_at=IF(?='verified',COALESCE(verified_at,NOW()),NULL) WHERE id=?",[$state,$id]);
        audit('verification_review','company',$id,$state);company_notice($id,'verification-result-'.$id.'-'.bin2hex(random_bytes(5)),'Verificação da empresa',VERIFICATION_STATES[$state],'talents');db()->commit();
    }catch(Throwable $ex){if(db()->inTransaction())db()->rollBack();throw $ex;}
    flash('Verificação atualizada.');go('verifications');
}
function verification_gate(array $c):void {
    $r=one('SELECT state,note,updated_at FROM company_verification WHERE company_id=?',[$c['id']]);$state=$r['state']??'';
    simple_start('Banco de talentos');?>
    <section class="panel verification-intro"><div class="verification-symbol"><?=nav_icon('shield')?></div><h1>Verificação da empresa</h1><p>O banco de talentos oferece resumos profissionais voluntários e moderados. Para proteger os candidatos, somente empresas aprovadas e com identidade verificada podem consultar esses resumos.</p>
    <dl><dt>Cadastro</dt><dd><?=e(COMPANY_STAGES[$c['status']])?></dd><dt>Verificação</dt><dd><?=e($state==='verified'?'Revisão necessária':(VERIFICATION_STATES[$state]??'Não solicitada'))?></dd></dl>
    <?php if(!empty($r['note'])):?><p class="alert warning"><?=e($r['note'])?></p><?php endif;?>
    <h2>Como solicitar</h2><p>Mantenha nome, contato e informações comerciais atualizados. A equipe revisará a identidade e poderá orientar sobre correções por um canal seguro. Não envie documentos pessoais por este formulário.</p>
    <?php if($c['status']==='approved'&&!in_array($state,['requested','review'],true)):action_button('verification_request','talents',(int)$c['id'],'Solicitar verificação',[],'');endif;?><a class="btn secondary" href="<?=href('dashboard')?>">Voltar ao painel</a></section>
    <?php simple_end();
}
function verifications_page():void {
    admin_require('companies');$rows=all("SELECT v.*,c.name,c.status FROM company_verification v JOIN companies c ON c.id=v.company_id ORDER BY FIELD(v.state,'requested','review','correction','rejected','verified'),v.requested_at DESC LIMIT 100");simple_start('Verificações');?>
    <h1>Verificações de identidade</h1><p>A aprovação cadastral e a verificação são independentes. Confira a identidade por canais seguros antes de conceder acesso ao banco de talentos. Não armazene documentos ou dados sensíveis nas observações.</p>
    <?php if(!$rows)empty_state('Nenhuma solicitação','Solicitações de empresas aparecerão aqui.');foreach($rows as $r):?><section class="panel"><h2><?=e($r['name'])?></h2><p><?=e(VERIFICATION_STATES[$r['state']])?> · <?=e(date_br($r['requested_at']))?> · <?=e(COMPANY_STAGES[$r['status']])?></p>
    <?php if($r['status']==='approved'):form_start('verification_review','verifications');hidden_id((int)$r['company_id']);?><label>Situação<select name="state"><?php options(array_diff_key(VERIFICATION_STATES,['requested'=>true]),$r['state']==='requested'?'review':$r['state']);?></select></label><?php textarea_field('Orientação à empresa (sem dados sensíveis)','note',$r['note'],500,false);?><label class="check full"><input type="checkbox" name="checked" value="1"> Revisei a identidade por um meio seguro (necessário para verificar).</label><button class="btn full">Salvar decisão</button></form><?php endif;?></section><?php endforeach;simple_end();
}

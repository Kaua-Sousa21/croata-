<?php
const EDUCATION_LEVELS=['Ensino fundamental','Ensino médio','Técnico','Superior'];
const EXPERIENCE_LEVELS=['Sem experiência','Experiência desejável','Experiência obrigatória'];
function phone_input(string $key='phone'):string {
    $value=text_input($key,30);
    if(!preg_match('/^[\d\s()+.-]+$/D',$value))throw new InputError('Informe um telefone brasileiro válido com DDD.');
    $digits=preg_replace('/\D/','',$value);
    if(strlen($digits)>=12 && str_starts_with($digits,'55'))$digits=substr($digits,2);
    if(!preg_match('/^[1-9][1-9](?:[2-5]\d{7}|9\d{8})$/D',$digits)||preg_match('/^(\d)\1+$/D',$digits)||preg_match('/^(\d)\1+$/D',substr($digits,2)))throw new InputError('Informe um telefone brasileiro válido com DDD.');
    return $digits;
}
function optional_choice(string $key,array $values):string {
    $value=text_input($key,100,false);
    if($value!==''&&!in_array($value,$values,true))throw new InputError('Selecione uma opção válida.');
    return $value;
}
function job_extended():array {
    $min=salary_input('salary_min');$max=salary_input('salary_max');
    if($min!==null&&$max!==null&&(float)$min>(float)$max)throw new InputError('O salário máximo não pode ser inferior ao mínimo.');
    $raw=text_input('openings',8,false);$num=$raw===''?null:positive_id($raw);
    if($raw!==''&&(!$num||$num>10000))throw new InputError('Informe quantidade de vagas válida.');
    $exp=optional_choice('experience_level',EXPERIENCE_LEVELS);
    if(!empty($_POST['first_job'])&&$exp==='Experiência obrigatória')throw new InputError('Primeiro emprego não deve exigir experiência prévia.');
    return [text_input('district',100,false),optional_choice('education',EDUCATION_LEVELS),$exp,empty($_POST['first_job'])?0:1,empty($_POST['pcd'])?0:1,$num,text_input('work_hours',100,false),$min,$max];
}
function salary_input(string $key):?string {
    $raw=text_input($key,20,false);
    if($raw==='')return null;
    if(!preg_match('/^\d{1,8}(?:[.,]\d{1,2})?$/D',$raw))throw new InputError('Informe um salário numérico válido.');
    return str_replace(',','.',$raw);
}
function job_history(int $id,string $event,string $note=''):void {
    $u=actor();query('INSERT INTO job_history(job_id,actor_id,event,note) VALUES(?,?,?,?)',[$id,$u['id']??null,$event,$note]);
}
function application_event(int $id,string $stage):void {
    query('INSERT INTO application_events(application_id,stage) VALUES(?,?)',[$id,$stage]);
}
function job_salary(array $j):string {
    if(isset($j['salary_min'])||isset($j['salary_max'])){
        $format=fn($value)=>'R$ '.number_format((float)$value,2,',','.');
        if(isset($j['salary_min'],$j['salary_max']))return $format($j['salary_min']).' a '.$format($j['salary_max']);
        return isset($j['salary_min'])?'A partir de '.$format($j['salary_min']):'Até '.$format($j['salary_max']);
    }
    return $j['salary']??'';
}
function tracking_lookup(string $code):?array {
    if(!preg_match('/^[0-9a-f]{48}$/D',$code))return null;
    // Códigos são aleatórios de 192 bits; nunca são persistidos em texto puro.
    return one('SELECT a.id,a.public_stage status,a.withdrawn_at,a.created_at,j.title,c.name company_name FROM applications a JOIN jobs j ON j.id=a.job_id JOIN companies c ON c.id=j.company_id WHERE a.tracking_hash=?',[hash('sha256',$code)]);
}
function tracking_page():void {
    header('Referrer-Policy: no-referrer');
    $code=$_SESSION['tracking_code']??'';unset($_SESSION['tracking_code']);
    $a=$code!==''?tracking_lookup($code):null;
    layout_start('Acompanhar candidatura');
    ?><main class="container narrow page"><section class="panel"><h1>Acompanhar candidatura</h1><p>Use o código privado recebido no comprovante. Não compartilhe esse código.</p><?php form_start('track','track');?><label class="full">Código privado<input name="code" autocomplete="off" maxlength="48" required></label><button class="btn full">Consultar candidatura</button></form></section>
    <?php if($a):?><section class="panel"><h2><?=e($a['title'])?></h2><p><?=e($a['company_name'])?> · <?=date_br($a['created_at'])?></p><?=status_pill($a['withdrawn_at']?'withdrawn':$a['status'],APP_STAGES+['withdrawn'=>'Retirada'])?><?php if(!$a['withdrawn_at']&&($interview=one('SELECT scheduled_at,modality,instructions,state FROM recruitment_interviews WHERE application_id=?',[$a['id']]))):?><h3>Entrevista</h3><p><?=e($interview['state']==='scheduled'?'Agendada para '.date('d/m/Y H:i',strtotime($interview['scheduled_at'])):($interview['state']==='cancelled'?'Cancelada':'Concluída'))?></p><?php if($interview['state']==='scheduled'):?><p><?=e($interview['instructions'])?></p><?php endif;endif;?><h3>Histórico</h3><ol class="timeline"><?php foreach(all('SELECT stage,created_at FROM application_events WHERE application_id=? AND visible=1 ORDER BY id',[$a['id']]) as $event):?><li><?=e((APP_STAGES+['withdrawn'=>'Retirada'])[$event['stage']]??'Atualização')?> · <?=e(date_br($event['created_at']))?></li><?php endforeach;?></ol><?php if(!$a['withdrawn_at']):form_start('withdraw','track');?><input type="hidden" name="code" value="<?=e($code)?>"><button class="btn secondary full" type="submit">Retirar candidatura</button></form><p class="tiny muted">A retirada impede novas mudanças de etapa e remove o currículo anexado.</p><?php endif;?></section><?php endif;?>
    </main><?php layout_end();
}
function filter_value(string $key,int $limit=100):string {
    return is_string($_GET[$key]??null)?trim(mb_substr($_GET[$key],0,$limit)):'';
}
function like_pattern(string $value):string {
    return '%'.strtr($value,['!'=>'!!','%'=>'!%','_'=>'!_']).'%';
}

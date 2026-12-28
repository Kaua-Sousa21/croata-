<?php
function ad_back(string $tab):never {flash('Alterações salvas.');go('commercial',['tab'=>$tab]);}
function ad_record(string $table,int $id):array {
    if(!$id||!($r=one("SELECT * FROM $table WHERE id=?",[$id])))throw new InputError('Registro não encontrado.');return $r;
}
function commercial_post(string $action):bool {
    if(!str_starts_with($action,'commercial_'))return false;
    if($action==='commercial_lead'){
        if(!ad_settings()['page']||empty($_POST['consent']))throw new InputError('Solicitação indisponível ou sem consentimento.');
        throttle('commercial_lead',3,30);if(!empty($_POST['website_check']))throw new InputError('Solicitação inválida.');
        $name=text_input('name');$company=text_input('company',150);$category=ad_choice('category',AD_CATEGORIES);$msg=text_input('message',1500,false);ad_policy($company.' '.$msg);
        $plan=positive_id($_POST['plan_id']??0)?:null;if($plan&&!scalar("SELECT COUNT(*) FROM commercial_plans WHERE id=? AND status='public'",[$plan]))throw new InputError('Plano indisponível.');
        query("INSERT INTO commercial_leads(name,company,category,phone,email,plan_id,message,notes) VALUES(?,?,?,?,?,?,?,'')",[$name,$company,$category,ad_phone('phone',true),ad_email('email',true),$plan,$msg]);
        flash('Solicitação recebida. A equipe poderá entrar em contato.');go('advertise');
    }
    $user=admin_require('root');$id=positive_id($_POST['id']??0);
    switch($action){
        case 'commercial_settings':
            $intro=text_input('intro',600);ad_policy($intro);
            $s=['ads'=>(int)!empty($_POST['ads']),'partners'=>(int)!empty($_POST['partners']),'page'=>(int)!empty($_POST['page']),'positions'=>ad_positions_input(),'max_slots'=>ad_int('max_slots',1,8),'rotate'=>ad_int('rotate',8,60),'show_prices'=>(int)!empty($_POST['show_prices']),'email'=>ad_email('email'),'phone'=>ad_phone('phone'),'intro'=>$intro];
            query('INSERT INTO commercial_settings(id,settings_json) VALUES(1,?) ON DUPLICATE KEY UPDATE settings_json=VALUES(settings_json)',[json_encode($s,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]);audit('commercial_settings','commercial');ad_back('settings');
        case 'commercial_advertiser':
            $name=text_input('name',150);$legal=text_input('legal_name',150,false);$cat=ad_choice('category',AD_CATEGORIES);$site=ad_url(text_input('website',500));$inst=text_input('instagram',150,false);
            ad_policy($name.' '.$legal.' '.$inst);
            $status=ad_choice('status',['pending','active','paused','archived']);
            if($status==='active'&&empty($_POST['policy']))throw new InputError('Confirme a revisão do anunciante.');
            $company=positive_id($_POST['company_id']??0)?:null;if($company&&!scalar('SELECT COUNT(*) FROM companies WHERE id=?',[$company]))throw new InputError('Empresa inexistente.');
            $values=[$company,$name,$legal,text_input('cnpj',20,false),text_input('responsible',150,false),ad_email('email'),ad_phone('phone'),ad_phone('whatsapp'),$site,$inst,$cat,text_input('city',100),text_input('notes',3000,false),$status];$logo=ad_file('logo',800);
            db()->beginTransaction();try{
                if($id){ad_record('commercial_advertisers',$id);query('UPDATE commercial_advertisers SET company_id=?,name=?,legal_name=?,cnpj=?,responsible=?,email=?,phone=?,whatsapp=?,website=?,instagram=?,category=?,city=?,notes=?,status=?,logo=COALESCE(?,logo) WHERE id=?',[...$values,$logo,$id]);query("UPDATE commercial_campaigns SET status='review',approved_at=NULL,approved_by=NULL WHERE advertiser_id=? AND status IN ('active','scheduled','payment','paused','review')",[$id]);}
                else{query('INSERT INTO commercial_advertisers(company_id,name,legal_name,cnpj,responsible,email,phone,whatsapp,website,instagram,category,city,notes,status,logo) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',[...$values,$logo]);$id=(int)db()->lastInsertId();}
                audit('commercial_advertiser','advertiser',$id);db()->commit();
            }catch(Throwable $x){if(db()->inTransaction())db()->rollBack();throw $x;}ad_back('advertisers');
        case 'commercial_plan':
            $name=text_input('name');$desc=text_input('description',2000);ad_policy($name.' '.$desc);$pos=ad_positions_input();if(!$pos)throw new InputError('Selecione pelo menos uma posição.');
            $v=[$name,$desc,ad_money('price')/100,ad_int('duration_days',1,365),implode(',',$pos),ad_int('frequency',1,20),ad_int('priority',0,100),ad_int('max_campaigns',1,50),(int)!empty($_POST['highlight']),ad_choice('status',['draft','public','archived'])];
            if($id){ad_record('commercial_plans',$id);query('UPDATE commercial_plans SET name=?,description=?,price=?,duration_days=?,positions=?,frequency=?,priority=?,max_campaigns=?,highlight=?,status=? WHERE id=?',[...$v,$id]);}
            else{query('INSERT INTO commercial_plans(name,description,price,duration_days,positions,frequency,priority,max_campaigns,highlight,status) VALUES(?,?,?,?,?,?,?,?,?,?)',$v);$id=(int)db()->lastInsertId();}audit('commercial_plan','plan',$id);ad_back('plans');
        case 'commercial_seed':
            if(scalar('SELECT COUNT(*) FROM commercial_plans'))throw new InputError('Já existem planos. Edite-os individualmente.');
            foreach([['Essencial',49.90],['Local',99.90],['Destaque',149.90],['Parceiro',249.90],['Institucional',499.90]] as [$name,$price])query("INSERT INTO commercial_plans(name,description,price,positions,status) VALUES(?,?,?,'home_inline','draft')",[$name,'Sugestão inicial sujeita a revisão de preço e posições.',$price]);
            audit('commercial_seed','plan');ad_back('plans');
        case 'commercial_campaign':
            $a=ad_record('commercial_advertisers',positive_id($_POST['advertiser_id']??0));$plan=positive_id($_POST['plan_id']??0)?:null;$fair=positive_id($_POST['fair_id']??0)?:null;
            $pos=ad_positions_input();if(!$pos)throw new InputError('Selecione as posições.');
            if(in_array('fair',$pos,true)){ad_record('fairs',$fair??0);}else $fair=null;
            $start=ad_date('starts_at',true);$end=ad_date('ends_at',true);if($end<=$start)throw new InputError('Término deve ser posterior ao início.');
            $title=text_input('title',150);$desc=text_input('description',600,false);$alt=text_input('alt_text',180);$cta=text_input('cta',60);ad_policy($title.' '.$desc.' '.$alt.' '.$cta);
            $url=ad_url(text_input('target_url',500),$a['website']);
            $priority=ad_int('priority',0,100);$frequency=ad_int('frequency',1,20);
            if($plan){$p=ad_record('commercial_plans',$plan);if(array_diff($pos,explode(',',$p['positions']))||$frequency>$p['frequency']||$priority>$p['priority']||strtotime($end)-strtotime($start)>86400*(int)$p['duration_days'])throw new InputError('A campanha excede o plano vinculado.');if(scalar("SELECT COUNT(*) FROM commercial_campaigns WHERE advertiser_id=? AND plan_id=? AND id<>? AND status NOT IN ('closed','archived','expired','rejected') AND starts_at<? AND ends_at>?",[$a['id'],$plan,$id,$end,$start])>=(int)$p['max_campaigns'])throw new InputError('Limite de campanhas simultâneas do plano atingido.');}
            $v=[$a['id'],$plan,$fair,$title,$desc,$alt,$cta,$url,$start,$end,$priority,ad_int('weight',1,100),(int)!empty($_POST['exclusive']),$frequency,ad_int('impression_cap',0,100000000)?:null,ad_int('click_cap',0,100000000)?:null,text_input('notes',3000,false)];
            $desktop=ad_file('desktop_image',1600);$mobile=ad_file('mobile_image',1000);
            db()->beginTransaction();try{
                if($id){$old=ad_record('commercial_campaigns',$id);if(!$desktop&&!$old['desktop_image'])throw new InputError('Envie a imagem principal.');query("UPDATE commercial_campaigns SET advertiser_id=?,plan_id=?,fair_id=?,title=?,description=?,alt_text=?,cta=?,target_url=?,starts_at=?,ends_at=?,priority=?,weight=?,exclusive=?,frequency=?,impression_cap=?,click_cap=?,notes=?,desktop_image=COALESCE(?,desktop_image),mobile_image=COALESCE(?,mobile_image),status='review',approved_at=NULL,approved_by=NULL WHERE id=?",[...$v,$desktop,$mobile,$id]);}
                else{if(!$desktop)throw new InputError('Envie a imagem principal.');query("INSERT INTO commercial_campaigns(advertiser_id,plan_id,fair_id,title,description,alt_text,cta,target_url,starts_at,ends_at,priority,weight,exclusive,frequency,impression_cap,click_cap,notes,desktop_image,mobile_image,status) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,'draft')",[...$v,$desktop,$mobile]);$id=(int)db()->lastInsertId();}
                query('DELETE FROM commercial_campaign_positions WHERE campaign_id=?',[$id]);foreach($pos as $position)query('INSERT INTO commercial_campaign_positions(campaign_id,position) VALUES(?,?)',[$id,$position]);
                audit('commercial_campaign','campaign',$id);db()->commit();
            }catch(Throwable $x){if(db()->inTransaction())db()->rollBack();throw $x;}ad_back('campaigns');
        case 'commercial_review':
            $status=ad_choice('status',['review','payment','scheduled','active','paused','closed','rejected','archived']);
            db()->beginTransaction();try{
                $c=one('SELECT * FROM commercial_campaigns WHERE id=? FOR UPDATE',[$id]);if(!$c)throw new InputError('Campanha inexistente.');
                if(in_array($status,['scheduled','active'],true)){
                    $a=ad_record('commercial_advertisers',(int)$c['advertiser_id']);$k=one('SELECT payment_status FROM commercial_contracts WHERE campaign_id=?',[$id]);
                    if(empty($_POST['policy'])||$a['status']!=='active'||!in_array($a['category'],AD_CATEGORIES,true)||!$c['desktop_image']||strtotime($c['ends_at'])<=time()||!in_array($k['payment_status']??'',['paid','courtesy'],true))throw new InputError('Revisão de conteúdo, anunciante ativo, período válido e pagamento ou cortesia são obrigatórios.');
                    ad_url($c['target_url'],$a['website']);ad_policy($c['title'].' '.$c['description'].' '.$c['alt_text'].' '.$c['cta']);
                    $status=strtotime($c['starts_at'])>time()?'scheduled':'active';
                    query('UPDATE commercial_campaigns SET status=?,approved_at=NOW(),approved_by=? WHERE id=?',[$status,$user['id'],$id]);
                }else query('UPDATE commercial_campaigns SET status=?,approved_at=NULL,approved_by=NULL WHERE id=?',[$status,$id]);
                audit('commercial_review','campaign',$id,$status);db()->commit();
            }catch(Throwable $x){if(db()->inTransaction())db()->rollBack();throw $x;}ad_back('campaigns');
        case 'commercial_contract':
            $campaign=positive_id($_POST['campaign_id']??0);ad_record('commercial_campaigns',$campaign);$value=ad_money('contracted');$discount=ad_money('discount');if($discount>$value)throw new InputError('Desconto não pode exceder o contratado.');
            $date=ad_date('contracted_at');$due=ad_date('due_at');if($due<$date)throw new InputError('Vencimento inválido.');
            $status=ad_choice('payment_status',['pending','paid','cancelled','courtesy']);$paid=$status==='paid'?ad_date('paid_at'):null;if($paid&&($paid<$date||$paid>date('Y-m-d')))throw new InputError('Data de pagamento inválida.');
            $final=$status==='courtesy'?0:$value-$discount;if($status==='courtesy')$discount=$value;
            db()->beginTransaction();try{
                one('SELECT id FROM commercial_campaigns WHERE id=? FOR UPDATE',[$campaign]);
                query('INSERT INTO commercial_contracts(campaign_id,contracted,discount,final_value,contracted_at,due_at,paid_at,payment_status,notes) VALUES(?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE contracted=VALUES(contracted),discount=VALUES(discount),final_value=VALUES(final_value),contracted_at=VALUES(contracted_at),due_at=VALUES(due_at),paid_at=VALUES(paid_at),payment_status=VALUES(payment_status),notes=VALUES(notes)',[$campaign,$value/100,$discount/100,$final/100,$date,$due,$paid,$status,text_input('notes',3000,false)]);
                if(!in_array($status,['paid','courtesy'],true))query("UPDATE commercial_campaigns SET status='payment',approved_at=NULL,approved_by=NULL WHERE id=? AND status IN ('active','scheduled')",[$campaign]);
                audit('commercial_contract','campaign',$campaign,$status);db()->commit();
            }catch(Throwable $x){if(db()->inTransaction())db()->rollBack();throw $x;}ad_back('finance');
        case 'commercial_lead_update':
            ad_record('commercial_leads',$id);$status=ad_choice('status',array_keys(AD_LEAD_STATES));$notes=text_input('notes',3000,false);
            db()->beginTransaction();try{query('UPDATE commercial_leads SET status=?,notes=? WHERE id=?',[$status,$notes,$id]);query('INSERT INTO commercial_lead_history(lead_id,status,note) VALUES(?,?,?)',[$id,$status,$notes]);audit('commercial_lead_update','lead',$id,$status);db()->commit();}catch(Throwable $x){if(db()->inTransaction())db()->rollBack();throw $x;}ad_back('leads');
        case 'commercial_backup':
            $note=text_input('notes',180);if(empty($_POST['confirmed']))throw new InputError('Confirme que verificou o backup.');
            query("INSERT INTO service_health(service,last_run,state,detail) VALUES('backup_manual',NOW(),'reported',?) ON DUPLICATE KEY UPDATE last_run=NOW(),state='reported',detail=VALUES(detail)",[$note]);audit('commercial_backup','service');ad_back('health');
        default:throw new InputError('Ação não reconhecida.');
    }
}

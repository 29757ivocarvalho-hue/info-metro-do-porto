<?php // Funções das escalas. Incluir DEPOIS de inc.php.
date_default_timezone_set('Europe/Lisbon');
// Janela de início possível de cada turno, em minutos desde as 00:00 (ex.: 330 = 05:30)
const JANELAS=['Manhã'=>[330,540],'Tarde'=>[720,900],'Noite'=>[1260,1380]];
const DIAS_PT=['Segunda','Terça','Quarta','Quinta','Sexta','Sábado','Domingo'];
function segunda($offset=0){ return (new DateTime('monday this week'))->modify(($offset*7).' days')->format('Y-m-d'); }
function hora_sql($min){ $min%=1440; return sprintf('%02d:%02d:00',intdiv($min,60),$min%60); }
// Cria uma semana aleatória: 2 folgas e 5 serviços de 8h, com linha e hora de início sorteadas.
function gerar_semana($mid,$turno,$linhaHab,$segunda){
 $j=JANELAS[$turno]??JANELAS['Manhã']; $L=['A','B','C','D','E','F']; $folgas=[];
 while(count($folgas)<2) $folgas[random_int(0,6)]=true;
 for($i=0;$i<7;$i++){ if(isset($folgas[$i])) continue;
  $data=(new DateTime($segunda))->modify("+$i days")->format('Y-m-d');
  $linha=random_int(1,100)<=50?$linhaHab:$L[random_int(0,5)];   // 50% linha habitual, 50% sorteada
  $ini=random_int(intdiv($j[0],15),intdiv($j[1],15))*15;         // início em múltiplos de 15 min
  q("INSERT IGNORE INTO escalas(maquinista_id,data,linha,inicio,fim) VALUES(?,?,?,?,?)",'issss',$mid,$data,$linha,hora_sql($ini),hora_sql($ini+480));
 }}
// Só gera se a semana ainda não tem escala (por isso a escala não muda ao recarregar a página).
function garantir_semana($mid, $seg, $permitir)
{
    if (!$permitir) {
        return;
    }
    global $db;
    $db->beginTransaction();
    try {
        $driver = rows(q('SELECT id,turno,linha,estado FROM maquinistas WHERE id=? FOR UPDATE', 'i', $mid))[0] ?? null;
        if ($driver) {
            garantir_semana_bloqueada($driver, $seg);
        }
        $db->commit();
    } catch (Throwable $error) {
        $db->rollBack();
        throw $error;
    }
}

function garantir_semana_bloqueada(array $driver, string $start): void
{
    if ($driver['estado'] !== 'Ativo') {
        return;
    }
    $exists = rows(q('SELECT 1 FROM escalas WHERE maquinista_id=? AND data BETWEEN ? AND DATE_ADD(?,INTERVAL 6 DAY) LIMIT 1',
        'iss', $driver['id'], $start, $start));
    if (!$exists) {
        gerar_semana($driver['id'], $driver['turno'], $driver['linha'], $start);
    }
}
// Um serviço conta como cumprido se o maquinista registou pelo menos uma operação nesse dia e nessa linha.
function estado_servico($data,$regs){ $h=date('Y-m-d'); if($regs>0) return 'Cumprido'; if($data<$h) return 'Não cumprido'; if($data===$h) return 'Hoje'; return 'Pendente'; }
const CLASSE_ESTADO=['Cumprido'=>'cumprido','Não cumprido'=>'falhado','Hoje'=>'hoje','Pendente'=>'pendente','Folga'=>'folga'];
function horario($r){ return substr($r['inicio'],0,5).' → '.substr($r['fim'],0,5).($r['fim']<$r['inicio']?' (+1 dia)':''); }

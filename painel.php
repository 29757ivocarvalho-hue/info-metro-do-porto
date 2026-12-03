<?php require 'inc.php'; require 'roles.php'; require 'escalas_lib.php'; need();
if(eh_admin()){ header('Location: dashboard.php'); exit; }
$uid=(int)$_SESSION['uid'];
$m=rows(q("SELECT m.id,m.nome,m.numero,m.linha,m.turno,m.estado FROM users u JOIN maquinistas m ON m.id=u.maquinista_id WHERE u.id=?",'i',$uid))[0]??null;
$off=max(-4,min(4,(int) filter_input(INPUT_GET,'sem',FILTER_VALIDATE_INT))); $seg=segunda($off); $hoje=date('Y-m-d');
head('O meu painel'); echo '<link rel="stylesheet" href="css/escala.css"><link rel="stylesheet" href="css/chat.css">';
if(!$m){ echo '<p class="err card">Esta conta não está ligada a nenhum maquinista.</p>'; require __DIR__.'/chat_widget.php'; foot(); exit; }
echo '<h2>Olá, '.e($m['nome']).'</h2><p>Nº '.e($m['numero']).' · Turno '.e($m['turno']).' · Linha habitual '.e($m['linha']).'</p>';
if($m['estado']!=='Ativo'){ echo '<p class="card">Estado atual: <b>'.e($m['estado']).'</b>. Não tens escala atribuída.</p>'; }
else{
 garantir_semana($m['id'],$seg,$off>=0);
 $s=rows(q("SELECT e.*,(SELECT COUNT(*) FROM operacoes o WHERE o.user_id=? AND DATE(o.created_at)=e.data AND o.linha=e.linha) regs FROM escalas e WHERE e.maquinista_id=? AND e.data BETWEEN ? AND DATE_ADD(?,INTERVAL 6 DAY) ORDER BY e.data",'iiss',$uid,$m['id'],$seg,$seg));
 $por=[]; foreach($s as $r) $por[$r['data']]=$r;
 $cump=$falh=0; $tab='';
 for($i=0;$i<7;$i++){ $d=(new DateTime($seg))->modify("+$i days")->format('Y-m-d'); $r=$por[$d]??null;
  if($r){ $st=estado_servico($d,(int)$r['regs']); if($st==='Cumprido')$cump++; if($st==='Não cumprido')$falh++; $lin='<span class="l l'.e($r['linha']).'">'.e($r['linha']).'</span>'; $hor=e(horario($r)); }
  else{ $st='Folga'; $lin='—'; $hor='—'; }
  $tab.='<tr><td>'.DIAS_PT[$i].'</td><td>'.date('d/m',strtotime($d)).'</td><td>'.$lin.'</td><td>'.$hor.'</td><td><span class="esc-tag st-'.CLASSE_ESTADO[$st].'">'.e($st).'</span></td></tr>'; }
 echo '<div class="esc-nav"><a class="btn" href="painel.php?sem='.($off-1).'">← Semana anterior</a><a class="btn" href="painel.php">Esta semana</a><a class="btn" href="painel.php?sem='.($off+1).'">Semana seguinte →</a></div>';
 if($off===0 && isset($por[$hoje])){ $r=$por[$hoje]; $fd=$r['fim']<$r['inicio']?date('Y-m-d',strtotime('+1 day')):$hoje;
  echo '<div class="card esc-hoje" id="hoje" data-ini="'.$hoje.'T'.e($r['inicio']).'" data-fim="'.$fd.'T'.e($r['fim']).'"><small>O teu serviço de hoje</small><div class="esc-linha">Linha '.e($r['linha']).' · '.e(horario($r)).'</div><div id="hoje-estado"></div></div>'; }
 elseif($off===0) echo '<div class="card esc-hoje"><small>Hoje</small><div class="esc-linha">Folga</div></div>';
 if($por){
  echo '<div class="esc-kpis"><div class="card"><b>'.count($por).'</b>Serviços na semana</div><div class="card"><b>'.$cump.'</b>Cumpridos</div><div class="card"><b>'.$falh.'</b>Não cumpridos</div><div class="card"><b>'.(7-count($por)).'</b>Folgas</div></div>';
  echo '<h3>Semana de '.date('d/m',strtotime($seg)).' a '.date('d/m/Y',strtotime($seg.' +6 days')).'</h3><div class="scroll"><table class="esc-table"><tr><th>Dia</th><th>Data</th><th>Linha</th><th>Horário</th><th>Estado</th></tr>'.$tab.'</table></div>';
  echo '<p><small>Um serviço fica “Cumprido” quando registas pelo menos uma operação nesse dia e nessa linha.</small></p>'; }
 else echo '<p class="card">Sem escala para esta semana.</p>';
}
echo '<p><a class="btn" href="historico.php">O meu histórico e registo de operações</a> <form method="post" action="logout.php" style="display:inline">'.csrf().'<button>Terminar sessão</button></form></p>';
echo '<script src="js/escala.js"></script>'; require __DIR__.'/chat_widget.php'; foot();

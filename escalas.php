<?php require 'inc.php'; require 'roles.php'; require 'escalas_lib.php'; exigir_admin(); check();
$off=max(-4,min(4,(int) filter_input(INPUT_GET,'sem',FILTER_VALIDATE_INT))); $seg=segunda($off); $msg='';
if($_SERVER['REQUEST_METHOD']==='POST' && $off>=0){
 $acao=$_POST['acao']??'';
 if ($acao === 'gerar' || $acao === 'regenerar') {
  $db->beginTransaction();
  try {
   $drivers = rows(q("SELECT id,turno,linha,estado FROM maquinistas ORDER BY id FOR UPDATE"));
   if ($acao === 'regenerar') {
    q("DELETE FROM escalas WHERE data BETWEEN ? AND DATE_ADD(?,INTERVAL 6 DAY)",'ss',$seg,$seg);
   }
   foreach ($drivers as $driver) {
    garantir_semana_bloqueada($driver, $seg);
   }
   logit(($acao==='gerar'?'Escalas geradas':'Escalas regeneradas')." (semana de $seg)");
   $db->commit();
   $msg = 'Escalas atualizadas.';
  } catch (Throwable $error) {
   $db->rollBack();
   throw $error;
  }
 } }
$dados=rows(q("SELECT m.id,m.nome,m.numero,m.turno,e.data,e.linha,e.inicio,e.fim,
 (SELECT COUNT(*) FROM operacoes o WHERE o.user_id=u.id AND DATE(o.created_at)=e.data AND o.linha=e.linha) regs
 FROM maquinistas m LEFT JOIN users u ON u.maquinista_id=m.id
 LEFT JOIN escalas e ON e.maquinista_id=m.id AND e.data BETWEEN ? AND DATE_ADD(?,INTERVAL 6 DAY)
 WHERE m.estado='Ativo' ORDER BY m.nome,e.data",'ss',$seg,$seg));
$g=[]; foreach($dados as $r){ $g[$r['id']]['n']=$r['nome'].' ('.$r['numero'].') · '.$r['turno']; if($r['data']) $g[$r['id']]['d'][$r['data']]=$r; }
head('Escalas'); echo '<link rel="stylesheet" href="css/escala.css">'; ?>
<h2>Escalas dos maquinistas</h2><?= $msg?'<p class="ok">'.e($msg).'</p>':'' ?>
<div class="esc-nav"><a class="btn" href="escalas.php?sem=<?= $off-1 ?>">← Anterior</a><a class="btn" href="escalas.php">Esta semana</a><a class="btn" href="escalas.php?sem=<?= $off+1 ?>">Seguinte →</a>
<a class="btn" href="dashboard.php">Dashboard</a></div>
<h3>Semana de <?= date('d/m',strtotime($seg)) ?> a <?= date('d/m/Y',strtotime($seg.' +6 days')) ?></h3>
<?php if($off>=0): ?><form method="post" action="escalas.php?sem=<?= $off ?>" class="esc-nav"><?= csrf() ?>
<button name="acao" value="gerar">Gerar escalas em falta</button>
<button name="acao" value="regenerar" class="danger" data-confirm="Apagar e sortear de novo a escala de TODOS nesta semana?">Sortear tudo de novo</button></form><?php endif; ?>
<div class="scroll"><table class="esc-table esc-grid"><tr><th>Maquinista</th><?php for($i=0;$i<7;$i++) echo '<th>'.substr(DIAS_PT[$i],0,3).' '.date('d/m',strtotime("$seg +$i days")).'</th>'; ?></tr>
<?php foreach($g as $x){ echo '<tr><td style="text-align:left">'.e($x['n']).'</td>';
 for($i=0;$i<7;$i++){ $d=date('Y-m-d',strtotime("$seg +$i days")); $r=$x['d'][$d]??null;
  if($r){ $st=estado_servico($d,(int)$r['regs']); echo '<td class="c-'.CLASSE_ESTADO[$st].'"><b>'.e($r['linha']).'</b> '.e(horario($r)).'</td>'; }
  else echo '<td class="'.(!empty($x['d'])?'c-folga':'').'">'.(!empty($x['d'])?'Folga':'—').'</td>'; }
 echo '</tr>'; } ?></table></div>
<p><small>Verde = cumprido · Vermelho = não cumprido · Azul = hoje · Amarelo = por cumprir. “—” = ainda sem escala.</small></p>
<?php foot();

<?php require 'inc.php'; require 'roles.php'; need(); check();
if(eh_admin()){ header('Location: operacoes.php'); exit; }
$PODE_REGISTAR = !empty(metro_current_user()['maquinista_id']);
$uid=(int)$_SESSION['uid']; $err='';
$T=['Início de turno','Fim de turno','Paragem em estação','Atraso','Avaria','Incidente','Manutenção','Outro']; $L=['A','B','C','D','E','F'];
if($PODE_REGISTAR && $_SERVER['REQUEST_METHOD']==='POST'){
 $tp=$_POST['tipo']??''; $ln=$_POST['linha']??''; $d=trim(metro_string($_POST['descricao']??null));
 if(!in_array($tp,$T,true)||!in_array($ln,$L,true)) $err='Dados inválidos.';
 elseif(mb_strlen($d)<10||mb_strlen($d)>500) $err='A descrição é obrigatória (10 a 500 caracteres).';
 else{ q("INSERT INTO operacoes(user_id,nome,linha,tipo,descricao) VALUES(?,?,?,?,?)",'issss',$uid,$_SESSION['nome']??'',$ln,$tp,$d);
  logit("Operação registada: $tp (linha $ln)"); avisar_admins(($_SESSION['nome']??'Maquinista')." · Linha $ln · $tp: ".mb_substr($d,0,120));
  $_SESSION['flash']='Operação registada.'; header('Location: historico.php'); exit; } }
$flash=$_SESSION['flash']??''; unset($_SESSION['flash']);
$p=rows(q("SELECT m.numero,m.linha,m.turno,m.estado FROM users u JOIN maquinistas m ON m.id=u.maquinista_id WHERE u.id=?",'i',$uid))[0]??null;
$res=rows(q("SELECT linha,COUNT(*) total,MAX(created_at) ultimo FROM operacoes WHERE user_id=? GROUP BY linha ORDER BY linha",'i',$uid));
$h=rows(q("SELECT * FROM operacoes WHERE user_id=? ORDER BY id DESC LIMIT 200",'i',$uid));
head('O meu histórico'); ?>
<p><a class="btn" href="painel.php">← O meu painel e escala</a></p><h2>O meu histórico</h2>
<?= $err?'<p class="err">'.e($err).'</p>':'' ?><?= $flash?'<p class="ok">'.e($flash).'</p>':'' ?>
<?php if($p): ?><div class="card"><b>Nº <?= e($p['numero']) ?></b> · Linha habitual <?= e($p['linha']) ?> · Turno <?= e($p['turno']) ?> · <?= e($p['estado']) ?></div><?php endif; ?>
<h3>Linhas em que trabalhei</h3>
<div class="scroll"><table><tr><th>Linha</th><th>Registos</th><th>Último registo</th></tr>
<?php foreach($res as $r) echo '<tr><td><span class="l l'.e($r['linha']).'">'.e($r['linha']).'</span></td><td>'.(int)$r['total'].'</td><td>'.e($r['ultimo']).'</td></tr>'; if(!$res) echo '<tr><td colspan="3">Ainda sem registos.</td></tr>'; ?></table></div>
<?php if($PODE_REGISTAR): ?>
<form method="post" class="card"><h3>Registar operação</h3><?= csrf() ?><div class="grid">
<label>Tipo<select name="tipo"><?php foreach($T as $x) echo "<option>$x</option>"; ?></select></label>
<label>Linha<select name="linha"><?php foreach($L as $x) echo "<option>$x</option>"; ?></select></label></div>
<label>O que fiz / aconteceu<textarea name="descricao" rows="3" minlength="10" maxlength="500" required></textarea></label><button>Registar e avisar o admin</button></form>
<?php endif; ?>
<h3>Histórico completo</h3>
<div class="scroll"><table><tr><th>Data</th><th>Linha</th><th>Tipo</th><th>Descrição</th></tr>
<?php foreach($h as $o) echo '<tr><td>'.e($o['created_at']).'</td><td>'.e($o['linha']).'</td><td>'.e($o['tipo']).'</td><td>'.e($o['descricao']).'</td></tr>'; ?></table></div>
<p><form method="post" action="logout.php" style="display:inline"><?= csrf() ?><button>Terminar sessão</button></form></p>
<?php foot();

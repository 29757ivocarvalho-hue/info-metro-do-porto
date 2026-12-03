<?php require 'inc.php'; require 'roles.php'; exigir_admin(); check();
if($_SERVER['REQUEST_METHOD']==='POST'){ q("UPDATE notificacoes SET lida=1 WHERE user_id=?",'i',$_SESSION['uid']); header('Location: notificacoes.php'); exit; }
$n=rows(q("SELECT * FROM notificacoes WHERE user_id=? ORDER BY id DESC LIMIT 50",'i',$_SESSION['uid'])); head('Notificações'); ?>
<h2>Notificações</h2><form method="post"><?= csrf() ?><button>Marcar todas como lidas</button></form>
<?php foreach($n as $x) echo '<div class="card '.($x['lida']?'':'new').'">'.e($x['mensagem']).' <small>'.e($x['created_at']).'</small></div>'; foot();

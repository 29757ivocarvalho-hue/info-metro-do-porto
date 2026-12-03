<?php require 'inc.php'; require 'roles.php'; exigir_admin();
$a=rows(q("SELECT a.*,u.nome FROM atividade a LEFT JOIN users u ON u.id=a.user_id ORDER BY a.id DESC LIMIT 100")); head('Atividade'); ?>
<h2>Registo de atividade</h2><div class="scroll"><table><tr><th>Data</th><th>Utilizador</th><th>Ação</th><th>IP</th></tr>
<?php foreach($a as $x) echo '<tr><td>'.e($x['created_at']).'</td><td>'.e($x['nome']??'—').'</td><td>'.e($x['acao']).'</td><td>'.e($x['ip']).'</td></tr>'; ?></table></div><?php foot();

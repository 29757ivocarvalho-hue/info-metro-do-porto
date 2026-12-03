<?php require 'inc.php'; require 'roles.php'; exigir_admin();
$T=['Início de turno','Fim de turno','Paragem em estação','Atraso','Avaria','Incidente','Manutenção','Outro']; $L=['A','B','C','D','E','F'];
$fl = in_array($_GET['linha'] ?? '', $L, true) ? $_GET['linha'] : '';
$ft = in_array($_GET['tipo'] ?? '', $T, true) ? $_GET['tipo'] : '';
$ops=rows(q("SELECT * FROM operacoes WHERE (?='' OR linha=?) AND (?='' OR tipo=?) ORDER BY id DESC LIMIT 200",'ssss',$fl,$fl,$ft,$ft));
head('Operações'); ?>
<h2>Operações dos maquinistas (atualiza sozinho)</h2>
<form class="bar"><select name="linha"><option value="">Todas as linhas</option><?php foreach($L as $x) echo '<option'.($fl===$x?' selected':'').">$x</option>"; ?></select>
<select name="tipo"><option value="">Todos os tipos</option><?php foreach($T as $x) echo '<option'.($ft===$x?' selected':'').">$x</option>"; ?></select><button>Filtrar</button></form>
<script nonce="<?= e(metro_nonce()) ?>">setTimeout(()=>location.reload(),20000)</script>
<div class="scroll"><table><tr><th>Data</th><th>Maquinista</th><th>Linha</th><th>Tipo</th><th>Descrição</th></tr>
<?php foreach($ops as $o) echo '<tr><td>'.e($o['created_at']).'</td><td>'.e($o['nome']).'</td><td>'.e($o['linha']).'</td><td>'.e($o['tipo']).'</td><td>'.e($o['descricao']).'</td></tr>'; ?></table></div>
<?php foot();

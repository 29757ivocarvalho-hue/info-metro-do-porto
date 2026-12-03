<?php
require __DIR__ . '/inc.php';
require __DIR__ . '/roles.php';
require __DIR__ . '/private_uploads.php';
exigir_admin();
check();

$L = ['A','B','C','D','E','F'];
$T = ['Manhã','Tarde','Noite'];
$S = ['Ativo','Férias','Baixa'];
$err = '';
$editId = metro_id($_GET['edit'] ?? null);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = metro_string($_POST['acao'] ?? null);
    $id = metro_id($_POST['id'] ?? null);
    $name = trim(metro_string($_POST['nome'] ?? null));
    $number = trim(metro_string($_POST['numero'] ?? null));
    $line = metro_string($_POST['linha'] ?? null);
    $shift = metro_string($_POST['turno'] ?? null);
    $state = metro_string($_POST['estado'] ?? null);
    $password = metro_string($_POST['password'] ?? null);
    $newFile = null;
    $oldFile = null;
    if ($action === 'edit') {
        $editId = $id;
    }
    try {
        if (!in_array($action, ['add', 'edit', 'del'], true) || ($action !== 'add' && !$id)) {
            throw new InvalidArgumentException('Pedido inválido.');
        }
        if ($action !== 'del') {
            if (mb_strlen($name) < 2 || mb_strlen($name) > 80 || !preg_match('/^[0-9]{1,10}$/D', $number)
                || !in_array($line, $L, true) || !in_array($shift, $T, true) || !in_array($state, $S, true)) {
                throw new InvalidArgumentException('Confirma o nome, número mecanográfico, linha, turno e estado.');
            }
            if (($action === 'add' || ($_POST['password'] ?? '') !== '') && !metro_valid_password($password)) {
                throw new InvalidArgumentException('Introduz uma palavra-passe válida com pelo menos 8 caracteres.');
            }
            $upload = $_FILES['ficheiro'] ?? null;
            $newFile = metro_store_upload($upload);
        }
        $passwordHash = $password === '' ? null : password_hash($password, metro_password_algo());
        $db->beginTransaction();
        try {
            if ($action !== 'add') {
                $driver = rows(q('SELECT nome,ficheiro FROM maquinistas WHERE id=? FOR UPDATE', 'i', $id))[0] ?? null;
                if (!$driver) {
                    throw new InvalidArgumentException('Maquinista não encontrado.');
                }
                // Protege contas de outros perfis associadas ao registo.
                if (rows(q("SELECT id FROM users WHERE maquinista_id=? AND role<>'maquinista' FOR UPDATE", 'i', $id))) {
                    throw new InvalidArgumentException('Há uma conta com outro perfil associada a este maquinista.');
                }
                $oldFile = $driver['ficheiro'];
            }
            if ($action === 'del') {
                q("DELETE FROM users WHERE maquinista_id=? AND role='maquinista'", 'i', $id);
                q('DELETE FROM maquinistas WHERE id=?', 'i', $id);
                logit('Maquinista #' . $id . ' apagado');
                $message = 'Maquinista apagado (e a conta de login também).';
            } elseif ($action === 'add') {
                q('INSERT INTO maquinistas(nome,numero,linha,turno,estado,ficheiro) VALUES(?,?,?,?,?,?)',
                    'ssssss', $name, $number, $line, $shift, $state, $newFile);
                $id = (int) $db->lastInsertId();
                q("INSERT INTO users(nome,email,password_hash,role,maquinista_id) VALUES(?,?,?,'maquinista',?)",
                    'sssi', $name, "maq$number@metro.pt", $passwordHash, $id);
                logit('Maquinista #' . $id . ' criado');
                avisar_admins('Novo maquinista registado: ' . $name);
                $message = "Maquinista criado. Login: maq$number@metro.pt";
            } else {
                q('UPDATE maquinistas SET nome=?,numero=?,linha=?,turno=?,estado=?,ficheiro=COALESCE(?,ficheiro) WHERE id=?',
                    'ssssssi', $name, $number, $line, $shift, $state, $newFile, $id);
                $account = rows(q("SELECT id FROM users WHERE maquinista_id=? AND role='maquinista' ORDER BY id LIMIT 1 FOR UPDATE",
                    'i', $id))[0] ?? null;
                if ($account) {
                    q('UPDATE users SET nome=?,email=?,password_hash=COALESCE(?,password_hash) WHERE id=?',
                        'sssi', $name, "maq$number@metro.pt", $passwordHash, $account['id']);
                    if ($passwordHash !== null) {
                        q('DELETE FROM password_resets WHERE user_id=?', 'i', $account['id']);
                    }
                } elseif ($passwordHash !== null) {
                    q("INSERT INTO users(nome,email,password_hash,role,maquinista_id) VALUES(?,?,?,'maquinista',?)",
                        'sssi', $name, "maq$number@metro.pt", $passwordHash, $id);
                }
                logit('Maquinista #' . $id . ' atualizado');
                $message = 'Maquinista atualizado.';
            }
            $db->commit();
        } catch (Throwable $error) {
            $db->rollBack();
            throw $error;
        }
        if ($action === 'del' || $newFile !== null) {
            metro_delete_upload($oldFile);
        }
        $_SESSION['flash'] = $message;
        header('Location: maquinistas.php');
        exit;
    } catch (InvalidArgumentException $error) {
        metro_delete_upload($newFile);
        $err = $error->getMessage();
    } catch (Throwable $error) {
        metro_delete_upload($newFile);
        error_log('Maquinistas: alteração de registo falhou [' . (int) $error->getCode() . '].');
        $err = $error instanceof PDOException && (int) ($error->errorInfo[1] ?? 0) === 1062
            ? 'Esse número mecanográfico ou email já existe.'
            : 'Não foi possível guardar a alteração.';
    }
}
$flash=$_SESSION['flash']??''; unset($_SESSION['flash']);
$ed=null; if($editId){ $r=rows(q("SELECT * FROM maquinistas WHERE id=?",'i',$editId)); $ed=$r[0]??null; }
$v=fn($k,$d='')=>e(metro_string($_POST[$k]??($ed[$k]??$d)));
$s=mb_substr(trim(metro_string($_GET['q']??null)),0,80); $like="%$s%";
$list=rows(q("SELECT m.*,u.email FROM maquinistas m LEFT JOIN users u ON u.maquinista_id=m.id WHERE m.nome LIKE ? OR m.numero LIKE ? ORDER BY m.nome",'ss',$like,$like));
$sel=fn($val,$cur)=>$val===$cur?' selected':'';
head('Maquinistas'); ?>
<h2>Maquinistas <small>(<?= count($list) ?>)</small></h2>
<?= $err?'<p class="err">'.e($err).'</p>':'' ?><?= $flash?'<p class="ok">'.e($flash).'</p>':'' ?>
<form method="post" enctype="multipart/form-data" class="card grid"><?= csrf() ?>
<input type="hidden" name="acao" value="<?= $ed?'edit':'add' ?>"><?= $ed?'<input type="hidden" name="id" value="'.(int)$ed['id'].'">':'' ?>
<h3 style="grid-column:1/-1;margin:0"><?= $ed?'Editar maquinista #'.e($ed['numero']):'Adicionar maquinista' ?></h3>
<label>Nome<input name="nome" required maxlength="80" value="<?= $v('nome') ?>"></label>
<label>Nº mecanográfico<input name="numero" required pattern="\d{1,10}" value="<?= $v('numero') ?>"></label>
<label>Linha<select name="linha"><?php $c=$_POST['linha']??($ed['linha']??''); foreach($L as $x) echo "<option".$sel($x,$c).">$x</option>"; ?></select></label>
<label>Turno<select name="turno"><?php $c=$_POST['turno']??($ed['turno']??''); foreach($T as $x) echo "<option".$sel($x,$c).">$x</option>"; ?></select></label>
<label>Estado<select name="estado"><?php $c=$_POST['estado']??($ed['estado']??''); foreach($S as $x) echo "<option".$sel($x,$c).">$x</option>"; ?></select></label>
<label><?= $ed?'Nova palavra-passe (vazio = manter)':'Palavra-passe de login' ?><input type="password" name="password" minlength="8" autocomplete="new-password" <?= $ed?'':'required' ?>></label>
<label>Foto/documento<input type="file" name="ficheiro" accept=".jpg,.png,.pdf"></label>
<button><?= $ed?'Guardar alterações':'Adicionar' ?></button><?= $ed?'<a class="btn" href="maquinistas.php">Cancelar</a>':'' ?></form>
<form class="bar"><input name="q" placeholder="Pesquisar nome ou nº..." value="<?= e($s) ?>"><button>Pesquisar</button>
<a class="btn" href="export.php?t=csv"><?= metro_icon('download') ?> CSV</a><a class="btn" href="export.php?t=pdf"><?= metro_icon('download') ?> PDF</a></form>
<div class="scroll"><table><tr><th>Nº</th><th>Nome</th><th>Linha</th><th>Turno</th><th>Estado</th><th>Login</th><th>Ficheiro</th><th></th></tr>
<?php foreach($list as $m): ?><tr><td><?= e($m['numero']) ?></td><td><?= e($m['nome']) ?></td><td><?= e($m['linha']) ?></td><td><?= e($m['turno']) ?></td><td><?= e($m['estado']) ?></td>
<td><?= $m['email']?e($m['email']):'<i>sem conta</i>' ?></td>
<td><?= $m['ficheiro']?'<a href="ficheiro_maquinista.php?id='.(int)$m['id'].'">descarregar</a>':'—' ?></td>
<td style="white-space:nowrap"><a class="btn" href="maquinistas.php?edit=<?= (int)$m['id'] ?>"><?= metro_icon('edit') ?> Editar</a>
<form method="post" style="display:inline" data-confirm="Apagar este maquinista e a conta de login?"><?= csrf() ?><input type="hidden" name="acao" value="del"><input type="hidden" name="id" value="<?= (int)$m['id'] ?>"><button class="danger" type="submit" aria-label="Apagar maquinista"><?= metro_icon('trash') ?></button></form></td></tr><?php endforeach; ?></table></div>
<?php foot();

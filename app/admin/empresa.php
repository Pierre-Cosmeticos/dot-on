<?php
$titulo = 'Empresa'; $pagina = 'empresa';
$subtitulo = 'Dados fiscais que vão no cabeçalho do AFD e do AEJ (Portaria MTP 671/2021). Mantenha-os atualizados.';
require __DIR__ . '/_layout.php';

if (!in_array($user['perfil'], ['admin','rh'])) {
    echo '<div class="alert alert-erro">Só o administrador ou o RH podem ver e editar os dados da empresa.</div></main></body></html>'; exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $f = $_POST;
    db()->prepare("UPDATE dot_empresas SET
        cnpj=?, cei=?, caepf=?, cno=?, razao_social=?, nome_fantasia=?,
        endereco=?, cep=?, cidade=?, uf=?,
        cnae=?, modelo_rep=?, num_fabricacao=?, versao_layout=?
        WHERE id=?")->execute([
        $f['cnpj'], $f['cei'] ?: null, $f['caepf'] ?: null, $f['cno'] ?: null,
        $f['razao_social'], $f['nome_fantasia'] ?: null,
        $f['endereco'] ?: null, $f['cep'] ?: null, $f['cidade'] ?: null, $f['uf'] ?: null,
        $f['cnae'] ?: null, $f['modelo_rep'] ?: 'REP-P', $f['num_fabricacao'] ?: null, $f['versao_layout'] ?: '003',
        $user['empresa_id']
    ]);
    auditar($user['id'], 'empresa_atualizada', 'empresa', $user['empresa_id'], $f);
    $msg = "Dados atualizados.";
}

$stmt = db()->prepare("SELECT * FROM dot_empresas WHERE id=?");
$stmt->execute([$user['empresa_id']]);
$e = $stmt->fetch();
?>
<style>
.form-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:2px 16px}
.form-grid.rep{grid-template-columns:1fr 2fr 1fr}
.form-grid .span-2{grid-column:1/-1}
.form-grid .field input{width:100%}
.form-sec{margin:22px 0 4px;padding-top:18px;border-top:1px solid var(--border);font-size:15px;display:flex;align-items:center;gap:8px}
.form-sec + p{color:var(--muted);font-size:13px;margin-bottom:12px}
.form-sec .ic{color:var(--muted)}
.form-acoes{margin-top:8px;display:flex;gap:10px;align-items:center;flex-wrap:wrap}
.form-acoes small{color:var(--muted);font-size:13px}
@media(max-width:640px){.form-grid,.form-grid.rep{grid-template-columns:1fr}}
</style>
<?php if (!empty($msg)): ?><div class="alert alert-ok"><?= $msg ?></div><?php endif; ?>

<div class="panel">
    <h2><?= icon('empresa', 18) ?>Identificação fiscal</h2>
    <form method="post">
        <?= csrf_field() ?>
        <div class="form-grid">
            <label class="field">CNPJ
                <input name="cnpj" value="<?= htmlspecialchars($e['cnpj']) ?>" placeholder="00.000.000/0000-00" required inputmode="numeric">
            </label>
            <label class="field">CEI / NIT
                <input name="cei" value="<?= htmlspecialchars($e['cei'] ?? '') ?>" placeholder="000000000000" inputmode="numeric">
                <small>Opcional. Para empregador sem CNPJ.</small>
            </label>
            <label class="field">CAEPF
                <input name="caepf" value="<?= htmlspecialchars($e['caepf'] ?? '') ?>" placeholder="00.000.000/000-00" inputmode="numeric">
                <small>Opcional. Pessoa física com empregados.</small>
            </label>
            <label class="field">CNO
                <input name="cno" value="<?= htmlspecialchars($e['cno'] ?? '') ?>" inputmode="numeric">
                <small>Opcional. Cadastro Nacional de Obras.</small>
            </label>
            <label class="field span-2">Razão social
                <input name="razao_social" value="<?= htmlspecialchars($e['razao_social']) ?>" required>
            </label>
            <label class="field span-2">Nome fantasia
                <input name="nome_fantasia" value="<?= htmlspecialchars($e['nome_fantasia'] ?? '') ?>">
                <small>É o nome que aparece no painel e nos e-mails.</small>
            </label>
            <label class="field span-2">Endereço do local de trabalho
                <input name="endereco" value="<?= htmlspecialchars($e['endereco'] ?? '') ?>" placeholder="Rua, número, bairro">
            </label>
            <label class="field">CEP
                <input name="cep" value="<?= htmlspecialchars($e['cep'] ?? '') ?>" placeholder="00000-000" inputmode="numeric">
            </label>
            <label class="field">Cidade
                <input name="cidade" value="<?= htmlspecialchars($e['cidade'] ?? '') ?>">
            </label>
            <label class="field">UF
                <input name="uf" value="<?= htmlspecialchars($e['uf'] ?? '') ?>" maxlength="2" placeholder="SP" autocapitalize="characters">
            </label>
            <label class="field">CNAE
                <input name="cnae" value="<?= htmlspecialchars($e['cnae'] ?? '') ?>" placeholder="0000-0/00">
            </label>
        </div>

        <h3 class="form-sec"><?= icon('batidas', 17) ?>Identificação do REP-P</h3>
        <p>O registrador de ponto por programa (REP-P) que a empresa usa. Na dúvida, mantenha os valores padrão.</p>
        <div class="form-grid rep">
            <label class="field">Modelo
                <input name="modelo_rep" value="<?= htmlspecialchars($e['modelo_rep'] ?? 'REP-P') ?>">
            </label>
            <label class="field">Número de fabricação
                <input name="num_fabricacao" value="<?= htmlspecialchars($e['num_fabricacao'] ?? '') ?>" maxlength="17">
                <small>Até 17 caracteres.</small>
            </label>
            <label class="field">Versão do layout
                <input name="versao_layout" value="<?= htmlspecialchars($e['versao_layout'] ?? '003') ?>" maxlength="3" inputmode="numeric">
            </label>
        </div>
        <div class="form-acoes">
            <button class="btn btn-primary"><?= icon('save', 17) ?>Salvar dados da empresa</button>
            <small>CNPJ e razão social são obrigatórios.</small>
        </div>
    </form>
</div>

</main></body></html>

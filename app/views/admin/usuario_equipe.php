<?php /** @var array $p  @var array $eu  @var array $hist */ $aqui = url('admin/usuarios/' . $p['id']); ?>
<header class="perfil-cabeca" style="padding-top:20px">
  <?= avatar($p + ['empresa' => $p['empresa'] ?: $p['responsavel']], 'avatar-g') ?>
  <h1 class="perfil-nome" style="font-size:28px"><?= e(nome_exibicao($p)) ?></h1>
  <p class="perfil-resp"><?= e($p['responsavel']) ?><br><?= e($p['email']) ?></p>
  <div class="perfil-meta">
    <span class="etiqueta etiqueta-preta"><?= icon('admin') ?> <?= admin_principal($p) ? 'Administrador principal' : 'Administrador' ?></span>
  </div>
</header>

<?php if (tem_perfil($p)): ?>
<section class="secao">
  <div class="botoes"><a class="botao botao-secundario botao-pequeno" href="<?= e(url('p/' . $p['id'])) ?>"><?= icon('olho') ?> Ver perfil</a></div>
</section>
<?php endif; ?>

<?php if (admin_principal($p)): ?>
<section class="secao">
  <div class="aviso"><?= icon('cadeado') ?><p><strong>Conta protegida.</strong> O administrador principal não pode ser excluído, bloqueado, rebaixado nem alterado por aqui.</p></div>
</section>
<?php elseif ((int)$p['id'] === (int)$eu['id']): ?>
<section class="secao">
  <div class="aviso"><?= icon('info') ?><p><strong>Esta é a sua conta.</strong> Só outro administrador pode mudar o seu tipo.</p></div>
</section>
<?php else: ?>
<?php partial('admin/tipo_usuario', ['p' => $p, 'aqui' => $aqui]); ?>
<section class="secao">
  <div class="aviso"><?= icon('info') ?><p>Para editar, bloquear, trocar a senha ou excluir esta conta, primeiro retire o cargo de administrador.</p></div>
</section>
<?php endif; ?>

<section class="secao">
  <h2 class="secao-titulo" style="margin-bottom:4px">Histórico</h2>
  <?php if (!$hist): ?><p class="texto-fraco">Nenhum registro.</p><?php endif; ?>
  <?php foreach ($hist as $h) partial('admin/registro_historico', ['h' => $h]); ?>
</section>

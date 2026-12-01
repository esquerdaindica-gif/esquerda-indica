<?php /** @var array $p  @var string $aqui */ $tipoAtual = tipo_usuario($p); ?>
<section class="secao">
  <form method="post" action="<?= e($aqui) ?>" class="cartao form" style="gap:14px">
    <?= csrf_field() ?>
    <input type="hidden" name="acao" value="tipo">
    <div>
      <p style="font-weight:800;font-size:17px">Tipo de usuário</p>
      <p class="texto-pequeno texto-fraco">Hoje: <strong style="color:var(--preto)"><?= e(TIPOS_USUARIO[$tipoAtual][0]) ?></strong>. A mudança vale na hora.</p>
    </div>
    <div class="opcoes">
      <?php foreach (TIPOS_USUARIO as $k => [$rotulo, $texto]): ?>
        <label class="opcao"><input type="radio" name="tipo" value="<?= $k ?>"<?= $tipoAtual === $k ? ' checked' : '' ?>><span class="opcao-corpo"><span class="opcao-titulo"><?= e($rotulo) ?></span><span class="opcao-texto"><?= e($texto) ?></span></span></label>
      <?php endforeach; ?>
    </div>
    <?= campo_senha('senha_atual', 'Sua senha', 'current-password', ['ajuda' => 'Necessária só para dar ou tirar o cargo de administrador.']) ?>
    <div><button type="submit" class="botao botao-primario botao-pequeno">Salvar tipo</button></div>
  </form>
</section>

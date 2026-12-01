<?php /** @var array $cont  @var bool $comLink  Visitante vê só os números: as listas pedem login. */ ?>
<div class="numeros">
  <?php foreach (numeros_inicio((int)$cont['ativos']) as [$valor, $rotulo, $rota]): $tag = $comLink && $rota ? 'a' : 'div'; ?>
    <<?= $tag ?> class="numero"<?= $tag === 'a' ? ' href="' . e(url($rota)) . '"' : '' ?>><span class="numero-valor"><?= numero($valor) ?></span><span class="numero-rotulo"><?= e($rotulo) ?></span></<?= $tag ?>>
  <?php endforeach; ?>
</div>

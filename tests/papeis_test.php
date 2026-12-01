<?php
/**
 * Tipos de usuário e proteção do administrador principal.
 * Roda com: php bin/testes.php papeis
 */

/** Cria o administrador principal, como a instalação faz. */
function criar_principal(): array
{
    $a = criar_usuario('admin');
    garantir_admin_principal();
    return one('SELECT * FROM usuarios WHERE id = ?', [$a['id']]);
}

/** Membro com perfil completo o bastante para aparecer na rede. */
function criar_membro_com_perfil(string $nome): array
{
    $u = criar_usuario();
    $l = local_teste();
    q('UPDATE usuarios SET empresa = ?, estado_id = ?, cidade_id = ?, servico_id = ? WHERE id = ?',
        [$nome, $l['estado_id'], $l['cidade_id'], val('SELECT id FROM servicos ORDER BY id LIMIT 1'), $u['id']]);
    return one('SELECT * FROM usuarios WHERE id = ?', [$u['id']]);
}

function conta(int $id): ?array
{
    return one('SELECT * FROM usuarios WHERE id = ?', [$id]);
}

function mudar_pelo_painel(array $nav, int $id, array $campos): array
{
    return http($nav, 'POST', "/admin/usuarios/$id", $campos + ['_csrf' => csrf($nav)]);
}

teste('papeis: só o administrador mais antigo vira principal', function () {
    $a = criar_usuario('admin');
    $b = criar_usuario('admin');
    garantir_admin_principal();
    garantir_admin_principal();
    igual(1, (int)conta((int)$a['id'])['admin_principal']);
    igual(0, (int)conta((int)$b['id'])['admin_principal']);
});

teste('papeis: promover, trocar para editor e voltar a membro', function () {
    $p = criar_principal();
    $m = criar_membro_com_perfil('Oficina Promovida');
    definir_tipo_usuario($p, (int)$m['id'], 'admin');
    igual('admin', conta((int)$m['id'])['papel']);
    definir_tipo_usuario($p, (int)$m['id'], 'editor');
    igual('usuario', conta((int)$m['id'])['papel']);
    confere(tem_permissao(conta((int)$m['id']), PERMISSAO_EDITOR_MIDIA), 'virou editor');
    definir_tipo_usuario($p, (int)$m['id'], 'membro');
    igual('membro', tipo_usuario(conta((int)$m['id'])));
    igual(3, (int)val("SELECT COUNT(*) FROM historico WHERE usuario_id = ? AND acao = 'tipo_usuario'", [$m['id']]));
});

teste('papeis: ninguém muda o principal, nem a si mesmo, e membro não muda ninguém', function () {
    $p = criar_principal();
    $a = criar_usuario('admin');
    $m = criar_usuario();
    lanca(PapelErro::class, fn() => definir_tipo_usuario($a, (int)$p['id'], 'membro'));
    lanca(PapelErro::class, fn() => definir_tipo_usuario($p, (int)$p['id'], 'membro'));
    lanca(PapelErro::class, fn() => definir_tipo_usuario($a, (int)$a['id'], 'membro'));
    lanca(PapelErro::class, fn() => definir_tipo_usuario($m, (int)$a['id'], 'membro'));
    lanca(PapelErro::class, fn() => definir_tipo_usuario($p, (int)$m['id'], 'dono'));
    foreach (['pendente', 'bloqueado'] as $st) {
        $x = criar_usuario('usuario', $st);
        lanca(PapelErro::class, fn() => definir_tipo_usuario($p, (int)$x['id'], 'admin'), $st);
    }
    igual('admin', conta((int)$p['id'])['papel']);
});

teste('papeis: administrador rebaixado perde o poder mesmo com os dados antigos', function () {
    $p = criar_principal();
    $a = criar_usuario('admin');
    $m = criar_usuario();
    definir_tipo_usuario($p, (int)$a['id'], 'membro');
    lanca(PapelErro::class, fn() => definir_tipo_usuario($a, (int)$m['id'], 'admin'));
});

teste('papeis: a exclusão é recusada para qualquer administrador', function () {
    $p = criar_principal();
    $a = criar_usuario('admin');
    lanca(PapelErro::class, fn() => excluir_usuario((int)$p['id'], 'admin', 'x'));
    lanca(PapelErro::class, fn() => excluir_usuario((int)$a['id'], 'admin', 'x'));
    confere(conta((int)$p['id']) !== null && conta((int)$a['id']) !== null);
});

teste('papeis: admin sem perfil rebaixado fica bloqueado', function () {
    $p = criar_principal();
    $a = criar_usuario('admin');
    definir_tipo_usuario($p, (int)$a['id'], 'membro');
    igual('bloqueado', conta((int)$a['id'])['status']);
});

teste('papeis: http: dar o cargo exige a senha de quem está fazendo', function () {
    $nav = logar(criar_principal());
    $m = criar_membro_com_perfil('Padaria Teste');
    mudar_pelo_painel($nav, (int)$m['id'], ['acao' => 'tipo', 'tipo' => 'admin']);
    mudar_pelo_painel($nav, (int)$m['id'], ['acao' => 'tipo', 'tipo' => 'admin', 'senha_atual' => 'errada123']);
    igual('usuario', conta((int)$m['id'])['papel']);
    mudar_pelo_painel($nav, (int)$m['id'], ['acao' => 'tipo', 'tipo' => 'admin', 'senha_atual' => 'senha1234']);
    igual('admin', conta((int)$m['id'])['papel']);
});

teste('papeis: http: outro admin não consegue agir contra o principal nem contra outro admin', function () {
    $p = criar_principal();
    $a = criar_usuario('admin');
    $b = criar_usuario('admin');
    $nav = logar($a);
    foreach ([$p, $b] as $alvo) {
        foreach (['excluir', 'bloquear', 'senha', 'salvar', 'confirmar_email', 'plano', 'vagas'] as $acao) {
            mudar_pelo_painel($nav, (int)$alvo['id'], ['acao' => $acao, 'nova_senha' => 'invadida123', 'email' => 'ladrao@teste.local']);
            $d = conta((int)$alvo['id']);
            confere($d !== null, "$acao apagou");
            igual($alvo['senha_hash'], $d['senha_hash'], $acao);
            igual($alvo['email'], $d['email'], $acao);
            igual('ativo', $d['status'], $acao);
        }
    }
    mudar_pelo_painel($nav, (int)$p['id'], ['acao' => 'tipo', 'tipo' => 'membro', 'senha_atual' => 'senha1234']);
    igual('admin', conta((int)$p['id'])['papel']);
    $tela = http($nav, 'GET', '/admin/usuarios/' . $p['id']);
    igual(200, $tela['status']);
    confere(str_contains($tela['corpo'], 'Conta protegida'), 'mostra a proteção');
    confere(!str_contains($tela['corpo'], 'name="tipo"'), 'sem seletor de tipo');
    confere(!str_contains((string)http($nav, 'GET', '/admin/usuarios/' . $p['id'] . '?editar=1')['corpo'], 'name="email"'), 'sem formulário de edição');
});

teste('papeis: http: membro não acessa o painel e envio sem CSRF não muda nada', function () {
    $p = criar_principal();
    $m = criar_membro_com_perfil('Curioso');
    $nav = logar($m);
    igual(404, mudar_pelo_painel($nav, (int)$m['id'], ['acao' => 'tipo', 'tipo' => 'admin', 'senha_atual' => 'senha1234'])['status']);
    http(logar($p), 'POST', '/admin/usuarios/' . $m['id'], ['acao' => 'tipo', 'tipo' => 'admin', 'senha_atual' => 'senha1234']);
    igual('usuario', conta((int)$m['id'])['papel']);
});

teste('papeis: http: promovido continua na rede, com Minha conta, e não se exclui', function () {
    $p = criar_principal();
    $m = criar_membro_com_perfil('Marcenaria Admin');
    definir_tipo_usuario($p, (int)$m['id'], 'admin');
    $outro = logar(criar_membro_com_perfil('Visitante'));
    confere(str_contains(http($outro, 'GET', '/buscar?q=Marcenaria')['corpo'], 'Marcenaria Admin'), 'aparece na busca');
    igual(200, http($outro, 'GET', '/p/' . $m['id'])['status']);
    confere(!str_contains(http($outro, 'GET', '/buscar?q=' . rawurlencode($p['responsavel']))['corpo'], 'href="/p/' . $p['id'] . '"'), 'principal sem perfil não aparece');
    $nav = logar(conta((int)$m['id']));
    foreach (['/conta', '/conta/editar', '/conta/empresa', '/conta/vagas', '/admin', '/admin/usuarios', '/admin/usuarios?status=admins', '/admin/usuarios?status=editores', '/admin/numeros', '/admin/servicos'] as $rota) {
        igual(200, http($nav, 'GET', $rota)['status'], $rota);
    }
    confere(!str_contains(http($nav, 'GET', '/conta')['corpo'], 'Excluir meu cadastro'));
    http($nav, 'POST', '/conta/excluir', ['_csrf' => csrf($nav), 'senha_excluir' => 'senha1234']);
    confere(conta((int)$m['id']) !== null, 'não se excluiu');
    $comum = logar($p);
    igual(200, http($comum, 'GET', '/admin/usuarios/' . $m['id'])['status']);
    igual(303, http($comum, 'GET', '/conta')['status'], 'principal sem perfil continua indo para o painel');
});

teste('papeis: manutenção de registros é restrita ao principal', function () {
    $p = criar_principal();
    $a = criar_usuario('admin');
    $m = criar_membro_com_perfil('Conta Temporaria');
    historico((int)$m['id'], 'Conta Temporaria', 'edicao', 'x', null, 'usuario');
    $id = (int)val('SELECT MAX(id) FROM historico');
    lanca(PapelErro::class, fn() => registro_apagar($a, $id));
    lanca(PapelErro::class, fn() => rastros_apagar($p, (int)$m['id']), 'conta ainda existe');
    excluir_usuario((int)$m['id'], 'admin', 'teste');
    lanca(PapelErro::class, fn() => rastros_apagar($a, (int)$m['id']));
    $outra = criar_usuario();
    historico((int)$outra['id'], 'Outra', 'edicao', 'fica', null, 'usuario');
    igual(2, rastros_apagar($p, (int)$m['id']));
    igual(0, (int)val('SELECT COUNT(*) FROM historico WHERE usuario_id = ? OR autor_id = ?', [$m['id'], $m['id']]));
    igual(1, (int)val('SELECT COUNT(*) FROM historico WHERE usuario_id = ?', [$outra['id']]), 'não mexe nas outras contas');
});

teste('papeis: http: manutenção de registros pelo painel', function () {
    $p = criar_principal();
    $a = criar_usuario('admin');
    $m = criar_membro_com_perfil('Conta Provisoria');
    excluir_usuario((int)$m['id'], 'admin', 'teste');
    $id = (int)val('SELECT MAX(id) FROM historico WHERE usuario_id = ?', [$m['id']]);
    $navA = logar($a);
    confere(!str_contains(http($navA, 'GET', "/admin/historico/$id")['corpo'], 'dialogo-apagar'), 'outro admin não vê a opção');
    igual(404, http($navA, 'POST', "/admin/historico/$id", ['_csrf' => csrf($navA), 'acao' => 'apagar'])['status']);
    $navP = logar($p);
    confere(str_contains(http($navP, 'GET', "/admin/historico/$id")['corpo'], 'dialogo-rastros'));
    http($navP, 'POST', "/admin/historico/$id", ['acao' => 'apagar']);
    igual(1, (int)val('SELECT COUNT(*) FROM historico WHERE id = ?', [$id]), 'sem CSRF não apaga');
    igual(303, http($navP, 'POST', "/admin/historico/$id", ['_csrf' => csrf($navP), 'acao' => 'apagar_rastros'])['status']);
    igual(0, (int)val('SELECT COUNT(*) FROM historico WHERE usuario_id = ?', [$m['id']]));
});

teste('papeis: números da página inicial', function () {
    $m = criar_membro_com_perfil('Contador');
    igual([[1, 'profissional ativo', 'buscar'], [0, 'vagas abertas', 'vagas'], [1, 'cidade atendida', null]], numeros_inicio(1));
    cfg_salvar(['vagas_ativas' => '0']);
    igual(2, count(numeros_inicio(1)), 'sem vagas quando a função está desligada');
    cfg_salvar(['vagas_ativas' => '1']);
    foreach ([http(navegador(), 'GET', '/'), http(logar($m), 'GET', '/')] as $r) {
        igual(200, $r['status']);
        confere(str_contains($r['corpo'], 'cidade atendida') && str_contains($r['corpo'], 'vagas abertas'));
    }
});

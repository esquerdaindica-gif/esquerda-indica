<?php
/**
 * Tipos de usuário: membro, editor de mídia e administrador.
 *
 * - O tipo "administrador" fica em usuarios.papel; "editor de mídia" é um membro com a permissão editor_midia.
 * - O administrador principal (usuarios.admin_principal) não pode ser excluído, rebaixado, bloqueado
 *   nem alterado por outra pessoa.
 * - Quem é promovido a administrador continua com o próprio perfil na rede.
 */

const TIPOS_USUARIO = [
    'membro' => ['Membro', 'Usa o app com o próprio perfil. Sem acesso ao painel.'],
    'editor' => ['Editor de mídia', 'Membro que também faz a curadoria da Central Política. Sem acesso ao painel.'],
    'admin'  => ['Administrador', 'Acesso total ao painel, inclusive para definir o tipo das outras pessoas.'],
];

final class PapelErro extends RuntimeException
{
}

/** A conta aparece na rede como profissional? Membros sempre; administradores só se tiverem perfil. */
function tem_perfil(?array $u): bool
{
    return $u !== null && (($u['papel'] ?? '') === 'usuario' || !empty($u['cidade_id']));
}

/** A mesma regra de tem_perfil() em SQL. $a é o apelido da tabela usuarios, ou '' sem apelido. */
function sql_tem_perfil(string $a = 'u'): string
{
    $p = $a === '' ? '' : "$a.";
    return "({$p}papel = 'usuario' OR {$p}cidade_id IS NOT NULL)";
}

function admin_principal(?array $u): bool
{
    return !empty($u['admin_principal']);
}

function tipo_usuario(array $u): string
{
    if ($u['papel'] === 'admin') return 'admin';
    return val('SELECT 1 FROM usuario_permissoes WHERE usuario_id = ? AND permissao = ?', [$u['id'], PERMISSAO_EDITOR_MIDIA]) ? 'editor' : 'membro';
}

/** Marca o administrador mais antigo como principal, se ainda não houver um. Usado na instalação. */
function garantir_admin_principal(): void
{
    if (val('SELECT 1 FROM usuarios WHERE admin_principal = 1 LIMIT 1')) return;
    q("UPDATE usuarios SET admin_principal = 1 WHERE papel = 'admin' ORDER BY id LIMIT 1");
}

/**
 * Muda o tipo de uma conta, conferindo todas as regras. Devolve a mensagem para mostrar.
 */
function definir_tipo_usuario(array $quem, int $alvoId, string $tipo): string
{
    return transacao(function () use ($quem, $alvoId, $tipo) {
        // Lê de novo com trava: dois administradores podem estar mexendo ao mesmo tempo
        $linhas = [];
        $ids = array_unique([(int)$quem['id'], $alvoId]);
        sort($ids);
        foreach ($ids as $id) $linhas[$id] = one('SELECT * FROM usuarios WHERE id = ? FOR UPDATE', [$id]);
        $admin = $linhas[(int)$quem['id']];
        $alvo = $linhas[$alvoId];

        if (!$admin || $admin['papel'] !== 'admin' || $admin['status'] !== 'ativo') throw new PapelErro('Só a administração muda o tipo de usuário.');
        if (!$alvo) throw new PapelErro('Conta não encontrada.');
        if (!isset(TIPOS_USUARIO[$tipo])) throw new PapelErro('Tipo de usuário inválido.');
        if (admin_principal($alvo)) throw new PapelErro('O administrador principal não pode ter o tipo alterado.');
        if ((int)$admin['id'] === $alvoId) throw new PapelErro('Você não pode mudar o próprio tipo. Peça a outro administrador.');

        $antes = tipo_usuario($alvo);
        if ($antes === $tipo) return 'Nada foi alterado.';
        if ($tipo !== 'membro' && $alvo['status'] !== 'ativo') throw new PapelErro('Só contas ativas, com e-mail confirmado, podem receber esse tipo.');

        $bloqueou = false;
        if ($tipo === 'admin') {
            q("UPDATE usuarios SET papel = 'admin' WHERE id = ?", [$alvoId]);
        } elseif ($antes === 'admin') {
            // Conta criada só para administrar, sem perfil: sem o cargo, fica bloqueada para não aparecer vazia na rede
            $bloqueou = empty($alvo['cidade_id']);
            q("UPDATE usuarios SET papel = 'usuario' WHERE id = ?", [$alvoId]);
            if ($bloqueou) q("UPDATE usuarios SET status = 'bloqueado', bloqueio_motivo = 'Conta de administração sem perfil, retirada da administração' WHERE id = ?", [$alvoId]);
        }

        if ($tipo === 'editor') {
            q('INSERT IGNORE INTO usuario_permissoes (usuario_id, permissao, concedida_por) VALUES (?, ?, ?)', [$alvoId, PERMISSAO_EDITOR_MIDIA, $admin['id']]);
        } else {
            q('DELETE FROM usuario_permissoes WHERE usuario_id = ? AND permissao = ?', [$alvoId, PERMISSAO_EDITOR_MIDIA]);
        }

        historico($alvoId, label_usuario($alvo), 'tipo_usuario', 'Tipo alterado de ' . TIPOS_USUARIO[$antes][0] . ' para ' . TIPOS_USUARIO[$tipo][0],
            ['antes' => $antes, 'depois' => $tipo], 'admin');
        return 'Tipo alterado para ' . TIPOS_USUARIO[$tipo][0] . '.' . ($bloqueou ? ' Como a conta não tinha perfil, ela foi bloqueada.' : '');
    });
}

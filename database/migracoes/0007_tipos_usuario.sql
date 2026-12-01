# Tipos de usuário: marca o administrador principal, que não pode ser excluído nem rebaixado.
#
# O principal é o administrador mais antigo (o criado na instalação).
# Para desfazer em desenvolvimento: database/reverter/0007_tipos_usuario.sql.

ALTER TABLE usuarios ADD COLUMN admin_principal TINYINT(1) NOT NULL DEFAULT 0;

UPDATE usuarios SET admin_principal = 1 WHERE papel = 'admin' ORDER BY id LIMIT 1;

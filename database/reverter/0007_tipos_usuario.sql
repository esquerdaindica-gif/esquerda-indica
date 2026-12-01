# Desfaz a migração 0007. Use só em desenvolvimento.

ALTER TABLE usuarios DROP COLUMN admin_principal;

DELETE FROM migracoes WHERE nome = '0007_tipos_usuario.sql';

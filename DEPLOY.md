# Deploy no InfinityFree

1. Criar conta em infinityfree.com.
2. Criar um banco MySQL no painel e anotar host, usuário, senha e nome do banco.
3. Atualizar o arquivo `.env` com as credenciais de produção.
4. Enviar os arquivos do projeto via FileZilla ou File Manager do painel.
5. Abrir o phpMyAdmin do banco já criado no painel e importar `banco/sgb_v2_final.sql` dentro desse banco selecionado.
6. Se o phpMyAdmin mostrar `#1044`, isso indica que o dump tentou criar ou selecionar um banco que o InfinityFree não permite; nesse caso, importe apenas dentro do banco existente.
7. Testar o acesso em `http://seudominio.infinityfree.app/auth/login.php`.

# Deploy no 000webhost

1. Criar conta em 000webhost.
2. Criar banco MySQL no painel e registrar as credenciais.
3. Ajustar `.env` para o ambiente de produção.
4. Fazer upload da aplicação via File Manager ou FTP.
5. Abrir o banco já criado no phpMyAdmin e importar `banco/sgb_v2_final.sql` nele.
6. Validar login, dashboard e CRUDs principais.

# Usuário de teste

- Email: admin@biblioteca.com
- Senha: Admin@123
- MFA: não ativado no primeiro acesso

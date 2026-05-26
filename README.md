# SGB 2.0

Sistema de gestão de biblioteca desenvolvido em PHP 8.2, MySQL 8.0 e Bootstrap 5. O projeto inclui autenticação com MFA, dashboard, CRUDs administrativos, empréstimos, devoluções, mapas, relatórios, logs e API pública JSON.

## Tecnologias utilizadas

- PHP 8.2
- MySQL 8.0
- PDO
- Bootstrap 5.3
- jQuery
- DataTables
- Chart.js
- Leaflet.js

## Instalação local

1. Copie o projeto para a pasta do XAMPP ou WAMP.
2. Crie um banco MySQL e importe `banco/sgb_v2_final.sql`.
3. Ajuste o arquivo `.env` com as credenciais locais.
4. Acesse `http://localhost/sgb-web/auth/login.php`.
5. Se necessário, use `config/instalacao.php` para preparar o primeiro acesso.

## Deploy em nuvem

Veja [DEPLOY.md](DEPLOY.md) para o passo a passo em InfinityFree e 000webhost.

## Credenciais de teste

- Email: admin@biblioteca.com
- Senha: Admin@123
- MFA: desativado no primeiro acesso

## Demonstração

- Link da demo: preencher após hospedar

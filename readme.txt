=== Git Cloner ===
Requires at least: 7.0
Requires PHP: 8.2
Stable tag: 1.1.0
License: GPL-2.0-or-later

Clona repositórios do GitHub informando desenvolvedor e sistema (ex.: rotap2ti/mrdefense).

== Requisitos ==
* WordPress 7.0+
* PHP 8.2+ (recomendado 8.4 ou superior)
* MySQL 5.5.5+ ou MariaDB 5.5.5+ (mínimo do WordPress; recomendado MySQL 8.4 ou MariaDB 10.11+)
* HTTPS recomendado
* git instalado no servidor (2.31+ para repositórios privados)
* Função proc_open habilitada no PHP
* Permissão de escrita na pasta de destino para o usuário do PHP

== Uso ==
Ative o plugin e acesse Ferramentas > Git Cloner.

A opção "Substituir pasta existente" apaga a pasta atual após o novo clone. Faça backup antes.
O último desenvolvedor e sistema ficam em um cookie de sessão.

== Configuração opcional (wp-config.php) ==
Repositórios privados (use um token com acesso somente leitura ao conteúdo):

    define('RP_GIT_CLONER_TOKEN', 'seu_token');

Caminho do git, caso não esteja no PATH:

    define('RP_GIT_CLONER_BINARY', '/usr/bin/git');

== Segurança ==
* Clone apenas repositórios em que você confia: o código passa a existir no seu servidor.
* No Nginx o .htaccess é ignorado. Adicione ao servidor:

    location ~ /\.git { deny all; }
    location ^~ /wp-content/repos/ { deny all; }

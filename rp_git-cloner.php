<?php
/**
 * Plugin Name:       Git Cloner
 * Description:       Clona repositórios do GitHub informando o desenvolvedor e o nome do sistema (ex.: rotap2ti/mrdefense).
 * Plugin URI:        https://github.com/rotap2ti/rp_git-cloner
 * Version:           1.1.0
 * Requires at least: 7.0
 * Requires PHP:      8.2
 * Author:            Rota Paralela
 * Author URI:        https://rotaparalela.com.br/
 * License:           GPL-2.0-or-later
 * Text Domain:       rp_git-cloner
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

const RP_GIT_CLONER_MIN_WP  = '7.0';
const RP_GIT_CLONER_MIN_PHP = '8.2';

register_activation_hook(__FILE__, function (): void {
    if (version_compare(PHP_VERSION, RP_GIT_CLONER_MIN_PHP, '<')
        || ! is_wp_version_compatible(RP_GIT_CLONER_MIN_WP)) {
        deactivate_plugins(plugin_basename(__FILE__));
        wp_die(
            esc_html(sprintf('Git Cloner requer WordPress %s+ e PHP %s+.', RP_GIT_CLONER_MIN_WP, RP_GIT_CLONER_MIN_PHP)),
            'Requisitos não atendidos',
            ['back_link' => true]
        );
    }
});

require_once __DIR__ . '/includes/class-rp_git-cloner.php';

if (is_admin()) {
    require_once __DIR__ . '/includes/admin-page.php';
}

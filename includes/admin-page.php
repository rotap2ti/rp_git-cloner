<?php
declare(strict_types=1);

defined('ABSPATH') || exit;

// Clonar código equivale a instalar plugins: exige install_plugins (no multisite, só super admin).
const RP_GIT_CLONER_CAP = 'install_plugins';
const RP_GIT_CLONER_COOKIE = 'rp_git_cloner_last';

/** Cookie de sessão (expira ao fechar o navegador) com o último desenvolvedor e sistema. */
function rp_git_cloner_remember(string $developer, string $system): void
{
    setcookie(RP_GIT_CLONER_COOKIE, (string) wp_json_encode([$developer, $system]), [
        'expires'  => 0,
        'path'     => ADMIN_COOKIE_PATH,
        'domain'   => (string) COOKIE_DOMAIN,
        'secure'   => is_ssl(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

/** @return array{0: string, 1: string} */
function rp_git_cloner_last(): array
{
    $raw  = $_COOKIE[RP_GIT_CLONER_COOKIE] ?? '';
    $data = is_string($raw) ? json_decode(wp_unslash($raw), true) : null;
    $get  = static fn (int $i): string => is_array($data) && isset($data[$i]) && is_string($data[$i])
        ? sanitize_text_field($data[$i])
        : '';

    return [$get(0), $get(1)];
}

add_action('admin_menu', function (): void {
    add_management_page('Git Cloner', 'Git Cloner', RP_GIT_CLONER_CAP, 'rp_git-cloner', 'rp_git_cloner_render_page');
});

add_action('admin_post_rp_git_cloner_clone', function (): void {
    if (! current_user_can(RP_GIT_CLONER_CAP)) {
        wp_die('Sem permissão.', '', ['response' => 403]);
    }
    check_admin_referer('rp_git_cloner_clone');

    $field = static fn (string $name): string => isset($_POST[$name]) && is_string($_POST[$name])
        ? trim(sanitize_text_field(wp_unslash($_POST[$name])))
        : '';

    $dest = sanitize_key($field('dest'));
    if ($dest === 'themes' && ! current_user_can('install_themes')) {
        wp_die('Sem permissão.', '', ['response' => 403]);
    }

    $replace = $field('replace') === '1';
    if ($replace && ! current_user_can($dest === 'themes' ? 'delete_themes' : 'delete_plugins')) {
        wp_die('Sem permissão.', '', ['response' => 403]);
    }

    rp_git_cloner_remember($field('developer'), $field('system'));

    $result = Git_Cloner::clone_repo($field('developer'), $field('system'), $dest, $field('branch'), $replace);

    $notice = is_wp_error($result)
        ? ['error', $result->get_error_message()]
        : ['success', 'Repositório clonado em: ' . $result];

    set_transient('rp_git_cloner_notice_' . get_current_user_id(), $notice, MINUTE_IN_SECONDS);
    wp_safe_redirect(admin_url('tools.php?page=rp_git-cloner'));
    exit;
});

add_action('admin_enqueue_scripts', function (string $hook): void {
    if ($hook !== 'tools_page_rp_git-cloner') {
        return;
    }
    wp_enqueue_script('jquery');
    wp_add_inline_script('jquery', "jQuery(function ($) {
        $('#rp_git-cloner-form').on('submit', function (e) {
            if ($('#gcl-replace').is(':checked') && ! window.confirm('A pasta existente e todas as alterações locais nela serão apagadas. Continuar?')) {
                e.preventDefault();
                return;
            }
            $(this).find(':submit').prop('disabled', true).val('Clonando...');
        });
    });");
});

function rp_git_cloner_render_page(): void
{
    $key    = 'rp_git_cloner_notice_' . get_current_user_id();
    $notice = get_transient($key);
    delete_transient($key);

    [$developer, $system] = rp_git_cloner_last();
    ?>
    <div class="wrap">
        <h1>Git Cloner</h1>

        <?php if (is_array($notice)) : ?>
            <div class="notice notice-<?php echo esc_attr($notice[0]); ?>">
                <p><?php echo nl2br(esc_html($notice[1])); ?></p>
            </div>
        <?php endif; ?>

        <form id="rp_git-cloner-form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="rp_git_cloner_clone">
            <?php wp_nonce_field('rp_git_cloner_clone'); ?>

            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row"><label for="gcl-developer">Desenvolvedor</label></th>
                    <td><input type="text" id="gcl-developer" name="developer" class="regular-text" placeholder="rotap2ti" value="<?php echo esc_attr($developer); ?>" maxlength="39" required></td>
                </tr>
                <tr>
                    <th scope="row"><label for="gcl-system">Sistema</label></th>
                    <td><input type="text" id="gcl-system" name="system" class="regular-text" placeholder="mrdefense" value="<?php echo esc_attr($system); ?>" maxlength="100" required></td>
                </tr>
                <tr>
                    <th scope="row"><label for="gcl-branch">Branch ou tag</label></th>
                    <td>
                        <input type="text" id="gcl-branch" name="branch" class="regular-text">
                        <p class="description">Opcional. Vazio usa a branch padrão.</p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="gcl-dest">Destino</label></th>
                    <td>
                        <select id="gcl-dest" name="dest">
                            <?php foreach (Git_Cloner::destinations() as $value => [$label]) : ?>
                                <option value="<?php echo esc_attr($value); ?>"><?php echo esc_html($label); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </td>
                </tr>
                <tr>
                    <th scope="row">Pasta existente</th>
                    <td>
                        <label for="gcl-replace">
                            <input type="checkbox" id="gcl-replace" name="replace" value="1">
                            Substituir pasta existente
                        </label>
                        <p class="description">Apaga o conteúdo atual, inclusive alterações locais, após um clone bem-sucedido.</p>
                    </td>
                </tr>
            </table>

            <?php submit_button('Clonar repositório'); ?>
        </form>
    </div>
    <?php
}

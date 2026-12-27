<?php
declare(strict_types=1);

defined('ABSPATH') || exit;

final class Git_Cloner
{
    private const TIMEOUT = 180; // segundos

    /** Destinos permitidos: chave => [rótulo, caminho absoluto]. */
    public static function destinations(): array
    {
        return [
            'plugins' => ['Plugins', WP_PLUGIN_DIR],
            'themes'  => ['Temas', get_theme_root()],
            'repos'   => ['wp-content/repos', WP_CONTENT_DIR . '/repos'],
        ];
    }

    /** Retorna o caminho da pasta clonada ou WP_Error. */
    public static function clone_repo(string $dev, string $system, string $dest = 'plugins', string $branch = '', bool $replace = false): string|WP_Error
    {
        // Usuário do GitHub: letras, números e hífen (não começa com hífen), até 39 caracteres.
        if (! preg_match('/\A[A-Za-z0-9][A-Za-z0-9-]{0,38}\z/', $dev)) {
            return new WP_Error('gcl_dev', 'Nome do desenvolvedor inválido.');
        }
        // Não permite começar com ponto ou hífen (evita "..", pastas ocultas e opções do git).
        $system = (string) preg_replace('/\.git\z/i', '', $system);
        if (! preg_match('/\A[A-Za-z0-9_][A-Za-z0-9._-]{0,99}\z/', $system)) {
            return new WP_Error('gcl_system', 'Nome do sistema inválido.');
        }
        if ($branch !== '' && (! preg_match('#\A[A-Za-z0-9_][A-Za-z0-9._/-]{0,199}\z#', $branch) || str_contains($branch, '..'))) {
            return new WP_Error('gcl_branch', 'Nome de branch ou tag inválido.');
        }

        $destinations = self::destinations();
        if (! isset($destinations[$dest])) {
            return new WP_Error('gcl_dest', 'Destino inválido.');
        }
        if (! wp_is_file_mod_allowed('rp_git_cloner')) {
            return new WP_Error('gcl_file_mods', 'Alterações de arquivos estão desativadas neste site (DISALLOW_FILE_MODS).');
        }
        if (! function_exists('proc_open')) {
            return new WP_Error('gcl_proc', 'A função proc_open está desativada no PHP deste servidor.');
        }

        $base = $destinations[$dest][1];
        if (! wp_mkdir_p($base) || ! wp_is_writable($base)) {
            return new WP_Error('gcl_perm', 'Sem permissão de escrita em: ' . $base);
        }
        if ($dest === 'repos' && ! file_exists($base . '/.htaccess')) {
            file_put_contents($base . '/.htaccess', "Require all denied\n");
            file_put_contents($base . '/index.php', "<?php\n// Silence is golden.\n");
        }

        $target = $base . '/' . $system;
        $exists = file_exists($target) || is_link($target);
        if ($exists) {
            if (! $replace) {
                return new WP_Error('gcl_exists', 'A pasta já existe: ' . $target . '. Marque "Substituir pasta existente" para sobrescrever.');
            }
            if (is_link($target) || ! is_dir($target)) {
                return new WP_Error('gcl_type', 'Só é possível substituir uma pasta comum (não um arquivo ou link simbólico): ' . $target);
            }
            if ($dest === 'plugins' && strcasecmp($system, basename(dirname(__DIR__))) === 0) {
                return new WP_Error('gcl_self', 'O Git Cloner não pode substituir a si mesmo.');
            }
        }

        // Clona em uma pasta temporária para não deixar instalação pela metade.
        $upgrade = WP_CONTENT_DIR . '/upgrade';
        if (! wp_mkdir_p($upgrade)) {
            return new WP_Error('gcl_tmp', 'Não foi possível criar a pasta temporária.');
        }
        $tmp = $upgrade . '/rp_git-cloner-' . wp_generate_password(12, false);

        $args = ['clone', '--depth=1'];
        if ($branch !== '') {
            $args[] = '--branch=' . $branch;
        }
        array_push($args, '--', "https://github.com/{$dev}/{$system}.git", $tmp);

        $result = self::run_git($args);
        if (is_wp_error($result)) {
            self::remove_dir($tmp);
            return $result;
        }

        // Impede o acesso web ao histórico (Apache/LiteSpeed).
        file_put_contents($tmp . '/.git/.htaccess', "Require all denied\n");

        // A pasta antiga só sai do lugar depois que o clone deu certo.
        $backup = $tmp . '-old';
        if ($exists && ! @rename($target, $backup)) {
            self::remove_dir($tmp);
            return new WP_Error('gcl_backup', 'Não foi possível mover a pasta existente: ' . $target);
        }

        if (! @rename($tmp, $target)) {
            self::remove_dir($tmp);
            if ($exists && ! @rename($backup, $target)) {
                return new WP_Error('gcl_restore', 'Falha ao substituir. A pasta original está em: ' . $backup);
            }
            return new WP_Error('gcl_move', 'Não foi possível mover o repositório para: ' . $target);
        }

        if ($exists) {
            self::remove_dir($backup);
        }

        if ($dest === 'plugins') {
            wp_clean_plugins_cache();
        } elseif ($dest === 'themes') {
            wp_clean_themes_cache();
        }

        return $target;
    }

    /** Executa o git sem shell (argumentos em array), com limite de tempo. */
    private static function run_git(array $args): true|WP_Error
    {
        $binary = defined('RP_GIT_CLONER_BINARY') ? RP_GIT_CLONER_BINARY : 'git';

        $env = getenv();
        $env['GIT_TERMINAL_PROMPT'] = '0'; // nunca fica esperando usuário/senha

        // Repositórios privados: token definido no wp-config.php (exige git 2.31+).
        // Vai por variável de ambiente para não aparecer na lista de processos nem no .git/config.
        $token = defined('RP_GIT_CLONER_TOKEN') ? (string) RP_GIT_CLONER_TOKEN : '';
        if ($token !== '') {
            $env['GIT_CONFIG_COUNT']   = '1';
            $env['GIT_CONFIG_KEY_0']   = 'http.https://github.com/.extraheader';
            $env['GIT_CONFIG_VALUE_0'] = 'Authorization: Basic ' . base64_encode('x-access-token:' . $token);
        }

        $log = tmpfile();
        if ($log === false) {
            return new WP_Error('gcl_tmp', 'Não foi possível criar o arquivo temporário de log.');
        }

        if (function_exists('set_time_limit')) {
            set_time_limit(self::TIMEOUT + 30);
        }

        $process = @proc_open(
            array_merge([$binary], $args),
            [1 => $log, 2 => $log],
            $pipes,
            null,
            $env
        );
        if (! is_resource($process)) {
            fclose($log);
            return new WP_Error('gcl_git', 'Não foi possível executar o git. Verifique se está instalado no servidor.');
        }

        $deadline = time() + self::TIMEOUT;
        do {
            $status = proc_get_status($process);
            if (! $status['running']) {
                break;
            }
            if (time() >= $deadline) {
                proc_terminate($process, 9);
                proc_close($process);
                fclose($log);
                return new WP_Error('gcl_timeout', 'Tempo limite excedido ao clonar.');
            }
            usleep(200000);
        } while (true);

        proc_close($process);
        rewind($log);
        $output = trim((string) stream_get_contents($log));
        fclose($log);

        if ($status['exitcode'] !== 0) {
            if (str_contains($output, 'could not read Username') || str_contains($output, 'Repository not found')) {
                return new WP_Error('gcl_access', 'Repositório não encontrado ou privado. Confira os nomes e, se for privado, o RP_GIT_CLONER_TOKEN.');
            }
            return new WP_Error('gcl_clone', 'Falha no git clone: ' . ($output ?: 'código ' . $status['exitcode']));
        }

        return true;
    }

    private static function remove_dir(string $dir): void
    {
        if (! is_dir($dir) || is_link($dir)) {
            return;
        }
        $items = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($items as $item) {
            if ($item->isDir() && ! $item->isLink()) {
                @rmdir($item->getPathname());
            } else {
                if (! $item->isLink()) { // chmod em link alteraria o arquivo apontado
                    @chmod($item->getPathname(), 0644); // objetos do git são somente leitura no Windows
                }
                @unlink($item->getPathname());
            }
        }
        @rmdir($dir);
    }
}

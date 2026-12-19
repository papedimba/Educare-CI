<?php
declare(strict_types=1);

/** Échappement HTML obligatoire en sortie de vue. */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Traduction : clé "fichier.cle", repli sur la clé. */
function t(string $key, array $params = []): string
{
    static $cache = [];
    [$file, $name] = array_pad(explode('.', $key, 2), 2, '');
    $path = dirname(__DIR__, 2) . '/resources/lang/fr/' . $file . '.php';
    if (!isset($cache[$file])) {
        $cache[$file] = is_file($path) ? (require $path) : [];
    }
    $text = $cache[$file][$name] ?? $key;
    foreach ($params as $k => $v) {
        $text = str_replace(':' . $k, (string) $v, $text);
    }
    return $text;
}

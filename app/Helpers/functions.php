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

/** Adresse d'une feuille de style ou d'un script, suivie de sa date : le navigateur recharge le fichier après chaque mise à jour. */
function asset(string $path): string
{
    $time = @filemtime(dirname(__DIR__, 2) . '/public' . $path);
    return $time === false ? $path : $path . '?v=' . $time;
}

/**
 * Icône SVG intégrée (jeu minimal, tracé « trait »). Sortie de confiance : les noms viennent du code, jamais d'une saisie.
 */
function icon(string $name, int $size = 20, string $class = ''): string
{
    static $paths = null;
    $paths ??= [
        'home' => '<path d="M3 11l9-8 9 8"/><path d="M5 10v10h14V10"/><path d="M10 20v-6h4v6"/>',
        'users' => '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        'user' => '<path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
        'heart' => '<path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/>',
        'chat' => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
        'calendar' => '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
        'book' => '<path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/>',
        'graduation' => '<path d="M22 10L12 5 2 10l10 5 10-5z"/><path d="M6 12v5c3 3 9 3 12 0v-5"/>',
        'bed' => '<path d="M3 20V6"/><path d="M3 14h18v6"/><path d="M21 14v-2a3 3 0 0 0-3-3h-7v5"/>',
        'bus' => '<rect x="3" y="4" width="18" height="13" rx="2"/><path d="M3 11h18M7 21v-4M17 21v-4"/><circle cx="7.5" cy="14" r=".6"/><circle cx="16.5" cy="14" r=".6"/>',
        'star' => '<path d="M12 2l3 6.3 6.9.9-5 4.8 1.2 6.9L12 17.6 5.9 20.9 7.1 14 2.1 9.2 9 8.3z"/>',
        'activity' => '<path d="M22 12h-4l-3 9L9 3l-3 9H2"/>',
        'chart' => '<path d="M18 20V10M12 20V4M6 20v-6"/>',
        'settings' => '<circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M4.2 4.2l2.1 2.1M17.7 17.7l2.1 2.1M2 12h3M19 12h3M4.2 19.8l2.1-2.1M17.7 6.3l2.1-2.1"/>',
        'wallet' => '<rect x="2" y="6" width="20" height="14" rx="2"/><path d="M2 10h20M16 15h2"/>',
        'bell' => '<path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/>',
        'mail' => '<rect x="2" y="4" width="20" height="16" rx="2"/><path d="M22 6l-10 7L2 6"/>',
        'phone' => '<path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6A19.79 19.79 0 0 1 2.12 4.18 2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.13.96.36 1.9.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.91.34 1.85.57 2.81.7A2 2 0 0 1 22 16.92z"/>',
        'pin' => '<path d="M21 10c0 7-9 13-9 13S3 17 3 10a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/>',
        'menu' => '<path d="M3 12h18M3 6h18M3 18h18"/>',
        'lock' => '<rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>',
        'shield' => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="M9 12l2 2 4-4"/>',
        'check' => '<path d="M20 6L9 17l-5-5"/>',
        'arrow' => '<path d="M5 12h14M12 5l7 7-7 7"/>',
        'arrow-up' => '<path d="M12 19V5M5 12l7-7 7 7"/>',
        'clipboard' => '<rect x="8" y="2" width="8" height="4" rx="1"/><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/>',
        'folder' => '<path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/>',
        'target' => '<circle cx="12" cy="12" r="10"/><circle cx="12" cy="12" r="6"/><circle cx="12" cy="12" r="2"/>',
        'eye' => '<path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8S1 12 1 12z"/><circle cx="12" cy="12" r="3"/>',
        'globe' => '<circle cx="12" cy="12" r="10"/><path d="M2 12h20"/><path d="M12 2a15 15 0 0 1 0 20 15 15 0 0 1 0-20"/>',
        'grid' => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
        'search' => '<circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/>',
        'logout' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="M16 17l5-5-5-5M21 12H9"/>',
        'puzzle' => '<path d="M10 3a2 2 0 0 1 4 0v2h4a1 1 0 0 1 1 1v4h-2a2 2 0 0 0 0 4h2v4a1 1 0 0 1-1 1h-4v-2a2 2 0 0 0-4 0v2H6a1 1 0 0 1-1-1v-4h2a2 2 0 0 0 0-4H5V6a1 1 0 0 1 1-1h4z"/>',
        'ball' => '<circle cx="12" cy="12" r="10"/><path d="M12 7l4 3-1.5 5h-5L8 10z"/>',
        'hand' => '<path d="M18 11V6a2 2 0 0 0-4 0v1M14 7V4a2 2 0 0 0-4 0v6M10 10V6a2 2 0 0 0-4 0v8c0 4 3 7 7 7s7-3 7-7v-3a2 2 0 0 0-4 0"/>',
        'building' => '<rect x="4" y="2" width="16" height="20" rx="1"/><path d="M9 22v-4h6v4M8 6h2M14 6h2M8 10h2M14 10h2M8 14h2M14 14h2"/>',
    ];
    $inner = $paths[$name] ?? $paths['star'];
    $cls = 'icon' . ($class !== '' ? ' ' . $class : '');
    return '<svg class="' . htmlspecialchars($cls, ENT_QUOTES) . '" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $inner . '</svg>';
}

/**
 * Histogramme groupé en SVG (aucun script, aucun style en ligne). Les couleurs viennent de classes CSS `bar-<classe>`.
 * @param list<string> $labels
 * @param list<array{name:string,class:string,values:list<int>}> $series
 */
function chart_columns(array $labels, array $series, string $title): string
{
    $w = 560;
    $h = 220;
    $left = 34;
    $bottom = 28;
    $top = 12;
    $max = 1;
    foreach ($series as $s) {
        $max = max($max, ...($s['values'] ?: [0]));
    }
    $max = (int) (ceil($max / 4) * 4); // graduations entières et distinctes
    $n = max(1, count($labels));
    $slot = ($w - $left) / $n;
    $barW = max(4, ($slot * 0.7) / max(1, count($series)));
    $plotH = $h - $top - $bottom;
    $out = '<svg class="chart" viewBox="0 0 ' . $w . ' ' . $h . '" role="img" aria-label="' . htmlspecialchars($title, ENT_QUOTES) . '">';
    for ($g = 0; $g <= 4; $g++) {
        $y = $top + $plotH - $plotH * $g / 4;
        $out .= '<line class="grid" x1="' . $left . '" x2="' . $w . '" y1="' . round($y, 1) . '" y2="' . round($y, 1) . '"/>';
        $out .= '<text class="axis" x="' . ($left - 6) . '" y="' . round($y + 4, 1) . '" text-anchor="end">' . (int) round($max * $g / 4) . '</text>';
    }
    foreach ($labels as $i => $label) {
        $x0 = $left + $slot * $i + ($slot - $barW * count($series)) / 2;
        foreach ($series as $k => $s) {
            $v = (int) ($s['values'][$i] ?? 0);
            $bh = $plotH * $v / $max;
            $out .= '<rect class="bar-' . htmlspecialchars($s['class'], ENT_QUOTES) . '" x="' . round($x0 + $barW * $k, 1) . '" y="' . round($top + $plotH - $bh, 1) . '" width="' . round($barW - 2, 1) . '" height="' . round($bh, 1) . '" rx="3"><title>' . htmlspecialchars($s['name'] . ' — ' . $label . ' : ' . $v, ENT_QUOTES) . '</title></rect>';
        }
        $out .= '<text class="axis" x="' . round($left + $slot * $i + $slot / 2, 1) . '" y="' . ($h - 8) . '" text-anchor="middle">' . htmlspecialchars($label, ENT_QUOTES) . '</text>';
    }
    return $out . '</svg>';
}

/**
 * Anneau (donut) en SVG. @param list<array{label:string,value:int,class:string}> $parts
 */
function chart_donut(array $parts, string $title, ?string $center = null): string
{
    $total = array_sum(array_column($parts, 'value'));
    $r = 40;
    $c = 2 * M_PI * $r;
    $out = '<svg class="chart-donut" viewBox="0 0 120 120" role="img" aria-label="' . htmlspecialchars($title, ENT_QUOTES) . '"><circle class="donut-bg" cx="60" cy="60" r="' . $r . '" fill="none" stroke-width="16"/>';
    if ($total > 0) {
        $offset = 0.0;
        foreach ($parts as $p) {
            if ($p['value'] <= 0) {
                continue;
            }
            $len = $c * $p['value'] / $total;
            $out .= '<circle class="donut-' . htmlspecialchars($p['class'], ENT_QUOTES) . '" cx="60" cy="60" r="' . $r . '" fill="none" stroke-width="16" stroke-dasharray="' . round($len, 2) . ' ' . round($c - $len, 2) . '" stroke-dashoffset="' . round(-$offset, 2) . '" transform="rotate(-90 60 60)"><title>' . htmlspecialchars($p['label'] . ' : ' . $p['value'], ENT_QUOTES) . '</title></circle>';
            $offset += $len;
        }
    }
    return $out . '<text class="donut-total" x="60" y="66" text-anchor="middle">' . htmlspecialchars($center ?? (string) (int) $total, ENT_QUOTES) . '</text></svg>';
}

/** Date française courte à partir d'un instant UTC (affichage Africa/Abidjan) : « 22 déc. 2026 », avec l'heure « à 09:00 ». */
function fr_date(?string $utc, bool $withTime = false): string
{
    if ($utc === null || $utc === '') {
        return '';
    }
    $months = [1 => 'janv.', 2 => 'févr.', 3 => 'mars', 4 => 'avr.', 5 => 'mai', 6 => 'juin', 7 => 'juil.', 8 => 'août', 9 => 'sept.', 10 => 'oct.', 11 => 'nov.', 12 => 'déc.'];
    $d = new \DateTimeImmutable($utc, new \DateTimeZone('UTC'));
    $d = $d->setTimezone(new \DateTimeZone(\App\Core\Time::ZONE));
    return (int) $d->format('j') . ' ' . $months[(int) $d->format('n')] . ' ' . $d->format('Y') . ($withTime ? ' à ' . $d->format('H:i') : '');
}

/** Date et heure françaises (« 21 déc. 2026 à 07:13 », heure d'Abidjan) à partir d'un instant UTC ; « — » si vide. */
function fr_dt(?string $utc): string
{
    return $utc === null || $utc === '' ? '—' : fr_date($utc, true);
}

/** Heure locale « 07:13 » à partir d'un instant UTC ; « — » si vide. */
function fr_hm(?string $utc): string
{
    if ($utc === null || $utc === '') {
        return '—';
    }
    return (new \DateTimeImmutable($utc, new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone(\App\Core\Time::ZONE))->format('H:i');
}

/** Jour français « 21 déc. 2026 » à partir d'une date « Y-m-d » (sans conversion de fuseau) ; chaîne vide si vide. */
function fr_day(?string $ymd): string
{
    $raw = $ymd ?? '';
    $ymd = substr($raw, 0, 10);
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $ymd) !== 1) {
        return $raw;
    }
    $months = [1 => 'janv.', 2 => 'févr.', 3 => 'mars', 4 => 'avr.', 5 => 'mai', 6 => 'juin', 7 => 'juil.', 8 => 'août', 9 => 'sept.', 10 => 'oct.', 11 => 'nov.', 12 => 'déc.'];
    return (int) substr($ymd, 8, 2) . ' ' . $months[(int) substr($ymd, 5, 2)] . ' ' . substr($ymd, 0, 4);
}

/** Âge en années révolues (affichage seul : la date de naissance n'est jamais montrée). */
function age_years(?string $birth): ?int
{
    if ($birth === null || $birth === '') {
        return null;
    }
    return (new \DateTimeImmutable($birth))->diff(new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->y;
}

/** « mars 2024 » à partir d'un instant UTC. */
function fr_month(?string $utc): string
{
    if ($utc === null || $utc === '') {
        return '';
    }
    $months = [1 => 'janvier', 2 => 'février', 3 => 'mars', 4 => 'avril', 5 => 'mai', 6 => 'juin', 7 => 'juillet', 8 => 'août', 9 => 'septembre', 10 => 'octobre', 11 => 'novembre', 12 => 'décembre'];
    $d = (new \DateTimeImmutable($utc, new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone(\App\Core\Time::ZONE));
    return $months[(int) $d->format('n')] . ' ' . $d->format('Y');
}

/**
 * Texte du site public → HTML. Aucun HTML n'est accepté : tout est échappé ; seuls quelques repères simples sont reconnus.
 * « ## Titre » et « ### Sous-titre » (intertitres), « - élément » (liste), « 1. élément » (liste numérotée), ligne vide (nouveau paragraphe),
 * « [texte](/site/pages/adresse) » (lien interne uniquement : jamais d'adresse extérieure).
 */
function rich_text(string $text): string
{
    // mise en forme en ligne : **gras** et *italique* (appliqués au texte déjà échappé)
    $style = static function (string $t): string {
        $t = (string) preg_replace('/\*\*(?=\S)(.+?)(?<=\S)\*\*/u', '<strong>$1</strong>', $t);
        return (string) preg_replace('/(?<![*\w])\*(?=[^\s*])(.+?)(?<=[^\s*])\*(?![*\w])/u', '<em>$1</em>', $t);
    };
    $inline = static function (string $s) use ($style): string {
        $out = '';
        $pos = 0;
        if (preg_match_all('/\[([^\]\n]{1,100})\]\((\/site(?:\/[a-z0-9_-]{1,60}){0,4})\)/', $s, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE) > 0) {
            foreach ($m as $x) {
                $out .= $style(e(substr($s, $pos, $x[0][1] - $pos))) . '<a href="' . e($x[2][0]) . '">' . $style(e($x[1][0])) . '</a>';
                $pos = $x[0][1] + strlen($x[0][0]);
            }
        }
        return $out . $style(e(substr($s, $pos)));
    };
    $html = '';
    $para = [];
    $items = [];
    $kind = '';
    $start = 1;
    $flush = static function () use (&$html, &$para, &$items, &$kind, &$start, $inline): void {
        if ($para !== []) {
            $html .= '<p>' . implode('<br>', array_map($inline, $para)) . '</p>';
        }
        if ($items !== []) {
            $tag = $kind === 'ol' ? 'ol' : 'ul';
            $html .= '<' . $tag . ($tag === 'ol' && $start > 1 ? ' start="' . $start . '"' : '') . '>' . implode('', array_map(static fn (string $i): string => '<li>' . $inline($i) . '</li>', $items)) . '</' . $tag . '>';
        }
        $para = [];
        $items = [];
        $kind = '';
        $start = 1;
    };
    foreach (explode("\n", str_replace("\r\n", "\n", $text)) as $raw) {
        $line = rtrim($raw);
        if ($line === '') {
            $flush();
        } elseif (preg_match('#^!\[([^\]\n]{3,150})\]\(/site/media/([0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12})\)(?:\{(petite|moyenne)\})?$#', $line, $img) === 1) {
            $flush();
            $html .= '<figure class="rich-figure' . (isset($img[3]) ? ' rich-' . $img[3] : '') . '"><img src="/site/media/' . e($img[2]) . '" alt="' . e($img[1]) . '" loading="lazy"><figcaption>' . e($img[1]) . '</figcaption></figure>';
        } elseif (preg_match('/^(#{2,3}) (.+)$/', $line, $h) === 1) {
            $flush();
            $html .= $h[1] === '##' ? '<h2 class="h4 fw-bold">' . $inline($h[2]) . '</h2>' : '<h3 class="h5 fw-semibold">' . $inline($h[2]) . '</h3>';
        } elseif (preg_match('/^- (.+)$/', $line, $li) === 1 || preg_match('/^\d+\. (.+)$/', $line, $li) === 1) {
            $want = str_starts_with($line, '- ') ? 'ul' : 'ol';
            if ($kind !== $want) {
                $flush();
                $kind = $want;
            }
            if ($items === [] && $want === 'ol') {
                $start = max(1, min(999, (int) $line));
            }
            $items[] = $li[1];
        } else {
            if ($items !== []) {
                $flush();
            }
            $para[] = $line;
        }
    }
    $flush();
    return '<div class="rich-text">' . $html . '</div>';
}

/** Résumé en texte brut d'un texte mis en forme (premier paragraphe, sans repères), coupé à un mot entier. */
function plain_excerpt(string $text, int $max = 280): string
{
    foreach (preg_split("/\n\s*\n/", str_replace("\r\n", "\n", trim($text))) ?: [] as $block) {
        $block = trim((string) preg_replace(['/^#{2,3} .*$/m', '/^!\[[^\]]*\]\([^)]*\)(\{(petite|moyenne)\})?$/m', '/^(- |\d+\. )/m'], '', $block));
        $block = trim((string) preg_replace('/\[([^\]]+)\]\([^)]*\)/', '$1', $block));
        $block = str_replace('**', '', $block);
        $block = trim((string) preg_replace('/(?<![*\w])\*([^\s*][^*]*)\*(?![*\w])/u', '$1', $block));
        $block = trim((string) preg_replace('/\s+/u', ' ', $block));
        if ($block === '') {
            continue;
        }
        if (mb_strlen($block) <= $max) {
            return $block;
        }
        $cut = mb_substr($block, 0, $max);
        $sp = mb_strrpos($cut, ' ');
        return rtrim($sp !== false && $sp > $max / 2 ? mb_substr($cut, 0, $sp) : $cut, " ,;:.") . '…';
    }
    return '';
}

/** Pastille de réseau social (SVG plein, sans script ni style en ligne). Noms : facebook, youtube, linkedin, instagram. */
function social_icon(string $name, int $size = 18): string
{
    $g = [
        'facebook' => '<path d="M14 8.5h2.6V5H14c-2.3 0-3.8 1.6-3.8 3.9V11H7.6v3.4h2.6V21h3.4v-6.6h2.7l.5-3.4h-3.2V9.2c0-.5.3-.7.4-.7z"/>',
        'youtube' => '<path fill-rule="evenodd" d="M3.5 8.8A3.3 3.3 0 0 1 6.8 5.5h10.4a3.3 3.3 0 0 1 3.3 3.3v6.4a3.3 3.3 0 0 1-3.3 3.3H6.8a3.3 3.3 0 0 1-3.3-3.3zM10 9v6l5.2-3z"/>',
        'linkedin' => '<rect x="5" y="10" width="3" height="9"/><circle cx="6.5" cy="6.6" r="1.8"/><path d="M11 10h2.9v1.3c.5-.9 1.6-1.5 3-1.5 2.7 0 3.1 1.8 3.1 4V19h-3v-4.4c0-1 0-2.2-1.4-2.2s-1.6 1-1.6 2.1V19h-3z"/>',
        'instagram' => '<rect x="4.5" y="4.5" width="15" height="15" rx="4.5" fill="none" stroke="currentColor" stroke-width="2"/><circle cx="12" cy="12" r="3.5" fill="none" stroke="currentColor" stroke-width="2"/><circle cx="16.8" cy="7.2" r="1.1"/>',
    ];
    return '<svg class="icon" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" focusable="false">' . ($g[$name] ?? '') . '</svg>';
}

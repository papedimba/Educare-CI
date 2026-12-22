<?php
declare(strict_types=1);

namespace App\Core;

use App\Services\Actor;

/** Rendu de templates PHP natifs. Toute variable affichée doit passer par e(). */
final class View
{
    public ?Actor $actor = null;
    /** @var array<string,mixed>|null */
    public ?array $user = null;
    public string $currentPath = '/';
    public int $unread = 0;
    /** Dernières notifications de l'utilisateur connecté (fenêtre de la cloche). @var list<array<string,mixed>> */
    public array $recent = [];
    /** Enfants rattachés au compte parent connecté (gabarit du portail : navigation, sélecteur). @var list<array<string,mixed>> */
    public array $portalChildren = [];

    public function __construct(private readonly string $dir, private readonly Session $session, private readonly Csrf $csrf)
    {
    }

    /** @param array<string,mixed> $data */
    public function render(string $template, array $data = [], string $layout = 'layout'): string
    {
        $content = $this->include($template, $data);
        return $this->include($layout, $data + ['content' => $content]);
    }

    /** @param array<string,mixed> $data */
    private function include(string $template, array $data): string
    {
        $file = $this->dir . '/' . $template . '.php';
        $v = $this;
        extract($data, EXTR_SKIP);
        ob_start();
        try {
            require $file;
        } catch (\Throwable $e) {
            ob_end_clean();
            throw $e;
        }
        return (string) ob_get_clean();
    }

    public function csrfField(): string
    {
        return '<input type="hidden" name="_token" value="' . e($this->csrf->token()) . '">';
    }

    public function can(string $permission): bool
    {
        return $this->actor?->can($permission) ?? false;
    }

    /** @return list<array{type:string,message:string}> */
    public function flashes(): array
    {
        return $this->session->pullFlash();
    }

    public function active(string $prefix): string
    {
        return str_starts_with($this->currentPath, $prefix) ? ' active' : '';
    }
}

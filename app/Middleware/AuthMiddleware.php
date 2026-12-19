<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Repositories\UserRepository;
use App\Services\AccessControl;
use App\Services\Actor;

/** Authentification de session + expirations + états imposés (MFA à configurer, changement de mot de passe). */
final class AuthMiddleware
{
    public function __construct(
        private readonly Session $session,
        private readonly UserRepository $users,
        private readonly AccessControl $access,
        private readonly int $idleStaff = 1800,
        private readonly int $idleGuardian = 3600,
        private readonly int $absolute = 43200,
    ) {
    }

    /** Retourne une Response pour court-circuiter, ou null pour continuer. */
    public function handle(Request $request): ?Response
    {
        $uid = $this->session->get('uid');
        if (!is_int($uid)) {
            return Response::redirect('/login');
        }
        $user = $this->users->findById($uid);
        $now = time();
        $idle = ($user['user_type'] ?? 'STAFF') === 'GUARDIAN' ? $this->idleGuardian : $this->idleStaff;
        $expired = $user === null || $user['status'] !== 'ACTIVE'
            || $now - (int) $this->session->get('last_activity', 0) > $idle
            || $now - (int) $this->session->get('auth_at', 0) > $this->absolute
            || ($user['password_changed_at'] !== null && strtotime($user['password_changed_at'] . ' UTC') >= (int) $this->session->get('auth_at', 0));
        if ($expired) {
            $this->session->clear();
            $this->session->flash('warning', 'Votre session a expiré. Veuillez vous reconnecter.');
            return Response::redirect('/login');
        }
        $this->session->set('last_activity', $now);

        $request->attributes['user'] = $user;
        $request->attributes['actor'] = new Actor($uid, $this->access->permissionsFor($uid), $this->access->scopeFor($uid));

        $path = $request->path;
        // 1) mot de passe temporaire connu de l'administrateur : à remplacer en premier
        if ((int) $user['must_change_password'] === 1) {
            return in_array($path, ['/password/change', '/logout'], true) ? null : Response::redirect('/password/change');
        }
        // 2) double authentification exigée par le rôle
        if ((int) $user['mfa_enabled'] === 0 && $this->access->requiresMfa($uid)
            && !in_array($path, ['/mfa/setup', '/logout'], true)) {
            return Response::redirect('/mfa/setup');
        }
        return null;
    }
}

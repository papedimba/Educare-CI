<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Repositories\UserRepository;
use App\Services\Auth\AuthService;
use App\Services\Auth\PasswordResetService;

final class AuthController extends BaseController
{
    private const GENERIC = 'Identifiants invalides ou compte temporairement verrouillé.';
    private const MFA_PENDING_TTL = 300;

    public function showLogin(Request $r): Response
    {
        if (is_int($this->session()->get('uid'))) {
            return $this->redirect('/');
        }
        return $this->view('auth/login', ['title' => 'Connexion'], 200, 'layout_auth');
    }

    public function login(Request $r): Response
    {
        $res = $this->c->get(AuthService::class)->attempt($r->str('email'), (string) $r->input('password', ''), $r);
        if ($res['status'] === 'invalid' || $res['status'] === 'locked') {
            $this->flash('danger', self::GENERIC);
            return $this->redirect('/login');
        }
        if ($res['status'] === 'mfa') {
            $this->session()->regenerate();
            $this->session()->set('pre_uid', (int) $res['user']['id']);
            $this->session()->set('pre_at', time());
            return $this->redirect('/mfa');
        }
        $this->c->get(AuthService::class)->completeLogin($this->session(), $res['user'], $r);
        return $this->redirect('/');
    }

    private function pendingUser(): ?array
    {
        $uid = $this->session()->get('pre_uid');
        if (!is_int($uid) || time() - (int) $this->session()->get('pre_at', 0) > self::MFA_PENDING_TTL) {
            return null;
        }
        return $this->c->get(UserRepository::class)->findById($uid);
    }

    public function showMfa(Request $r): Response
    {
        if ($this->pendingUser() === null) {
            return $this->redirect('/login');
        }
        return $this->view('auth/mfa', ['title' => 'Vérification en deux étapes'], 200, 'layout_auth');
    }

    public function verifyMfa(Request $r): Response
    {
        $user = $this->pendingUser();
        if ($user === null) {
            return $this->redirect('/login');
        }
        $auth = $this->c->get(AuthService::class);
        if (!$auth->verifyMfa($user, $r->str('code'), $r)) {
            $this->flash('danger', 'Code invalide.');
            return $this->redirect('/mfa');
        }
        $auth->completeLogin($this->session(), $user, $r);
        return $this->redirect('/');
    }

    public function logout(Request $r): Response
    {
        $uid = $this->session()->get('uid');
        $this->c->get(AuthService::class)->logout($this->session(), is_int($uid) ? $uid : null, $r);
        $this->flash('info', 'Vous êtes déconnecté.');
        return $this->redirect('/login');
    }

    public function showMfaSetup(Request $r): Response
    {
        $setup = $this->c->get(AuthService::class)->beginMfaSetup($this->session(), $this->user($r));
        return $this->view('auth/mfa_setup', ['title' => 'Activer la vérification en deux étapes'] + $setup);
    }

    public function confirmMfaSetup(Request $r): Response
    {
        $codes = $this->c->get(AuthService::class)->confirmMfaSetup($this->session(), $this->user($r), $r->str('code'), $r);
        if ($codes === null) {
            $this->flash('danger', 'Code invalide. Vérifiez l\'heure de votre téléphone et réessayez.');
            return $this->redirect('/mfa/setup');
        }
        return $this->view('auth/mfa_codes', ['title' => 'Codes de secours', 'codes' => $codes]);
    }

    public function showChangePassword(Request $r): Response
    {
        return $this->view('auth/password_change', [
            'title' => 'Changer le mot de passe', 'forced' => (int) $this->user($r)['must_change_password'] === 1, 'errors' => [],
        ]);
    }

    public function changePassword(Request $r): Response
    {
        $user = $this->user($r);
        $forced = (int) $user['must_change_password'] === 1;
        $new = (string) $r->input('new_password', '');
        if ($new !== (string) $r->input('new_password_confirm', '')) {
            $errors = ['Les deux mots de passe ne correspondent pas.'];
        } else {
            $current = $forced ? null : (string) $r->input('current_password', '');
            $errors = $this->c->get(AuthService::class)->changePassword($this->session(), $user, $new, $current, $r);
        }
        if ($errors !== []) {
            return $this->view('auth/password_change', ['title' => 'Changer le mot de passe', 'forced' => $forced, 'errors' => $errors], 422);
        }
        $this->flash('success', 'Mot de passe modifié.');
        return $this->redirect('/');
    }

    public function showForgot(Request $r): Response
    {
        return $this->view('auth/forgot', ['title' => 'Mot de passe oublié'], 200, 'layout_auth');
    }

    public function forgot(Request $r): Response
    {
        try {
            $this->c->get(PasswordResetService::class)->request($r->str('email'), $r);
        } catch (\Throwable $e) {
            $this->c->get(\App\Core\Logger::class)->error('Échec envoi réinitialisation', ['class' => $e::class]);
        }
        $this->flash('info', 'Si cette adresse correspond à un compte, un e-mail de réinitialisation vient d\'être envoyé.');
        return $this->redirect('/login');
    }

    public function showReset(Request $r): Response
    {
        $token = $r->params['token'] ?? '';
        if (!$this->c->get(PasswordResetService::class)->isValid($token)) {
            $this->flash('danger', 'Ce lien est invalide ou expiré.');
            return $this->redirect('/login');
        }
        return $this->view('auth/reset', ['title' => 'Nouveau mot de passe', 'token' => $token, 'errors' => []], 200, 'layout_auth');
    }

    public function reset(Request $r): Response
    {
        $token = $r->params['token'] ?? '';
        $new = (string) $r->input('new_password', '');
        $errors = $new !== (string) $r->input('new_password_confirm', '')
            ? ['Les deux mots de passe ne correspondent pas.']
            : $this->c->get(PasswordResetService::class)->reset($token, $new, $r);
        if ($errors !== []) {
            return $this->view('auth/reset', ['title' => 'Nouveau mot de passe', 'token' => $token, 'errors' => $errors], 422, 'layout_auth');
        }
        $this->flash('success', 'Mot de passe modifié. Vous pouvez vous connecter.');
        return $this->redirect('/login');
    }
}
